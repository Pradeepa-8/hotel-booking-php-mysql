<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$successMessage = '';
$errorMessage = '';

if (isset($_GET['deleted']) && $_GET['deleted'] !== '') {
    $successMessage = 'Booking ' . $_GET['deleted'] . ' was deleted permanently from MySQL.';
}

$allowedStatuses = ['Pending', 'Confirmed', 'Checked-In', 'Checked-Out', 'Cancelled'];
$allowedPerPage = [3, 5, 10, 20];

// Whitelist sort columns to prevent SQL injection
$sortColumns = [
    'id'             => 'b.id',
    'booking_code'   => 'b.booking_code',
    'customer_name'  => 'c.full_name',
    'room_number'    => 'r.room_number',
    'check_in'       => 'b.check_in',
    'total_amount'   => 'b.total_amount',
    'status'         => 'b.status',
    'payment_status' => 'b.payment_status',
];

// Read & sanitize query parameters
$filter = trim((string) ($_GET['status'] ?? 'All'));
if ($filter !== 'All' && !in_array($filter, $allowedStatuses, true)) {
    $filter = 'All';
}

$search = trim((string) ($_GET['q'] ?? ''));

$sortKey = trim((string) ($_GET['sort'] ?? 'id'));
if (!array_key_exists($sortKey, $sortColumns)) {
    $sortKey = 'id';
}

$sortDir = strtolower(trim((string) ($_GET['dir'] ?? 'desc'))) === 'asc' ? 'ASC' : 'DESC';
$orderExpr = $sortColumns[$sortKey] . ' ' . $sortDir . ', b.id DESC';

$perPage = (int) ($_GET['per_page'] ?? 3);
if (!in_array($perPage, $allowedPerPage, true)) {
    $perPage = 3;
}

$page = max(1, (int) ($_GET['page'] ?? 1));

// Build WHERE clause with prepared statement parameters
$whereParts = [];
$params = [];
$types = '';

if ($filter !== 'All') {
    $whereParts[] = 'b.status = ?';
    $params[] = $filter;
    $types .= 's';
}

if ($search !== '') {
    $like = '%' . $search . '%';
    $whereParts[] = '(b.booking_code LIKE ? OR c.full_name LIKE ? OR c.email LIKE ? OR r.room_number LIKE ? OR r.name LIKE ? OR a.full_name LIKE ? OR b.status LIKE ? OR b.payment_status LIKE ?)';
    for ($i = 0; $i < 8; $i++) {
        $params[] = $like;
        $types .= 's';
    }
}

$whereSql = empty($whereParts) ? '' : (' WHERE ' . implode(' AND ', $whereParts));

$baseFromSql = " FROM bookings b
                 JOIN customers c ON c.id = b.customer_id
                 JOIN rooms r ON r.id = b.room_id
                 JOIN admins a ON a.id = b.admin_id";

// 1. Count total matching records
$countSql = 'SELECT COUNT(*) AS total' . $baseFromSql . $whereSql;
$countStmt = $conn->prepare($countSql);
if ($types !== '') {
    $countStmt->bind_param($types, ...$params);
}
$countStmt->execute();
$totalRecords = (int) $countStmt->get_result()->fetch_assoc()['total'];
$countStmt->close();

