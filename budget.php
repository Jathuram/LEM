<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/calculator.php';

$user = require_customer();
$pdo  = db();

// Load all active packages for selector
$activePackages = $pdo->query(
    'SELECT p.id, p.name, p.base_price, p.max_guests, et.name AS event_type_name
     FROM packages p
     INNER JOIN event_types et ON et.id = p.event_type_id
     WHERE p.is_active = 1 AND et.is_active = 1
     ORDER BY p.id ASC'
)->fetchAll();

if (!$activePackages) {
    flash('error', 'No active packages are currently available to estimate.');
    redirect('packages.php');
}

// Determine initial selection from POST, existing session quote, or GET package_id
$savedQuote = $_SESSION['active_quote'] ?? null;
$packageId  = 0;
$guestsRaw  = '100';
$selectedExtras = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $packageId = isset($_POST['package_id']) && ctype_digit((string)$_POST['package_id']) ? (int)$_POST['package_id'] : 0;
    $guestsRaw = trim((string)($_POST['guests'] ?? ''));
    $selectedExtras = isset($_POST['extras']) && is_array($_POST['extras']) ? $_POST['extras'] : [];

    // When switching packages via Recalculate, reset old extras & clamp guests to new max
    if (
        ($_POST['action'] ?? '') === 'recalculate' &&
        isset($_POST['prev_package_id']) &&
        ctype_digit((string)$_POST['prev_package_id']) &&
        (int)$_POST['prev_package_id'] !== $packageId
    ) {
        $selectedExtras = [];
        if (ctype_digit($guestsRaw)) {
            $gVal = (int)$guestsRaw;
            foreach ($activePackages as $ap) {
                if ((int)$ap['id'] === $packageId && $gVal > (int)$ap['max_guests']) {
                    $guestsRaw = (string)(int)$ap['max_guests'];
                    break;
                }
            }
        }
    }
} elseif (isset($_GET['package_id']) && ctype_digit((string)$_GET['package_id'])) {
    $packageId = (int)$_GET['package_id'];
    if ($savedQuote && (int)$savedQuote['package_id'] === $packageId) {
        $guestsRaw = (string)$savedQuote['guests'];
        $selectedExtras = $savedQuote['extra_ids'];
    }
} elseif ($savedQuote) {
    $packageId = (int)$savedQuote['package_id'];
    $guestsRaw = (string)$savedQuote['guests'];
    $selectedExtras = $savedQuote['extra_ids'];
} else {
    $packageId = (int)$activePackages[0]['id'];
}

// Validate whole integer guest count
$errors = [];
$guests = 0;
if ($guestsRaw === '' || !ctype_digit($guestsRaw)) {
    $errors[] = 'Guest count must be a whole positive number.';
    $guests = 1;
} else {
    $guests = (int)$guestsRaw;
}

// Clamp initial GET guest count to package max_guests if user just arrived
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    foreach ($activePackages as $ap) {
        if ((int)$ap['id'] === $packageId && $guests > (int)$ap['max_guests']) {
            $guests = (int)$ap['max_guests'];
            $guestsRaw = (string)$guests;
        }
    }
}

$calc = calculate_budget($pdo, $packageId, $guests, $selectedExtras, false);
$allErrors = array_merge($errors, $calc['errors']);

// If user clicked "Continue to booking" and calculation is valid, bind server-side quote to session
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'continue' && empty($allErrors) && $calc['ok']) {
    $_SESSION['active_quote'] = [
        'quote_id'     => generate_uuid(),
        'user_id'      => (int)$user['id'],
        'package_id'   => (int)$calc['package']['id'],
        'guests'       => $guests,
        'extra_ids'    => array_map(fn($o) => (int)$o['service_id'], $calc['optional']),
        'total_decimal'=> $calc['total_decimal'],
        'digest'       => $calc['digest'],
        'created_at'   => time(),
    ];
    redirect('booking.php');
}

$pkg = $calc['package'];
$selectedSet = array_map('intval', array_filter($selectedExtras, fn($v) => ctype_digit((string)$v)));

$pageTitle = 'Plan Your Budget';
include __DIR__ . '/includes/header.php';
?>

