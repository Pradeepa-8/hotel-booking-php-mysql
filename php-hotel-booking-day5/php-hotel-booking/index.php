<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

// KPI totals from MySQL
$totalRooms = (int) ($conn->query("SELECT COUNT(*) AS cnt FROM rooms")->fetch_assoc()['cnt'] ?? 0);
$availableRooms = (int) ($conn->query("SELECT COUNT(*) AS cnt FROM rooms WHERE status = 'Available'")->fetch_assoc()['cnt'] ?? 0);
$activeBookings = (int) ($conn->query("SELECT COUNT(*) AS cnt FROM bookings WHERE status IN ('Confirmed', 'Checked-In')")->fetch_assoc()['cnt'] ?? 0);
$bookedRevenue = (float) ($conn->query("SELECT COALESCE(SUM(total_amount), 0) AS total FROM bookings WHERE status <> 'Cancelled'")->fetch_assoc()['total'] ?? 0);

// Optional initial filter/search query params (supports bookmarkable URLs + progressive enhancement)
$allowedCategories = ['Standard', 'Deluxe', 'Executive', 'Suite', 'Penthouse'];
$search = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['category'] ?? 'All'));
if ($category !== 'All' && !in_array($category, $allowedCategories, true)) {
    $category = 'All';
}

$whereParts = [];
$params = [];
$types = '';
if ($category !== 'All') {
    $whereParts[] = 'category = ?';
    $params[] = $category;
    $types .= 's';
}
if ($search !== '') {
    $like = '%' . $search . '%';
    $whereParts[] = '(room_number LIKE ? OR name LIKE ? OR category LIKE ? OR bed_type LIKE ? OR amenities LIKE ? OR description LIKE ? OR status LIKE ?)';
    for ($i = 0; $i < 7; $i++) {
        $params[] = $like;
        $types .= 's';
    }
}
$whereSql = empty($whereParts) ? '' : (' WHERE ' . implode(' AND ', $whereParts));

$roomsStmt = $conn->prepare("SELECT * FROM rooms" . $whereSql . " ORDER BY room_number ASC");
if ($types !== '') {
    $roomsStmt->bind_param($types, ...$params);
}
$roomsStmt->execute();
$rooms = $roomsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$roomsStmt->close();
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
        <a href="room_upload.php">Upload Photo</a>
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
        <p>Live search without reload (<code>fetch</code> + <code>search.php</code>) and room photo uploads.</p>
      </div>
      <div class="actions">
        <a href="room_upload.php" class="btn btn-secondary btn-sm">Upload photo</a>
        <a href="booking_form.php" class="btn btn-primary btn-sm">New booking</a>
      </div>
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

    <form method="GET" action="index.php" id="roomSearchForm" class="list-toolbar">
      <div class="search-box">
        <input
          type="text"
          name="q"
          id="roomLiveSearch"
          value="<?= e($search) ?>"
          placeholder="Search rooms by name, number, bed, amenity, or status..."
          autocomplete="off"
          aria-label="Live search rooms"
        />
        <span id="roomSearchStatus" class="search-status"></span>
      </div>

      <div class="toolbar-controls">
        <label class="toolbar-select" for="roomCategorySelect">
          Category
          <select name="category" id="roomCategorySelect" aria-label="Filter rooms by category">
            <option value="All" <?= $category === 'All' ? 'selected' : '' ?>>All</option>
            <?php foreach ($allowedCategories as $cat): ?>
              <option value="<?= e($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <span id="roomCountLabel" class="mono" style="font-size:12.5px;color:var(--ink-muted);">
          <?= count($rooms) ?> room<?= count($rooms) === 1 ? '' : 's' ?> shown
        </span>
        <a href="index.php" id="resetRoomsBtn" class="btn btn-secondary btn-sm">Reset</a>
      </div>
    </form>

    <section class="room-grid" id="roomGrid" aria-label="Rooms catalog">
      <?= render_room_cards_html($rooms) ?>
    </section>
  </main>

  <script>
    (function () {
      const form = document.getElementById('roomSearchForm');
      const searchInput = document.getElementById('roomLiveSearch');
      const categorySelect = document.getElementById('roomCategorySelect');
      const searchStatus = document.getElementById('roomSearchStatus');
      const countLabel = document.getElementById('roomCountLabel');
      const resetBtn = document.getElementById('resetRoomsBtn');
      const roomGrid = document.getElementById('roomGrid');

      let debounceTimer = null;
      let activeController = null;

      function runRoomSearch() {
        if (activeController) activeController.abort();
        activeController = new AbortController();

        const q = searchInput.value.trim();
        const cat = categorySelect.value || 'All';

        const apiParams = new URLSearchParams({ type: 'rooms', category: cat });
        if (q !== '') apiParams.set('q', q);

        const urlParams = new URLSearchParams();
        if (cat !== 'All') urlParams.set('category', cat);
        if (q !== '') urlParams.set('q', q);

        roomGrid.classList.add('table-loading');
        searchStatus.textContent = '...';

        fetch('search.php?' + apiParams.toString(), {
          signal: activeController.signal,
          headers: { 'Accept': 'application/json' }
        })
          .then(res => {
            if (res.status === 401) {
              window.location.href = 'login.php';
              return null;
            }
            if (!res.ok) throw new Error('Search request failed');
            return res.json();
          })
          .then(data => {
            if (!data) return;
            roomGrid.innerHTML = data.html;
            countLabel.textContent = data.countLabel;
            const qs = urlParams.toString();
            window.history.replaceState({}, '', qs ? ('index.php?' + qs) : 'index.php');
            searchStatus.textContent = '';
          })
          .catch(err => {
            if (err.name !== 'AbortError') {
              searchStatus.textContent = '!';
            }
          })
          .finally(() => {
            roomGrid.classList.remove('table-loading');
          });
      }

      searchInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(runRoomSearch, 200);
      });

      categorySelect.addEventListener('change', runRoomSearch);

      form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearTimeout(debounceTimer);
        runRoomSearch();
      });

      function resetAll(e) {
        e.preventDefault();
        searchInput.value = '';
        categorySelect.value = 'All';
        runRoomSearch();
      }

      resetBtn.addEventListener('click', resetAll);

      roomGrid.addEventListener('click', function (e) {
        const link = e.target.closest('a[data-reset-rooms]');
        if (link) resetAll(e);
      });
    })();
  </script>
</body>
</html>

