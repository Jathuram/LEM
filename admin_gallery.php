<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin();
$pdo   = db();
$galleryDir = __DIR__ . '/storage/gallery/';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'upload') {
        $eventTypeId = isset($_POST['event_type_id']) && ctype_digit((string)$_POST['event_type_id']) ? (int)$_POST['event_type_id'] : 0;
        $caption     = trim((string)($_POST['caption'] ?? ''));
        $altText     = trim((string)($_POST['alt_text'] ?? ''));
        $publishNow  = isset($_POST['publish_now']) && $_POST['publish_now'] === '1';

        if (mb_strlen($caption) < 1 || mb_strlen($caption) > 160 || mb_strlen($altText) < 1 || mb_strlen($altText) > 160) {
            flash('error', 'Caption and alternative text are both required (1 to 160 characters).');
            redirect('admin_gallery.php');
        }
        $catChk = $pdo->prepare('SELECT id FROM event_types WHERE id = ? LIMIT 1');
        $catChk->execute([$eventTypeId]);
        if ($eventTypeId <= 0 || !$catChk->fetch()) {
            flash('error', 'Please choose a valid event category.');
            redirect('admin_gallery.php');
        }
        if (empty($_FILES['photo']) || $_FILES['photo']['error'] !== UPLOAD_ERR_OK) {
            flash('error', 'Please select an image file to upload.');
            redirect('admin_gallery.php');
        }
        if ($_FILES['photo']['size'] > 5 * 1024 * 1024) {
            flash('error', 'Image exceeds the 5 MB file size limit.');
            redirect('admin_gallery.php');
        }

        // Verify real image bytes (SRS F40)
        $tmpPath = (string)$_FILES['photo']['tmp_name'];
        $finfo   = new finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($tmpPath) ?: '';
        $extMap  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extMap[$mime]) || @getimagesize($tmpPath) === false) {
            flash('error', 'Only verified JPEG, PNG, or WebP images are accepted.');
            redirect('admin_gallery.php');
        }

        if (!is_dir($galleryDir)) {
            mkdir($galleryDir, 0755, true);
        }

        $filename = 'evt-' . bin2hex(random_bytes(10)) . '.' . $extMap[$mime];
        $destPath = $galleryDir . $filename;
        if (!move_uploaded_file($tmpPath, $destPath)) {
            flash('error', 'Could not store uploaded file.');
            redirect('admin_gallery.php');
        }

        try {
            $ins = $pdo->prepare(
                'INSERT INTO gallery_images (event_type_id, uploaded_by, path, caption, alt_text, published_at)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $eventTypeId,
                (int)$admin['id'],
                $filename,
                $caption,
                $altText,
                $publishNow ? date('Y-m-d H:i:s') : null,
            ]);
            flash('success', $publishNow ? 'Photo uploaded and published to the gallery.' : 'Photo saved as Draft.');
        } catch (Throwable $e) {
            @unlink($destPath);
            flash('error', 'Database error saving photo record.');
        }
        redirect('admin_gallery.php');
    }

    if ($action === 'toggle_publish' && isset($_POST['id']) && ctype_digit((string)$_POST['id'])) {
        $id = (int)$_POST['id'];
        $img = $pdo->prepare('SELECT id, published_at FROM gallery_images WHERE id = ? LIMIT 1');
        $img->execute([$id]);
        $row = $img->fetch();
        if ($row) {
            if ($row['published_at'] !== null) {
                // Block unpublishing if used as active package cover (SRS F42 / Plan p. 11)
                $inUseStmt = $pdo->prepare('SELECT COUNT(*) FROM packages WHERE cover_id = ? AND is_active = 1');
                $inUseStmt->execute([$id]);
                $inUse = (int)$inUseStmt->fetchColumn();
                if ($inUse > 0) {
                    flash('error', 'Cannot unpublish a photo currently used as an active package cover.');
                    redirect('admin_gallery.php');
                }
                $pdo->prepare('UPDATE gallery_images SET published_at = NULL WHERE id = ?')->execute([$id]);
                flash('info', 'Photo unpublished (moved to Draft).');
            } else {
                $pdo->prepare('UPDATE gallery_images SET published_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s'), $id]);
                flash('success', 'Photo published to the public gallery.');
            }
        }
        redirect('admin_gallery.php');
    }

    if ($action === 'delete' && isset($_POST['id']) && ctype_digit((string)$_POST['id'])) {
        $id = (int)$_POST['id'];
        $inUseStmt = $pdo->prepare('SELECT COUNT(*) FROM packages WHERE cover_id = ?');
        $inUseStmt->execute([$id]);
        $inUse = (int)$inUseStmt->fetchColumn();
        if ($inUse > 0) {
            flash('error', 'Cannot delete a photo referenced as a package cover. Reassign the package cover first.');
            redirect('admin_gallery.php');
        }
        $rowStmt = $pdo->prepare('SELECT path FROM gallery_images WHERE id = ? LIMIT 1');
        $rowStmt->execute([$id]);
        $row = $rowStmt->fetch();
        if ($row) {
            $pdo->prepare('DELETE FROM gallery_images WHERE id = ?')->execute([$id]);
            $file = $galleryDir . basename((string)$row['path']);
            if (is_file($file)) {
                @unlink($file);
            }
            flash('success', 'Photo deleted safely.');
        }
        redirect('admin_gallery.php');
    }
}

