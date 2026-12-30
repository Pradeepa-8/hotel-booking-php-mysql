<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();
$stmt->close();

$bookings = [];
if ($customer) {
    $bStmt = $conn->prepare(
        "SELECT b.id, b.booking_code, b.check_in, b.check_out, b.total_amount, b.status, b.payment_status,
                r.room_number, r.name AS room_name
         FROM bookings b
         JOIN rooms r ON r.id = b.room_id
         WHERE b.customer_id = ?
         ORDER BY b.id DESC"
    );
    $bStmt->bind_param('i', $id);
    $bStmt->execute();
    $bookings = $bStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $bStmt->close();
} else {
    http_response_code(404);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Customer Details</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Fraunces:opsz,wght@9..144,500&family=IBM+Plex+Mono:wght@400;500&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="style.css?v=2" />
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="index.php">Grandview House</a>
      <nav class="nav" aria-label="Primary navigation">
        <a href="index.php">Rooms</a>
        <a href="room_upload.php">Upload Photo</a>
        <a href="booking_form.php">Book</a>
        <a href="bookings_list.php">Bookings</a>
        <a href="customers.php" class="active">Customers</a>
        <a href="tables.php">DB Tables</a>
      </nav>
      <?= render_user_nav() ?>
    </div>
  </header>

  <main class="container">
    <?php if (!$customer): ?>
      <section class="panel" style="max-width:600px;margin:0 auto;text-align:center;">
        <h2>Customer not found</h2>
        <p style="color:var(--ink-muted);font-size:14px;">This customer record does not exist.</p>
        <a href="customers.php" class="btn btn-primary">Return to customers</a>
      </section>
    <?php else: ?>
      <div class="page-header">
        <div>
          <p class="mono" style="font-size:12px;color:var(--ink-muted);margin:0 0 6px;">
            Customer #<?= (int) $customer['id'] ?> · <?= e($customer['loyalty_tier']) ?> tier
          </p>
          <h1><?= e($customer['full_name']) ?></h1>
          <p><?= e($customer['email']) ?> · <?= e((string) $customer['phone']) ?></p>
        </div>
        <div class="actions">
          <a href="customer_edit.php?id=<?= (int) $customer['id'] ?>" class="btn btn-primary">Edit customer</a>
          <a href="customer_delete.php?id=<?= (int) $customer['id'] ?>" class="btn btn-danger">Delete</a>
        </div>
      </div>

      <section class="panel" style="margin-bottom:24px;">
        <h2>Guest profile</h2>
        <p class="panel-sub">Details stored in the <code>customers</code> table.</p>
        <div class="field-grid-3">
          <div>
            <p class="kpi-label">Email</p>
            <p style="margin:4px 0 0;font-weight:500;"><?= e($customer['email']) ?></p>
          </div>
          <div>
            <p class="kpi-label">Phone</p>
            <p class="mono" style="margin:4px 0 0;"><?= e((string) $customer['phone']) ?></p>
          </div>
          <div>
            <p class="kpi-label">Location</p>
            <p style="margin:4px 0 0;"><?= e((string) $customer['city']) ?><?= !empty($customer['country']) ? ', ' . e((string) $customer['country']) : '' ?></p>
          </div>
          <div>
            <p class="kpi-label">ID / Passport document</p>
            <p class="mono" style="margin:4px 0 0;"><?= e((string) $customer['id_document']) ?></p>
          </div>
          <div>
            <p class="kpi-label">Loyalty tier</p>
            <p style="margin:4px 0 0;font-weight:500;"><?= e($customer['loyalty_tier']) ?></p>
          </div>
          <div>
            <p class="kpi-label">Member since</p>
            <p class="mono" style="margin:4px 0 0;font-size:13px;color:var(--ink-secondary);"><?= e((string) $customer['created_at']) ?></p>
          </div>
        </div>
        <div style="border-top:1px solid var(--border);margin-top:16px;padding-top:14px;">
          <p class="kpi-label">Preferences &amp; notes</p>
          <p style="margin:4px 0 0;font-size:14px;color:var(--ink-secondary);">
            <?= trim((string) $customer['notes']) !== '' ? e($customer['notes']) : 'No guest notes recorded.' ?>
          </p>
        </div>
      </section>

      <h2 style="font-size:20px;margin:0 0 14px;">Booking history (<?= count($bookings) ?>)</h2>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Code</th>
              <th>Room</th>
              <th>Dates</th>
              <th class="text-right">Total</th>
              <th>Status</th>
              <th>Payment</th>
              <th class="text-right">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($bookings)): ?>
              <tr><td colspan="7" class="empty-state">No bookings recorded for this customer yet.</td></tr>
            <?php else: ?>
              <?php foreach ($bookings as $b): ?>
                <tr>
                  <td class="mono" style="font-weight:500;"><?= e($b['booking_code']) ?></td>
                  <td><span class="mono"><?= e($b['room_number']) ?></span> · <?= e($b['room_name']) ?></td>
                  <td class="mono" style="font-size:12px;"><?= e($b['check_in']) ?> → <?= e($b['check_out']) ?></td>
                  <td class="mono text-right"><?= e(money((float) $b['total_amount'])) ?></td>
                  <td><span class="status-<?= e(strtolower(str_replace(' ', '-', $b['status']))) ?>"><?= e($b['status']) ?></span></td>
                  <td><span class="status-<?= e(strtolower(str_replace(' ', '-', $b['payment_status']))) ?>"><?= e($b['payment_status']) ?></span></td>
                  <td class="text-right">
                    <a href="booking_view.php?id=<?= (int) $b['id'] ?>" class="btn btn-secondary btn-sm">View</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </main>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
