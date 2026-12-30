<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    redirect(is_admin() ? 'admin.php' : 'my_bookings.php');
}

$errors = [];
$old    = ['name' => '', 'email' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name     = trim((string)($_POST['name'] ?? ''));
    $email    = normalize_email((string)($_POST['email'] ?? ''));
    $phone    = trim((string)($_POST['phone'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['password_confirmation'] ?? '');

    $old = ['name' => $name, 'email' => $email, 'phone' => $phone];

    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors['name'] = 'Full name must be between 2 and 100 characters.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if (!validate_phone($phone)) {
        $errors['phone'] = 'Phone number must contain 7 to 15 digits (optional + prefix).';
    }
    if (strlen($password) < 12 || strlen($password) > 128) {
        $errors['password'] = 'Password must be between 12 and 128 characters.';
    } elseif ($password !== $confirm) {
        $errors['password_confirmation'] = 'Password confirmation does not match.';
    }

    if (!$errors) {
        $pdo = db();
        $exists = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $exists->execute([$email]);
        if ($exists->fetch()) {
            $errors['email'] = 'An account with this email address already exists.';
        } else {
            // Always assign customer role server-side (SRS F13)
            $ins = $pdo->prepare(
                'INSERT INTO users (name, email, phone, password, role, is_active) VALUES (?, ?, ?, ?, "customer", 1)'
            );
            $ins->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
            $newId = (int)$pdo->lastInsertId();

            session_regenerate_id(true);
            $_SESSION['user_id'] = $newId;

            $intended = safe_internal_redirect((string)($_SESSION['intended_url'] ?? ''), 'my_bookings.php');
            unset($_SESSION['intended_url']);
            flash('success', 'Welcome to EMS! Your customer account is ready.');
            redirect($intended);
        }
    }
}

$pageTitle = 'Create an Account';
include __DIR__ . '/includes/header.php';
?>

<main class="container section" style="max-width:560px;">
  <p class="eyebrow">Account Access</p>
  <h1>Create an account</h1>
  <p class="muted">Register as a customer to estimate event budgets, submit booking requests and track confirmations.</p>

  <div class="card">
    <form method="post" action="register.php" novalidate>
      <?= csrf_field() ?>

      <div class="form-group">
        <label for="name">Full name</label>
        <input type="text" id="name" name="name" value="<?= e($old['name']) ?>" required minlength="2" maxlength="100" autocomplete="name">
        <?php if (!empty($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
      </div>

      <div class="form-group">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" required autocomplete="email">
        <?php if (!empty($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?>
      </div>

      <div class="form-group">
        <label for="phone">Phone</label>
        <input type="text" id="phone" name="phone" value="<?= e($old['phone']) ?>" required placeholder="077 000 0000" autocomplete="tel">
        <?php if (!empty($errors['phone'])): ?><div class="field-error"><?= e($errors['phone']) ?></div><?php endif; ?>
      </div>

      <div class="grid-2">
        <div class="form-group">
          <label for="password">Password (12+ characters)</label>
          <div class="password-field">
            <input type="password" id="password" name="password" required minlength="12" maxlength="128" autocomplete="new-password">
            <button type="button" class="password-toggle" data-target="password" aria-label="Show password" title="Show / hide password">👁️</button>
          </div>
          <?php if (!empty($errors['password'])): ?><div class="field-error"><?= e($errors['password']) ?></div><?php endif; ?>
        </div>

        <div class="form-group">
          <label for="password_confirmation">Confirm password</label>
          <div class="password-field">
            <input type="password" id="password_confirmation" name="password_confirmation" required minlength="12" maxlength="128" autocomplete="new-password">
            <button type="button" class="password-toggle" data-target="password_confirmation" aria-label="Show password" title="Show / hide password">👁️</button>
          </div>
          <?php if (!empty($errors['password_confirmation'])): ?><div class="field-error"><?= e($errors['password_confirmation']) ?></div><?php endif; ?>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-full">Create account</button>
    </form>

    <p class="muted small" style="margin-top:1.25rem; margin-bottom:0; text-align:center;">
      Already have an account? <a href="login.php">Login here</a>.
    </p>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
