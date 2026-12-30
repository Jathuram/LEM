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
        $eventTypeId = isset($_POST['event_type_id']) && ctype_digit((string)$_POST['event_type_id']) ? (int)$_POST['event_type_id'] : 0;
        $coverId     = isset($_POST['cover_id']) && ctype_digit((string)$_POST['cover_id']) ? (int)$_POST['cover_id'] : null;
        $name        = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $baseRaw     = trim((string)($_POST['base_price'] ?? '0'));
        $maxGuests   = isset($_POST['max_guests']) && ctype_digit((string)$_POST['max_guests']) ? (int)$_POST['max_guests'] : 0;
        $isActive    = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;
        $modes       = isset($_POST['service_mode']) && is_array($_POST['service_mode']) ? $_POST['service_mode'] : [];

        $includedCount = 0;
        foreach ($modes as $m) {
            if ($m === 'included') {
                $includedCount++;
            }
        }

        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            flash('error', 'Package name must be 2 to 120 characters.');
        } elseif (!is_numeric($baseRaw) || (float)$baseRaw < 0) {
            flash('error', 'Base price must be non-negative.');
        } elseif ($maxGuests < 1 || $maxGuests > 10000) {
            flash('error', 'Guest limit must be at least 1.');
        } elseif ($isActive === 1 && $includedCount < 1) {
            flash('error', 'An active package must include at least one service (SRS Publication Rule).');
        } else {
            $etChk = $pdo->prepare('SELECT id FROM event_types WHERE id = ? LIMIT 1');
            $etChk->execute([$eventTypeId]);
            $validEt = ($eventTypeId > 0 && (bool)$etChk->fetch());

            $validCover = true;
            if ($coverId !== null) {
                $cvChk = $pdo->prepare('SELECT id FROM gallery_images WHERE id = ? LIMIT 1');
                $cvChk->execute([$coverId]);
                $validCover = (bool)$cvChk->fetch();
            }

            if (!$validEt) {
                flash('error', 'Please select a valid event category.');
                redirect('admin_packages.php');
            }
            if (!$validCover) {
                flash('error', 'Please select a valid cover photograph.');
                redirect('admin_packages.php');
            }

            $slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
            if ($slug === '') {
                $slug = 'package-' . time();
            }
            $basePrice = number_format((float)$baseRaw, 2, '.', '');

            try {
                $pdo->beginTransaction();
                if ($id > 0) {
                    $upd = $pdo->prepare(
                        'UPDATE packages SET event_type_id = ?, cover_id = ?, name = ?, description = ?, base_price = ?, max_guests = ?, is_active = ? WHERE id = ?'
                    );
                    $upd->execute([$eventTypeId, $coverId, $name, $description, $basePrice, $maxGuests, $isActive, $id]);
                    $pkgId = $id;
                } else {
                    $ins = $pdo->prepare(
                        'INSERT INTO packages (event_type_id, cover_id, slug, name, description, base_price, max_guests, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([$eventTypeId, $coverId, $slug . '-' . random_int(10, 99), $name, $description, $basePrice, $maxGuests, $isActive]);
                    $pkgId = (int)$pdo->lastInsertId();
                }

                $pdo->prepare('DELETE FROM package_service WHERE package_id = ?')->execute([$pkgId]);
                $insPS = $pdo->prepare('INSERT INTO package_service (package_id, service_id, mode) VALUES (?, ?, ?)');
                foreach ($modes as $sid => $mode) {
                    if (ctype_digit((string)$sid) && in_array($mode, ['included', 'optional'], true)) {
                        $insPS->execute([$pkgId, (int)$sid, $mode]);
                    }
                }
                $pdo->commit();
                flash('success', 'Package saved successfully.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash('error', 'Could not save package. Please verify the selected category, cover photo, and fields.');
            }
        }
        redirect('admin_packages.php');
    }

    if ($action === 'delete' && isset($_POST['id']) && ctype_digit((string)$_POST['id'])) {
        $id = (int)$_POST['id'];
        $refsStmt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE package_id = ?');
        $refsStmt->execute([$id]);
        $refs = (int)$refsStmt->fetchColumn();
        if ($refs > 0) {
            flash('error', 'This package is referenced by existing bookings and cannot be deleted. Archive it instead to preserve saved estimates.');
        } else {
            $pdo->prepare('DELETE FROM packages WHERE id = ?')->execute([$id]);
            flash('success', 'Unused package deleted.');
        }
        redirect('admin_packages.php');
    }
}

$packages   = $pdo->query('SELECT p.*, et.name AS event_type_name FROM packages p INNER JOIN event_types et ON et.id = p.event_type_id ORDER BY p.is_active DESC, p.id ASC')->fetchAll();
$eventTypes = $pdo->query('SELECT * FROM event_types WHERE is_active = 1 ORDER BY id ASC')->fetchAll();
$services   = $pdo->query('SELECT * FROM services WHERE is_active = 1 ORDER BY name ASC')->fetchAll();
$pubImages  = $pdo->query('SELECT id, caption FROM gallery_images WHERE published_at IS NOT NULL ORDER BY id DESC')->fetchAll();

