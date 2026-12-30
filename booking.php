<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/calculator.php';

$user  = require_customer();
$pdo   = db();
$quote = $_SESSION['active_quote'] ?? null;

// Must have a valid user-bound server-side quote from budget.php
if (!$quote || (int)$quote['user_id'] !== (int)$user['id']) {
    flash('info', 'Please review your package and budget estimate before requesting a date.');
    redirect('budget.php');
}

$calc = calculate_budget($pdo, (int)$quote['package_id'], (int)$quote['guests'], $quote['extra_ids'], false);
if (!$calc['ok']) {
    flash('error', 'Your selected package or extras changed. Please review your estimate again.');
    redirect('budget.php');
}

$errors = [];
$priceChangedNotice = '';
$old = [
    'event_date'  => '',
    'location'    => '',
    'notes'       => '',
    'request_key' => $_SESSION['booking_request_key'] ?? generate_uuid(),
];
$_SESSION['booking_request_key'] = $old['request_key'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $eventDate  = trim((string)($_POST['event_date'] ?? ''));
    $location   = trim((string)($_POST['location'] ?? ''));
    $notes      = trim((string)($_POST['notes'] ?? ''));
    $requestKey = trim((string)($_POST['request_key'] ?? ''));
    if ($requestKey === '' || strlen($requestKey) > 64) {
        $requestKey = generate_uuid();
    }

    $old = compact('eventDate', 'location', 'notes', 'requestKey');
    $old['event_date']  = $eventDate;
    $old['request_key'] = $requestKey;

    // 1. Check idempotency FIRST (SRS F21 / Implementation Plan p. 10)
    $existingStmt = $pdo->prepare('SELECT id, reference FROM bookings WHERE user_id = ? AND request_key = ? LIMIT 1');
    $existingStmt->execute([(int)$user['id'], $requestKey]);
    $existingBooking = $existingStmt->fetch();
    if ($existingBooking) {
        unset($_SESSION['active_quote'], $_SESSION['booking_request_key']);
        flash('success', 'Booking request ' . $existingBooking['reference'] . ' is already recorded.');
        redirect('my_bookings.php?id=' . (int)$existingBooking['id']);
    }

    // 2. Validate event inputs (SRS p. 21)
    if (!is_future_colombo_date($eventDate)) {
        $errors['event_date'] = 'Choose a future date (later than today in Asia/Colombo).';
    }
    if (mb_strlen($location) < 3 || mb_strlen($location) > 180) {
        $errors['location'] = 'Venue and location must be between 3 and 180 characters.';
    }
    if (mb_strlen($notes) > 1000) {
        $errors['notes'] = 'Notes must not exceed 1,000 characters.';
    }

    // 3. Atomic transaction with FOR UPDATE price re-check (SRS F20 / Plan p. 10)
    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $lockedCalc = calculate_budget($pdo, (int)$quote['package_id'], (int)$quote['guests'], $quote['extra_ids'], true);
            if (!$lockedCalc['ok']) {
                $pdo->rollBack();
                flash('error', implode(' ', $lockedCalc['errors']));
                redirect('budget.php');
            }

            // Detect catalogue price/item changes since the customer reviewed the quote
            if ($lockedCalc['digest'] !== $quote['digest']) {
                $pdo->rollBack();
                $oldTotal = $quote['total_decimal'];
                $newTotal = $lockedCalc['total_decimal'];
                $_SESSION['active_quote']['total_decimal'] = $newTotal;
                $_SESSION['active_quote']['digest']        = $lockedCalc['digest'];
                $priceChangedNotice = sprintf(
                    'Catalogue rates changed while you were completing the form (previous estimate: %s; updated estimate: %s). Please review the revised total and submit again.',
                    format_lkr($oldTotal),
                    format_lkr($newTotal)
                );
                $calc = $lockedCalc;
            } else {
                $pkg = $lockedCalc['package'];

                // Insert event
                $insEvent = $pdo->prepare(
                    'INSERT INTO events (event_type_id, event_date, location, guest_count, notes) VALUES (?, ?, ?, ?, ?)'
                );
                $insEvent->execute([
                    (int)$pkg['event_type_id'],
                    $eventDate,
                    $location,
                    (int)$quote['guests'],
                    $notes !== '' ? $notes : null,
                ]);
                $eventId = (int)$pdo->lastInsertId();

                // Generate unique public reference (e.g., AV-1043)
                $nextNum = (int)$pdo->query('SELECT COALESCE(MAX(id), 0) + 1040 FROM bookings')->fetchColumn();
                $reference = 'AV-' . $nextNum;
                $checkRef = $pdo->prepare('SELECT id FROM bookings WHERE reference = ? LIMIT 1');
                while (true) {
                    $checkRef->execute([$reference]);
                    if (!$checkRef->fetch()) {
                        break;
                    }
                    $nextNum++;
                    $reference = 'AV-' . $nextNum;
                }

                // Insert booking
                $insBook = $pdo->prepare(
                    'INSERT INTO bookings (user_id, event_id, package_id, reference, request_key, package_name, base_price, estimated_total, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, "Pending")'
                );
                $insBook->execute([
                    (int)$user['id'],
                    $eventId,
                    (int)$pkg['id'],
                    $reference,
                    $requestKey,
                    $pkg['name'],
                    $pkg['base_price'],
                    $lockedCalc['total_decimal'],
                ]);
                $bookingId = (int)$pdo->lastInsertId();

                // Insert immutable booking_items snapshot (included at 0.00 + optional at current rate)
                $insItem = $pdo->prepare(
                    'INSERT INTO booking_items (booking_id, service_id, service_name, mode, unit, unit_price, quantity, line_total)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                foreach (array_merge($lockedCalc['included'], $lockedCalc['optional']) as $item) {
                    $insItem->execute([
                        $bookingId,
                        (int)$item['service_id'],
                        $item['service_name'],
                        $item['mode'],
                        $item['unit'],
                        $item['unit_price'],
                        (int)$item['quantity'],
                        $item['line_total'],
                    ]);
                }

                // Append initial status log
                $insLog = $pdo->prepare(
                    'INSERT INTO booking_status_logs (booking_id, actor_id, from_status, to_status, customer_message)
                     VALUES (?, ?, NULL, "Pending", "Booking request submitted by customer.")'
                );
                $insLog->execute([$bookingId, (int)$user['id']]);

                $pdo->commit();

                unset($_SESSION['active_quote'], $_SESSION['booking_request_key']);
                flash('success', 'Request ' . $reference . ' received! Your PDF invoice is ready below.');
                redirect('my_bookings.php?id=' . $bookingId . '&popup_invoice=1');
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Handle race-condition duplicate request_key gracefully
            $dupStmt = $pdo->prepare('SELECT id, reference FROM bookings WHERE user_id = ? AND request_key = ? LIMIT 1');
            $dupStmt->execute([(int)$user['id'], $requestKey]);
            $dupRow = $dupStmt->fetch();
            if ($dupRow) {
                unset($_SESSION['active_quote'], $_SESSION['booking_request_key']);
                redirect('my_bookings.php?id=' . (int)$dupRow['id'] . '&popup_invoice=1');
            }
            $errors['general'] = 'We could not save your booking request right now. No partial record was created — please try again.';
        }
    }
}

