<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$tab = $_GET['tab'] ?? 'admins';
$allowed = ['admins', 'rooms', 'customers', 'bookings'];
if (!in_array($tab, $allowed, true)) {
    $tab = 'admins';
}

$counts = [];
foreach ($allowed as $tbl) {
    $counts[$tbl] = (int) ($conn->query("SELECT COUNT(*) AS cnt FROM `{$tbl}`")->fetch_assoc()['cnt'] ?? 0);
}

$rows = [];
if ($tab === 'admins') {
    $hasAuthCols = admins_auth_columns_exist($conn);
    $cols = $hasAuthCols
        ? 'id, full_name, username, email, phone, role, department, status, created_at'
        : 'id, full_name, email, phone, role, department, status, created_at';
    $rows = $conn->query("SELECT {$cols} FROM admins ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
} elseif ($tab === 'rooms') {
    $rows = $conn->query("SELECT id, room_number, name, category, floor, area_sqm, capacity, bed_type, nightly_rate, status FROM rooms ORDER BY room_number ASC")->fetch_all(MYSQLI_ASSOC);
} elseif ($tab === 'customers') {
    $rows = $conn->query("SELECT id, full_name, email, phone, city, country, id_document, loyalty_tier, created_at FROM customers ORDER BY id ASC")->fetch_all(MYSQLI_ASSOC);
} else {
    $rows = $conn->query("SELECT id, booking_code, customer_id, room_id, admin_id, check_in, check_out, guests, total_amount, status, payment_status FROM bookings ORDER BY id DESC")->fetch_all(MYSQLI_ASSOC);
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Database Tables</title>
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
        <a href="customers.php">Customers</a>
        <a href="tables.php" class="active">DB Tables</a>
      </nav>
      <?= render_user_nav() ?>
    </div>
  </header>

  <main class="container">
    <div class="page-header">
      <div>
        <h1>Database tables</h1>
        <p>Live rows from <code>hotel_booking</code> in MySQL: Admins, Rooms, Customers, and Bookings.</p>
      </div>
    </div>

    <div class="tabs">
      <?php foreach ($allowed as $tbl): ?>
        <a href="tables.php?tab=<?= e($tbl) ?>" class="<?= $tab === $tbl ? 'active' : '' ?>">
          <?= e(ucfirst($tbl)) ?> <span class="mono" style="color:var(--ink-muted);margin-left:4px;"><?= $counts[$tbl] ?></span>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="table-wrap">
      <table>
        <?php if (!empty($rows)): ?>
          <thead>
            <tr>
              <?php foreach (array_keys($rows[0]) as $col): ?>
                <th><?= e($col) ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $row): ?>
              <tr>
                <?php foreach ($row as $col => $val): ?>
                  <td class="<?= in_array($col, ['id', 'room_number', 'floor', 'area_sqm', 'capacity', 'nightly_rate', 'booking_code', 'customer_id', 'room_id', 'admin_id', 'check_in', 'check_out', 'guests', 'total_amount', 'id_document', 'phone'], true) ? 'mono' : '' ?>">
                    <?php if ($col === 'status' || $col === 'payment_status'): ?>
                      <span class="status-<?= e(strtolower(str_replace(' ', '-', (string) $val))) ?>"><?= e((string) $val) ?></span>
                    <?php elseif ($col === 'nightly_rate' || $col === 'total_amount'): ?>
                      <?= e(money((float) $val)) ?>
                    <?php else: ?>
                      <?= e((string) $val) ?>
                    <?php endif; ?>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        <?php else: ?>
          <tbody>
            <tr><td class="empty-state">No records found in <code><?= e($tab) ?></code>.</td></tr>
          </tbody>
        <?php endif; ?>
      </table>
    </div>
  </main>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
