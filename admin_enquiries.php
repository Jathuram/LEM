<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin();
$pdo   = db();

// Handle enquiry workflow: New -> In progress -> Closed (SRS F44-F45)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enquiry_id'], $_POST['next_status'])) {
    verify_csrf();

    $eid        = ctype_digit((string)$_POST['enquiry_id']) ? (int)$_POST['enquiry_id'] : 0;
    $nextStatus = (string)$_POST['next_status'];
    $staffNote  = trim((string)($_POST['staff_note'] ?? ''));

    $stmt = $pdo->prepare('SELECT * FROM enquiries WHERE id = ? LIMIT 1');
    $stmt->execute([$eid]);
    $row = $stmt->fetch();

    if (!$row) {
        flash('error', 'Enquiry not found.');
        redirect('admin_enquiries.php');
    }

    if ($nextStatus === 'In progress') {
        $upd = $pdo->prepare('UPDATE enquiries SET status = "In progress", handled_by = ?, staff_note = ? WHERE id = ?');
        $upd->execute([(int)$admin['id'], $staffNote, $eid]);
        flash('success', 'Enquiry marked In progress. Private follow-up note saved (no email was sent automatically).');
    } elseif ($nextStatus === 'Closed') {
        if ($staffNote === '') {
            flash('error', 'Please enter a private follow-up note recording your external reply before closing.');
            redirect('admin_enquiries.php?open=' . $eid);
        }
        $upd = $pdo->prepare('UPDATE enquiries SET status = "Closed", handled_by = ?, staff_note = ?, closed_at = ? WHERE id = ?');
        $upd->execute([(int)$admin['id'], $staffNote, date('Y-m-d H:i:s'), $eid]);
        flash('success', 'Enquiry closed and recorded with timestamp.');
    }
    redirect('admin_enquiries.php?open=' . $eid);
}

$statusFilter = trim((string)($_GET['status'] ?? ''));
$openId       = isset($_GET['open']) && ctype_digit((string)$_GET['open']) ? (int)$_GET['open'] : 0;

$sql = 'SELECT e.*, h.name AS handler_name
        FROM enquiries e
        LEFT JOIN users h ON h.id = e.handled_by
        WHERE 1=1';
$params = [];
if (in_array($statusFilter, ['New', 'In progress', 'Closed'], true)) {
    $sql .= ' AND e.status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY e.created_at DESC, e.id DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$enquiries = $stmt->fetchAll();

$opened = null;
foreach ($enquiries as $eq) {
    if ((int)$eq['id'] === $openId) {
        $opened = $eq;
        break;
    }
}
if (!$opened && !empty($enquiries)) {
    $opened = $enquiries[0];
}

render_admin_header('Enquiries', 'enquiries', $admin);
?>

<div class="card" style="margin-bottom:1.5rem;">
  <div class="filter-bar">
    <a href="admin_enquiries.php" class="filter-pill <?= $statusFilter === '' ? 'active' : '' ?>">All</a>
    <a href="admin_enquiries.php?status=New" class="filter-pill <?= $statusFilter === 'New' ? 'active' : '' ?>">New</a>
    <a href="admin_enquiries.php?status=In+progress" class="filter-pill <?= $statusFilter === 'In progress' ? 'active' : '' ?>">In progress</a>
    <a href="admin_enquiries.php?status=Closed" class="filter-pill <?= $statusFilter === 'Closed' ? 'active' : '' ?>">Closed</a>
  </div>

  <?php if ($enquiries): ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr><th>Sender</th><th>Subject</th><th>Received</th><th>Status</th><th>Action</th></tr>
        </thead>
        <tbody>
          <?php foreach ($enquiries as $eq): ?>
            <tr>
              <td><strong><?= e($eq['name']) ?></strong><div class="muted small"><?= e($eq['email']) ?></div></td>
              <td><?= e($eq['subject']) ?></td>
              <?php $enqTs = strtotime((string)$eq['created_at']); ?>
              <td class="small"><?= e($enqTs ? date('d M Y', $enqTs) : '') ?></td>
              <td><?= status_badge($eq['status']) ?></td>
              <td><a href="admin_enquiries.php?open=<?= (int)$eq['id'] ?><?= $statusFilter !== '' ? '&status=' . urlencode($statusFilter) : '' ?>" class="small" style="font-weight:700;">Open</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <p class="muted" style="margin-bottom:0;">No enquiries in this queue.</p>
  <?php endif; ?>
</div>

<?php if ($opened): ?>
  <div class="card">
    <div style="display:flex; justify-content:space-between; align-items:start; flex-wrap:wrap; gap:1rem;">
      <div>
        <p class="eyebrow">Enquiry #<?= (int)$opened['id'] ?></p>
        <h2 style="margin-bottom:0.25rem;"><?= e($opened['subject']) ?></h2>
        <p class="muted small">From <strong><?= e($opened['name']) ?></strong> &lt;<?= e($opened['email']) ?>&gt; on <?= e($opened['created_at']) ?></p>
      </div>
      <div><?= status_badge($opened['status']) ?></div>
    </div>

    <div class="card card-warm" style="margin:1rem 0;">
      <p style="margin:0;"><?= nl2br(e($opened['message'])) ?></p>
    </div>

    <?php if ($opened['status'] !== 'Closed'): ?>
      <form method="post" action="admin_enquiries.php">
        <?= csrf_field() ?>
        <input type="hidden" name="enquiry_id" value="<?= (int)$opened['id'] ?>">

        <div class="form-group">
          <label for="staff_note">Private follow-up note (internal only — saving a note does not send an email)</label>
          <textarea id="staff_note" name="staff_note" placeholder="Record external reply or venue check..."><?= e($opened['staff_note'] ?? '') ?></textarea>
        </div>

        <div class="actions-row">
          <button type="submit" name="next_status" value="In progress" class="btn btn-primary">Mark in progress</button>
          <button type="submit" name="next_status" value="Closed" class="btn btn-outline">Close enquiry</button>
        </div>
      </form>
    <?php else: ?>
      <div class="alert alert-info">
        <strong>Closed</strong> by <?= e($opened['handler_name'] ?? 'Staff') ?> on <?= e($opened['closed_at'] ?? '') ?>.<br>
        <strong>Private note:</strong> <?= e($opened['staff_note'] ?? '') ?>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php render_admin_footer(); ?>
