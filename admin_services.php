<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin();
$pdo   = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save') {
        $id          = isset($_POST['id']) && ctype_digit((string)$_POST['id']) ? (int)$_POST['id'] : 0;
        $name        = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $unit        = (string)($_POST['unit'] ?? 'flat');
        $priceRaw    = trim((string)($_POST['price'] ?? '0'));
        $isActive    = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            flash('error', 'Service name must be 2 to 120 characters.');
        } elseif (!in_array($unit, ['flat', 'per_guest'], true)) {
            flash('error', 'Unsupported billing unit.');
        } elseif (!is_numeric($priceRaw) || (float)$priceRaw < 0) {
            flash('error', 'Price must be a non-negative number in LKR.');
        } else {
            $price = number_format((float)$priceRaw, 2, '.', '');
            if ($id > 0) {
                // Prevent archiving a service required as included by an active package
                if ($isActive === 0) {
                    $dep = $pdo->prepare(
                        'SELECT COUNT(*) FROM package_service ps
                         INNER JOIN packages p ON p.id = ps.package_id
                         WHERE ps.service_id = ? AND ps.mode = "included" AND p.is_active = 1'
                    );
                    $dep->execute([$id]);
                    if ((int)$dep->fetchColumn() > 0) {
                        flash('error', 'Remove or replace this included service in active packages before archiving it.');
                        redirect('admin_services.php?edit=' . $id);
                    }
                }
                $upd = $pdo->prepare('UPDATE services SET name = ?, description = ?, unit = ?, price = ?, is_active = ? WHERE id = ?');
                $upd->execute([$name, $description, $unit, $price, $isActive, $id]);
                flash('success', 'Service updated.');
            } else {
                $ins = $pdo->prepare('INSERT INTO services (name, description, unit, price, is_active) VALUES (?, ?, ?, ?, ?)');
                $ins->execute([$name, $description, $unit, $price, $isActive]);
                flash('success', 'New service created.');
            }
        }
        redirect('admin_services.php');
    }

    if ($action === 'delete' && isset($_POST['id']) && ctype_digit((string)$_POST['id'])) {
        $id = (int)$_POST['id'];
        $inPkgStmt = $pdo->prepare('SELECT COUNT(*) FROM package_service WHERE service_id = ?');
        $inPkgStmt->execute([$id]);
        $inPkg = (int)$inPkgStmt->fetchColumn();
        $inBookStmt = $pdo->prepare('SELECT COUNT(*) FROM booking_items WHERE service_id = ?');
        $inBookStmt->execute([$id]);
        $inBook = (int)$inBookStmt->fetchColumn();

        if ($inPkg > 0 || $inBook > 0) {
            flash('error', 'This service is referenced by packages or historical bookings and cannot be deleted. Archive it instead.');
        } else {
            $del = $pdo->prepare('DELETE FROM services WHERE id = ?');
            $del->execute([$id]);
            flash('success', 'Unused service deleted.');
        }
        redirect('admin_services.php');
    }
}

$services = $pdo->query('SELECT * FROM services ORDER BY is_active DESC, id ASC')->fetchAll();
$editId   = isset($_GET['edit']) && ctype_digit((string)$_GET['edit']) ? (int)$_GET['edit'] : 0;
$editing  = null;
foreach ($services as $s) {
    if ((int)$s['id'] === $editId) {
        $editing = $s;
        break;
    }
}

render_admin_header('Services', 'services', $admin);
?>

<div class="split-layout">
  <div class="card">
    <h2>Service rates</h2>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Service</th><th>Unit</th><th>LKR</th><th>State</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($services as $s): ?>
            <tr>
              <td>
                <strong><?= e($s['name']) ?></strong>
                <div class="muted small"><?= e($s['description']) ?></div>
              </td>
              <td><?= $s['unit'] === 'per_guest' ? 'Per guest' : 'Per event' ?></td>
              <td><?= e(number_format((float)$s['price'], 0)) ?></td>
              <td><?= status_badge((int)$s['is_active'] === 1 ? 'Active' : 'Archived') ?></td>
              <td>
                <div class="actions-row">
                  <a href="admin_services.php?edit=<?= (int)$s['id'] ?>" class="small" style="font-weight:700;">Edit</a>
                  <form method="post" action="admin_services.php" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                    <button type="submit" class="nav-link-btn small" style="color:var(--danger-text);">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card card-warm">
    <h2><?= $editing ? 'Edit service' : 'Add service' ?></h2>
    <form method="post" action="admin_services.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>

      <div class="form-group">
        <label for="s_name">Service name</label>
        <input type="text" id="s_name" name="name" value="<?= e($editing['name'] ?? '') ?>" required>
      </div>

      <div class="form-group">
        <label for="s_desc">Description</label>
        <textarea id="s_desc" name="description" required><?= e($editing['description'] ?? '') ?></textarea>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label for="s_unit">Billing unit</label>
          <select id="s_unit" name="unit">
            <option value="flat" <?= ($editing['unit'] ?? 'flat') === 'flat' ? 'selected' : '' ?>>Flat (Per event)</option>
            <option value="per_guest" <?= ($editing['unit'] ?? '') === 'per_guest' ? 'selected' : '' ?>>Per guest</option>
          </select>
        </div>
        <div class="form-group">
          <label for="s_price">Price (LKR)</label>
          <input type="number" id="s_price" name="price" min="0" step="0.01" value="<?= e($editing['price'] ?? '0.00') ?>" required>
        </div>
      </div>

      <div class="form-group">
        <label for="s_active">Status</label>
        <select id="s_active" name="is_active">
          <option value="1" <?= ((int)($editing['is_active'] ?? 1)) === 1 ? 'selected' : '' ?>>Active</option>
          <option value="0" <?= isset($editing) && (int)$editing['is_active'] === 0 ? 'selected' : '' ?>>Archived</option>
        </select>
      </div>

      <div class="actions-row">
        <button type="submit" class="btn btn-primary"><?= $editing ? 'Save service' : 'Add service' ?></button>
        <?php if ($editing): ?><a href="admin_services.php" class="btn btn-outline btn-sm">Cancel</a><?php endif; ?>
      </div>
    </form>
  </div>
</div>

<?php render_admin_footer(); ?>
