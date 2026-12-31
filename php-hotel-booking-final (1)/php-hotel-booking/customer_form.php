<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$successMessage = '';
$errorMessage = '';
$allowedTiers = ['Standard', 'Silver', 'Gold', 'Platinum'];

$form = [
    'full_name' => '',
    'email' => '',
    'phone' => '',
    'city' => '',
    'country' => '',
    'id_document' => '',
    'loyalty_tier' => 'Standard',
    'notes' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($form) as $k) {
        $form[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $form['email'] = strtolower($form['email']);

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid or expired form token. Please reload and try again.';
    } elseif ($form['full_name'] === '' || !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errorMessage = 'Please provide a valid full name and email address.';
    } elseif (!in_array($form['loyalty_tier'], $allowedTiers, true)) {
        $errorMessage = 'Invalid loyalty tier selected.';
    } else {
        try {
            $stmt = $conn->prepare(
                "INSERT INTO customers (full_name, email, phone, city, country, id_document, loyalty_tier, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param(
                'ssssssss',
                $form['full_name'],
                $form['email'],
                $form['phone'],
                $form['city'],
                $form['country'],
                $form['id_document'],
                $form['loyalty_tier'],
                $form['notes']
            );
            $stmt->execute();
            $stmt->close();

            $successMessage = "Customer \"{$form['full_name']}\" added successfully to MySQL.";
            $form = [
                'full_name' => '',
                'email' => '',
                'phone' => '',
                'city' => '',
                'country' => '',
                'id_document' => '',
                'loyalty_tier' => 'Standard',
                'notes' => '',
            ];
        } catch (mysqli_sql_exception $ex) {
            if ($ex->getCode() === 1062) {
                $errorMessage = 'A customer with this email address already exists.';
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
  <title>Grandview House — Add Customer</title>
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
    <div class="page-header">
      <div>
        <h1>Add customer</h1>
        <p>Inserts a new guest into the <code>customers</code> table using prepared statements.</p>
      </div>
    </div>

    <?php if ($successMessage !== ''): ?>
      <div class="alert alert-success" role="status">
        <span><strong>Success:</strong> <?= e($successMessage) ?></span>
        <a href="customers.php" class="btn btn-primary btn-sm">View customers</a>
      </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
      <div class="alert alert-error" role="alert">
        <span><strong>Error:</strong> <?= e($errorMessage) ?></span>
      </div>
    <?php endif; ?>

    <section class="panel">
      <form method="POST" action="customer_form.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>" />
        <div class="field-grid">
          <div class="field">
            <label for="full_name">Full name *</label>
            <input type="text" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" required placeholder="e.g. Karthik Sundaram" />
          </div>
          <div class="field">
            <label for="email">Email *</label>
            <input type="email" id="email" name="email" value="<?= e($form['email']) ?>" required placeholder="karthik@example.com" />
          </div>
          <div class="field">
            <label for="phone">Phone</label>
            <input type="tel" id="phone" name="phone" value="<?= e($form['phone']) ?>" placeholder="+91 98765 01010" />
          </div>
          <div class="field">
            <label for="id_document">ID / Passport document</label>
            <input class="mono" type="text" id="id_document" name="id_document" value="<?= e($form['id_document']) ?>" placeholder="DEMO-ID-1009" />
          </div>
          <div class="field">
            <label for="city">City</label>
            <input type="text" id="city" name="city" value="<?= e($form['city']) ?>" placeholder="Coimbatore" />
          </div>
          <div class="field">
            <label for="country">Country</label>
            <input type="text" id="country" name="country" value="<?= e($form['country']) ?>" placeholder="India" />
          </div>
        </div>

        <div class="field">
          <label for="loyalty_tier">Loyalty tier</label>
          <select id="loyalty_tier" name="loyalty_tier">
            <?php foreach ($allowedTiers as $tier): ?>
              <option value="<?= e($tier) ?>" <?= $form['loyalty_tier'] === $tier ? 'selected' : '' ?>><?= e($tier) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="field">
          <label for="notes">Preferences &amp; notes</label>
          <textarea id="notes" name="notes" rows="3" placeholder="Room preferences, arrival notes..."><?= e($form['notes']) ?></textarea>
        </div>

        <div style="display:flex;justify-content:flex-end;gap:10px;padding-top:14px;border-top:1px solid var(--border);">
          <a href="customers.php" class="btn btn-secondary">Cancel</a>
          <button type="submit" class="btn btn-primary">Save customer</button>
        </div>
      </form>
    </section>
  </main>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
