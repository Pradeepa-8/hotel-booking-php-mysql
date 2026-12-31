<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$TAX_RATE = 0.12;
$SERVICE_FEE = 35.00;

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$successMessage = '';
$errorMessage = '';

$allowedStatuses = ['Pending', 'Confirmed', 'Checked-In', 'Checked-Out', 'Cancelled'];
$allowedPayments = ['Unpaid', 'Deposit Paid', 'Paid', 'Refunded'];

// Load reference options
$rooms = $conn->query("SELECT * FROM rooms ORDER BY room_number ASC")->fetch_all(MYSQLI_ASSOC);
$customers = $conn->query("SELECT * FROM customers ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);
$admins = $conn->query("SELECT * FROM admins ORDER BY full_name ASC")->fetch_all(MYSQLI_ASSOC);

$roomsById = [];
foreach ($rooms as $r) {
    $roomsById[(int) $r['id']] = $r;
}

// Fetch existing booking using prepared statement
$loadStmt = $conn->prepare("SELECT * FROM bookings WHERE id = ? LIMIT 1");
$loadStmt->bind_param('i', $id);
$loadStmt->execute();
$booking = $loadStmt->get_result()->fetch_assoc();
$loadStmt->close();

if (!$booking) {
    http_response_code(404);
} else {
    // Handle UPDATE on POST using prepared statement
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
            $errorMessage = 'Invalid or expired form token. Please reload and try again.';
        } else {
        $roomId = (int) ($_POST['room_id'] ?? 0);
        $customerId = (int) ($_POST['customer_id'] ?? 0);
        $adminId = (int) ($_POST['admin_id'] ?? 0);
        $checkIn = trim((string) ($_POST['check_in'] ?? ''));
        $checkOut = trim((string) ($_POST['check_out'] ?? ''));
        $guests = (int) ($_POST['guests'] ?? 1);
        $status = trim((string) ($_POST['status'] ?? 'Confirmed'));
        $paymentStatus = trim((string) ($_POST['payment_status'] ?? 'Unpaid'));
        $specialRequests = trim((string) ($_POST['special_requests'] ?? ''));

        // Keep submitted values in form
        $booking['room_id'] = $roomId;
        $booking['customer_id'] = $customerId;
        $booking['admin_id'] = $adminId;
        $booking['check_in'] = $checkIn;
        $booking['check_out'] = $checkOut;
        $booking['guests'] = $guests;
        $booking['status'] = $status;
        $booking['payment_status'] = $paymentStatus;
        $booking['special_requests'] = $specialRequests;

        $room = $roomsById[$roomId] ?? null;
        $inDate = parse_strict_date($checkIn);
        $outDate = parse_strict_date($checkOut);

        if (!$room) {
            $errorMessage = 'Please select a valid room.';
        } elseif ($customerId <= 0 || $adminId <= 0) {
            $errorMessage = 'Please select a valid customer and admin.';
        } elseif (!$inDate || !$outDate || $outDate <= $inDate) {
            $errorMessage = 'Check-out date must be after the check-in date.';
        } elseif ($guests < 1 || $guests > (int) $room['capacity']) {
            $errorMessage = 'Room ' . $room['room_number'] . ' accommodates up to ' . (int) $room['capacity'] . ' guests.';
        } elseif (!in_array($status, $allowedStatuses, true) || !in_array($paymentStatus, $allowedPayments, true)) {
            $errorMessage = 'Invalid booking or payment status.';
        } else {
            $conn->begin_transaction();
            try {
                // Check date overlap excluding the current booking record inside a transaction lock
                $conflict = !in_array($status, ['Cancelled', 'Checked-Out'], true)
                    ? find_room_booking_conflict($conn, $roomId, $checkIn, $checkOut, $id, true)
                    : null;

                if ($conflict) {
                    $conn->rollback();
                    $errorMessage = sprintf(
                        'Double booking blocked: Room %s conflicts with %s (%s to %s, %s). Please pick different dates or room.',
                        $room['room_number'],
                        $conflict['booking_code'],
                        $conflict['check_in'],
                        $conflict['check_out'],
                        $conflict['status']
                    );
                } else {
                    $nights = (int) $inDate->diff($outDate)->days;
                    $nightlyRate = (float) $room['nightly_rate'];
                    $subtotal = round($nightlyRate * $nights, 2);
                    $taxAmount = round($subtotal * $TAX_RATE, 2);
                    $serviceFee = $SERVICE_FEE;
                    $totalAmount = round($subtotal + $taxAmount + $serviceFee, 2);

                    $updateStmt = $conn->prepare(
                        "UPDATE bookings
                         SET customer_id = ?, room_id = ?, admin_id = ?,
                             check_in = ?, check_out = ?, guests = ?,
                             nightly_rate = ?, subtotal = ?, tax_amount = ?, service_fee = ?, total_amount = ?,
                             status = ?, payment_status = ?, special_requests = ?
                         WHERE id = ?"
                    );
                    $updateStmt->bind_param(
                        'iiissidddddsssi',
                        $customerId,
                        $roomId,
                        $adminId,
                        $checkIn,
                        $checkOut,
                        $guests,
                        $nightlyRate,
                        $subtotal,
                        $taxAmount,
                        $serviceFee,
                        $totalAmount,
                        $status,
                        $paymentStatus,
                        $specialRequests,
                        $id
                    );
                    $updateStmt->execute();
                    $updateStmt->close();
                    $conn->commit();

                    $booking['nightly_rate'] = $nightlyRate;
                    $booking['subtotal'] = $subtotal;
                    $booking['tax_amount'] = $taxAmount;
                    $booking['service_fee'] = $serviceFee;
                    $booking['total_amount'] = $totalAmount;

                    $successMessage = "Booking {$booking['booking_code']} updated successfully (" . money($totalAmount) . " for {$nights} night" . ($nights === 1 ? '' : 's') . ").";
                }
            } catch (mysqli_sql_exception $ex) {
                $conn->rollback();
                $errorMessage = 'Database error while updating booking: ' . $ex->getMessage();
            }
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
  <title>Grandview House — Edit Booking</title>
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
        <a href="booking_form.php">Book</a>
        <a href="bookings_list.php" class="active">Bookings</a>
        <a href="customers.php">Customers</a>
        <a href="tables.php">DB Tables</a>
      </nav>
      <?= render_user_nav() ?>
    </div>
  </header>

  <main class="container">
    <?php if (!$booking): ?>
      <section class="panel" style="max-width:600px;margin:0 auto;text-align:center;">
        <h2>Booking not found</h2>
        <p style="color:var(--ink-muted);font-size:14px;">This booking record could not be loaded for editing.</p>
        <a href="bookings_list.php" class="btn btn-primary">Return to booking list</a>
      </section>
    <?php else: ?>
      <div class="page-header">
        <div>
          <h1>Edit booking <span class="mono" style="font-size:22px;color:var(--ink-muted);"><?= e($booking['booking_code']) ?></span></h1>
          <p>Pre-filled with current database values. Saves changes via prepared <code>UPDATE</code> statement.</p>
        </div>
        <a href="booking_view.php?id=<?= (int) $booking['id'] ?>" class="btn btn-secondary">View details</a>
      </div>

      <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success" role="status">
          <span><strong>Success:</strong> <?= e($successMessage) ?></span>
          <a href="bookings_list.php" class="btn btn-primary btn-sm">Back to booking list</a>
        </div>
      <?php endif; ?>

      <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-error" role="alert">
          <span><strong>Error:</strong> <?= e($errorMessage) ?></span>
        </div>
      <?php endif; ?>

      <div class="form-layout">
        <section class="panel">
          <h2>Update reservation</h2>
          <p class="panel-sub">Modify dates, room, guest, or status below.</p>

          <form method="POST" action="booking_edit.php?id=<?= (int) $booking['id'] ?>">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
            <input type="hidden" name="id" value="<?= (int) $booking['id'] ?>" />

            <div class="field">
              <label for="room_id">Room (FK: rooms.id)</label>
              <select name="room_id" id="room_id" required>
                <?php foreach ($rooms as $r): ?>
                  <option
                    value="<?= (int) $r['id'] ?>"
                    data-rate="<?= e((string) $r['nightly_rate']) ?>"
                    data-name="<?= e($r['name']) ?>"
                    data-meta="Room <?= e($r['room_number']) ?> · <?= e($r['category']) ?> · <?= e($r['bed_type']) ?>"
                    <?= (int) $booking['room_id'] === (int) $r['id'] ? 'selected' : '' ?>
                  >
                    Room <?= e($r['room_number']) ?> — <?= e($r['name']) ?> (max <?= (int) $r['capacity'] ?>) · <?= e(money((float) $r['nightly_rate'])) ?>/night
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field-grid-3">
              <div class="field">
                <label for="check_in">Check-in date</label>
                <input class="mono" type="date" id="check_in" name="check_in" value="<?= e($booking['check_in']) ?>" required />
              </div>
              <div class="field">
                <label for="check_out">Check-out date</label>
                <input class="mono" type="date" id="check_out" name="check_out" value="<?= e($booking['check_out']) ?>" required />
              </div>
              <div class="field">
                <label for="guests">Guests</label>
                <input class="mono" type="number" id="guests" name="guests" min="1" max="10" value="<?= (int) $booking['guests'] ?>" required />
              </div>
            </div>

            <div id="availabilityBanner" class="availability-banner" role="status" aria-live="polite" hidden></div>

            <div class="field">
              <label for="customer_id">Customer (FK: customers.id)</label>
              <select name="customer_id" id="customer_id" required>
                <?php foreach ($customers as $c): ?>
                  <option value="<?= (int) $c['id'] ?>" <?= (int) $booking['customer_id'] === (int) $c['id'] ? 'selected' : '' ?>>
                    <?= e($c['full_name']) ?> — <?= e($c['email']) ?> (<?= e($c['loyalty_tier']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field-grid-3">
              <div class="field">
                <label for="admin_id">Assigned admin (FK)</label>
                <select name="admin_id" id="admin_id" required>
                  <?php foreach ($admins as $a): ?>
                    <option value="<?= (int) $a['id'] ?>" <?= (int) $booking['admin_id'] === (int) $a['id'] ? 'selected' : '' ?>>
                      <?= e($a['full_name']) ?> (<?= e($a['role']) ?>)
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label for="status">Booking status</label>
                <select name="status" id="status">
                  <?php foreach ($allowedStatuses as $st): ?>
                    <option value="<?= e($st) ?>" <?= $booking['status'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label for="payment_status">Payment status</label>
                <select name="payment_status" id="payment_status">
                  <?php foreach ($allowedPayments as $pm): ?>
                    <option value="<?= e($pm) ?>" <?= $booking['payment_status'] === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <div class="field">
              <label for="special_requests">Special requests / arrival notes</label>
              <textarea id="special_requests" name="special_requests" rows="3"><?= e((string) $booking['special_requests']) ?></textarea>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:14px;border-top:1px solid var(--border);">
              <a href="bookings_list.php" class="btn btn-secondary">Cancel</a>
              <button type="submit" class="btn btn-primary">Save changes</button>
            </div>
          </form>
        </section>

        <aside class="panel">
          <p class="mono" id="sumMeta" style="font-size:12px;color:var(--ink-muted);margin:0 0 4px;">—</p>
          <h3 id="sumName" style="font-size:20px;margin:0 0 18px;">Selected room</h3>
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
            <span>Updated total</span>
            <span class="mono" id="sumTotal">$0</span>
          </div>

          <div class="booked-dates-box">
            <p class="booked-dates-title">Other booked dates for this room</p>
            <ul id="bookedRangesList" class="booked-dates-list">
              <li class="muted">Checking room calendar...</li>
            </ul>
          </div>
        </aside>
      </div>
    <?php endif; ?>
  </main>

  <script>
    const CURRENT_BOOKING_ID = <?= (int) $id ?>;
    const roomSelect = document.getElementById('room_id');
    const checkInInput = document.getElementById('check_in');
    const checkOutInput = document.getElementById('check_out');
    const statusSelect = document.getElementById('status');
    const submitBtn = document.querySelector('form button[type="submit"]');
    const banner = document.getElementById('availabilityBanner');
    const bookedRangesList = document.getElementById('bookedRangesList');
    let availController = null;

    function fmt(val) {
      return '$' + Number(val).toLocaleString('en-US', {
        minimumFractionDigits: val % 1 === 0 ? 0 : 2,
        maximumFractionDigits: 2
      });
    }

    function renderBookedRanges(ranges) {
      if (!bookedRangesList) return;
      bookedRangesList.textContent = '';
      if (!ranges || ranges.length === 0) {
        const li = document.createElement('li');
        li.className = 'muted';
        li.textContent = 'No other active bookings for this room.';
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
      if (!roomSelect || !banner) return;
      const roomId = roomSelect.value;
      const checkIn = checkInInput.value;
      const checkOut = checkOutInput.value;
      const st = statusSelect ? statusSelect.value : 'Confirmed';
      const ignoreConflict = (st === 'Cancelled' || st === 'Checked-Out');
      if (!roomId || !checkIn || !checkOut) {
        banner.hidden = true;
        banner.textContent = '';
        if (submitBtn) submitBtn.disabled = false;
        return;
      }

      if (availController) availController.abort();
      availController = new AbortController();

      const params = new URLSearchParams({
        room_id: roomId,
        check_in: checkIn,
        check_out: checkOut,
        exclude_id: String(CURRENT_BOOKING_ID)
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
          if (!res.ok) throw new Error('Failed');
          return res.json();
        })
        .then(data => {
          if (!data) return;
          renderBookedRanges(data.bookedRanges);
          banner.hidden = false;
          if (ignoreConflict && !data.invalidDates) {
            banner.className = 'availability-banner is-ok';
            banner.textContent = 'Overlap check skipped for status "' + st + '".';
            if (submitBtn) submitBtn.disabled = false;
          } else if (data.available) {
            banner.className = 'availability-banner is-ok';
            banner.textContent = '✓ ' + data.message;
            if (submitBtn) submitBtn.disabled = false;
          } else {
            banner.className = 'availability-banner is-blocked';
            banner.textContent = '✕ ' + data.message;
            if (submitBtn) submitBtn.disabled = Boolean(data.conflict);
          }
        })
        .catch(err => {
          if (err.name !== 'AbortError') {
            banner.hidden = true;
            if (submitBtn) submitBtn.disabled = false;
          }
        });
    }

    function updateSummary() {
      if (!roomSelect) return;
      const opt = roomSelect.options[roomSelect.selectedIndex];
      const rate = parseFloat(opt?.dataset.rate || '0');
      document.getElementById('sumName').textContent = opt?.dataset.name || 'Room';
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

    if (roomSelect) {
      roomSelect.addEventListener('change', updateSummary);
      checkInInput.addEventListener('change', updateSummary);
      checkOutInput.addEventListener('change', updateSummary);
      if (statusSelect) statusSelect.addEventListener('change', checkAvailability);
      updateSummary();
    }
  </script>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
