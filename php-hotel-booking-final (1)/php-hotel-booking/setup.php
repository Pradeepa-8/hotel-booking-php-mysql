<?php
/**
 * Grandview House — One-Click Database Setup (for XAMPP / MySQL)
 * Open http://localhost/php-hotel-booking/setup.php in your browser once.
 * Automatically creates `hotel_booking` database, all 4 tables, and dummy data.
 */

declare(strict_types=1);

$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_port = 3307;

$status = '';
$error = '';
$ran = false;

if (isset($_POST['run_setup']) || isset($_GET['auto'])) {
    $ran = true;
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $sqlFile = __DIR__ . '/database.sql';
        if (!file_exists($sqlFile)) {
            throw new RuntimeException('database.sql file not found in this folder.');
        }
        $sql = file_get_contents($sqlFile);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('database.sql is empty or unreadable.');
        }

        // Connect to MySQL server without selecting a DB yet
        $server = new mysqli($db_host, $db_user, $db_pass, '', $db_port);
        $server->set_charset('utf8mb4');

        $server->multi_query($sql);
        do {
            if ($result = $server->store_result()) {
                $result->free();
            }
        } while ($server->more_results() && $server->next_result());

        $server->close();
        $status = 'Database `hotel_booking` with tables (admins, rooms, customers, bookings) and dummy data is ready!';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Database Setup</title>
  <link rel="stylesheet" href="style.css?v=3" />
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="index.php">Grandview House</a>
      <nav class="nav">
        <a href="setup.php" class="active">Setup</a>
        <a href="index.php">Rooms</a>
        <a href="room_upload.php">Upload Photo</a>
        <a href="booking_form.php">Book</a>
        <a href="bookings_list.php">Bookings</a>
        <a href="customers.php">Customers</a>
      </nav>
    </div>
  </header>

  <main class="container" style="max-width:680px;">
    <section class="panel">
      <h2>One-Click Database Setup</h2>
      <p class="panel-sub">Creates the <code>hotel_booking</code> database, 4 tables, and dummy records in phpMyAdmin automatically.</p>

      <?php if ($status !== ''): ?>
        <div class="alert alert-success" role="status">
          <span><strong>Done!</strong> <?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:10px;">
          <a href="setup_admin.php" class="btn btn-primary">Next: Set up Admin Login</a>
          <a href="login.php" class="btn btn-secondary">Go to Login</a>
          <a href="tables.php" class="btn btn-secondary">View 4 Tables</a>
        </div>
      <?php elseif ($error !== ''): ?>
        <div class="alert alert-error" role="alert">
          <span><strong>Error:</strong> <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?><br />Make sure <strong>MySQL</strong> is started in XAMPP Control Panel.</span>
        </div>
        <form method="POST">
          <button type="submit" name="run_setup" class="btn btn-primary">Try again</button>
        </form>
      <?php else: ?>
        <p style="font-size:14px;color:var(--ink-secondary);margin:0 0 20px;">
          Before clicking, make sure <strong>Apache</strong> and <strong>MySQL</strong> are running (green) in XAMPP Control Panel.
        </p>
        <form method="POST">
          <button type="submit" name="run_setup" class="btn btn-primary">Create database &amp; tables now</button>
        </form>
      <?php endif; ?>

      <div style="margin-top:24px;padding-top:16px;border-top:1px solid var(--border);font-size:13px;color:var(--ink-muted);">
        <strong>Deploying to InfinityFree?</strong> Do not run this local setup script on shared hosting.
        Instead, import <code>database_infinityfree.sql</code> in phpMyAdmin, copy <code>config.example.php</code>
        to <code>config.local.php</code> with your hosting database details, and open <code>setup_admin.php</code> once.
      </div>
    </section>
  </main>
</body>
</html>
