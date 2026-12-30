<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin();
$pdo   = db();

// KPI counts using exact same filters as each management list (SRS F29)
$pendingBookings = (int)$pdo->query("SELECT COUNT(*) FROM bookings WHERE status = 'Pending'")->fetchColumn();
$newEnquiries    = (int)$pdo->query("SELECT COUNT(*) FROM enquiries WHERE status = 'New'")->fetchColumn();
$activeCustomers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer' AND is_active = 1")->fetchColumn();
$activeCats      = (int)$pdo->query("SELECT COUNT(*) FROM event_types WHERE is_active = 1")->fetchColumn();
$isMaintenance   = setting('maintenance_mode', '0') === '1';

$awaiting = $pdo->query(
    "SELECT b.id, b.reference, b.estimated_total, b.status, u.name AS customer_name,
            et.name AS event_type_name, e.event_date
     FROM bookings b
     INNER JOIN users u ON u.id = b.user_id
     INNER JOIN events e ON e.id = b.event_id
     INNER JOIN event_types et ON et.id = e.event_type_id
     WHERE b.status = 'Pending'
     ORDER BY b.created_at DESC, b.id DESC
     LIMIT 10"
)->fetchAll();

render_admin_header('Overview', 'overview', $admin);
?>

<div class="card card-warm admin-control-strip" style="margin-bottom:1.5rem;">
  <div>
    <p class="eyebrow" style="margin-bottom:0.25rem;">Live Website Status</p>
    <div style="display:flex; align-items:center; flex-wrap:wrap; gap:0.75rem;">
      <strong style="font-size:1.05rem;"><?= e(setting('site_name', 'EMS')) ?></strong>
      <?= $isMaintenance ? status_badge('Inactive') : status_badge('Active') ?>
      <span class="muted small">
        <?= $isMaintenance ? 'Maintenance mode is ON (visitors blocked)' : 'Public website is live' ?>
        &middot; <?= $activeCats ?> active event categories
        &middot; Announcement bar: <?= setting('announcement_enabled', '1') === '1' ? 'On' : 'Off' ?>
      </span>
    </div>
  </div>
  <div class="actions-row">
    <a href="index.php" class="btn btn-outline btn-sm">Preview Website</a>
    <a href="admin_settings.php" class="btn btn-primary btn-sm">Open Website Control</a>
  </div>
</div>

<div class="kpi-grid">
  <a href="admin_bookings.php?status=Pending" class="kpi-card">
    <div class="kpi-label">Pending requests</div>
    <div class="kpi-value"><?= $pendingBookings ?></div>
  </a>
  <a href="admin_enquiries.php?status=New" class="kpi-card">
    <div class="kpi-label">New enquiries</div>
    <div class="kpi-value"><?= $newEnquiries ?></div>
  </a>
  <a href="admin_customers.php?status=active" class="kpi-card">
    <div class="kpi-label">Active customers</div>
    <div class="kpi-value"><?= $activeCustomers ?></div>
  </a>
</div>

<div class="card">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1rem; margin-bottom:1rem;">
    <h2 style="margin:0;">Awaiting review</h2>
    <a href="admin_bookings.php" class="btn btn-outline btn-sm">View all bookings</a>
  </div>

  <?php if ($awaiting): ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>Request</th>
            <th>Customer</th>
            <th>Type</th>
            <th>Event date</th>
            <th>Estimate</th>
            <th>Status</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($awaiting as $row): ?>
            <tr>
              <td><strong><?= e($row['reference']) ?></strong></td>
              <td><?= e($row['customer_name']) ?></td>
              <td><?= e($row['event_type_name']) ?></td>
              <?php $aTs = strtotime((string)$row['event_date']); ?>
              <td><?= e($aTs ? date('d M Y', $aTs) : '') ?></td>
              <td><?= e(format_lkr($row['estimated_total'])) ?></td>
              <td><?= status_badge($row['status']) ?></td>
              <td>
                <a href="admin_bookings.php?review=<?= (int)$row['id'] ?>" class="btn btn-primary btn-sm">Review <?= e($row['reference']) ?></a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <p class="muted" style="margin-bottom:0;">All booking requests have been reviewed. No pending requests in the queue.</p>
  <?php endif; ?>
</div>

<?php render_admin_footer(); ?>