$totalPages = max(1, (int) ceil($totalRecords / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

// 2. Fetch current page rows
$dataSql = "SELECT
                b.*,
                c.full_name AS customer_name,
                c.email AS customer_email,
                r.room_number,
                r.name AS room_name,
                a.full_name AS admin_name"
         . $baseFromSql
         . $whereSql
         . " ORDER BY {$orderExpr} LIMIT ? OFFSET ?";

$dataParams = $params;
$dataParams[] = $perPage;
$dataParams[] = $offset;
$dataTypes = $types . 'ii';

$stmt = $conn->prepare($dataSql);
$stmt->bind_param($dataTypes, ...$dataParams);
$stmt->execute();
$bookings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/**
 * Helper to build clean URL query strings preserving state.
 */
function bookings_url(array $overrides = []): string
{
    global $filter, $search, $sortKey, $sortDir, $perPage, $page;
    $query = array_merge([
        'status'   => $filter,
        'q'        => $search,
        'sort'     => $sortKey,
        'dir'      => strtolower($sortDir),
        'per_page' => $perPage,
        'page'     => $page,
    ], $overrides);

    if (($query['q'] ?? '') === '') {
        unset($query['q']);
    }
    return 'bookings_list.php?' . http_build_query($query);
}

/**
 * Render table rows HTML (reused for both full page and AJAX live updates).
 */
function render_bookings_rows(array $bookings): string
{
    ob_start();
    if (empty($bookings)) {
        ?>
        <tr>
          <td colspan="10" class="empty-state">
            No bookings matched your search or filter.
            <a href="bookings_list.php" style="color:var(--accent);font-weight:500;">Reset filters</a>
            ·
            <a href="booking_form.php" style="color:var(--accent);font-weight:500;">Create a booking →</a>
          </td>
        </tr>
        <?php
    } else {
        foreach ($bookings as $b) {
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
                  <a href="booking_view.php?id=<?= (int) $b['id'] ?>" class="btn btn-secondary btn-sm">View</a>
                  <a href="booking_edit.php?id=<?= (int) $b['id'] ?>" class="btn btn-primary btn-sm">Edit</a>
                  <a href="booking_delete.php?id=<?= (int) $b['id'] ?>" class="btn btn-danger btn-sm">Delete</a>
                </div>
              </td>
            </tr>
            <?php
        }
    }
    return (string) ob_get_clean();
}

/**
 * Render pagination bar HTML.
 */
function render_bookings_pagination(int $page, int $totalPages, int $totalRecords, int $perPage): string
{
    $startItem = $totalRecords === 0 ? 0 : (($page - 1) * $perPage) + 1;
    $endItem = min($totalRecords, $page * $perPage);
    ob_start();
    ?>
    <div>
      Showing <strong class="mono"><?= $startItem ?>–<?= $endItem ?></strong> of <strong class="mono"><?= $totalRecords ?></strong>
      record<?= $totalRecords === 1 ? '' : 's' ?>
      <span style="margin-left:8px;">(Page <span class="mono"><?= $page ?></span> of <span class="mono"><?= $totalPages ?></span>)</span>
    </div>
    <div class="pagination-links" role="navigation" aria-label="Pagination">
      <a
        href="<?= e(bookings_url(['page' => max(1, $page - 1)])) ?>"
        data-page="<?= max(1, $page - 1) ?>"
        class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>"
        aria-disabled="<?= $page <= 1 ? 'true' : 'false' ?>"
      >← Prev</a>

      <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <a
          href="<?= e(bookings_url(['page' => $p])) ?>"
          data-page="<?= $p ?>"
          class="page-btn mono <?= $p === $page ? 'active' : '' ?>"
          <?= $p === $page ? 'aria-current="page"' : '' ?>
        ><?= $p ?></a>
      <?php endfor; ?>

      <a
        href="<?= e(bookings_url(['page' => min($totalPages, $page + 1)])) ?>"
        data-page="<?= min($totalPages, $page + 1) ?>"
        class="page-btn <?= $page >= $totalPages ? 'disabled' : '' ?>"
        aria-disabled="<?= $page >= $totalPages ? 'true' : 'false' ?>"
      >Next →</a>
    </div>
    <?php
    return (string) ob_get_clean();
}

// AJAX live endpoint (returns JSON with rows + pagination + meta)
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'rowsHtml'       => render_bookings_rows($bookings),
        'paginationHtml' => render_bookings_pagination($page, $totalPages, $totalRecords, $perPage),
        'totalRecords'   => $totalRecords,
        'countLabel'     => $totalRecords . ' record' . ($totalRecords === 1 ? '' : 's'),
        'page'           => $page,
        'totalPages'     => $totalPages,
        'sort'           => $sortKey,
        'dir'            => strtolower($sortDir),
    ]);
    exit;
}

/**
 * Helper to render sortable header link.
 */
function sort_header(string $colKey, string $label, string $alignClass = ''): string
{
    global $sortKey, $sortDir;
    $isActive = $sortKey === $colKey;
    $nextDir = ($isActive && $sortDir === 'ASC') ? 'desc' : 'asc';
    $arrow = $isActive ? ($sortDir === 'ASC' ? '▲' : '▼') : '↕';
    $thClass = $alignClass !== '' ? ' class="' . e($alignClass) . '"' : '';
    $url = bookings_url(['sort' => $colKey, 'dir' => $nextDir, 'page' => 1]);
    return '<th' . $thClass . '>'
         . '<a href="' . e($url) . '" class="sort-link' . ($isActive ? ' active' : '') . '" data-sort="' . e($colKey) . '">'
         . e($label) . ' <span class="sort-arrow" aria-hidden="true">' . $arrow . '</span>'
         . '</a></th>';
}

