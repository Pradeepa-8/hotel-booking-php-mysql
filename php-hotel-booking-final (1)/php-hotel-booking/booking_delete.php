<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$id = (int) ($_GET['id'] ?? $_POST['booking_id'] ?? 0);
$errorMessage = '';

// Fetch booking summary for confirmation screen (never deletes on GET)
$stmt = $conn->prepare(
    "SELECT b.id, b.booking_code, b.check_in, b.check_out, b.total_amount, b.status,
            c.full_name AS customer_name,
            r.room_number, r.name AS room_name
     FROM bookings b
     JOIN customers c ON c.id = b.customer_id
     JOIN rooms r ON r.id = b.room_id
     WHERE b.id = ?
     LIMIT 1"
);
$stmt->bind_param('i', $id);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Perform DELETE strictly on confirmed POST using prepared statement
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0 && isset($_POST['confirm_delete'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid or expired form token. Please reload and try again.';
    } else {
        try {
            $delStmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
            $delStmt->bind_param('i', $id);
            $delStmt->execute();
            $deletedCode = $booking['booking_code'] ?? ('#' . $id);
            $delStmt->close();
            header('Location: bookings_list.php?deleted=' . urlencode($deletedCode));
            exit;
        } catch (mysqli_sql_exception $ex) {
            $errorMessage = 'Could not delete booking: ' . $ex->getMessage();
        }
    }
}

if (!$booking) {
    http_response_code(404);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Confirm Delete</title>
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

  <main class="container" style="max-width:600px;">
    <section class="panel">
      <?php if (!$booking): ?>
        <h2>Booking not found</h2>
        <p style="color:var(--ink-muted);font-size:14px;">This reservation does not exist or has already been removed.</p>
        <a href="bookings_list.php" class="btn btn-primary">Back to booking list</a>
      <?php else: ?>
        <h2>Confirm deletion</h2>
        <p class="panel-sub">This permanently deletes the record from MySQL using a <code>POST</code> request and prepared statement.</p>

        <?php if ($errorMessage !== ''): ?>
          <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
        <?php endif; ?>

        <div style="background:var(--canvas);border:1px solid var(--border);border-radius:8px;padding:16px;margin-bottom:22px;font-size:14px;">
          <div class="summary-row"><span>Booking code</span><strong class="mono"><?= e($booking['booking_code']) ?></strong></div>
          <div class="summary-row"><span>Customer</span><strong><?= e($booking['customer_name']) ?></strong></div>
          <div class="summary-row"><span>Room</span><span>Room <?= e($booking['room_number']) ?> · <?= e($booking['room_name']) ?></span></div>
          <div class="summary-row"><span>Dates</span><span class="mono"><?= e($booking['check_in']) ?> → <?= e($booking['check_out']) ?></span></div>
          <div class="summary-row" style="margin-bottom:0;"><span>Total</span><strong class="mono"><?= e(money((float) $booking['total_amount'])) ?></strong></div>
        </div>

        <form method="POST" action="booking_delete.php" style="display:flex;justify-content:flex-end;gap:10px;">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
          <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>" />
          <a href="bookings_list.php" class="btn btn-secondary">Cancel</a>
          <button type="submit" name="confirm_delete" value="1" class="btn btn-danger" style="background:var(--red);color:#fff;border-color:var(--red);">
            Yes, delete booking
          </button>
        </form>
      <?php endif; ?>
    </section>
  </main>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
