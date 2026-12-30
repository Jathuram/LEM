<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/admin_layout.php';

$admin = require_admin();
$pdo   = db();

// Ensure site_settings table is initialized
$current = site_settings();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'save_settings') {
        $siteName = trim((string)($_POST['site_name'] ?? ''));
        $heroTitle = trim((string)($_POST['hero_title'] ?? ''));
        $contactEmail = trim((string)($_POST['contact_email'] ?? ''));

        if ($siteName === '' || mb_strlen($siteName) > 60) {
            flash('error', 'Website brand name must be between 1 and 60 characters.');
            redirect('admin_settings.php');
        }
        if ($heroTitle === '' || mb_strlen($heroTitle) > 120) {
            flash('error', 'Home hero headline must be between 1 and 120 characters.');
            redirect('admin_settings.php');
        }
        if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Please enter a valid contact email address.');
            redirect('admin_settings.php');
        }

        $heroImgId  = isset($_POST['hero_image_id']) && ctype_digit((string)$_POST['hero_image_id']) ? (string)(int)$_POST['hero_image_id'] : '0';
        $aboutImgId = isset($_POST['about_image_id']) && ctype_digit((string)$_POST['about_image_id']) ? (string)(int)$_POST['about_image_id'] : '0';

        $pairs = [
            'site_name'            => $siteName,
            'site_tagline'         => trim((string)($_POST['site_tagline'] ?? '')),
            'announcement_enabled' => isset($_POST['announcement_enabled']) && $_POST['announcement_enabled'] === '1' ? '1' : '0',
            'announcement_text'    => trim((string)($_POST['announcement_text'] ?? '')),
            'maintenance_mode'     => isset($_POST['maintenance_mode']) && $_POST['maintenance_mode'] === '1' ? '1' : '0',
            'hero_eyebrow'         => trim((string)($_POST['hero_eyebrow'] ?? '')),
            'hero_title'           => $heroTitle,
            'hero_subtitle'        => trim((string)($_POST['hero_subtitle'] ?? '')),
            'hero_cta_text'        => trim((string)($_POST['hero_cta_text'] ?? 'Explore packages')) ?: 'Explore packages',
            'hero_image_id'        => $heroImgId,
            'about_title'          => trim((string)($_POST['about_title'] ?? '')),
            'about_intro'          => trim((string)($_POST['about_intro'] ?? '')),
            'about_story_title'    => trim((string)($_POST['about_story_title'] ?? '')),
            'about_story_body'     => trim((string)($_POST['about_story_body'] ?? '')),
            'about_image_id'       => $aboutImgId,
            'contact_location'     => trim((string)($_POST['contact_location'] ?? '')),
            'contact_phone'        => trim((string)($_POST['contact_phone'] ?? '')),
            'contact_email'        => $contactEmail,
            'contact_hours'        => trim((string)($_POST['contact_hours'] ?? '')),
            'footer_note'          => trim((string)($_POST['footer_note'] ?? '')),
        ];

        save_site_settings($pairs);
        flash('success', 'Website settings saved. Changes are now live across the public website.');
        redirect('admin_settings.php');
    }

    if ($action === 'save_category') {
        $catId = isset($_POST['category_id']) && ctype_digit((string)$_POST['category_id']) ? (int)$_POST['category_id'] : 0;
        $name  = trim((string)($_POST['name'] ?? ''));
        $desc  = trim((string)($_POST['description'] ?? ''));
        $active = isset($_POST['is_active']) && $_POST['is_active'] === '1' ? 1 : 0;

        if ($catId <= 0 || mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            flash('error', 'Category name must be between 2 and 80 characters.');
            redirect('admin_settings.php');
        }

        $upd = $pdo->prepare('UPDATE event_types SET name = ?, description = ?, is_active = ? WHERE id = ?');
        $upd->execute([$name, mb_substr($desc, 0, 255), $active, $catId]);
        flash('success', 'Event category "' . $name . '" updated.');
        redirect('admin_settings.php#categories');
    }
}

