<?php
require_once __DIR__ . '/db.php';

$successMessage = '';
if (isset($_GET['deleted']) && $_GET['deleted'] !== '') {
    $successMessage = 'Customer "' . $_GET['deleted'] . '" deleted successfully.';
}

$search = trim((string) ($_GET['q'] ?? ''));

if ($search !== '') {
    $like = '%' . $search . '%';
    $stmt = $conn->prepare(
        "SELECT c.*, COUNT(b.id) AS booking_count
         FROM customers c
         LEFT JOIN bookings b ON b.customer_id = c.id
         WHERE c.full_name LIKE ? OR c.email LIKE ? OR c.city LIKE ? OR c.id_document LIKE ?
         GROUP BY c.id
         ORDER BY c.id DESC"
    );
    $stmt->bind_param('ssss', $like, $like, $like, $like);
    $stmt->execute();
    $customers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} else {
    $customers = $conn->query(
        "SELECT c.*, COUNT(b.id) AS booking_count
         FROM customers c
         LEFT JOIN bookings b ON b.customer_id = c.id
         GROUP BY c.id
         ORDER BY c.id DESC"
    )->fetch_all(MYSQLI_ASSOC);
}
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
  <link rel="stylesheet" href="style.css" />
</head>
<body>
  <header class="topbar">
    <div class="topbar-inner">
      <a class="brand" href="index.php">Grandview House</a>
      <nav class="nav" aria-label="Primary navigation">
        <a href="index.php">Rooms</a>
        <a href="booking_form.php">Book</a>
        <a href="bookings_list.php">Bookings</a>
        <a href="customers.php" class="active">Customers</a>
        <a href="tables.php">DB Tables</a>
      </nav>
      <a href="customer_form.php" class="btn btn-primary">Add customer</a>
    </div>
  </header>

  <main class="container">
    <div class="page-header">
      <div>
        <h1>Customers</h1>
        <p>Guest directory module from the <code>customers</code> table with full View, Edit, and Delete CRUD.</p>
      </div>
      <span class="mono" style="font-size:13px;color:var(--ink-muted);"><?= count($customers) ?> customer<?= count($customers) === 1 ? '' : 's' ?></span>
    </div>

    <?php if ($successMessage !== ''): ?>
      <div class="alert alert-success" role="status"><?= e($successMessage) ?></div>
    <?php endif; ?>

    <form method="GET" action="customers.php" style="display:flex;gap:10px;max-width:520px;margin-bottom:18px;">
      <input
        type="text"
        name="q"
        value="<?= e($search) ?>"
        placeholder="Search by name, email, city, or ID document..."
        style="flex:1;padding:10px 12px;font-size:14px;border:1px solid var(--border);border-radius:8px;background:var(--surface);"
      />
      <button type="submit" class="btn btn-secondary">Search</button>
      <?php if ($search !== ''): ?>
        <a href="customers.php" class="btn btn-secondary">Clear</a>
      <?php endif; ?>
    </form>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Full name</th>
            <th>Email</th>
            <th>Phone</th>
            <th>Location</th>
            <th>ID Document</th>
            <th>Tier</th>
            <th class="text-right">Bookings</th>
            <th class="text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($customers)): ?>
            <tr>
              <td colspan="9" class="empty-state">
                No customers found. <a href="customer_form.php" style="color:var(--accent);font-weight:500;">Add a customer →</a>
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($customers as $c): ?>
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
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </main>
</body>
</html>
