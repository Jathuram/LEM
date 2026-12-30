<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    redirect(is_admin() ? 'admin.php' : 'my_bookings.php');
}

$error = '';
$emailOld = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email    = normalize_email((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $emailOld = $email;

    // Rate limiting: max 5 failed attempts per 60 seconds per email+IP (SRS F15)
    $rateKey = 'login_fail_' . hash('sha256', $email . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
    $now     = time();
    $fails   = array_values(array_filter($_SESSION[$rateKey] ?? [], fn($ts) => ($now - $ts) < 60));

    if (count($fails) >= 5) {
        $wait = 60 - ($now - min($fails));
        $error = sprintf('Too many sign-in attempts. Please wait %d seconds before trying again.', max(1, $wait));
    } else {
        $stmt = db()->prepare('SELECT id, name, email, password, role, is_active FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Generic failure message for missing user, wrong password, or inactive account (SRS F15)
        if (!$user || (int)$user['is_active'] !== 1 || !password_verify($password, $user['password'])) {
            $fails[] = $now;
            $_SESSION[$rateKey] = $fails;
            $error = 'The username or password you entered could not be verified.';
        } else {
            unset($_SESSION[$rateKey]);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];

            if ($user['role'] === 'admin') {
                unset($_SESSION['intended_url']);
                flash('success', 'Signed in to the administrator workspace.');
                redirect('admin.php');
            }

            $intended = safe_internal_redirect((string)($_SESSION['intended_url'] ?? ''), 'my_bookings.php');
            unset($_SESSION['intended_url']);
            flash('success', 'Welcome back, ' . $user['name'] . '.');
            redirect($intended);
        }
    }
}

$pageTitle = 'Login';
include __DIR__ . '/includes/header.php';
?>

<main class="container section" style="max-width:500px;">
  <p class="eyebrow">Account Access</p>
  <h1>Welcome back</h1>
  <p class="muted">Log in to your customer or administrator account.</p>

  <div class="card">
    <?php if ($error !== ''): ?>
      <div class="alert alert-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="login.php" novalidate>
      <?= csrf_field() ?>

      <div class="form-group">
        <label for="email">Username or Email</label>
        <input type="text" id="email" name="email" value="<?= e($emailOld) ?>" required autocomplete="username" placeholder="e.g. admin or customer">
      </div>

      <div class="form-group">
        <label for="password">Password</label>
        <div class="password-field">
          <input type="password" id="password" name="password" required autocomplete="current-password">
          <button type="button" class="password-toggle" data-target="password" aria-label="Show password" title="Show / hide password">👁️</button>
        </div>
      </div>

      <button type="submit" class="btn btn-primary btn-full">Login</button>
    </form>

    <p class="muted small" style="margin-top:1.25rem; margin-bottom:0; text-align:center;">
      New to EMS? <a href="register.php">Create a customer account</a>.
    </p>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