$publishedImages = $pdo->query('SELECT id, caption FROM gallery_images WHERE published_at IS NOT NULL ORDER BY id ASC')->fetchAll();
$eventTypes      = $pdo->query('SELECT * FROM event_types ORDER BY id ASC')->fetchAll();
$heroPreview     = resolve_published_image((int)$current['hero_image_id']);
$aboutPreview    = resolve_published_image((int)$current['about_image_id']);

render_admin_header('Website Control', 'settings', $admin);
?>

<form method="post" action="admin_settings.php" class="settings-form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save_settings">

  <!-- 1. Brand, Announcement Bar & Live Status -->
  <div class="card" style="margin-bottom:1.5rem;">
    <div class="card-head-row">
      <div>
        <p class="eyebrow" style="margin-bottom:0.2rem;">01 / Brand &amp; Visibility</p>
        <h2 style="margin-bottom:0;">Site identity, announcement bar &amp; live status</h2>
      </div>
      <?= $current['maintenance_mode'] === '1' ? status_badge('Inactive') : status_badge('Active') ?>
    </div>

    <div class="grid-2" style="margin-top:1rem;">
      <div class="form-group">
        <label for="site_name">Brand / Website Name</label>
        <input type="text" id="site_name" name="site_name" value="<?= e($current['site_name']) ?>" maxlength="60" required>
      </div>
      <div class="form-group">
        <label for="site_tagline">Website Tagline</label>
        <input type="text" id="site_tagline" name="site_tagline" value="<?= e($current['site_tagline']) ?>" maxlength="160">
      </div>
    </div>

    <div class="grid-2">
      <div class="form-group">
        <label for="announcement_enabled">Top Announcement Bar</label>
        <select id="announcement_enabled" name="announcement_enabled">
          <option value="1" <?= $current['announcement_enabled'] === '1' ? 'selected' : '' ?>>Visible on all public pages</option>
          <option value="0" <?= $current['announcement_enabled'] !== '1' ? 'selected' : '' ?>>Hidden</option>
        </select>
      </div>
      <div class="form-group">
        <label for="maintenance_mode">Website Mode</label>
        <select id="maintenance_mode" name="maintenance_mode">
          <option value="0" <?= $current['maintenance_mode'] !== '1' ? 'selected' : '' ?>>Live — Open to visitors &amp; customers</option>
          <option value="1" <?= $current['maintenance_mode'] === '1' ? 'selected' : '' ?>>Maintenance — Admins only</option>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label for="announcement_text">Announcement Bar Text</label>
      <input type="text" id="announcement_text" name="announcement_text" value="<?= e($current['announcement_text']) ?>" maxlength="200">
    </div>
  </div>

  <!-- 2. Home Page Hero Control -->
  <div class="card" style="margin-bottom:1.5rem;">
    <p class="eyebrow" style="margin-bottom:0.2rem;">02 / Home Page</p>
    <h2>Hero banner &amp; cover photograph</h2>
    <p class="muted small">Changes apply immediately to the full-bleed cover section on the Home page.</p>

    <div class="split-layout" style="margin-top:1rem;">
      <div>
        <div class="grid-2">
          <div class="form-group">
            <label for="hero_eyebrow">Eyebrow Label</label>
            <input type="text" id="hero_eyebrow" name="hero_eyebrow" value="<?= e($current['hero_eyebrow']) ?>" maxlength="80">
          </div>
          <div class="form-group">
            <label for="hero_cta_text">Primary Button Label</label>
            <input type="text" id="hero_cta_text" name="hero_cta_text" value="<?= e($current['hero_cta_text']) ?>" maxlength="40">
          </div>
        </div>

        <div class="form-group">
          <label for="hero_title">Hero Headline</label>
          <input type="text" id="hero_title" name="hero_title" value="<?= e($current['hero_title']) ?>" maxlength="120" required>
        </div>

        <div class="form-group">
          <label for="hero_subtitle">Hero Subtitle</label>
          <textarea id="hero_subtitle" name="hero_subtitle" maxlength="320"><?= e($current['hero_subtitle']) ?></textarea>
        </div>

        <div class="form-group" style="margin-bottom:0;">
          <label for="hero_image_id">Hero Cover Photo (from published gallery)</label>
          <select id="hero_image_id" name="hero_image_id">
            <?php foreach ($publishedImages as $img): ?>
              <option value="<?= (int)$img['id'] ?>" <?= (int)$current['hero_image_id'] === (int)$img['id'] ? 'selected' : '' ?>>
                #<?= (int)$img['id'] ?> — <?= e($img['caption']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="preview-box">
        <p class="small muted" style="margin-bottom:0.5rem;"><strong>Current Hero Photo</strong></p>
        <?php if ($heroPreview): ?>
          <div class="pkg-thumb">
            <img src="image.php?id=<?= (int)$heroPreview['id'] ?>" alt="<?= e($heroPreview['alt_text']) ?>">
          </div>
          <p class="small muted" style="margin:0.5rem 0 0;"><?= e($heroPreview['caption']) ?></p>
        <?php else: ?>
          <p class="small muted">No published gallery image found.</p>
        <?php endif; ?>
        <p class="small" style="margin:0.75rem 0 0;"><a href="admin_gallery.php">Upload more photos in Gallery &rarr;</a></p>
      </div>
    </div>
  </div>

  <!-- 3. About Page Story Control -->
  <div class="card" style="margin-bottom:1.5rem;">
    <p class="eyebrow" style="margin-bottom:0.2rem;">03 / About Page</p>
    <h2>Studio story &amp; featured photograph</h2>

    <div class="split-layout" style="margin-top:1rem;">
      <div>
        <div class="form-group">
          <label for="about_title">Page Banner Headline</label>
          <input type="text" id="about_title" name="about_title" value="<?= e($current['about_title']) ?>" maxlength="120">
        </div>

        <div class="form-group">
          <label for="about_intro">Page Banner Intro</label>
          <textarea id="about_intro" name="about_intro" maxlength="360"><?= e($current['about_intro']) ?></textarea>
        </div>

        <div class="form-group">
          <label for="about_story_title">Studio Story Heading</label>
          <input type="text" id="about_story_title" name="about_story_title" value="<?= e($current['about_story_title']) ?>" maxlength="120">
        </div>

        <div class="form-group">
          <label for="about_story_body">Studio Story Paragraphs (leave a blank line between paragraphs)</label>
          <textarea id="about_story_body" name="about_story_body" style="min-height:150px;"><?= e($current['about_story_body']) ?></textarea>
        </div>

        <div class="form-group" style="margin-bottom:0;">
          <label for="about_image_id">About Page Wide Photo (from published gallery)</label>
          <select id="about_image_id" name="about_image_id">
            <?php foreach ($publishedImages as $img): ?>
              <option value="<?= (int)$img['id'] ?>" <?= (int)$current['about_image_id'] === (int)$img['id'] ? 'selected' : '' ?>>
                #<?= (int)$img['id'] ?> — <?= e($img['caption']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div class="preview-box">
        <p class="small muted" style="margin-bottom:0.5rem;"><strong>Current About Photo</strong></p>
        <?php if ($aboutPreview): ?>
          <div class="pkg-thumb">
            <img src="image.php?id=<?= (int)$aboutPreview['id'] ?>" alt="<?= e($aboutPreview['alt_text']) ?>">
          </div>
          <p class="small muted" style="margin:0.5rem 0 0;"><?= e($aboutPreview['caption']) ?></p>
        <?php else: ?>
          <p class="small muted">No published gallery image found.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- 4. Contact & Footer Control -->
  <div class="card" style="margin-bottom:1.5rem;">
    <p class="eyebrow" style="margin-bottom:0.2rem;">04 / Contact &amp; Footer</p>
    <h2>Studio contact details &amp; footer description</h2>

    <div class="grid-2" style="margin-top:1rem;">
      <div class="form-group">
        <label for="contact_location">Studio Location</label>
        <input type="text" id="contact_location" name="contact_location" value="<?= e($current['contact_location']) ?>" maxlength="120">
      </div>
      <div class="form-group">
        <label for="contact_phone">Telephone</label>
        <input type="text" id="contact_phone" name="contact_phone" value="<?= e($current['contact_phone']) ?>" maxlength="40">
      </div>
      <div class="form-group">
        <label for="contact_email">Public Email</label>
        <input type="email" id="contact_email" name="contact_email" value="<?= e($current['contact_email']) ?>" maxlength="120">
      </div>
      <div class="form-group">
        <label for="contact_hours">Opening Hours</label>
        <input type="text" id="contact_hours" name="contact_hours" value="<?= e($current['contact_hours']) ?>" maxlength="120">
      </div>
    </div>

    <div class="form-group" style="margin-bottom:0;">
      <label for="footer_note">Footer About Line</label>
      <input type="text" id="footer_note" name="footer_note" value="<?= e($current['footer_note']) ?>" maxlength="240">
    </div>

    <div class="actions-row" style="margin-top:1.5rem; padding-top:1.25rem; border-top:1px solid var(--line);">
      <button type="submit" class="btn btn-primary">Save all website settings</button>
      <a href="index.php" class="btn btn-outline btn-sm">View live website</a>
    </div>
  </div>
