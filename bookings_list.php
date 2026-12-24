<?php
require_once __DIR__ . '/db.php';

$successMessage = '';
$errorMessage = '';

$allowedStatuses = ['Pending', 'Confirmed', 'Checked-In', 'Checked-Out', 'Cancelled'];

// Handle status update or delete via POST with prepared statements
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $bookingId = (int) ($_POST['booking_id'] ?? 0);

    if ($bookingId <= 0) {
        $errorMessage = 'Invalid booking ID.';
    } elseif ($action === 'update_status') {
        $newStatus = trim((string) ($_POST['new_status'] ?? ''));
        if (!in_array($newStatus, $allowedStatuses, true)) {
            $errorMessage = 'Invalid booking status.';
        } else {
            try {
                $stmt = $conn->prepare("UPDATE bookings SET status = ? WHERE id = ?");
                $stmt->bind_param('si', $newStatus, $bookingId);
                $stmt->execute();
                $stmt->close();
                $successMessage = "Booking status updated to {$newStatus}.";
            } catch (mysqli_sql_exception $ex) {
                $errorMessage = 'Failed to update status: ' . $ex->getMessage();
            }
        }
    } elseif ($action === 'delete') {
        try {
            $stmt = $conn->prepare("DELETE FROM bookings WHERE id = ?");
            $stmt->bind_param('i', $bookingId);
            $stmt->execute();
            $stmt->close();
            $successMessage = 'Booking deleted from MySQL.';
        } catch (mysqli_sql_exception $ex) {
            $errorMessage = 'Failed to delete booking: ' . $ex->getMessage();
        }
    }
}

// Optional status filter
$filter = trim((string) ($_GET['status'] ?? 'All'));
if ($filter !== 'All' && !in_array($filter, $allowedStatuses, true)) {
    $filter = 'All';
}

$sql = "SELECT
            b.*,
            c.full_name AS customer_name,
            c.email AS customer_email,
            r.room_number,
            r.name AS room_name,
            a.full_name AS admin_name
        FROM bookings b
        JOIN customers c ON c.id = b.customer_id
        JOIN rooms r ON r.id = b.room_id
        JOIN admins a ON a.id = b.admin_id";

if ($filter !== 'All') {
    $sql .= " WHERE b.status = ? ORDER BY b.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('s', $filter);
    $stmt->execute();
    $bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $sql .= " ORDER BY b.id DESC";
    $bookings = $conn->query($sql)->fetch_all(MYSQLI_ASSOC);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Booking List</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Fraunces:opsz,wght@9..144,500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="style.css" />
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="index.php">Grandview House</a>
      <nav class="nav" aria-label="Primary navigation">
        <a href="index.php">Room cards</a>
        <a href="booking_form.php">Booking form</a>
        <a href="bookings_list.php" class="active">Booking list</a>
        <a href="tables.php">DB Tables</a>
      </nav>
      <a href="booking_form.php" class="btn btn-primary">New booking</a>
    </div>
  </header>

  <main class="container">
    <div class="page-header">
      <div>
        <h1>Booking list</h1>
        <p>Saved reservations fetched from MySQL using <code>JOIN</code> across bookings, customers, rooms, and admins.</p>
      </div>
      <span class="mono" style="font-size:13px;color:var(--ink-muted);"><?= count($bookings) ?> record<?= count($bookings) === 1 ? '' : 's' ?></span>
    </div>

    <?php if ($successMessage !== ''): ?>
      <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
      <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <div class="tabs" role="tablist" aria-label="Filter bookings by status">
      <?php foreach (array_merge(['All'], $allowedStatuses) as $tab): ?>
        <a href="bookings_list.php?status=<?= urlencode($tab) ?>" class="<?= $filter === $tab ? 'active' : '' ?>">
          <?= e($tab) ?>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Code</th>
            <th>Customer</th>
            <th>Room</th>
            <th>Dates</th>
            <th class="text-right">Nights</th>
            <th class="text-right">Total</th>
            <th>Status</th>
            <th>Payment</th>
            <th>Admin</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($bookings)): ?>
            <tr>
              <td colspan="10" class="empty-state">
                No bookings found for this filter.
                <a href="booking_form.php" style="color:var(--accent);font-weight:500;">Create a booking →</a>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($bookings as $b):
              $d1 = new DateTime($b['check_in']);
              $d2 = new DateTime($b['check_out']);
              $nights = max(1, (int) $d1->diff($d2)->days);
              $statusClass = 'status-' . strtolower(str_replace(' ', '-', $b['status']));
              $payClass = 'status-' . strtolower(str_replace(' ', '-', $b['payment_status']));
            ?>
              <tr>
                <td class="mono" style="font-weight:500;white-space:nowrap;"><?= e($b['booking_code']) ?></td>
                <td>
                  <div style="font-weight:500;"><?= e($b['customer_name']) ?></div>
                  <div style="font-size:12px;color:var(--ink-muted);"><?= e($b['customer_email']) ?></div>
                </td>
                <td style="white-space:nowrap;">
                  <span class="mono"><?= e($b['room_number']) ?></span> · <?= e($b['room_name']) ?>
                </td>
                <td class="mono" style="font-size:12px;white-space:nowrap;">
                  <?= e($b['check_in']) ?> → <?= e($b['check_out']) ?>
                </td>
                <td class="mono text-right"><?= $nights ?></td>
                <td class="mono text-right" style="font-weight:500;"><?= e(money((float) $b['total_amount'])) ?></td>
                <td><span class="<?= e($statusClass) ?>"><?= e($b['status']) ?></span></td>
                <td><span class="<?= e($payClass) ?>"><?= e($b['payment_status']) ?></span></td>
                <td style="font-size:12px;color:var(--ink-secondary);white-space:nowrap;"><?= e($b['admin_name']) ?></td>
                <td class="text-right" style="white-space:nowrap;">
                  <div class="actions">
                    <?php if ($b['status'] === 'Pending'): ?>
                      <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="update_status" />
                        <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>" />
                        <input type="hidden" name="new_status" value="Confirmed" />
                        <button type="submit" class="btn btn-primary btn-sm">Confirm</button>
                      </form>
                    <?php elseif ($b['status'] === 'Confirmed'): ?>
                      <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="update_status" />
                        <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>" />
                        <input type="hidden" name="new_status" value="Checked-In" />
                        <button type="submit" class="btn btn-primary btn-sm">Check in</button>
                      </form>
                    <?php elseif ($b['status'] === 'Checked-In'): ?>
                      <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="update_status" />
                        <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>" />
                        <input type="hidden" name="new_status" value="Checked-Out" />
                        <button type="submit" class="btn btn-secondary btn-sm">Check out</button>
                      </form>
                    <?php endif; ?>

                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete booking <?= e($b['booking_code']) ?>?');">
                      <input type="hidden" name="action" value="delete" />
                      <input type="hidden" name="booking_id" value="<?= (int) $b['id'] ?>" />
                      <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</body>
</html>