$currentSortPair = $sortKey . ':' . strtolower($sortDir);
$sortDropdownOptions = [
    'id:desc'             => 'Newest first',
    'id:asc'              => 'Oldest first',
    'booking_code:asc'    => 'Code (A–Z)',
    'booking_code:desc'   => 'Code (Z–A)',
    'customer_name:asc'   => 'Customer (A–Z)',
    'customer_name:desc'  => 'Customer (Z–A)',
    'room_number:asc'     => 'Room # (Low–High)',
    'check_in:asc'        => 'Check-in (Earliest)',
    'check_in:desc'       => 'Check-in (Latest)',
    'total_amount:desc'   => 'Total (High–Low)',
    'total_amount:asc'    => 'Total (Low–High)',
    'status:asc'          => 'Status (A–Z)',
    'payment_status:asc'  => 'Payment (A–Z)',
];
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

  <main class="container">
    <div class="page-header">
      <div>
        <h1>Booking list</h1>
        <p>Live search, sorting, pagination, and full CRUD on reservations stored in MySQL.</p>
      </div>
      <div style="display:flex;align-items:center;gap:12px;">
        <span id="recordCount" class="mono" style="font-size:13px;color:var(--ink-muted);"><?= $totalRecords ?> record<?= $totalRecords === 1 ? '' : 's' ?></span>
        <a href="booking_form.php" class="btn btn-primary btn-sm">New booking</a>
      </div>
    </div>

    <?php if ($successMessage !== ''): ?>
      <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
      <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <div class="tabs" id="statusTabs" role="tablist" aria-label="Filter bookings by status">
      <?php foreach (array_merge(['All'], $allowedStatuses) as $tab): ?>
        <a
          href="<?= e(bookings_url(['status' => $tab, 'page' => 1])) ?>"
          data-status="<?= e($tab) ?>"
          class="<?= $filter === $tab ? 'active' : '' ?>"
        >
          <?= e($tab) ?>
        </a>
      <?php endforeach; ?>
    </div>

    <form method="GET" action="bookings_list.php" id="filterForm" class="list-toolbar">
      <input type="hidden" name="status" id="statusInput" value="<?= e($filter) ?>" />
      <input type="hidden" name="sort" id="sortInput" value="<?= e($sortKey) ?>" />
      <input type="hidden" name="dir" id="dirInput" value="<?= e(strtolower($sortDir)) ?>" />

      <div class="search-box">
        <input
          type="text"
          name="q"
          id="liveSearch"
          value="<?= e($search) ?>"
          placeholder="Live search code, customer, email, room, status..."
          autocomplete="off"
          aria-label="Live search bookings"
        />
        <span id="searchStatus" class="search-status"></span>
      </div>

      <div class="toolbar-controls">
        <label class="toolbar-select" for="sortSelect">
          Sort
          <select id="sortSelect" aria-label="Sort bookings">
            <?php foreach ($sortDropdownOptions as $val => $label): ?>
              <option value="<?= e($val) ?>" <?= $currentSortPair === $val ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="toolbar-select" for="perPageSelect">
          Per page
          <select name="per_page" id="perPageSelect" aria-label="Rows per page">
            <?php foreach ($allowedPerPage as $opt): ?>
              <option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <button type="submit" class="btn btn-secondary btn-sm">Apply</button>
        <a href="bookings_list.php" id="resetBtn" class="btn btn-secondary btn-sm">Reset</a>
      </div>
    </form>

    <div class="table-wrap" id="tableWrap">
      <table>
        <thead>
          <tr>
            <?= sort_header('booking_code', 'Code') ?>
            <?= sort_header('customer_name', 'Customer') ?>
            <?= sort_header('room_number', 'Room') ?>
            <?= sort_header('check_in', 'Dates') ?>
            <th class="text-right">Nights</th>
            <?= sort_header('total_amount', 'Total', 'text-right') ?>
            <?= sort_header('status', 'Status') ?>
            <?= sort_header('payment_status', 'Payment') ?>
            <th>Admin</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody id="bookingsBody">
          <?= render_bookings_rows($bookings) ?>
        </tbody>
      </table>
    </div>

    <div class="pagination-bar" id="paginationBar">
      <?= render_bookings_pagination($page, $totalPages, $totalRecords, $perPage) ?>
    </div>
  </main>

  <script>
    (function () {
      const state = {
        status: <?= json_encode($filter) ?>,
        q: <?= json_encode($search) ?>,
        sort: <?= json_encode($sortKey) ?>,
        dir: <?= json_encode(strtolower($sortDir)) ?>,
        per_page: <?= (int) $perPage ?>,
        page: <?= (int) $page ?>
      };

      const form = document.getElementById('filterForm');
      const searchInput = document.getElementById('liveSearch');
      const searchStatus = document.getElementById('searchStatus');
      const statusInput = document.getElementById('statusInput');
      const sortInput = document.getElementById('sortInput');
      const dirInput = document.getElementById('dirInput');
      const sortSelect = document.getElementById('sortSelect');
      const perPageSelect = document.getElementById('perPageSelect');
      const resetBtn = document.getElementById('resetBtn');
      const statusTabs = document.getElementById('statusTabs');
      const tableWrap = document.getElementById('tableWrap');
      const tbody = document.getElementById('bookingsBody');
      const paginationBar = document.getElementById('paginationBar');
      const recordCount = document.getElementById('recordCount');

      let debounceTimer = null;
      let activeController = null;

      function buildParams(includeAjax) {
        const params = new URLSearchParams();
        params.set('status', state.status);
        if (state.q !== '') params.set('q', state.q);
        params.set('sort', state.sort);
        params.set('dir', state.dir);
        params.set('per_page', String(state.per_page));
        params.set('page', String(state.page));
        if (includeAjax) params.set('ajax', '1');
        return params;
      }

      function syncControls() {
        statusInput.value = state.status;
        sortInput.value = state.sort;
        dirInput.value = state.dir;
        perPageSelect.value = String(state.per_page);

        const pair = state.sort + ':' + state.dir;
        if (Array.from(sortSelect.options).some(o => o.value === pair)) {
          sortSelect.value = pair;
        }

        statusTabs.querySelectorAll('a[data-status]').forEach(a => {
          a.classList.toggle('active', a.dataset.status === state.status);
        });

        document.querySelectorAll('th a.sort-link').forEach(a => {
          const isActive = a.dataset.sort === state.sort;
          a.classList.toggle('active', isActive);
          const arrow = a.querySelector('.sort-arrow');
          if (arrow) arrow.textContent = isActive ? (state.dir === 'asc' ? '▲' : '▼') : '↕';
        });
      }

      function fetchData() {
        if (activeController) activeController.abort();
        activeController = new AbortController();

        tableWrap.classList.add('table-loading');
        searchStatus.textContent = '...';

        const url = 'bookings_list.php?' + buildParams(true).toString();
        fetch(url, { signal: activeController.signal, headers: { 'Accept': 'application/json' } })
          .then(res => {
            if (res.status === 401) {
              window.location.href = 'login.php';
              return null;
            }
            if (!res.ok) throw new Error('Request failed');
            return res.json();
          })
          .then(data => {
            if (!data) return;
            tbody.innerHTML = data.rowsHtml;
            paginationBar.innerHTML = data.paginationHtml;
            recordCount.textContent = data.countLabel;
            state.page = data.page;
            syncControls();
            window.history.replaceState({}, '', 'bookings_list.php?' + buildParams(false).toString());
            searchStatus.textContent = '';
          })
          .catch(err => {
            if (err.name !== 'AbortError') {
              searchStatus.textContent = '!';
            }
          })
          .finally(() => {
            tableWrap.classList.remove('table-loading');
          });
      }

      // Live search (debounced 200ms)
      searchInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () {
          state.q = searchInput.value.trim();
          state.page = 1;
          fetchData();
        }, 200);
      });

      // Prevent full reload on form submit
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearTimeout(debounceTimer);
        state.q = searchInput.value.trim();
        state.page = 1;
        fetchData();
      });

      // Status tabs
      statusTabs.addEventListener('click', function (e) {
        const link = e.target.closest('a[data-status]');
        if (!link) return;
        e.preventDefault();
        state.status = link.dataset.status;
        state.page = 1;
        fetchData();
      });

      // Sort dropdown
      sortSelect.addEventListener('change', function () {
        const parts = sortSelect.value.split(':');
        state.sort = parts[0] || 'id';
        state.dir = parts[1] || 'desc';
        state.page = 1;
        fetchData();
      });

      // Clickable table column headers
      document.querySelectorAll('th a.sort-link').forEach(link => {
        link.addEventListener('click', function (e) {
          e.preventDefault();
          const col = link.dataset.sort;
          if (state.sort === col) {
            state.dir = state.dir === 'asc' ? 'desc' : 'asc';
          } else {
            state.sort = col;
            state.dir = (col === 'total_amount' || col === 'id') ? 'desc' : 'asc';
          }
          state.page = 1;
          fetchData();
        });
      });

      // Per-page selector
      perPageSelect.addEventListener('change', function () {
        state.per_page = parseInt(perPageSelect.value, 10) || 3;
        state.page = 1;
        fetchData();
      });

      // Pagination links (event delegation)
      paginationBar.addEventListener('click', function (e) {
        const link = e.target.closest('a[data-page]');
        if (!link || link.classList.contains('disabled')) return;
        e.preventDefault();
        const nextPage = parseInt(link.dataset.page, 10);
        if (!isNaN(nextPage) && nextPage !== state.page) {
          state.page = nextPage;
          fetchData();
        }
      });

      // Reset button
      resetBtn.addEventListener('click', function (e) {
        e.preventDefault();
        state.status = 'All';
        state.q = '';
        state.sort = 'id';
        state.dir = 'desc';
        state.per_page = 3;
        state.page = 1;
        searchInput.value = '';
        fetchData();
      });
    })();
  </script>
  <?php require __DIR__ . '/footer.php'; ?>
</body>
</html>
