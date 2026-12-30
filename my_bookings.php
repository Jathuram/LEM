<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$user = require_customer();
$pdo  = db();

// Fetch customer's own bookings (newest first, SRS F22)
$listStmt = $pdo->prepare(
    'SELECT b.*, e.event_date, e.location, e.guest_count, e.notes, et.name AS event_type_name
     FROM bookings b
     INNER JOIN events e ON e.id = b.event_id
     INNER JOIN event_types et ON et.id = e.event_type_id
     WHERE b.user_id = ?
     ORDER BY b.created_at DESC, b.id DESC'
);
$listStmt->execute([(int)$user['id']]);
$bookings = $listStmt->fetchAll();

// Optional detail view (enforce ownership — SRS F23)
$selectedBooking = null;
$bookingItems    = [];
$latestDecision  = null;

if (isset($_GET['id'])) {
    if (!ctype_digit((string)$_GET['id'])) {
        http_response_code(404);
        flash('error', 'Booking record not found.');
        redirect('my_bookings.php');
    }
    $reqId = (int)$_GET['id'];
    foreach ($bookings as $b) {
        if ((int)$b['id'] === $reqId) {
            $selectedBooking = $b;
            break;
        }
    }
    if (!$selectedBooking) {
        // Reject direct links to another customer's request consistently (SRS F23 / T14)
        http_response_code(403);
        render_403();
        exit;
    }
} elseif (!empty($bookings)) {
    $selectedBooking = $bookings[0];
}

if ($selectedBooking) {
    $itemStmt = $pdo->prepare('SELECT * FROM booking_items WHERE booking_id = ? ORDER BY mode ASC, id ASC');
    $itemStmt->execute([(int)$selectedBooking['id']]);
    $bookingItems = $itemStmt->fetchAll();

    $logStmt = $pdo->prepare(
        'SELECT to_status, customer_message, created_at
         FROM booking_status_logs
         WHERE booking_id = ?
         ORDER BY id DESC LIMIT 1'
    );
    $logStmt->execute([(int)$selectedBooking['id']]);
    $latestDecision = $logStmt->fetch();
}

$pageTitle = 'My Bookings';
include __DIR__ . '/includes/header.php';
?>