</form>

<!-- 5. Event Categories Visibility & Description Manager -->
<div class="card" id="categories">
  <p class="eyebrow" style="margin-bottom:0.2rem;">05 / Event Categories</p>
  <h2>Show, hide, or edit celebration categories</h2>
  <p class="muted small">Hidden categories are removed from the Home page, About page, Packages filter, and Gallery filter immediately.</p>

  <div class="grid-2" style="margin-top:1.25rem;">
    <?php foreach ($eventTypes as $et): ?>
      <form method="post" action="admin_settings.php" class="card card-warm" style="padding:1.25rem;">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_category">
        <input type="hidden" name="category_id" value="<?= (int)$et['id'] ?>">

        <div class="card-head-row" style="margin-bottom:0.75rem;">
          <span class="small muted"><strong>Slug:</strong> <code><?= e($et['slug']) ?></code></span>
          <?= status_badge((int)$et['is_active'] === 1 ? 'Active' : 'Archived') ?>
        </div>

        <div class="form-group">
          <label for="cat_name_<?= (int)$et['id'] ?>">Category Name</label>
          <input type="text" id="cat_name_<?= (int)$et['id'] ?>" name="name" value="<?= e($et['name']) ?>" maxlength="80" required>
        </div>

        <div class="form-group">
          <label for="cat_desc_<?= (int)$et['id'] ?>">Description</label>
          <input type="text" id="cat_desc_<?= (int)$et['id'] ?>" name="description" value="<?= e($et['description']) ?>" maxlength="255">
        </div>

        <div class="form-group">
          <label for="cat_active_<?= (int)$et['id'] ?>">Visibility on Public Site</label>
          <select id="cat_active_<?= (int)$et['id'] ?>" name="is_active">
            <option value="1" <?= (int)$et['is_active'] === 1 ? 'selected' : '' ?>>Visible (Active)</option>
            <option value="0" <?= (int)$et['is_active'] === 0 ? 'selected' : '' ?>>Hidden</option>
          </select>
        </div>

        <button type="submit" class="btn btn-primary btn-sm">Update <?= e($et['name']) ?></button>
      </form>
    <?php endforeach; ?>
  </div>
</div>

<?php render_admin_footer(); ?>
