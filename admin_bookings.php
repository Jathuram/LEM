<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin();
$pdo   = db();

// Handle Confirm / Decline decision (SRS F32-F33 / Plan p. 11 with FOR UPDATE)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['booking_id'], $_POST['decision'])) {
    verify_csrf();

    $bookingId = ctype_digit((string)$_POST['booking_id']) ? (int)$_POST['booking_id'] : 0;
    $decision  = (string)$_POST['decision'];
    $message   = trim((string)($_POST['customer_message'] ?? ''));

    if (!in_array($decision, ['Confirmed', 'Declined'], true)) {
        flash('error', 'Unsupported decision status.');
        redirect('admin_bookings.php');
    }
    if ($decision === 'Declined' && (mb_strlen($message) < 3 || mb_strlen($message) > 500)) {
        flash('error', 'A customer-facing reason (3 to 500 characters) is required when declining a booking.');
        redirect('admin_bookings.php?review=' . $bookingId);
    }
    if ($decision === 'Confirmed' && $message === '') {
        $message = 'Your event date is confirmed. Our team will contact you to discuss the ceremony.';
    }
    if (mb_strlen($message) > 500) {
        flash('error', 'Customer message must be 500 characters or fewer.');
        redirect('admin_bookings.php?review=' . $bookingId);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT id, reference, status FROM bookings WHERE id = ? FOR UPDATE');
        $stmt->execute([$bookingId]);
        $row = $stmt->fetch();

        if (!$row) {
            $pdo->rollBack();
            flash('error', 'Booking record not found.');
            redirect('admin_bookings.php');
        }

        if ($row['status'] !== 'Pending') {
            $pdo->rollBack();
            flash('error', 'Booking ' . $row['reference'] . ' was already marked as ' . $row['status'] . '. A second decision cannot overwrite it.');
            redirect('admin_bookings.php?review=' . $bookingId);
        }

        $upd = $pdo->prepare('UPDATE bookings SET status = ? WHERE id = ?');
        $upd->execute([$decision, $bookingId]);

        $log = $pdo->prepare(
            'INSERT INTO booking_status_logs (booking_id, actor_id, from_status, to_status, customer_message)
             VALUES (?, ?, "Pending", ?, ?)'
        );
        $log->execute([$bookingId, (int)$admin['id'], $decision, $message]);

        $pdo->commit();
        flash('success', 'Booking ' . $row['reference'] . ' has been marked as ' . $decision . '.');
        redirect('admin_bookings.php?review=' . $bookingId);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        flash('error', 'Could not record booking decision. Please retry.');
        redirect('admin_bookings.php?review=' . $bookingId);
    }
}

// Filters
$statusFilter = trim((string)($_GET['status'] ?? ''));
$searchRef    = trim((string)($_GET['q'] ?? ''));
$reviewId     = isset($_GET['review']) && ctype_digit((string)$_GET['review']) ? (int)$_GET['review'] : 0;

$sql = 'SELECT b.*, u.name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
               e.event_date, e.location, e.guest_count, e.notes, et.name AS event_type_name
        FROM bookings b
        INNER JOIN users u ON u.id = b.user_id
        INNER JOIN events e ON e.id = b.event_id
        INNER JOIN event_types et ON et.id = e.event_type_id
        WHERE 1=1';
$params = [];
if (in_array($statusFilter, ['Pending', 'Confirmed', 'Declined'], true)) {
    $sql .= ' AND b.status = ?';
    $params[] = $statusFilter;
}
if ($searchRef !== '') {
    $sql .= ' AND (b.reference LIKE ? OR u.name LIKE ?)';
    $params[] = '%' . $searchRef . '%';
    $params[] = '%' . $searchRef . '%';
}
$sql .= ' ORDER BY b.created_at DESC, b.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bookings = $stmt->fetchAll();