<main class="container section">
  <p class="eyebrow">Budget Estimator</p>
  <h1>Plan your budget</h1>
  <p class="muted">Choose your package, guest count and optional services. All totals are calculated server-side in Sri Lankan Rupees (LKR) — no payment is due at this step.</p>

  <?php if ($allErrors): ?>
    <div class="alert alert-error" role="alert">
      <strong>Please correct the following before continuing:</strong>
      <ul>
        <?php foreach ($allErrors as $err): ?>
          <li><?= e($err) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="post" action="budget.php" class="split-layout" style="margin-top:1.5rem;" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="prev_package_id" value="<?= (int)$packageId ?>">

    <div class="card">
      <div class="form-group">
        <label for="package_id">Event package</label>
        <select id="package_id" name="package_id">
          <?php foreach ($activePackages as $ap): ?>
            <option value="<?= (int)$ap['id'] ?>" <?= (int)$ap['id'] === $packageId ? 'selected' : '' ?>>
              <?= e($ap['name']) ?> (<?= e($ap['event_type_name']) ?> &middot; Up to <?= (int)$ap['max_guests'] ?> guests &middot; <?= e(format_lkr($ap['base_price'])) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="guests">Number of guests <?= $pkg ? '(1 to ' . (int)$pkg['max_guests'] . ')' : '' ?></label>
        <input type="number" id="guests" name="guests" value="<?= e($guestsRaw) ?>" min="1" max="<?= $pkg ? (int)$pkg['max_guests'] : 500 ?>" step="1" required>
      </div>

      <?php if ($pkg && !empty($calc['allowed_extras'])): ?>
        <div class="form-group">
          <label>Optional services</label>
          <?php foreach ($calc['allowed_extras'] as $extra): ?>
            <div class="checkbox-row">
              <label for="extra_<?= (int)$extra['id'] ?>">
                <input
                  type="checkbox"
                  id="extra_<?= (int)$extra['id'] ?>"
                  name="extras[]"
                  value="<?= (int)$extra['id'] ?>"
                  <?= in_array((int)$extra['id'], $selectedSet, true) ? 'checked' : '' ?>
                >
                <span><?= e($extra['name']) ?></span>
              </label>
              <span class="muted small">
                <?= e(format_lkr($extra['price'])) ?> <?= $extra['unit'] === 'per_guest' ? 'per guest' : 'per event' ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="actions-row" style="margin-top:1.25rem;">
        <button type="submit" name="action" value="recalculate" class="btn btn-outline">Recalculate estimate</button>
      </div>
      <p class="muted small" style="margin-top:0.75rem; margin-bottom:0;">
        Switching packages or changing guests? Click <strong>Recalculate estimate</strong> to refresh your LKR breakdown.
      </p>
    </div>

    <div class="card card-warm">
      <p class="eyebrow">Estimate / LKR</p>
      <?php if ($pkg): ?>
        <div class="summary-row">
          <span><strong><?= e($pkg['name']) ?></strong> (Base package)</span>
          <strong><?= e(number_format((float)$pkg['base_price'], 0)) ?></strong>
        </div>

        <?php foreach ($calc['included'] as $inc): ?>
          <div class="summary-row">
            <span class="muted small"><?= e($inc['service_name']) ?> (Included)</span>
            <span class="muted small">0</span>
          </div>
        <?php endforeach; ?>

        <?php foreach ($calc['optional'] as $opt): ?>
          <div class="summary-row">
            <span>
              <?= e($opt['service_name']) ?>
              <?= $opt['unit'] === 'per_guest' ? ' &times; ' . (int)$opt['quantity'] : '' ?>
            </span>
            <strong><?= e(number_format((float)$opt['line_total'], 0)) ?></strong>
          </div>
        <?php endforeach; ?>

        <div class="summary-total">
          <span>Estimated total</span>
          <span><?= e(format_lkr($calc['total_decimal'])) ?></span>
        </div>
        <p class="muted small">No payment is due at this step. Our team reviews your event date before confirming.</p>

        <button type="submit" name="action" value="continue" class="btn btn-primary btn-full" style="margin-top:0.5rem;">
          Continue to booking
        </button>
      <?php else: ?>
        <p class="muted">Select an active package and click Recalculate estimate.</p>
      <?php endif; ?>
    </div>
  </form>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