<main class="container section">
  <div style="display:flex; justify-content:space-between; align-items:end; flex-wrap:wrap; gap:1rem; margin-bottom:1.5rem;">
    <div>
      <p class="eyebrow">Customer Workspace</p>
      <h1 style="margin-bottom:0;">My bookings</h1>
    </div>
    <a href="packages.php" class="btn btn-primary btn-sm">Browse packages</a>
  </div>

  <?php if (!$bookings): ?>
    <div class="card">
      <h2>No booking requests yet</h2>
      <p class="muted">Explore our luxury event packages to build your LKR estimate and submit your first event request.</p>
      <a href="packages.php" class="btn btn-primary">Browse packages</a>
    </div>
  <?php else: ?>
    <div class="card" style="margin-bottom:1.75rem;">
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>Reference</th>
              <th>Package</th>
              <th>Event date</th>
              <th>Estimate (LKR)</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bookings as $b): ?>
              <tr>
                <td><strong><?= e($b['reference']) ?></strong></td>
                <td><?= e($b['package_name']) ?></td>
                <?php $evTs = strtotime((string)$b['event_date']); ?>
              <td><?= e($evTs ? date('d M Y', $evTs) : '') ?></td>
                <td><?= e(number_format((float)$b['estimated_total'], 0)) ?></td>
                <td><?= status_badge($b['status']) ?></td>
                <td>
                  <a href="my_bookings.php?id=<?= (int)$b['id'] ?>" class="small" style="font-weight:600;">View details</a>
                  &middot;
                  <a href="my_bookings.php?id=<?= (int)$b['id'] ?>&popup_invoice=1" class="small" style="font-weight:600;">PDF Invoice</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($selectedBooking): ?>
      <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:start; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;">
          <div>
            <p class="eyebrow"><?= e($selectedBooking['reference']) ?> / <?= e($selectedBooking['event_type_name']) ?></p>
            <h2 style="margin-bottom:0.25rem;"><?= e($selectedBooking['location']) ?></h2>
            <p class="muted small" style="margin-bottom:0;">
              <?= e($selectedBooking['package_name']) ?> &middot;
              <?php $selTs = strtotime((string)$selectedBooking['event_date']); ?>
              <?= e($selTs ? date('d M Y', $selTs) : '') ?> &middot;
              <?= (int)$selectedBooking['guest_count'] ?> guests
            </p>
          </div>
          <div><?= status_badge($selectedBooking['status']) ?></div>
        </div>

        <?php $decisionMsg = is_array($latestDecision) ? trim((string)($latestDecision['customer_message'] ?? '')) : ''; ?>
        <?php if ($selectedBooking['status'] === 'Confirmed'): ?>
          <div class="alert alert-success">
            <strong>Confirmed:</strong> <?= e($decisionMsg !== '' ? $decisionMsg : 'Your event date is confirmed. Our team will contact you to discuss the ceremony.') ?>
          </div>
        <?php elseif ($selectedBooking['status'] === 'Declined'): ?>
          <div class="alert alert-error">
            <strong>Declined:</strong> <?= e($decisionMsg !== '' ? $decisionMsg : 'Our team is unavailable on this date.') ?>
            <div style="margin-top:0.75rem;">
              <a href="budget.php?package_id=<?= (int)$selectedBooking['package_id'] ?>" class="btn btn-outline btn-sm">Choose a new date</a>
            </div>
          </div>
        <?php else: ?>
          <div class="alert">
            Request received. Your date is awaiting review by our planning team.
          </div>
        <?php endif; ?>

        <?php if (!empty($selectedBooking['notes'])): ?>
          <p class="small"><strong>Your notes:</strong> <?= e($selectedBooking['notes']) ?></p>
        <?php endif; ?>

        <h3 style="margin-top:1.25rem;">Saved price snapshot</h3>
        <div class="summary-row">
          <span><strong><?= e($selectedBooking['package_name']) ?></strong> (Base package)</span>
          <strong><?= e(format_lkr($selectedBooking['base_price'])) ?></strong>
        </div>
        <?php foreach ($bookingItems as $item): ?>
          <div class="summary-row">
            <span>
              <?= e($item['service_name']) ?>
              <?php if ($item['mode'] === 'included'): ?>
                <span class="muted small">(Included)</span>
              <?php elseif ($item['unit'] === 'per_guest'): ?>
                <span class="muted small">(&times; <?= (int)$item['quantity'] ?> guests @ <?= e(format_lkr($item['unit_price'])) ?>)</span>
              <?php endif; ?>
            </span>
            <span><?= $item['mode'] === 'included' ? 'Included' : e(format_lkr($item['line_total'])) ?></span>
          </div>
        <?php endforeach; ?>
        <div class="summary-total">
          <span>Saved estimated total</span>
          <span><?= e(format_lkr($selectedBooking['estimated_total'])) ?></span>
        </div>

        <div class="actions-row" style="margin-top:1rem;">
          <a href="my_bookings.php?id=<?= (int)$selectedBooking['id'] ?>&popup_invoice=1" class="btn btn-primary btn-sm">View PDF Invoice</a>
          <a href="invoice.php?id=<?= (int)$selectedBooking['id'] ?>&download=1" class="btn btn-outline btn-sm">Download PDF</a>
          <a href="profile.php" class="btn btn-outline btn-sm">View profile</a>
          <a href="packages.php" class="btn btn-outline btn-sm">Browse packages</a>
        </div>
      </div>

      <?php if (isset($_GET['popup_invoice']) && $_GET['popup_invoice'] === '1'): ?>
        <div class="invoice-modal" id="invoiceModal" role="dialog" aria-modal="true" aria-label="Booking PDF Invoice">
          <div class="invoice-modal-card">
            <div class="invoice-modal-head">
              <div>
                <p class="eyebrow" style="margin-bottom:0.15rem;">Booking Invoice (PDF)</p>
                <h2 style="margin:0; font-size:1.35rem;"><?= e($selectedBooking['reference']) ?> — <?= e($selectedBooking['package_name']) ?></h2>
              </div>
              <div class="actions-row">
                <a href="invoice.php?id=<?= (int)$selectedBooking['id'] ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">Open in New Tab</a>
                <a href="invoice.php?id=<?= (int)$selectedBooking['id'] ?>&download=1" class="btn btn-primary btn-sm">Download PDF</a>
                <a href="my_bookings.php?id=<?= (int)$selectedBooking['id'] ?>" class="btn btn-outline btn-sm" aria-label="Close invoice popup">Close &times;</a>
              </div>
            </div>
            <div class="invoice-modal-body">
              <iframe src="invoice.php?id=<?= (int)$selectedBooking['id'] ?>" title="PDF Invoice <?= e($selectedBooking['reference']) ?>"></iframe>
            </div>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  <?php endif; ?>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