// Load selected review record
$reviewBooking = null;
$reviewItems   = [];
$reviewLogs    = [];
if ($reviewId > 0) {
    $rStmt = $pdo->prepare(
        'SELECT b.*, u.name AS customer_name, u.email AS customer_email, u.phone AS customer_phone,
                e.event_date, e.location, e.guest_count, e.notes, et.name AS event_type_name
         FROM bookings b
         INNER JOIN users u ON u.id = b.user_id
         INNER JOIN events e ON e.id = b.event_id
         INNER JOIN event_types et ON et.id = e.event_type_id
         WHERE b.id = ? LIMIT 1'
    );
    $rStmt->execute([$reviewId]);
    $reviewBooking = $rStmt->fetch() ?: null;

    if ($reviewBooking) {
        $iStmt = $pdo->prepare('SELECT * FROM booking_items WHERE booking_id = ? ORDER BY mode ASC, id ASC');
        $iStmt->execute([$reviewId]);
        $reviewItems = $iStmt->fetchAll();

        $lStmt = $pdo->prepare(
            'SELECT l.*, u.name AS actor_name
             FROM booking_status_logs l
             INNER JOIN users u ON u.id = l.actor_id
             WHERE l.booking_id = ?
             ORDER BY l.id DESC'
        );
        $lStmt->execute([$reviewId]);
        $reviewLogs = $lStmt->fetchAll();
    }
}

render_admin_header($reviewBooking ? 'Review ' . $reviewBooking['reference'] : 'Bookings', 'bookings', $admin);
?>

