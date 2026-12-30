<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$authUser = current_user();
$errors   = [];
$old      = [
    'name'        => $authUser['name'] ?? '',
    'email'       => $authUser['email'] ?? '',
    'subject'     => trim((string)($_GET['subject'] ?? '')),
    'message'     => '',
    'request_key' => generate_uuid(),
];
$submitted = isset($_GET['sent']) && $_GET['sent'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name       = trim((string)($_POST['name'] ?? ''));
    $email      = normalize_email((string)($_POST['email'] ?? ''));
    $subject    = trim((string)($_POST['subject'] ?? ''));
    $message    = trim((string)($_POST['message'] ?? ''));
    $requestKey = trim((string)($_POST['request_key'] ?? ''));
    if ($requestKey === '' || strlen($requestKey) > 64) {
        $requestKey = generate_uuid();
    }

    $old = compact('name', 'email', 'subject', 'message') + ['request_key' => $requestKey];

    // Simple session throttle: max 5 enquiries per 10 minutes
    $now = time();
    $_SESSION['enquiry_timestamps'] = array_values(array_filter(
        $_SESSION['enquiry_timestamps'] ?? [],
        fn($ts) => ($now - $ts) < 600
    ));
    if (count($_SESSION['enquiry_timestamps']) >= 5) {
        $errors['general'] = 'Too many enquiries submitted recently. Please wait a few minutes and try again.';
    }

    // SRS p. 21 validation rules
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors['name'] = 'Please enter your name (2 to 100 characters).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if (mb_strlen($subject) < 3 || mb_strlen($subject) > 120) {
        $errors['subject'] = 'Subject must be between 3 and 120 characters.';
    }
    if (mb_strlen($message) < 10 || mb_strlen($message) > 2000) {
        $errors['message'] = 'Message must be between 10 and 2,000 characters.';
    }

    if (!$errors) {
        $pdo = db();
        // Idempotency check by request_key (SRS F12 / T04)
        $dup = $pdo->prepare('SELECT id FROM enquiries WHERE request_key = ? LIMIT 1');
        $dup->execute([$requestKey]);
        if (!$dup->fetch()) {
            $ins = $pdo->prepare(
                'INSERT INTO enquiries (user_id, name, email, subject, message, request_key, status)
                 VALUES (?, ?, ?, ?, ?, ?, "New")'
            );
            $ins->execute([
                $authUser ? (int)$authUser['id'] : null,
                $name,
                $email,
                $subject,
                $message,
                $requestKey,
            ]);
            $_SESSION['enquiry_timestamps'][] = $now;
        }
        flash('success', 'Thank you. Our team has received your enquiry.');
        redirect('contact.php?sent=1');
    }
}

$pageTitle = 'Contact & Enquiry';
include __DIR__ . '/includes/header.php';
?>

<section class="page-banner">
  <div class="container">
    <p class="eyebrow">Contact Us</p>
    <h1>Ask our team</h1>
    <p class="muted">Questions about a package, custom decorations or available dates? Send us a message—no account required.</p>
  </div>
</section>

<main class="container section">

  <div class="split-layout" style="margin-top:1.75rem;">
    <div class="card">
      <?php if ($submitted): ?>
        <div class="alert alert-success" role="status">
          <strong>Thank you. Our team has received your enquiry.</strong><br>
          A coordinator will reply to your supplied email address shortly.
        </div>
      <?php endif; ?>

      <?php if (!empty($errors['general'])): ?>
        <div class="alert alert-error" role="alert"><?= e($errors['general']) ?></div>
      <?php endif; ?>

      <form method="post" action="contact.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="request_key" value="<?= e($old['request_key']) ?>">

        <div class="form-group">
          <label for="name">Name</label>
          <input type="text" id="name" name="name" value="<?= e($old['name']) ?>" required minlength="2" maxlength="100">
          <?php if (!empty($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
        </div>

        <div class="form-group">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" required>
          <?php if (!empty($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?>
        </div>

        <div class="form-group">
          <label for="subject">Subject</label>
          <input type="text" id="subject" name="subject" value="<?= e($old['subject']) ?>" required minlength="3" maxlength="120" placeholder="e.g. Garden Vows">
          <?php if (!empty($errors['subject'])): ?><div class="field-error"><?= e($errors['subject']) ?></div><?php endif; ?>
        </div>

        <div class="form-group">
          <label for="message">Message</label>
          <textarea id="message" name="message" required minlength="10" maxlength="2000" placeholder="Tell us about your preferred event date, venue or questions..."><?= e($old['message']) ?></textarea>
          <?php if (!empty($errors['message'])): ?><div class="field-error"><?= e($errors['message']) ?></div><?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary">Send enquiry</button>
      </form>
    </div>

    <div class="card card-warm">
      <p class="eyebrow"><?= e(setting('site_name', 'EMS')) ?> Studio</p>
      <h3>Direct contact details</h3>
      <p class="muted small"><?= e(setting('contact_hours', 'Monday – Saturday, 9:00 AM – 6:00 PM (Asia/Colombo)')) ?></p>
      <div class="summary-row"><span class="muted">Location</span><strong><?= e(setting('contact_location', 'Colombo & Islandwide, Sri Lanka')) ?></strong></div>
      <div class="summary-row"><span class="muted">Phone</span><strong><?= e(setting('contact_phone', '+94 11 234 5678')) ?></strong></div>
      <div class="summary-row"><span class="muted">Email</span><strong><?= e(setting('contact_email', 'concierge@aurelia.test')) ?></strong></div>
      <div class="summary-row" style="border-bottom:0;"><span class="muted">Currency</span><strong>Sri Lankan Rupees (LKR)</strong></div>
      <p style="margin-top:1.25rem; margin-bottom:0;">
        <a href="packages.php" class="btn btn-outline btn-full">Browse event packages</a>
      </p>
    </div>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
