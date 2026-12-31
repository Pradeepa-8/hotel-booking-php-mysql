<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_login();

$successMessage = '';
if (isset($_GET['deleted']) && $_GET['deleted'] !== '') {
    $successMessage = 'Customer "' . $_GET['deleted'] . '" deleted successfully.';
}

$allowedPerPage = [3, 5, 10, 20];

// Whitelist sort columns to prevent SQL injection
$sortColumns = [
    'id'            => 'c.id',
    'full_name'     => 'c.full_name',
    'email'         => 'c.email',
    'city'          => 'c.city',
    'loyalty_tier'  => 'c.loyalty_tier',
    'booking_count' => 'booking_count',
];

$search = trim((string) ($_GET['q'] ?? ''));

$sortKey = trim((string) ($_GET['sort'] ?? 'id'));
if (!array_key_exists($sortKey, $sortColumns)) {
    $sortKey = 'id';
}

$sortDir = strtolower(trim((string) ($_GET['dir'] ?? 'desc'))) === 'asc' ? 'ASC' : 'DESC';
$orderExpr = $sortColumns[$sortKey] . ' ' . $sortDir . ', c.id DESC';

$perPage = (int) ($_GET['per_page'] ?? 3);
if (!in_array($perPage, $allowedPerPage, true)) {
    $perPage = 3;
}

$page = max(1, (int) ($_GET['page'] ?? 1));

$whereSql = '';
$params = [];
$types = '';

if ($search !== '') {
    $like = '%' . $search . '%';
    $whereSql = ' WHERE (c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.city LIKE ? OR c.country LIKE ? OR c.id_document LIKE ? OR c.loyalty_tier LIKE ?)';
    for ($i = 0; $i < 7; $i++) {
        $params[] = $like;
        $types .= 's';
    }
}

// 1. Count total matching customers
$countStmt = $conn->prepare('SELECT COUNT(*) AS total FROM customers c' . $whereSql);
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
$dataSql = "SELECT c.*, COUNT(b.id) AS booking_count
            FROM customers c
            LEFT JOIN bookings b ON b.customer_id = c.id"
         . $whereSql
         . " GROUP BY c.id ORDER BY {$orderExpr} LIMIT ? OFFSET ?";

$dataParams = $params;
$dataParams[] = $perPage;
$dataParams[] = $offset;
$dataTypes = $types . 'ii';

$stmt = $conn->prepare($dataSql);
$stmt->bind_param($dataTypes, ...$dataParams);
$stmt->execute();
$customers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

function customers_url(array $overrides = []): string
{
    global $search, $sortKey, $sortDir, $perPage, $page;
    $query = array_merge([
        'q'        => $search,
        'sort'     => $sortKey,
        'dir'      => strtolower($sortDir),
        'per_page' => $perPage,
        'page'     => $page,
    ], $overrides);

    if (($query['q'] ?? '') === '') {
        unset($query['q']);
    }
    return 'customers.php?' . http_build_query($query);
}

function render_customers_rows(array $customers): string
{
    ob_start();
    if (empty($customers)) {
        ?>
        <tr>
          <td colspan="9" class="empty-state">
            No customers matched your search.
            <a href="customers.php" style="color:var(--accent);font-weight:500;">Reset search</a>
            ·
            <a href="customer_form.php" style="color:var(--accent);font-weight:500;">Add a customer →</a>
          </td>
        </tr>
        <?php
    } else {
        foreach ($customers as $c) {
            ?>
            <tr>
              <td class="mono" style="color:var(--ink-muted);"><?= (int) $c['id'] ?></td>
              <td style="font-weight:500;white-space:nowrap;"><?= e($c['full_name']) ?></td>
              <td><?= e($c['email']) ?></td>
              <td class="mono" style="font-size:12px;white-space:nowrap;"><?= e((string) $c['phone']) ?></td>
              <td style="white-space:nowrap;"><?= e((string) $c['city']) ?><?= !empty($c['country']) ? ', ' . e((string) $c['country']) : '' ?></td>
              <td class="mono" style="font-size:12px;"><?= e((string) $c['id_document']) ?></td>
              <td><?= e($c['loyalty_tier']) ?></td>
              <td class="mono text-right"><?= (int) $c['booking_count'] ?></td>
              <td class="text-right" style="white-space:nowrap;">
                <div class="actions">
                  <a href="customer_view.php?id=<?= (int) $c['id'] ?>" class="btn btn-secondary btn-sm">View</a>
                  <a href="customer_edit.php?id=<?= (int) $c['id'] ?>" class="btn btn-primary btn-sm">Edit</a>
                  <a href="customer_delete.php?id=<?= (int) $c['id'] ?>" class="btn btn-danger btn-sm">Delete</a>
                </div>
              </td>
            </tr>
            <?php
        }
    }
    return (string) ob_get_clean();
}

