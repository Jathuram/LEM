<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

$user   = require_customer();
$errors = [];
$old    = [
    'name'  => $user['name'],
    'email' => $user['email'],
    'phone' => $user['phone'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    // Only allow-listed fields: name, email, phone (SRS F26 — ignore role, is_active, id)
    $name  = trim((string)($_POST['name'] ?? ''));
    $email = normalize_email((string)($_POST['email'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $old   = compact('name', 'email', 'phone');

    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors['name'] = 'Full name must be between 2 and 100 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if (!validate_phone($phone)) {
        $errors['phone'] = 'Phone number must contain 7 to 15 digits.';
    }

    if (!$errors) {
        $pdo = db();
        $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
        $dup->execute([$email, (int)$user['id']]);
        if ($dup->fetch()) {
            $errors['email'] = 'That email address is already in use by another account.';
        } else {
            $upd = $pdo->prepare('UPDATE users SET name = ?, email = ?, phone = ? WHERE id = ?');
            $upd->execute([$name, $email, $phone, (int)$user['id']]);
            flash('success', 'Your profile details have been saved.');
            redirect('profile.php');
        }
    }
}

$pageTitle = 'My Profile';
include __DIR__ . '/includes/header.php';
?>

<main class="container section">
  <p class="eyebrow">Customer Account</p>
  <h1>My profile</h1>
  <p class="muted">Maintain the contact details our team uses to discuss your events. Updating your profile does not modify existing booking estimates.</p>

  <div class="split-layout" style="margin-top:1.5rem;">
    <div class="card card-warm" style="text-align:center;">
      <div class="avatar-circle"><?= e(user_initials($user['name'])) ?></div>
      <h2 style="margin-bottom:0.25rem;"><?= e($user['name']) ?></h2>
      <p class="muted small">Customer account</p>
      <div style="margin-top:1.25rem; display:flex; flex-direction:column; gap:0.6rem;">
        <a href="my_bookings.php" class="btn btn-outline btn-full">My bookings</a>
        <form method="post" action="logout.php">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-outline btn-full">Sign out</button>
        </form>
      </div>
    </div>

    <div class="card">
      <form method="post" action="profile.php" novalidate>
        <?= csrf_field() ?>

        <div class="form-group">
          <label for="name">Full name</label>
          <input type="text" id="name" name="name" value="<?= e($old['name']) ?>" required minlength="2" maxlength="100">
          <?php if (!empty($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
        </div>

        <div class="form-group">
          <label for="email">Email address</label>
          <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" required>
          <?php if (!empty($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?>
        </div>

        <div class="form-group">
          <label for="phone">Contact number</label>
          <input type="text" id="phone" name="phone" value="<?= e($old['phone']) ?>" required>
          <?php if (!empty($errors['phone'])): ?><div class="field-error"><?= e($errors['phone']) ?></div><?php endif; ?>
        </div>

        <button type="submit" class="btn btn-primary">Save changes</button>
      </form>
    </div>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
