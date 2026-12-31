<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$successMessage = '';
$errorMessage = '';
$allowedTiers = ['Standard', 'Silver', 'Gold', 'Platinum'];

$stmt = $conn->prepare("SELECT * FROM customers WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $id);
$stmt->execute();
$customer = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$customer) {
    http_response_code(404);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim((string) ($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $city = trim((string) ($_POST['city'] ?? ''));
    $country = trim((string) ($_POST['country'] ?? ''));
    $idDocument = trim((string) ($_POST['id_document'] ?? ''));
    $loyaltyTier = trim((string) ($_POST['loyalty_tier'] ?? 'Standard'));
    $notes = trim((string) ($_POST['notes'] ?? ''));

    $customer['full_name'] = $fullName;
    $customer['email'] = $email;
    $customer['phone'] = $phone;
    $customer['city'] = $city;
    $customer['country'] = $country;
    $customer['id_document'] = $idDocument;
    $customer['loyalty_tier'] = $loyaltyTier;
    $customer['notes'] = $notes;

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid or expired form token. Please reload and try again.';
    } elseif ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please provide a valid full name and email address.';
    } elseif (!in_array($loyaltyTier, $allowedTiers, true)) {
        $errorMessage = 'Invalid loyalty tier selected.';
    } else {
        try {
            $uStmt = $conn->prepare(
                "UPDATE customers
                 SET full_name = ?, email = ?, phone = ?, city = ?, country = ?, id_document = ?, loyalty_tier = ?, notes = ?
                 WHERE id = ?"
            );
            $uStmt->bind_param(
                'ssssssssi',
                $fullName,
                $email,
                $phone,
                $city,
                $country,
                $idDocument,
                $loyaltyTier,
                $notes,
                $id
            );
            $uStmt->execute();
            $uStmt->close();
            $successMessage = "Customer \"{$fullName}\" updated successfully.";
        } catch (mysqli_sql_exception $ex) {
            if ($ex->getCode() === 1062) {
                $errorMessage = 'Another customer already uses this email address.';
            } else {
                $errorMessage = 'Database error: ' . $ex->getMessage();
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
  <title>Grandview House — Edit Customer</title>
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
        <a href="bookings_list.php">Bookings</a>
        <a href="customers.php" class="active">Customers</a>
        <a href="tables.php">DB Tables</a>
      </nav>
      <?= render_user_nav() ?>
    </div>
  </header>

  <main class="container" style="max-width:740px;">
    <?php if (!$customer): ?>
      <section class="panel" style="text-align:center;">
        <h2>Customer not found</h2>
        <p style="color:var(--ink-muted);font-size:14px;">This customer record does not exist.</p>
        <a href="customers.php" class="btn btn-primary">Return to customers</a>
      </section>
    <?php else: ?>
      <div class="page-header">
        <div>
          <h1>Edit customer <span class="mono" style="font-size:20px;color:var(--ink-muted);">#<?= (int) $customer['id'] ?></span></h1>
          <p>Pre-filled with current values from MySQL. Updates via prepared <code>UPDATE</code> statement.</p>
        </div>
      </div>

      <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success" role="status">
          <span><strong>Success:</strong> <?= e($successMessage) ?></span>
          <a href="customers.php" class="btn btn-primary btn-sm">Back to list</a>
        </div>
      <?php endif; ?>

      <?php if ($errorMessage !== ''): ?>
        <div class="alert alert-error" role="alert">
          <span><strong>Error:</strong> <?= e($errorMessage) ?></span>
        </div>
      <?php endif; ?>

      <section class="panel">
        <form method="POST" action="customer_edit.php?id=<?= (int) $customer['id'] ?>">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
          <input type="hidden" name="id" value="<?= (int) $customer['id'] ?>" />
          <div class="field-grid">
            <div class="field">
              <label for="full_name">Full name *</label>
              <input type="text" id="full_name" name="full_name" value="<?= e($customer['full_name']) ?>" required />
            </div>
            <div class="field">
              <label for="email">Email *</label>
              <input type="email" id="email" name="email" value="<?= e($customer['email']) ?>" required />
            </div>
            <div class="field">
              <label for="phone">Phone</label>
              <input type="tel" id="phone" name="phone" value="<?= e((string) $customer['phone']) ?>" />
            </div>
            <div class="field">
              <label for="id_document">ID / Passport document</label>
              <input class="mono" type="text" id="id_document" name="id_document" value="<?= e((string) $customer['id_document']) ?>" />
            </div>
            <div class="field">
              <label for="city">City</label>
              <input type="text" id="city" name="city" value="<?= e((string) $customer['city']) ?>" />
            </div>
            <div class="field">
              <label for="country">Country</label>
              <input type="text" id="country" name="country" value="<?= e((string) $customer['country']) ?>" />
            </div>
          </div>

          <div class="field">
            <label for="loyalty_tier">Loyalty tier</label>
            <select id="loyalty_tier" name="loyalty_tier">
              <?php foreach ($allowedTiers as $tier): ?>
                <option value="<?= e($tier) ?>" <?= $customer['loyalty_tier'] === $tier ? 'selected' : '' ?>><?= e($tier) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="field">
            <label for="notes">Preferences &amp; notes</label>
            <textarea id="notes" name="notes" rows="3"><?= e((string) $customer['notes']) ?></textarea>
          </div>

          <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:14px;border-top:1px solid var(--border);">
            <a href="customers.php" class="btn btn-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save changes</button>
          </div>
        </form>
      </section>
    <?php endif; ?>
  </main>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
