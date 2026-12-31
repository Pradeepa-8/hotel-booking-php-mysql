<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$id = (int) ($_GET['id'] ?? $_POST['booking_id'] ?? 0);
$successMessage = '';
$errorMessage = '';
$allowedStatuses = ['Pending', 'Confirmed', 'Checked-In', 'Checked-Out', 'Cancelled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0) {
    $newStatus = trim((string) ($_POST['new_status'] ?? ''));
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid or expired form token. Please reload and try again.';
    } elseif (!in_array($newStatus, $allowedStatuses, true)) {
        $errorMessage = 'Invalid booking status.';
    } else {
        $conn->begin_transaction();
        try {
            $curStmt = $conn->prepare(
                "SELECT b.room_id, b.check_in, b.check_out, r.room_number
                 FROM bookings b
                 JOIN rooms r ON r.id = b.room_id
                 WHERE b.id = ?
                 LIMIT 1"
            );
            $curStmt->bind_param('i', $id);
            $curStmt->execute();
            $curBooking = $curStmt->get_result()->fetch_assoc();
            $curStmt->close();

            if (!$curBooking) {
                $conn->rollback();
                $errorMessage = 'Booking not found.';
            } else {
                $conflict = !in_array($newStatus, ['Cancelled', 'Checked-Out'], true)
                    ? find_room_booking_conflict(
                        $conn,
                        (int) $curBooking['room_id'],
                        (string) $curBooking['check_in'],
                        (string) $curBooking['check_out'],
                        $id,
                        true
                    )
                    : null;

                if ($conflict) {
                    $conn->rollback();
                    $errorMessage = sprintf(
                        'Double booking blocked: Room %s is already reserved (%s) from %s to %s (%s).',
                        $curBooking['room_number'],
                        $conflict['booking_code'],
                        $conflict['check_in'],
                        $conflict['check_out'],
                        $conflict['status']
                    );
                } else {
                    $uStmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
                    $uStmt->bind_param('si', $newStatus, $id);
                    $uStmt->execute();
                    $uStmt->close();
                    $conn->commit();
                    $successMessage = "Booking status updated to {$newStatus}.";
                }
            }
        } catch (mysqli_sql_exception $ex) {
            $conn->rollback();
            $errorMessage = 'Failed to update status: ' . $ex->getMessage();
        }
    }
}