function render_customers_pagination(int $page, int $totalPages, int $totalRecords, int $perPage): string
{
    $startItem = $totalRecords === 0 ? 0 : (($page - 1) * $perPage) + 1;
    $endItem = min($totalRecords, $page * $perPage);
    ob_start();
    ?>
    <div>
      Showing <strong class="mono"><?= $startItem ?>–<?= $endItem ?></strong> of <strong class="mono"><?= $totalRecords ?></strong>
      customer<?= $totalRecords === 1 ? '' : 's' ?>
      <span style="margin-left:8px;">(Page <span class="mono"><?= $page ?></span> of <span class="mono"><?= $totalPages ?></span>)</span>
    </div>
    <div class="pagination-links" role="navigation" aria-label="Pagination">
      <a
        href="<?= e(customers_url(['page' => max(1, $page - 1)])) ?>"
        data-page="<?= max(1, $page - 1) ?>"
        class="page-btn <?= $page <= 1 ? 'disabled' : '' ?>"
        aria-disabled="<?= $page <= 1 ? 'true' : 'false' ?>"
      >← Prev</a>

      <?php for ($p = 1; $p <= $totalPages; $p++): ?>
        <a
          href="<?= e(customers_url(['page' => $p])) ?>"
          data-page="<?= $p ?>"
          class="page-btn mono <?= $p === $page ? 'active' : '' ?>"
          <?= $p === $page ? 'aria-current="page"' : '' ?>
        ><?= $p ?></a>
      <?php endfor; ?>

      <a
        href="<?= e(customers_url(['page' => min($totalPages, $page + 1)])) ?>"
        data-page="<?= min($totalPages, $page + 1) ?>"
        class="page-btn <?= $page >= $totalPages ? 'disabled' : '' ?>"
        aria-disabled="<?= $page >= $totalPages ? 'true' : 'false' ?>"
      >Next →</a>
    </div>
    <?php
    return (string) ob_get_clean();
}

// AJAX live endpoint
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'rowsHtml'       => render_customers_rows($customers),
        'paginationHtml' => render_customers_pagination($page, $totalPages, $totalRecords, $perPage),
        'totalRecords'   => $totalRecords,
        'countLabel'     => $totalRecords . ' customer' . ($totalRecords === 1 ? '' : 's'),
        'page'           => $page,
        'totalPages'     => $totalPages,
        'sort'           => $sortKey,
        'dir'            => strtolower($sortDir),
    ]);
    exit;
}

function cust_sort_header(string $colKey, string $label, string $alignClass = ''): string
{
    global $sortKey, $sortDir;
    $isActive = $sortKey === $colKey;
    $nextDir = ($isActive && $sortDir === 'ASC') ? 'desc' : 'asc';
    $arrow = $isActive ? ($sortDir === 'ASC' ? '▲' : '▼') : '↕';
    $thClass = $alignClass !== '' ? ' class="' . e($alignClass) . '"' : '';
    $url = customers_url(['sort' => $colKey, 'dir' => $nextDir, 'page' => 1]);
    return '<th' . $thClass . '>'
         . '<a href="' . e($url) . '" class="sort-link' . ($isActive ? ' active' : '') . '" data-sort="' . e($colKey) . '">'
         . e($label) . ' <span class="sort-arrow" aria-hidden="true">' . $arrow . '</span>'
         . '</a></th>';
}

