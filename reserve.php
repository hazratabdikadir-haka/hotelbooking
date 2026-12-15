<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Trusted server-side pricing (matches front-end rates, never trusted from client)
$roomRates = [
    'Standard Queen' => 95.00,
    'Deluxe King'    => 140.00,
    'Garden Suite'   => 210.00,
];

$mealRates = [
    'Room Only'       => 0.00,
    'Bed & Breakfast' => 18.00,
    'Half Board'      => 42.00,
];

$extraRates = [
    'Airport Shuttle' => 35.00,
    'Late Checkout'   => 25.00,
];

const TAX_RATE = 0.16;

$errors = [];
$fullName = '';
$email = '';
$guests = 0;
$checkIn = '';
$checkOut = '';
$roomType = '';
$mealPlan = '';
$selectedExtras = [];
$nights = 0;
$estimatedTotal = 0.0;
$reservationId = null;
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submitted = true;

    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $guestsRaw = filter_var($_POST['guests'] ?? null, FILTER_VALIDATE_INT);
    $checkIn = trim((string)($_POST['check_in'] ?? ''));
    $checkOut = trim((string)($_POST['check_out'] ?? ''));
    $roomType = trim((string)($_POST['room_type'] ?? ''));
    $mealPlan = trim((string)($_POST['meal_plan'] ?? ''));

    $rawExtras = $_POST['extras'] ?? [];
    if (is_array($rawExtras)) {
        foreach ($rawExtras as $item) {
            if (is_string($item) && array_key_exists($item, $extraRates)) {
                $selectedExtras[] = $item;
            }
        }
        $selectedExtras = array_values(array_unique($selectedExtras));
    }

    // 1. Validate full name
    if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
        $errors[] = 'Full name must be between 2 and 120 characters.';
    }

    // 2. Validate email
    if ($email === '' || mb_strlen($email) > 160 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please provide a valid email address.';
    }

    // 3. Validate guests
    if ($guestsRaw === false || $guestsRaw < 1 || $guestsRaw > 6) {
        $errors[] = 'Number of guests must be a whole number from 1 to 6.';
    } else {
        $guests = $guestsRaw;
    }

    // 4. Validate dates (YYYY-MM-DD, check-in >= today, check-out > check-in)
    $today = new DateTimeImmutable('today');
    $inDate = DateTimeImmutable::createFromFormat('!Y-m-d', $checkIn);
    $outDate = DateTimeImmutable::createFromFormat('!Y-m-d', $checkOut);

    $inValid = $inDate !== false && $inDate->format('Y-m-d') === $checkIn;
    $outValid = $outDate !== false && $outDate->format('Y-m-d') === $checkOut;

    if (!$inValid) {
        $errors[] = 'Please enter a valid check-in date.';
    } elseif ($inDate < $today) {
        $errors[] = 'Check-in date cannot be in the past.';
    }

    if (!$outValid) {
        $errors[] = 'Please enter a valid check-out date.';
    } elseif ($inValid && $outDate <= $inDate) {
        $errors[] = 'Check-out date must be at least one day after check-in.';
    }

    // 5. Validate room category and meal plan against allowlists
    if (!array_key_exists($roomType, $roomRates)) {
        $errors[] = 'Please select a valid room category.';
    }

    if (!array_key_exists($mealPlan, $mealRates)) {
        $errors[] = 'Please select a valid meal plan.';
    }

    // 6. Compute authoritative stay total on the server
    if (empty($errors) && $inDate !== false && $outDate !== false) {
        $nights = (int)$inDate->diff($outDate)->days;
        $nightlyRate = $roomRates[$roomType] + $mealRates[$mealPlan];
        $roomSubtotal = $nightlyRate * $nights;

        $extrasSubtotal = 0.0;
        foreach ($selectedExtras as $extraName) {
            $extrasSubtotal += $extraRates[$extraName];
        }

        $preTax = $roomSubtotal + $extrasSubtotal;
        $estimatedTotal = round($preTax * (1 + TAX_RATE), 2);
    }

    // 7. Insert into MySQL using a prepared statement
    if (empty($errors)) {
        $extrasLabel = !empty($selectedExtras) ? implode(', ', $selectedExtras) : 'None';
        $totalFormatted = number_format($estimatedTotal, 2, '.', '');

        try {
            $stmt = $conn->prepare(
                'INSERT INTO reservations (
                    full_name, email, guests, check_in, check_out,
                    nights, room_type, meal_plan, extras, estimated_total
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $stmt->bind_param(
                'ssississsd',
                $fullName,
                $email,
                $guests,
                $checkIn,
                $checkOut,
                $nights,
                $roomType,
                $mealPlan,
                $extrasLabel,
                $totalFormatted
            );

            $stmt->execute();
            $reservationId = $conn->insert_id;
            $stmt->close();
        } catch (mysqli_sql_exception $e) {
            error_log('Reservation insert error: ' . $e->getMessage());
            $errors[] = 'Could not save your reservation due to a server error. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Reservation Status — Savanna Crest Hotel</title>
  <link rel="stylesheet" href="styles.css" />
  <style>
    .result-card { max-width: 640px; margin: 2rem auto; }
    .status-banner { padding: 1rem 1.2rem; border-radius: 8px; margin-bottom: 1.25rem; }
    .status-success { background: #e7f2ed; color: #144334; border: 1px solid #b7dccb; }
    .status-error { background: #fef3f2; color: #b42318; border: 1px solid #fecdca; }
    .status-error ul { margin: 0.5rem 0 0 1.25rem; padding: 0; }
    .back-link { display: inline-block; margin-top: 1.25rem; padding: 0.7rem 1.1rem; background: #1d5c48; color: #fff; text-decoration: none; border-radius: 8px; font-weight: 600; }
    .back-link:hover { background: #144334; }
  </style>
</head>
<body>
  <main class="page-wrapper">
    <section class="card result-card">
      <h1>Reservation Status</h1>

      <?php if (!$submitted): ?>
        <div class="status-banner status-error">
          <strong>No reservation data received.</strong> Please submit the booking form first.
        </div>
      <?php elseif (!empty($errors)): ?>
        <div class="status-banner status-error" role="alert">
          <strong>Please fix the following issues:</strong>
          <ul>
            <?php foreach ($errors as $error): ?>
              <li><?= h($error) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php else: ?>
        <div class="status-banner status-success" role="status">
          <strong>Reservation Confirmed!</strong> Your booking reference is <strong>#<?= (int)$reservationId ?></strong>.
        </div>
        <dl class="breakdown-list">
          <div><dt>Guest Name</dt><dd><?= h($fullName) ?></dd></div>
          <div><dt>Email</dt><dd><?= h($email) ?></dd></div>
          <div><dt>Guests</dt><dd><?= (int)$guests ?></dd></div>
          <div><dt>Check-In</dt><dd><?= h($checkIn) ?></dd></div>
          <div><dt>Check-Out</dt><dd><?= h($checkOut) ?></dd></div>
          <div><dt>Stay Length</dt><dd><?= (int)$nights ?> <?= $nights === 1 ? 'night' : 'nights' ?></dd></div>
          <div><dt>Room Category</dt><dd><?= h($roomType) ?></dd></div>
          <div><dt>Meal Plan</dt><dd><?= h($mealPlan) ?></dd></div>
          <div><dt>Extras</dt><dd><?= h(!empty($selectedExtras) ? implode(', ', $selectedExtras) : 'None') ?></dd></div>
          <div class="total-row"><dt>Total (incl. 16% tax)</dt><dd>$<?= h(number_format($estimatedTotal, 2)) ?></dd></div>
        </dl>
      <?php endif; ?>

      <a class="back-link" href="index.html">Back to Reservation Form</a>
    </section>
  </main>
</body>
</html>