$editId = isset($_GET['edit']) && ctype_digit((string)$_GET['edit']) ? (int)$_GET['edit'] : 0;
$editing = null;
$editModes = [];
foreach ($packages as $p) {
    if ((int)$p['id'] === $editId) {
        $editing = $p;
        $mStmt = $pdo->prepare('SELECT service_id, mode FROM package_service WHERE package_id = ?');
        $mStmt->execute([$editId]);
        foreach ($mStmt->fetchAll() as $row) {
            $editModes[(int)$row['service_id']] = $row['mode'];
        }
        break;
    }
}

render_admin_header('Packages', 'packages', $admin);
?>

<div class="card" style="margin-bottom:1.5rem;">
  <h2>Package catalogue</h2>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr><th>Package</th><th>Type</th><th>Base (LKR)</th><th>Max guests</th><th>State</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($packages as $p): ?>
          <tr>
            <td><strong><?= e($p['name']) ?></strong></td>
            <td><?= e($p['event_type_name']) ?></td>
            <td><?= e(number_format((float)$p['base_price'], 0)) ?></td>
            <td><?= (int)$p['max_guests'] ?></td>
            <td><?= status_badge((int)$p['is_active'] === 1 ? 'Active' : 'Archived') ?></td>
            <td>
              <div class="actions-row">
                <a href="admin_packages.php?edit=<?= (int)$p['id'] ?>" class="small" style="font-weight:700;">Edit</a>
                <form method="post" action="admin_packages.php" class="inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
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
  <h2><?= $editing ? 'Edit package: ' . e($editing['name']) : 'Create new package' ?></h2>
  <form method="post" action="admin_packages.php">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>

    <div class="grid-3">
      <div class="form-group">
        <label for="p_name">Package name</label>
        <input type="text" id="p_name" name="name" value="<?= e($editing['name'] ?? '') ?>" required>
      </div>
      <div class="form-group">
        <label for="p_type">Event type</label>
        <select id="p_type" name="event_type_id" required>
          <?php foreach ($eventTypes as $et): ?>
            <option value="<?= (int)$et['id'] ?>" <?= ((int)($editing['event_type_id'] ?? 0)) === (int)$et['id'] ? 'selected' : '' ?>>
              <?= e($et['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="p_cover">Published cover photo</label>
        <select id="p_cover" name="cover_id">
          <option value="">None</option>
          <?php foreach ($pubImages as $img): ?>
            <option value="<?= (int)$img['id'] ?>" <?= ((int)($editing['cover_id'] ?? 0)) === (int)$img['id'] ? 'selected' : '' ?>>
              #<?= (int)$img['id'] ?> — <?= e($img['caption']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="grid-3">
      <div class="form-group">
        <label for="p_base">Base price (LKR)</label>
        <input type="number" id="p_base" name="base_price" min="0" step="0.01" value="<?= e($editing['base_price'] ?? '100000.00') ?>" required>
      </div>
      <div class="form-group">
        <label for="p_guests">Max guests</label>
        <input type="number" id="p_guests" name="max_guests" min="1" max="10000" value="<?= e((string)($editing['max_guests'] ?? 150)) ?>" required>
      </div>
      <div class="form-group">
        <label for="p_active">Status</label>
        <select id="p_active" name="is_active">
          <option value="1" <?= ((int)($editing['is_active'] ?? 1)) === 1 ? 'selected' : '' ?>>Active</option>
          <option value="0" <?= isset($editing) && (int)$editing['is_active'] === 0 ? 'selected' : '' ?>>Archived</option>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label for="p_desc">Description</label>
      <textarea id="p_desc" name="description" required><?= e($editing['description'] ?? '') ?></textarea>
    </div>

    <h3>Linked services (Included vs. Optional)</h3>
    <div class="grid-2" style="margin-bottom:1.25rem;">
      <?php foreach ($services as $srv): ?>
        <?php $curMode = $editModes[(int)$srv['id']] ?? 'none'; ?>
        <div class="card" style="padding:0.85rem;">
          <label for="sm_<?= (int)$srv['id'] ?>" style="margin-bottom:0.25rem;">
            <?= e($srv['name']) ?>
            <span class="muted small">(<?= e(format_lkr($srv['price'])) ?> <?= $srv['unit'] === 'per_guest' ? '/ guest' : '/ event' ?>)</span>
          </label>
          <select id="sm_<?= (int)$srv['id'] ?>" name="service_mode[<?= (int)$srv['id'] ?>]">
            <option value="none" <?= $curMode === 'none' ? 'selected' : '' ?>>Not linked</option>
            <option value="included" <?= $curMode === 'included' ? 'selected' : '' ?>>Included in base price</option>
            <option value="optional" <?= $curMode === 'optional' ? 'selected' : '' ?>>Optional paid extra</option>
          </select>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="actions-row">
      <button type="submit" class="btn btn-primary">Save package</button>
      <?php if ($editing): ?><a href="admin_packages.php" class="btn btn-outline btn-sm">Cancel</a><?php endif; ?>
    </div>
  </form>
</div>

<?php render_admin_footer(); ?>
