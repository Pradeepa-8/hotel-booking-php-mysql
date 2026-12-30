<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$id = (int) ($_GET['id'] ?? $_POST['customer_id'] ?? 0);
$errorMessage = '';

$stmt = $conn->prepare(
    "SELECT c.*, COUNT(b.id) AS booking_count
     FROM customers c
     LEFT JOIN bookings b ON b.customer_id = c.id
     WHERE c.id = ?
     GROUP BY c.id
     LIMIT 1"
);
$stmt->bind_param('i', $id);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id > 0 && isset($_POST['confirm_delete'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid or expired form token. Please reload and try again.';
    } elseif ($customer && (int) $customer['booking_count'] > 0) {
        $errorMessage = 'Cannot delete this customer because they have ' . (int) $customer['booking_count'] . ' linked booking(s). Delete or reassign those bookings first.';
    } else {
        try {
            $delStmt = $conn->prepare("DELETE FROM customers WHERE id = ?");
            $delStmt->bind_param('i', $id);
            $delStmt->execute();
            $deletedName = $customer['full_name'] ?? ('#' . $id);
            $delStmt->close();
            header('Location: customers.php?deleted=' . urlencode($deletedName));
            exit;
        } catch (mysqli_sql_exception $ex) {
            $errorMessage = 'Could not delete customer: ' . $ex->getMessage();
        }
    }
}

if (!$customer) {
    http_response_code(404);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Delete Customer</title>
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

  <main class="container" style="max-width:600px;">
    <section class="panel">
      <?php if (!$customer): ?>
        <h2>Customer not found</h2>
        <p style="color:var(--ink-muted);font-size:14px;">This customer record does not exist.</p>
        <a href="customers.php" class="btn btn-primary">Return to customers</a>
      <?php else: ?>
        <h2>Confirm deletion</h2>
        <p class="panel-sub">Deletes this record only after confirmation via <code>POST</code> and prepared statement.</p>

        <?php if ($errorMessage !== ''): ?>
          <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
        <?php endif; ?>

        <div style="background:var(--canvas);border:1px solid var(--border);border-radius:8px;padding:16px;margin-bottom:20px;font-size:14px;">
          <div class="summary-row"><span>Customer ID</span><strong class="mono">#<?= (int) $customer['id'] ?></strong></div>
          <div class="summary-row"><span>Full name</span><strong><?= e($customer['full_name']) ?></strong></div>
          <div class="summary-row"><span>Email</span><span><?= e($customer['email']) ?></span></div>
          <div class="summary-row"><span>Loyalty tier</span><span><?= e($customer['loyalty_tier']) ?></span></div>
          <div class="summary-row" style="margin-bottom:0;"><span>Linked bookings</span><strong class="mono"><?= (int) $customer['booking_count'] ?></strong></div>
        </div>

        <?php if ((int) $customer['booking_count'] > 0): ?>
          <div class="alert alert-error" style="margin-bottom:18px;">
            This customer has <?= (int) $customer['booking_count'] ?> booking record(s) linked by foreign key. Remove those bookings first to delete this customer.
          </div>
          <div style="display:flex;justify-content:flex-end;gap:10px;">
            <a href="customer_view.php?id=<?= (int) $customer['id'] ?>" class="btn btn-secondary">View bookings</a>
            <a href="customers.php" class="btn btn-primary">Back to customers</a>
          </div>
        <?php else: ?>
          <form method="POST" action="customer_delete.php" style="display:flex;justify-content:flex-end;gap:10px;">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
            <input type="hidden" name="customer_id" value="<?= (int) $customer['id'] ?>" />
            <a href="customers.php" class="btn btn-secondary">Cancel</a>
            <button type="submit" name="confirm_delete" value="1" class="btn btn-danger" style="background:var(--red);color:#fff;border-color:var(--red);">
              Yes, delete customer
            </button>
          </form>
        <?php endif; ?>
      <?php endif; ?>
    </section>
  </main>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