$stmt = $conn->prepare(
    "SELECT b.*,
            c.full_name AS customer_name, c.email AS customer_email, c.phone AS customer_phone, c.loyalty_tier,
            r.room_number, r.name AS room_name, r.category, r.bed_type, r.capacity, r.image_file,
            a.full_name AS admin_name, a.role AS admin_role
     FROM bookings b
     JOIN customers c ON c.id = b.customer_id
     JOIN rooms r ON r.id = b.room_id
     JOIN admins a ON a.id = b.admin_id
     WHERE b.id = ?
     LIMIT 1"
);
$stmt->bind_param('i', $id);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    http_response_code(404);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Booking Details</title>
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
        <p style="color:var(--ink-muted);font-size:14px;">This reservation does not exist or has been deleted.</p>
        <a href="bookings_list.php" class="btn btn-primary">Return to booking list</a>
      </section>
    <?php else:
      $d1 = new DateTime($booking['check_in']);
      $d2 = new DateTime($booking['check_out']);
      $nights = max(1, (int) $d1->diff($d2)->days);
      $statusClass = 'status-' . strtolower(str_replace(' ', '-', $booking['status']));
      $payClass = 'status-' . strtolower(str_replace(' ', '-', $booking['payment_status']));
      $imgPath = room_image_url($booking['image_file'] ?? null);
    ?>
      <div class="page-header">
        <div>
          <p class="mono" style="font-size:12px;color:var(--ink-muted);margin:0 0 6px;">
            <?= e($booking['booking_code']) ?> ·
            <span class="<?= e($statusClass) ?>"><?= e($booking['status']) ?></span> ·
            <span class="<?= e($payClass) ?>"><?= e($booking['payment_status']) ?></span>
          </p>
          <h1><?= e($booking['customer_name']) ?></h1>
          <p>Room <?= e($booking['room_number']) ?> — <?= e($booking['room_name']) ?> · <?= $nights ?> night<?= $nights === 1 ? '' : 's' ?></p>
        </div>
        <div class="actions">
          <a href="booking_edit.php?id=<?= (int) $booking['id'] ?>" class="btn btn-primary">Edit booking</a>
          <a href="booking_delete.php?id=<?= (int) $booking['id'] ?>" class="btn btn-danger">Delete</a>
        </div>
      </div>

      <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
      <?php endif; ?>
      <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
      <?php endif; ?>

      <div class="form-layout">
        <section class="panel">
          <h2>Reservation details</h2>
          <p class="panel-sub">Loaded from MySQL using a prepared <code>SELECT</code> query.</p>

          <div class="field-grid">
            <div>
              <p class="kpi-label">Customer</p>
              <p style="margin:4px 0 2px;font-weight:500;">
                <a href="customer_view.php?id=<?= (int) $booking['customer_id'] ?>" style="color:var(--accent);text-decoration:underline;">
                  <?= e($booking['customer_name']) ?>
                </a>
              </p>
              <p style="margin:0;font-size:13px;color:var(--ink-muted);">
                <?= e($booking['customer_email']) ?><br />
                <?= e((string) $booking['customer_phone']) ?> · <?= e($booking['loyalty_tier']) ?>
              </p>
            </div>

            <div>
              <p class="kpi-label">Assigned admin</p>
              <p style="margin:4px 0 2px;font-weight:500;"><?= e($booking['admin_name']) ?></p>
              <p style="margin:0;font-size:13px;color:var(--ink-muted);"><?= e($booking['admin_role']) ?></p>
            </div>

            <div>
              <p class="kpi-label">Check-in date</p>
              <p class="mono" style="margin:4px 0 0;font-size:14px;font-weight:500;"><?= e($booking['check_in']) ?></p>
            </div>

            <div>
              <p class="kpi-label">Check-out date</p>
              <p class="mono" style="margin:4px 0 0;font-size:14px;font-weight:500;"><?= e($booking['check_out']) ?></p>
            </div>

            <div>
              <p class="kpi-label">Room</p>
              <p style="margin:4px 0 0;font-size:14px;font-weight:500;">
                Room <?= e($booking['room_number']) ?> · <?= e($booking['room_name']) ?>
              </p>
              <p style="margin:2px 0 0;font-size:12.5px;color:var(--ink-muted);">
                <?= e($booking['category']) ?> · <?= e($booking['bed_type']) ?> · <?= (int) $booking['guests'] ?> guest<?= (int) $booking['guests'] === 1 ? '' : 's' ?>
              </p>
            </div>

            <div>
              <p class="kpi-label">Created</p>
              <p class="mono" style="margin:4px 0 0;font-size:13px;color:var(--ink-secondary);"><?= e((string) $booking['created_at']) ?></p>
            </div>
          </div>

          <div style="border-top:1px solid var(--border);padding-top:16px;margin-top:12px;">
            <p class="kpi-label">Special requests</p>
            <p style="margin:6px 0 0;font-size:14px;color:var(--ink-secondary);">
              <?= trim((string) $booking['special_requests']) !== '' ? e($booking['special_requests']) : 'No special requests recorded.' ?>
            </p>
          </div>

          <div style="border-top:1px solid var(--border);padding-top:18px;margin-top:20px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
            <span style="font-size:12px;color:var(--ink-muted);margin-right:4px;">Update status:</span>
            <?php foreach ($allowedStatuses as $st):
              if ($st === $booking['status']) continue;
            ?>
              <form method="POST" style="display:inline;">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
                <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>" />
                <input type="hidden" name="new_status" value="<?= e($st) ?>" />
                <button type="submit" class="btn btn-secondary btn-sm">Mark <?= e($st) ?></button>
              </form>
            <?php endforeach; ?>
          </div>
        </section>

        <aside class="panel" style="padding:0;overflow:hidden;">
          <?php if ($imgPath !== null): ?>
            <img src="<?= e($imgPath) ?>" alt="<?= e($booking['room_name']) ?>" style="width:100%;aspect-ratio:16/10;object-fit:cover;display:block;" />
          <?php endif; ?>
          <div style="padding:22px;">
            <p class="mono" style="font-size:12px;color:var(--ink-muted);margin:0 0 14px;">Price breakdown</p>
            <div class="summary-row">
              <span><?= e(money((float) $booking['nightly_rate'])) ?> × <?= $nights ?> night<?= $nights === 1 ? '' : 's' ?></span>
              <span class="mono"><?= e(money((float) $booking['subtotal'])) ?></span>
            </div>
            <div class="summary-row">
              <span>Hospitality tax (12%)</span>
              <span class="mono"><?= e(money((float) $booking['tax_amount'])) ?></span>
            </div>
            <div class="summary-row">
              <span>Housekeeping fee</span>
              <span class="mono"><?= e(money((float) $booking['service_fee'])) ?></span>
            </div>
            <div class="summary-total">
              <span>Total</span>
              <span class="mono"><?= e(money((float) $booking['total_amount'])) ?></span>
            </div>
          </div>
        </aside>
      </div>
    <?php endif; ?>
  </main>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