$eventTypes = $pdo->query('SELECT * FROM event_types WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$images = $pdo->query(
    'SELECT gi.*, et.name AS event_type_name
     FROM gallery_images gi
     INNER JOIN event_types et ON et.id = gi.event_type_id
     ORDER BY gi.id DESC'
)->fetchAll();

render_admin_header('Gallery', 'gallery', $admin);
?>

<div class="card card-warm" style="margin-bottom:1.5rem;">
  <h2>Upload event photography</h2>
  <p class="muted small">Accepted formats: JPEG, PNG, or WebP up to 5 MB. Files are stored privately and served through an access-controlled endpoint so Draft photos stay private.</p>
  <form method="post" action="admin_gallery.php" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="upload">

    <div class="grid-3">
      <div class="form-group">
        <label for="g_photo">Image file</label>
        <input type="file" id="g_photo" name="photo" accept="image/jpeg,image/png,image/webp" required>
      </div>
      <div class="form-group">
        <label for="g_type">Category</label>
        <select id="g_type" name="event_type_id" required>
          <?php foreach ($eventTypes as $et): ?>
            <option value="<?= (int)$et['id'] ?>"><?= e($et['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="g_caption">Caption</label>
        <input type="text" id="g_caption" name="caption" maxlength="160" required placeholder="e.g. Garden lights">
      </div>
    </div>

    <div class="form-group">
      <label for="g_alt">Alternative text (for accessibility)</label>
      <input type="text" id="g_alt" name="alt_text" maxlength="160" required placeholder="e.g. Lit tables beneath tropical palms">
    </div>

    <div class="actions-row">
      <button type="submit" name="publish_now" value="1" class="btn btn-primary">Publish image</button>
      <button type="submit" name="publish_now" value="0" class="btn btn-outline">Save draft</button>
    </div>
  </form>
</div>

<div class="grid-3">
  <?php foreach ($images as $img): ?>
    <div class="pkg-card">
      <div class="pkg-thumb">
        <img src="image.php?id=<?= (int)$img['id'] ?>" alt="<?= e($img['alt_text']) ?>">
      </div>
      <div class="pkg-body">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:0.5rem; margin-bottom:0.35rem;">
          <span class="eyebrow" style="margin:0;"><?= e($img['event_type_name']) ?></span>
          <?= status_badge($img['published_at'] !== null ? 'Published' : 'Draft') ?>
        </div>
        <h3><?= e($img['caption']) ?></h3>
        <p class="muted small"><?= e($img['alt_text']) ?></p>
        <div class="actions-row" style="margin-top:auto;">
          <form method="post" action="admin_gallery.php" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="toggle_publish">
            <input type="hidden" name="id" value="<?= (int)$img['id'] ?>">
            <button type="submit" class="btn btn-outline btn-sm">
              <?= $img['published_at'] !== null ? 'Unpublish' : 'Publish' ?>
            </button>
          </form>
          <form method="post" action="admin_gallery.php" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$img['id'] ?>">
            <button type="submit" class="nav-link-btn small" style="color:var(--danger-text);">Delete</button>
          </form>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<?php render_admin_footer(); ?>
