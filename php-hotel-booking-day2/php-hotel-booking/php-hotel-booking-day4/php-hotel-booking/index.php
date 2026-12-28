<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

// KPI totals from MySQL
$totalRooms = (int) ($conn->query("SELECT COUNT(*) AS cnt FROM rooms")->fetch_assoc()['cnt'] ?? 0);
$availableRooms = (int) ($conn->query("SELECT COUNT(*) AS cnt FROM rooms WHERE status = 'Available'")->fetch_assoc()['cnt'] ?? 0);
$activeBookings = (int) ($conn->query("SELECT COUNT(*) AS cnt FROM bookings WHERE status IN ('Confirmed', 'Checked-In')")->fetch_assoc()['cnt'] ?? 0);
$bookedRevenue = (float) ($conn->query("SELECT COALESCE(SUM(total_amount), 0) AS total FROM bookings WHERE status <> 'Cancelled'")->fetch_assoc()['total'] ?? 0);

// Fetch all rooms
$roomsResult = $conn->query("SELECT * FROM rooms ORDER BY room_number ASC");
$rooms = $roomsResult->fetch_all(MYSQLI_ASSOC);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Rooms</title>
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
        <a href="index.php" class="active">Rooms</a>
        <a href="booking_form.php">Book</a>
        <a href="bookings_list.php">Bookings</a>
        <a href="customers.php">Customers</a>
        <a href="tables.php">DB Tables</a>
      </nav>
      <?= render_user_nav() ?>
    </div>
  </header>

  <main class="container">
    <div class="page-header">
      <div>
        <h1>Room cards</h1>
        <p>Live inventory loaded from the MySQL <code>rooms</code> table.</p>
      </div>
      <a href="booking_form.php" class="btn btn-primary">New booking</a>
    </div>

    <section class="kpi-strip" aria-label="Property summary">
      <div class="kpi-item">
        <p class="kpi-label">Total rooms</p>
        <p class="kpi-value mono"><?= $totalRooms ?></p>
        <p class="kpi-sub">In rooms table</p>
      </div>
      <div class="kpi-item">
        <p class="kpi-label">Available now</p>
        <p class="kpi-value mono" style="color: var(--green);"><?= $availableRooms ?></p>
        <p class="kpi-sub">Ready for check-in</p>
      </div>
      <div class="kpi-item">
        <p class="kpi-label">Active stays</p>
        <p class="kpi-value mono"><?= $activeBookings ?></p>
        <p class="kpi-sub">Confirmed &amp; checked-in</p>
      </div>
      <div class="kpi-item">
        <p class="kpi-label">Booked revenue</p>
        <p class="kpi-value mono"><?= e(money($bookedRevenue)) ?></p>
        <p class="kpi-sub">Excluding cancelled</p>
      </div>
    </section>

    <section class="room-grid" aria-label="Rooms catalog">
      <?php foreach ($rooms as $room):
        $statusClass = 'status-' . strtolower(str_replace(' ', '-', $room['status']));
        $imgPath = 'images/' . basename((string) $room['image_file']);
      ?>
        <article class="room-card">
          <?php if (!empty($room['image_file']) && file_exists(__DIR__ . '/' . $imgPath)): ?>
            <img src="<?= e($imgPath) ?>" alt="<?= e($room['name']) ?> — Room <?= e($room['room_number']) ?>" />
          <?php else: ?>
            <div style="aspect-ratio:4/3;display:flex;align-items:center;justify-content:center;background:#edf0f3;color:#64748b;font-size:13px;" class="mono">
              Room <?= e($room['room_number']) ?>
            </div>
          <?php endif; ?>

          <div class="room-card-body">
            <div class="room-meta">
              <span>
                <span class="mono">Room <?= e($room['room_number']) ?></span> ·
                <?= e($room['category']) ?> · Floor <?= (int) $room['floor'] ?>
              </span>
              <span class="<?= e($statusClass) ?>"><?= e($room['status']) ?></span>
            </div>

            <h3><?= e($room['name']) ?></h3>
            <p class="room-desc"><?= e($room['description']) ?></p>

            <div class="room-specs">
              <?= e($room['bed_type']) ?> · Up to <?= (int) $room['capacity'] ?> guests · <?= (int) $room['area_sqm'] ?> m²
            </div>
            <p class="room-amenities"><?= e($room['amenities']) ?></p>

            <div class="room-footer">
              <div class="room-price mono">
                <?= e(money((float) $room['nightly_rate'])) ?> <span>/ night</span>
              </div>
              <a href="booking_form.php?room_id=<?= (int) $room['id'] ?>" class="btn btn-primary btn-sm">
                Book room
              </a>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </section>
  </main>
</body>
</html>