$pkg = $calc['package'];
$extraNames = array_map(fn($o) => $o['service_name'], $calc['optional']);
$minDate = (new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Colombo')))->format('Y-m-d');

$pageTitle = 'Request Your Event';
include __DIR__ . '/includes/header.php';
?>

<main class="container section">
  <p class="eyebrow">Booking Request</p>
  <h1>Request your event</h1>
  <p class="muted">Provide your preferred future date and venue. Our planning team verifies availability before confirming your booking.</p>

  <?php if ($priceChangedNotice !== ''): ?>
    <div class="alert alert-info" role="alert"><?= e($priceChangedNotice) ?></div>
  <?php endif; ?>

  <?php if (!empty($errors['general'])): ?>
    <div class="alert alert-error" role="alert"><?= e($errors['general']) ?></div>
  <?php endif; ?>

  <div class="split-layout" style="margin-top:1.5rem;">
    <div class="card">
      <form method="post" action="booking.php" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="request_key" value="<?= e($old['request_key']) ?>">

        <div class="grid-2">
          <div class="form-group">
            <label for="event_type_display">Event type</label>
            <input type="text" id="event_type_display" value="<?= e($pkg['event_type_name']) ?>" disabled>
          </div>

          <div class="form-group">
            <label for="event_date">Event date</label>
            <input type="date" id="event_date" name="event_date" value="<?= e($old['event_date']) ?>" min="<?= e($minDate) ?>" required>
            <?php if (!empty($errors['event_date'])): ?><div class="field-error"><?= e($errors['event_date']) ?></div><?php endif; ?>
          </div>
        </div>

        <div class="form-group">
          <label for="location">Venue and location</label>
          <input type="text" id="location" name="location" value="<?= e($old['location']) ?>" required minlength="3" maxlength="180" placeholder="e.g. Seaside Garden, Batticaloa">
          <?php if (!empty($errors['location'])): ?><div class="field-error"><?= e($errors['location']) ?></div><?php endif; ?>
        </div>

        <div class="form-group">
          <label for="notes">Notes / optional</label>
          <textarea id="notes" name="notes" maxlength="1000" placeholder="e.g. Outdoor ceremony before sunset."><?= e($old['notes']) ?></textarea>
          <?php if (!empty($errors['notes'])): ?><div class="field-error"><?= e($errors['notes']) ?></div><?php endif; ?>
        </div>

        <div class="actions-row" style="justify-content:space-between;">
          <a href="budget.php" class="small">&larr; Edit budget</a>
          <button type="submit" class="btn btn-primary">Submit request</button>
        </div>
      </form>
    </div>

    <div class="card card-warm">
      <p class="eyebrow">Booking Summary</p>
      <h2 style="margin-bottom:0.25rem;"><?= e($pkg['name']) ?></h2>
      <p class="muted small">
        <?= (int)$quote['guests'] ?> guests
        <?= $extraNames ? ' / ' . e(implode(' + ', $extraNames)) : ' / Base package only' ?>
      </p>
      <p style="font-size:1.75rem; font-weight:700; color:var(--emerald-900); margin:1rem 0;">
        <?= e(format_lkr($calc['total_decimal'])) ?>
      </p>
      <p class="muted small" style="margin-bottom:0;">
        Our team will review the date before confirming your booking. Your selections and estimate are saved upon submission.
      </p>
    </div>
  </div>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>
