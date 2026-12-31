<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$TAX_RATE = 0.12;
$SERVICE_FEE = 35.00;

$successMessage = '';
$createdCode = '';
$errorMessage = '';

// Load dropdown reference records from MySQL
$rooms = $conn->query("SELECT * FROM rooms ORDER BY room_number ASC")->fetch_all(MYSQLI_ASSOC);
$customers = $conn->query("SELECT * FROM customers ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);
$admins = $conn->query("SELECT * FROM admins ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);

$roomsById = [];
foreach ($rooms as $r) {
    $roomsById[(int) $r['id']] = $r;
}

// Defaults (pre-select room when coming from Room Cards)
$today = date('Y-m-d');
$defaultCheckIn = date('Y-m-d', strtotime('+1 day'));
$defaultCheckOut = date('Y-m-d', strtotime('+4 days'));

$form = [
    'room_id' => isset($_GET['room_id']) ? (int) $_GET['room_id'] : (int) ($rooms[0]['id'] ?? 0),
    'customer_id' => (int) ($customers[0]['id'] ?? 0),
    'admin_id' => (int) ($admins[0]['id'] ?? 0),
    'check_in' => $defaultCheckIn,
    'check_out' => $defaultCheckOut,
    'guests' => 2,
    'status' => 'Confirmed',
    'payment_status' => 'Deposit Paid',
    'special_requests' => '',
    'customer_mode' => 'existing',
    'new_name' => '',
    'new_email' => '',
    'new_phone' => '',
    'new_city' => '',
    'new_tier' => 'Standard',
];

$allowedStatuses = ['Pending', 'Confirmed', 'Checked-In', 'Checked-Out', 'Cancelled'];
$allowedPayments = ['Unpaid', 'Deposit Paid', 'Paid', 'Refunded'];
$allowedTiers = ['Standard', 'Silver', 'Gold', 'Platinum'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid or expired form token. Please try submitting again.';
    } else {
    $form['room_id'] = (int) ($_POST['room_id'] ?? 0);
    $form['customer_id'] = (int) ($_POST['customer_id'] ?? 0);
    $form['admin_id'] = (int) ($_POST['admin_id'] ?? 0);
    $form['check_in'] = trim((string) ($_POST['check_in'] ?? ''));
    $form['check_out'] = trim((string) ($_POST['check_out'] ?? ''));
    $form['guests'] = (int) ($_POST['guests'] ?? 1);
    $form['status'] = trim((string) ($_POST['status'] ?? 'Confirmed'));
    $form['payment_status'] = trim((string) ($_POST['payment_status'] ?? 'Unpaid'));
    $form['special_requests'] = trim((string) ($_POST['special_requests'] ?? ''));
    $form['customer_mode'] = ($_POST['customer_mode'] ?? 'existing') === 'new' ? 'new' : 'existing';
    $form['new_name'] = trim((string) ($_POST['new_name'] ?? ''));
    $form['new_email'] = strtolower(trim((string) ($_POST['new_email'] ?? '')));
    $form['new_phone'] = trim((string) ($_POST['new_phone'] ?? ''));
    $form['new_city'] = trim((string) ($_POST['new_city'] ?? ''));
    $form['new_tier'] = trim((string) ($_POST['new_tier'] ?? 'Standard'));

    $room = $roomsById[$form['room_id']] ?? null;
    $inDate = parse_strict_date($form['check_in']);
    $outDate = parse_strict_date($form['check_out']);

    // Validation
    if (!$room) {
        $errorMessage = 'Please select a valid room.';
    } elseif (!$inDate || !$outDate || $outDate <= $inDate) {
        $errorMessage = 'Check-out date must be after the check-in date.';
    } elseif ($form['guests'] < 1 || $form['guests'] > (int) $room['capacity']) {
        $errorMessage = 'Room ' . $room['room_number'] . ' accommodates up to ' . (int) $room['capacity'] . ' guests.';
    } elseif (!in_array($form['status'], $allowedStatuses, true)) {
        $errorMessage = 'Invalid booking status selected.';
    } elseif (!in_array($form['payment_status'], $allowedPayments, true)) {
        $errorMessage = 'Invalid payment status selected.';
    } elseif ($form['admin_id'] <= 0) {
        $errorMessage = 'Please assign an admin handler.';
    } elseif ($form['customer_mode'] === 'new' && ($form['new_name'] === '' || !filter_var($form['new_email'], FILTER_VALIDATE_EMAIL))) {
        $errorMessage = 'Please enter a valid full name and email for the new customer.';
    } elseif ($form['customer_mode'] === 'existing' && $form['customer_id'] <= 0) {
        $errorMessage = 'Please select a customer.';
    } else {
        $conn->begin_transaction();
        try {
            // Double-booking prevention check INSIDE transaction (FOR UPDATE lock prevents concurrent race bookings)
            $conflict = !in_array($form['status'], ['Cancelled', 'Checked-Out'], true)
                ? find_room_booking_conflict($conn, $form['room_id'], $form['check_in'], $form['check_out'], 0, true)
                : null;

            if ($conflict) {
                $conn->rollback();
                $errorMessage = sprintf(
                    'Double booking blocked: Room %s is already reserved (%s) from %s to %s (%s). Choose another room or adjust dates.',
                    $room['room_number'],
                    $conflict['booking_code'],
                    $conflict['check_in'],
                    $conflict['check_out'],
                    $conflict['status']
                );
            } else {
                $customerId = $form['customer_id'];

                // Optional: create new customer inline via prepared statement
                if ($form['customer_mode'] === 'new') {
                    $tier = in_array($form['new_tier'], $allowedTiers, true) ? $form['new_tier'] : 'Standard';
                    $phoneVal = $form['new_phone'] !== '' ? $form['new_phone'] : null;
                    $cityVal = $form['new_city'] !== '' ? $form['new_city'] : null;
                    $countryVal = '—';
                    $idDocVal = 'Pending';

                    $custStmt = $conn->prepare(
                        "INSERT INTO customers (full_name, email, phone, city, country, id_document, loyalty_tier)
                         VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );
                    $custStmt->bind_param(
                        'sssssss',
                        $form['new_name'],
                        $form['new_email'],
                        $phoneVal,
                        $cityVal,
                        $countryVal,
                        $idDocVal,
                        $tier
                    );
                    $custStmt->execute();
                    $customerId = (int) $conn->insert_id;
                    $custStmt->close();
                }

                // Server-side price calculation
                $nights = (int) $inDate->diff($outDate)->days;
                $nightlyRate = (float) $room['nightly_rate'];
                $subtotal = round($nightlyRate * $nights, 2);
                $taxAmount = round($subtotal * $TAX_RATE, 2);
                $serviceFee = $SERVICE_FEE;
                $totalAmount = round($subtotal + $taxAmount + $serviceFee, 2);
                $bookingCode = generate_booking_code();

                // Save booking using prepared statement (SQL injection safe)
                $insertStmt = $conn->prepare(
                    "INSERT INTO bookings (
                        booking_code, customer_id, room_id, admin_id,
                        check_in, check_out, guests,
                        nightly_rate, subtotal, tax_amount, service_fee, total_amount,
                        status, payment_status, special_requests
                     ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $insertStmt->bind_param(
                    'siiissidddddsss',
                    $bookingCode,
                    $customerId,
                    $form['room_id'],
                    $form['admin_id'],
                    $form['check_in'],
                    $form['check_out'],
                    $form['guests'],
                    $nightlyRate,
                    $subtotal,
                    $taxAmount,
                    $serviceFee,
                    $totalAmount,
                    $form['status'],
                    $form['payment_status'],
                    $form['special_requests']
                );
                $insertStmt->execute();
                $insertStmt->close();

                // If checked in immediately, mark room Occupied
                if ($form['status'] === 'Checked-In') {
                    $roomStmt = $conn->prepare("UPDATE rooms SET status = 'Occupied' WHERE id = ?");
                    $roomStmt->bind_param('i', $form['room_id']);
                    $roomStmt->execute();
                    $roomStmt->close();
                }

                $conn->commit();

                $createdCode = $bookingCode;
                $successMessage = "Booking {$bookingCode} saved successfully to MySQL (" . money($totalAmount) . " for {$nights} night" . ($nights === 1 ? '' : 's') . ").";

                // Reload customer list if a new customer was added
                $customers = $conn->query("SELECT * FROM customers ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);
                $form['special_requests'] = '';
                $form['customer_mode'] = 'existing';
                $form['customer_id'] = $customerId;
                $form['new_name'] = '';
                $form['new_email'] = '';
                $form['new_phone'] = '';
                $form['new_city'] = '';
            }
        } catch (mysqli_sql_exception $ex) {
            $conn->rollback();
            $errorMessage = 'Database error while saving booking: ' . $ex->getMessage();
        }
    }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Booking Form</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Fraunces:opsz,wght@9..144,500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="style.css?v=3" />
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="index.php">Grandview House</a>
      <nav class="nav" aria-label="Primary navigation">
        <a href="index.php">Rooms</a>
        <a href="room_upload.php">Upload Photo</a>
        <a href="booking_form.php" class="active">Book</a>
        <a href="bookings_list.php">Bookings</a>
        <a href="customers.php">Customers</a>
        <a href="tables.php">DB Tables</a>
      </nav>
      <?= render_user_nav() ?>
    </div>
  </header>

  <main class="container">
    <div class="page-header">
      <div>
        <h1>Booking form</h1>
        <p>Saves reservations to MySQL using <code>mysqli</code> prepared statements.</p>
      </div>
    </div>

    <?php if ($successMessage !== ''): ?>
      <div class="alert alert-success" role="status">
        <span><strong>Success:</strong> <?= e($successMessage) ?></span>
        <a href="bookings_list.php" class="btn btn-primary btn-sm">View in booking list</a>
      </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
      <div class="alert alert-error" role="alert">
        <span><strong>Error:</strong> <?= e($errorMessage) ?></span>
      </div>
    <?php endif; ?>

    <div class="form-layout">
      <section class="panel">
        <h2>Create reservation</h2>
        <p class="panel-sub">Links a room, customer, and handling admin inside the <code>bookings</code> table.</p>

        <form method="POST" action="booking_form.php" id="bookingForm">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
          <div class="field">
            <label for="room_id">Room (FK: rooms.id)</label>
            <select name="room_id" id="room_id" required>
              <?php foreach ($rooms as $r): ?>
                <option
                  value="<?= (int) $r['id'] ?>"
                  data-rate="<?= e((string) $r['nightly_rate']) ?>"
                  data-capacity="<?= (int) $r['capacity'] ?>"
                  data-name="<?= e($r['name']) ?>"
                  data-meta="Room <?= e($r['room_number']) ?> · <?= e($r['category']) ?> · <?= e($r['bed_type']) ?>"
                  <?= (int) $form['room_id'] === (int) $r['id'] ? 'selected' : '' ?>
                >
                  Room <?= e($r['room_number']) ?> — <?= e($r['name']) ?> (max <?= (int) $r['capacity'] ?>) · <?= e(money((float) $r['nightly_rate'])) ?>/night · <?= e($r['status']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field-grid-3">
            <div class="field">
              <label for="check_in">Check-in date</label>
              <input class="mono" type="date" id="check_in" name="check_in" value="<?= e($form['check_in']) ?>" required />
            </div>
            <div class="field">
              <label for="check_out">Check-out date</label>
              <input class="mono" type="date" id="check_out" name="check_out" value="<?= e($form['check_out']) ?>" required />
            </div>
            <div class="field">
              <label for="guests">Guests</label>
              <input class="mono" type="number" id="guests" name="guests" min="1" max="10" value="<?= (int) $form['guests'] ?>" required />
            </div>
          </div>

          <div id="availabilityBanner" class="availability-banner" role="status" aria-live="polite" hidden></div>

          <div class="field">
            <label style="display:flex;justify-content:space-between;align-items:center;">
              <span>Customer (FK: customers.id)</span>
              <span style="font-weight:400;display:inline-flex;gap:12px;">
                <label style="display:inline-flex;align-items:center;gap:4px;margin:0;cursor:pointer;">
                  <input type="radio" name="customer_mode" value="existing" <?= $form['customer_mode'] === 'existing' ? 'checked' : '' ?> style="width:auto;" /> Existing
                </label>
                <label style="display:inline-flex;align-items:center;gap:4px;margin:0;cursor:pointer;">
                  <input type="radio" name="customer_mode" value="new" <?= $form['customer_mode'] === 'new' ? 'checked' : '' ?> style="width:auto;" /> New customer
                </label>
              </span>
            </label>

            <div id="existingCustomerWrap">
              <select name="customer_id" id="customer_id">
                <?php foreach ($customers as $c): ?>
                  <option value="<?= (int) $c['id'] ?>" <?= (int) $form['customer_id'] === (int) $c['id'] ? 'selected' : '' ?>>
                    <?= e($c['full_name']) ?> — <?= e($c['email']) ?> (<?= e($c['loyalty_tier']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div id="newCustomerBox" class="new-customer-box" style="display:none;">
            <p style="font-size:12.5px;font-weight:600;margin:0 0 12px;">Add new customer record (saved with booking)</p>
            <div class="field-grid">
              <div class="field" style="margin:0;">
                <label for="new_name">Full name *</label>
                <input type="text" id="new_name" name="new_name" value="<?= e($form['new_name']) ?>" placeholder="e.g. Arjun Kumar" />
              </div>
              <div class="field" style="margin:0;">
                <label for="new_email">Email *</label>
                <input type="email" id="new_email" name="new_email" value="<?= e($form['new_email']) ?>" placeholder="arjun@example.com" />
              </div>
              <div class="field" style="margin:0;">
                <label for="new_phone">Phone</label>
                <input type="tel" id="new_phone" name="new_phone" value="<?= e($form['new_phone']) ?>" placeholder="+91 98765 43210" />
              </div>
              <div class="field" style="margin:0;">
                <label for="new_city">City</label>
                <input type="text" id="new_city" name="new_city" value="<?= e($form['new_city']) ?>" placeholder="Chennai" />
              </div>
            </div>
            <div class="field" style="margin:12px 0 0;">
              <label for="new_tier">Loyalty tier</label>
              <select id="new_tier" name="new_tier">
                <?php foreach ($allowedTiers as $tier): ?>
                  <option value="<?= e($tier) ?>" <?= $form['new_tier'] === $tier ? 'selected' : '' ?>><?= e($tier) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="field-grid-3">
            <div class="field">
              <label for="admin_id">Assigned admin (FK)</label>
              <select name="admin_id" id="admin_id" required>
                <?php foreach ($admins as $a): ?>
                  <option value="<?= (int) $a['id'] ?>" <?= (int) $form['admin_id'] === (int) $a['id'] ? 'selected' : '' ?>>
                    <?= e($a['full_name']) ?> (<?= e($a['role']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="status">Booking status</label>
              <select name="status" id="status">
                <?php foreach ($allowedStatuses as $st): ?>
                  <option value="<?= e($st) ?>" <?= $form['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="field">
              <label for="payment_status">Payment status</label>
              <select name="payment_status" id="payment_status">
                <?php foreach ($allowedPayments as $pm): ?>
                  <option value="<?= e($pm) ?>" <?= $form['payment_status'] === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="field">
            <label for="special_requests">Special requests / arrival notes</label>
            <textarea id="special_requests" name="special_requests" rows="3" placeholder="Early check-in, bedding preference, airport transfer..."><?= e($form['special_requests']) ?></textarea>
          </div>

          <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:14px;border-top:1px solid var(--border);">
            <a href="index.php" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Confirm reservation</button>
          </div>
        </form>
      </section>

      <aside class="panel">
        <p class="mono" id="sumMeta" style="font-size:12px;color:var(--ink-muted);margin:0 0 4px;">—</p>
        <h3 id="sumName" style="font-size:20px;margin:0 0 18px;">Select a room</h3>

        <div class="summary-row">
          <span id="sumRateLabel">Rate × 0 nights</span>
          <span class="mono" id="sumSubtotal">$0</span>
        </div>
        <div class="summary-row">
          <span>Hospitality tax (12%)</span>
          <span class="mono" id="sumTax">$0</span>
        </div>
        <div class="summary-row">
          <span>Housekeeping fee</span>
          <span class="mono" id="sumFee">$0</span>
        </div>
        <div class="summary-total">
          <span>Total due</span>
          <span class="mono" id="sumTotal">$0</span>
        </div>

        <div class="booked-dates-box">
          <p class="booked-dates-title">Already booked dates (blocked)</p>
          <ul id="bookedRangesList" class="booked-dates-list">
            <li class="muted">Checking room calendar...</li>
          </ul>
        </div>
      </aside>
    </div>
  </main>

  <script>
    const roomSelect = document.getElementById('room_id');
    const checkInInput = document.getElementById('check_in');
    const checkOutInput = document.getElementById('check_out');
    const statusSelect = document.getElementById('status');
    const submitBtn = document.querySelector('#bookingForm button[type="submit"]');
    const banner = document.getElementById('availabilityBanner');
    const bookedRangesList = document.getElementById('bookedRangesList');
    const modeRadios = document.querySelectorAll('input[name="customer_mode"]');
    const existingWrap = document.getElementById('existingCustomerWrap');
    const newBox = document.getElementById('newCustomerBox');

    let availController = null;

    function fmt(val) {
      return '$' + Number(val).toLocaleString('en-US', {
        minimumFractionDigits: val % 1 === 0 ? 0 : 2,
        maximumFractionDigits: 2
      });
    }

    function renderBookedRanges(ranges) {
      bookedRangesList.textContent = '';
      if (!ranges || ranges.length === 0) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.textContent = 'No active bookings — all dates are open.';
        bookedRangesList.appendChild(li);
        return;
      }
      ranges.forEach(r => {
        const li = document.createElement('li');
        const codeSpan = document.createElement('span');
        codeSpan.className = 'mono';
        codeSpan.textContent = r.booking_code;
        const datesSpan = document.createElement('span');
        datesSpan.className = 'mono';
        datesSpan.textContent = r.check_in + ' → ' + r.check_out;
        li.appendChild(datesSpan);
        li.appendChild(codeSpan);
        bookedRangesList.appendChild(li);
      });
    }

    function checkAvailability() {
      const roomId = roomSelect.value;
      const checkIn = checkInInput.value;
      const checkOut = checkOutInput.value;
      const st = statusSelect ? statusSelect.value : 'Confirmed';
      const ignoreConflict = (st === 'Cancelled' || st === 'Checked-Out');

      if (!roomId || !checkIn || !checkOut) {
        banner.hidden = true;
        banner.textContent = '';
        submitBtn.disabled = false;
        return;
      }
      if (availController) availController.abort();
      availController = new AbortController();

      const params = new URLSearchParams({
        room_id: roomId,
        check_in: checkIn,
        check_out: checkOut
      });

      fetch('check_availability.php?' + params.toString(), {
        signal: availController.signal,
        headers: { 'Accept': 'application/json' }
      })
        .then(res => {
          if (res.status === 401) {
            window.location.href = 'login.php';
            return null;
          }
          if (!res.ok) throw new Error('Availability check failed');
          return res.json();
        })
        .then(data => {
          if (!data) return;
          renderBookedRanges(data.bookedRanges);
          banner.hidden = false;
          if (ignoreConflict && !data.invalidDates) {
            banner.className = 'availability-banner is-ok';
            banner.textContent = 'Overlap check skipped for status "' + st + '".';
            submitBtn.disabled = false;
          } else if (data.available) {
            banner.className = 'availability-banner is-ok';
            banner.textContent = '✓ ' + data.message;
            submitBtn.disabled = false;
          } else {
            banner.className = 'availability-banner is-blocked';
            banner.textContent = '✕ ' + data.message;
            submitBtn.disabled = Boolean(data.conflict);
          }
        })
        .catch(err => {
          if (err.name !== 'AbortError') {
            banner.hidden = true;
            submitBtn.disabled = false;
          }
        });
    }

    function updateSummary() {
      const opt = roomSelect.options[roomSelect.selectedIndex];
      const rate = parseFloat(opt?.dataset.rate || '0');
      document.getElementById('sumName').textContent = opt?.dataset.name || 'Select a room';
      document.getElementById('sumMeta').textContent = opt?.dataset.meta || '';

      let nights = 0;
      if (checkInInput.value && checkOutInput.value) {
        const d1 = new Date(checkInInput.value + 'T00:00:00');
        const d2 = new Date(checkOutInput.value + 'T00:00:00');
        nights = Math.max(0, Math.round((d2 - d1) / 86400000));
      }

      const subtotal = rate * nights;
      const tax = Math.round(subtotal * 0.12 * 100) / 100;
      const fee = nights > 0 ? 35 : 0;
      const total = subtotal + tax + fee;

      document.getElementById('sumRateLabel').textContent = `${fmt(rate)} × ${nights} night${nights === 1 ? '' : 's'}`;
      document.getElementById('sumSubtotal').textContent = fmt(subtotal);
      document.getElementById('sumTax').textContent = fmt(tax);
      document.getElementById('sumFee').textContent = fmt(fee);
      document.getElementById('sumTotal').textContent = fmt(total);

      checkAvailability();
    }

    function syncCustomerMode() {
      const mode = document.querySelector('input[name="customer_mode"]:checked')?.value;
      existingWrap.style.display = mode === 'new' ? 'none' : 'block';
      newBox.style.display = mode === 'new' ? 'block' : 'none';
    }

    roomSelect.addEventListener('change', updateSummary);
    checkInInput.addEventListener('change', updateSummary);
    checkOutInput.addEventListener('change', updateSummary);
    if (statusSelect) statusSelect.addEventListener('change', checkAvailability);
    modeRadios.forEach(r => r.addEventListener('change', syncCustomerMode));

    updateSummary();
    syncCustomerMode();
  </script>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