$currentSortPair = $sortKey . ':' . strtolower($sortDir);
$sortDropdownOptions = [
    'id:desc'            => 'Newest first',
    'id:asc'             => 'Oldest first',
    'full_name:asc'      => 'Name (A–Z)',
    'full_name:desc'     => 'Name (Z–A)',
    'email:asc'          => 'Email (A–Z)',
    'city:asc'           => 'City (A–Z)',
    'loyalty_tier:asc'   => 'Tier (A–Z)',
    'booking_count:desc' => 'Bookings (Most)',
    'booking_count:asc'  => 'Bookings (Least)',
];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Grandview House — Customers</title>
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

  <main class="container">
    <div class="page-header">
      <div>
        <h1>Customers</h1>
        <p>Live search, sorting, pagination, and full CRUD from the <code>customers</code> table.</p>
      </div>
      <div style="display:flex;align-items:center;gap:12px;">
        <span id="recordCount" class="mono" style="font-size:13px;color:var(--ink-muted);"><?= $totalRecords ?> customer<?= $totalRecords === 1 ? '' : 's' ?></span>
        <a href="customer_form.php" class="btn btn-primary btn-sm">Add customer</a>
      </div>
    </div>

    <?php if ($successMessage !== ''): ?>
      <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
    <?php endif; ?>

    <form method="GET" action="customers.php" id="filterForm" class="list-toolbar">
      <input type="hidden" name="sort" id="sortInput" value="<?= e($sortKey) ?>" />
      <input type="hidden" name="dir" id="dirInput" value="<?= e(strtolower($sortDir)) ?>" />

      <div class="search-box">
        <input
          type="text"
          name="q"
          id="liveSearch"
          value="<?= e($search) ?>"
          placeholder="Live search name, email, phone, city, tier, ID..."
          autocomplete="off"
          aria-label="Live search customers"
        />
        <span id="searchStatus" class="search-status"></span>
      </div>

      <div class="toolbar-controls">
        <label class="toolbar-select" for="sortSelect">
          Sort
          <select id="sortSelect" aria-label="Sort customers">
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
        <a href="customers.php" id="resetBtn" class="btn btn-secondary btn-sm">Reset</a>
      </div>
    </form>

    <div class="table-wrap" id="tableWrap">
      <table>
        <thead>
          <tr>
            <?= cust_sort_header('id', 'ID') ?>
            <?= cust_sort_header('full_name', 'Full name') ?>
            <?= cust_sort_header('email', 'Email') ?>
            <th>Phone</th>
            <?= cust_sort_header('city', 'Location') ?>
            <th>ID Document</th>
            <?= cust_sort_header('loyalty_tier', 'Tier') ?>
            <?= cust_sort_header('booking_count', 'Bookings', 'text-right') ?>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody id="customersBody">
          <?= render_customers_rows($customers) ?>
        </tbody>
      </table>
    </div>

    <div class="pagination-bar" id="paginationBar">
      <?= render_customers_pagination($page, $totalPages, $totalRecords, $perPage) ?>
    </div>
  </main>

  <script>
    (function () {
      const state = {
        q: <?= json_encode($search) ?>,
        sort: <?= json_encode($sortKey) ?>,
        dir: <?= json_encode(strtolower($sortDir)) ?>,
        per_page: <?= (int) $perPage ?>,
        page: <?= (int) $page ?>
      };

      const form = document.getElementById('filterForm');
      const searchInput = document.getElementById('liveSearch');
      const searchStatus = document.getElementById('searchStatus');
      const sortInput = document.getElementById('sortInput');
      const dirInput = document.getElementById('dirInput');
      const sortSelect = document.getElementById('sortSelect');
      const perPageSelect = document.getElementById('perPageSelect');
      const resetBtn = document.getElementById('resetBtn');
      const tableWrap = document.getElementById('tableWrap');
      const tbody = document.getElementById('customersBody');
      const paginationBar = document.getElementById('paginationBar');
      const recordCount = document.getElementById('recordCount');

      let debounceTimer = null;
      let activeController = null;

      function buildParams(includeAjax) {
        const params = new URLSearchParams();
        if (state.q !== '') params.set('q', state.q);
        params.set('sort', state.sort);
        params.set('dir', state.dir);
        params.set('per_page', String(state.per_page));
        params.set('page', String(state.page));
        if (includeAjax) params.set('ajax', '1');
        return params;
      }

      function syncControls() {
        sortInput.value = state.sort;
        dirInput.value = state.dir;
        perPageSelect.value = String(state.per_page);

        const pair = state.sort + ':' + state.dir;
        if (Array.from(sortSelect.options).some(o => o.value === pair)) {
          sortSelect.value = pair;
        }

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

        const url = 'customers.php?' + buildParams(true).toString();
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
            window.history.replaceState({}, '', 'customers.php?' + buildParams(false).toString());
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

      searchInput.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(function () {
          state.q = searchInput.value.trim();
          state.page = 1;
          fetchData();
        }, 200);
      });

      form.addEventListener('submit', function (e) {
        e.preventDefault();
        clearTimeout(debounceTimer);
        state.q = searchInput.value.trim();
        state.page = 1;
        fetchData();
      });

      sortSelect.addEventListener('change', function () {
        const parts = sortSelect.value.split(':');
        state.sort = parts[0] || 'id';
        state.dir = parts[1] || 'desc';
        state.page = 1;
        fetchData();
      });

      document.querySelectorAll('th a.sort-link').forEach(link => {
        link.addEventListener('click', function (e) {
          e.preventDefault();
          const col = link.dataset.sort;
          if (state.sort === col) {
            state.dir = state.dir === 'asc' ? 'desc' : 'asc';
          } else {
            state.sort = col;
            state.dir = (col === 'booking_count' || col === 'id') ? 'desc' : 'asc';
          }
          state.page = 1;
          fetchData();
        });
      });

      perPageSelect.addEventListener('change', function () {
        state.per_page = parseInt(perPageSelect.value, 10) || 3;
        state.page = 1;
        fetchData();
      });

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

      resetBtn.addEventListener('click', function (e) {
        e.preventDefault();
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
