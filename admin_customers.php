<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin();
$pdo   = db();

// Handle customer edit / suspend / restore (SRS F35-F36)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_id'])) {
    verify_csrf();

    $cid      = ctype_digit((string)$_POST['customer_id']) ? (int)$_POST['customer_id'] : 0;
    $name     = trim((string)($_POST['name'] ?? ''));
    $email    = normalize_email((string)($_POST['email'] ?? ''));
    $phone    = trim((string)($_POST['phone'] ?? ''));
    $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

    // Limit targets strictly to customer accounts (never staff)
    $check = $pdo->prepare('SELECT id FROM users WHERE id = ? AND role = "customer" LIMIT 1');
    $check->execute([$cid]);
    if (!$check->fetch()) {
        flash('error', 'Target customer account not found.');
        redirect('admin_customers.php');
    }

    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        flash('error', 'Customer name must be 2 to 100 characters.');
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Please enter a valid customer email address.');
    } elseif (!validate_phone($phone)) {
        flash('error', 'Phone number must contain 7 to 15 digits.');
    } else {
        $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
        $dup->execute([$email, $cid]);
        if ($dup->fetch()) {
            flash('error', 'Another account already uses that email address.');
        } else {
            $upd = $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ?, is_active = ? WHERE id = ? AND role = "customer"');
            $upd->execute([$name, $email, $phone, $isActive, $cid]);
            flash('success', 'Customer record updated (' . ($isActive ? 'Active' : 'Suspended') . ').');
        }
    }
    redirect('admin_customers.php?edit=' . $cid);
}

$q = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));
$editId = isset($_GET['edit']) && ctype_digit((string)$_GET['edit']) ? (int)$_GET['edit'] : 0;

$sql = 'SELECT u.id, u.name, u.email, u.phone, u.is_active, u.created_at,
               (SELECT COUNT(*) FROM bookings b WHERE b.user_id = u.id) AS booking_count
        FROM users u
        WHERE u.role = "customer"';
$params = [];
if ($q !== '') {
    $sql .= ' AND (u.name LIKE ? OR u.email LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}
if ($status === 'active') {
    $sql .= ' AND u.is_active = 1';
} elseif ($status === 'inactive') {
    $sql .= ' AND u.is_active = 0';
}
$sql .= ' ORDER BY u.created_at DESC, u.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$editCustomer = null;
$editBookings = [];
if ($editId > 0) {
    $eStmt = $pdo->prepare('SELECT id, name, email, phone, is_active FROM users WHERE id = ? AND role = "customer" LIMIT 1');
    $eStmt->execute([$editId]);
    $editCustomer = $eStmt->fetch() ?: null;

    if ($editCustomer) {
        $bStmt = $pdo->prepare('SELECT id, reference, package_name, estimated_total, status FROM bookings WHERE user_id = ? ORDER BY id DESC');
        $bStmt->execute([$editId]);
        $editBookings = $bStmt->fetchAll();
    }
}

render_admin_header('Customers', 'customers', $admin);
?>

<div class="card" style="margin-bottom:1.5rem;">
  <form method="get" action="admin_customers.php" class="filter-bar">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search by name or email..." style="max-width:280px;">
    <select name="status" style="max-width:170px;">
      <option value="">All statuses</option>
      <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
      <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Suspended</option>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Search</button>
    <?php if ($q !== '' || $status !== ''): ?>
      <a href="admin_customers.php" class="btn btn-outline btn-sm">Reset</a>
    <?php endif; ?>
  </form>

  <?php if ($customers): ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Customer</th><th>Email</th><th>Phone</th><th>Requests</th><th>Access</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($customers as $c): ?>
            <tr>
              <td><strong><?= e($c['name']) ?></strong></td>
              <td><?= e($c['email']) ?></td>
              <td><?= e($c['phone']) ?></td>
              <td><?= (int)$c['booking_count'] ?></td>
              <td><?= status_badge((int)$c['is_active'] === 1 ? 'Active' : 'Inactive') ?></td>
              <td><a href="admin_customers.php?edit=<?= (int)$c['id'] ?>" class="small" style="font-weight:700;">Manage</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <p class="muted" style="margin-bottom:0;">No customer accounts match your search.</p>
  <?php endif; ?>
</div>

<?php if ($editCustomer): ?>
  <div class="card">
    <h2>Edit customer: <?= e($editCustomer['name']) ?></h2>
    <p class="muted small">Suspending a customer ends any active session on their next request while preserving all historical bookings.</p>

    <form method="post" action="admin_customers.php">
      <?= csrf_field() ?>
      <input type="hidden" name="customer_id" value="<?= (int)$editCustomer['id'] ?>">

      <div class="grid-2">
        <div class="form-group">
          <label for="c_name">Full name</label>
          <input type="text" id="c_name" name="name" value="<?= e($editCustomer['name']) ?>" required>
        </div>
        <div class="form-group">
          <label for="c_email">Email</label>
          <input type="email" id="c_email" name="email" value="<?= e($editCustomer['email']) ?>" required>
        </div>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label for="c_phone">Phone</label>
          <input type="text" id="c_phone" name="phone" value="<?= e($editCustomer['phone']) ?>" required>
        </div>
        <div class="form-group">
          <label for="c_active">Account status</label>
          <select id="c_active" name="is_active">
            <option value="1" <?= (int)$editCustomer['is_active'] === 1 ? 'selected' : '' ?>>Active</option>
            <option value="0" <?= (int)$editCustomer['is_active'] === 0 ? 'selected' : '' ?>>Inactive (Suspended)</option>
          </select>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Save customer</button>
    </form>

    <?php if ($editBookings): ?>
      <h3 style="margin-top:1.5rem;">Related bookings</h3>
      <div class="actions-row">
        <?php foreach ($editBookings as $eb): ?>
          <a href="admin_bookings.php?review=<?= (int)$eb['id'] ?>" class="btn btn-outline btn-sm">
            View <?= e($eb['reference']) ?> (<?= e($eb['status']) ?>)
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php render_admin_footer(); ?>
