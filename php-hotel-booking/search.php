<?php
/**
 * Grandview House — Protected Live Search Endpoint (JavaScript fetch + PHP)
 * Returns JSON results without page reload. Protected by auth.php (401 JSON if unauthenticated).
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

// Protect search endpoint with session login check
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode([
        'error'    => 'Please sign in to search records.',
        'redirect' => 'login.php',
    ]);
    exit;
}

$allowedTypes = ['rooms', 'bookings', 'customers'];
$type = strtolower(trim((string) ($_GET['type'] ?? 'rooms')));
if (!in_array($type, $allowedTypes, true)) {
    $type = 'rooms';
}

$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) > 100) {
    $q = mb_substr($q, 0, 100);
}

$like = '%' . $q . '%';

if ($type === 'rooms') {
    $allowedCategories = ['Standard', 'Deluxe', 'Executive', 'Suite', 'Penthouse'];
    $allowedStatuses = ['Available', 'Occupied', 'Cleaning', 'Maintenance'];

    $category = trim((string) ($_GET['category'] ?? 'All'));
    if ($category !== 'All' && !in_array($category, $allowedCategories, true)) {
        $category = 'All';
    }

    $status = trim((string) ($_GET['status'] ?? 'All'));
    if ($status !== 'All' && !in_array($status, $allowedStatuses, true)) {
        $status = 'All';
    }

    $whereParts = [];
    $params = [];
    $types = '';

    if ($category !== 'All') {
        $whereParts[] = 'category = ?';
        $params[] = $category;
        $types .= 's';
    }

    if ($status !== 'All') {
        $whereParts[] = 'status = ?';
        $params[] = $status;
        $types .= 's';
    }

    if ($q !== '') {
        $whereParts[] = '(room_number LIKE ? OR name LIKE ? OR category LIKE ? OR bed_type LIKE ? OR amenities LIKE ? OR description LIKE ? OR status LIKE ?)';
        for ($i = 0; $i < 7; $i++) {
            $params[] = $like;
            $types .= 's';
        }
    }

    $whereSql = empty($whereParts) ? '' : (' WHERE ' . implode(' AND ', $whereParts));
    $sql = "SELECT id, room_number, name, category, floor, area_sqm, capacity, bed_type, nightly_rate, status, image_file, amenities, description
            FROM rooms" . $whereSql . " ORDER BY room_number ASC";

    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rooms = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $count = count($rooms);
    echo json_encode([
        'type'       => 'rooms',
        'query'      => $q,
        'total'      => $count,
        'countLabel' => $count . ' room' . ($count === 1 ? '' : 's') . ' shown',
        'html'       => render_room_cards_html($rooms),
    ]);
    exit;
}

if ($type === 'customers') {
    $sql = "SELECT c.id, c.full_name, c.email, c.phone, c.city, c.country, c.id_document, c.loyalty_tier, COUNT(b.id) AS booking_count
            FROM customers c
            LEFT JOIN bookings b ON b.customer_id = c.id";
    $params = [];
    $types = '';
    if ($q !== '') {
        $sql .= " WHERE (c.full_name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR c.city LIKE ? OR c.country LIKE ? OR c.id_document LIKE ? OR c.loyalty_tier LIKE ?)";
        for ($i = 0; $i < 7; $i++) {
            $params[] = $like;
            $types .= 's';
        }
    }
    $sql .= " GROUP BY c.id ORDER BY c.id DESC LIMIT 50";

    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    echo json_encode([
        'type'    => 'customers',
        'query'   => $q,
        'total'   => count($rows),
        'results' => $rows,
    ]);
    exit;
}

// Bookings JSON search
$sql = "SELECT b.id, b.booking_code, c.full_name AS customer_name, c.email AS customer_email,
               r.room_number, r.name AS room_name, b.check_in, b.check_out, b.total_amount,
               b.status, b.payment_status, a.full_name AS admin_name
        FROM bookings b
        JOIN customers c ON c.id = b.customer_id
        JOIN rooms r ON r.id = b.room_id
        JOIN admins a ON a.id = b.admin_id";
$params = [];
$types = '';
if ($q !== '') {
    $sql .= " WHERE (b.booking_code LIKE ? OR c.full_name LIKE ? OR c.email LIKE ? OR r.room_number LIKE ? OR r.name LIKE ? OR a.full_name LIKE ? OR b.status LIKE ? OR b.payment_status LIKE ?)";
    for ($i = 0; $i < 8; $i++) {
        $params[] = $like;
        $types .= 's';
    }
}
$sql .= " ORDER BY b.id DESC LIMIT 50";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

echo json_encode([
    'type'    => 'bookings',
    'query'   => $q,
    'total'   => count($rows),
    'results' => $rows,
]);