<?php if ($reviewBooking): ?>
  <p style="margin-bottom:1rem;"><a href="admin_bookings.php" class="small">&larr; Back to all bookings</a></p>
  <div class="card" style="margin-bottom:1.75rem;">
    <div style="display:flex; justify-content:space-between; align-items:start; flex-wrap:wrap; gap:1rem;">
      <div>
        <p class="eyebrow"><?= e($reviewBooking['event_type_name']) ?> / <?= e($reviewBooking['package_name']) ?></p>
        <h2 style="margin-bottom:0.25rem;"><?= e($reviewBooking['customer_name']) ?></h2>
        <p class="muted small">
          <?= e($reviewBooking['customer_email']) ?> &middot; <?= e($reviewBooking['customer_phone']) ?><br>
          <?php $revTs = strtotime((string)$reviewBooking['event_date']); ?>
          <?= e($revTs ? date('d M Y', $revTs) : '') ?> / <?= e($reviewBooking['location']) ?> / <?= (int)$reviewBooking['guest_count'] ?> guests
        </p>
      </div>
      <div style="display:flex; align-items:center; gap:0.5rem; flex-wrap:wrap;">
        <?= status_badge($reviewBooking['status']) ?>
        <a href="invoice.php?id=<?= (int)$reviewBooking['id'] ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">View PDF Invoice</a>
        <a href="invoice.php?id=<?= (int)$reviewBooking['id'] ?>&download=1" class="btn btn-primary btn-sm">Download PDF</a>
      </div>
    </div>

    <?php if (!empty($reviewBooking['notes'])): ?>
      <p class="small"><strong>Customer notes:</strong> <?= e($reviewBooking['notes']) ?></p>
    <?php endif; ?>

    <div class="summary-row">
      <span><strong><?= e($reviewBooking['package_name']) ?></strong> (Base fee)</span>
      <strong><?= e(format_lkr($reviewBooking['base_price'])) ?></strong>
    </div>
    <?php foreach ($reviewItems as $item): ?>
      <div class="summary-row">
        <span>
          <?= e($item['service_name']) ?>
          <?= $item['mode'] === 'included' ? '<span class="muted small">(Included)</span>' : ($item['unit'] === 'per_guest' ? ' &times; ' . (int)$item['quantity'] : '') ?>
        </span>
        <span><?= $item['mode'] === 'included' ? '0' : e(format_lkr($item['line_total'])) ?></span>
      </div>
    <?php endforeach; ?>
    <div class="summary-total">
      <span>Estimate</span>
      <span><?= e(format_lkr($reviewBooking['estimated_total'])) ?></span>
    </div>

    <?php if ($reviewBooking['status'] === 'Pending'): ?>
      <form method="post" action="admin_bookings.php" style="margin-top:1.25rem; padding-top:1.25rem; border-top:1px solid var(--border);">
        <?= csrf_field() ?>
        <input type="hidden" name="booking_id" value="<?= (int)$reviewBooking['id'] ?>">

        <div class="form-group">
          <label for="customer_message">Message visible to customer (required when declining)</label>
          <textarea id="customer_message" name="customer_message" maxlength="500" placeholder="Your event date is confirmed."></textarea>
        </div>

        <div class="actions-row">
          <button type="submit" name="decision" value="Confirmed" class="btn btn-primary">Confirm booking</button>
          <button type="submit" name="decision" value="Declined" class="btn btn-outline">Decline</button>
        </div>
      </form>
    <?php else: ?>
      <div class="alert alert-info" style="margin-top:1rem;">
        Decision finalized as <strong><?= e($reviewBooking['status']) ?></strong>. Status changes are locked in version 1.
      </div>
    <?php endif; ?>

    <h3 style="margin-top:1.5rem;">Decision history</h3>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Timestamp</th><th>Actor</th><th>Transition</th><th>Message</th></tr>
        </thead>
        <tbody>
          <?php foreach ($reviewLogs as $lg): ?>
            <tr>
              <td class="small"><?= e($lg['created_at']) ?></td>
              <td class="small"><?= e($lg['actor_name']) ?></td>
              <td class="small"><?= e(($lg['from_status'] ?? 'Created') . ' → ' . $lg['to_status']) ?></td>
              <td class="small"><?= e($lg['customer_message'] ?? '') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <form method="get" action="admin_bookings.php" class="filter-bar">
    <input type="text" name="q" value="<?= e($searchRef) ?>" placeholder="Search reference or customer..." style="max-width:260px;">
    <select name="status" style="max-width:180px;">
      <option value="">All statuses</option>
      <option value="Pending" <?= $statusFilter === 'Pending' ? 'selected' : '' ?>>Pending</option>
      <option value="Confirmed" <?= $statusFilter === 'Confirmed' ? 'selected' : '' ?>>Confirmed</option>
      <option value="Declined" <?= $statusFilter === 'Declined' ? 'selected' : '' ?>>Declined</option>
    </select>
    <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    <?php if ($statusFilter !== '' || $searchRef !== ''): ?>
      <a href="admin_bookings.php" class="btn btn-outline btn-sm">Reset</a>
    <?php endif; ?>
  </form>

  <?php if ($bookings): ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Reference</th>
            <th>Customer</th>
            <th>Package</th>
            <th>Event date</th>
            <th>Estimate</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($bookings as $b): ?>
            <tr>
              <td><strong><?= e($b['reference']) ?></strong></td>
              <td><?= e($b['customer_name']) ?></td>
              <td><?= e($b['package_name']) ?></td>
              <?php $bTs = strtotime((string)$b['event_date']); ?>
              <td><?= e($bTs ? date('d M Y', $bTs) : '') ?></td>
              <td><?= e(format_lkr($b['estimated_total'])) ?></td>
              <td><?= status_badge($b['status']) ?></td>
              <td>
                <a href="admin_bookings.php?review=<?= (int)$b['id'] ?>" class="small" style="font-weight:700;">Review</a>
                &middot;
                <a href="invoice.php?id=<?= (int)$b['id'] ?>" target="_blank" rel="noopener" class="small" style="font-weight:600;">PDF</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <p class="muted" style="margin-bottom:0;">No booking requests match your filter.</p>
  <?php endif; ?>
</div>

<?php render_admin_footer(); ?>
