<?php
/**
 * Grandview House — Live Room Double-Booking Availability Check (Protected by auth.php)
 * Called via JavaScript fetch() from booking_form.php and booking_edit.php.
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode([
        'error'    => 'Please sign in to check room availability.',
        'redirect' => 'login.php',
    ]);
    exit;
}

$roomId = (int) ($_GET['room_id'] ?? 0);
$excludeId = max(0, (int) ($_GET['exclude_id'] ?? 0));
$checkIn = trim((string) ($_GET['check_in'] ?? ''));
$checkOut = trim((string) ($_GET['check_out'] ?? ''));

if ($roomId <= 0) {
    echo json_encode(['available' => false, 'message' => 'Select a valid room.', 'bookedRanges' => []]);
    exit;
}

$rStmt = $conn->prepare("SELECT id, room_number, name FROM rooms WHERE id = ? LIMIT 1");
$rStmt->bind_param('i', $roomId);
$rStmt->execute();
$room = $rStmt->get_result()->fetch_assoc();
$rStmt->close();

if (!$room) {
    http_response_code(404);
    echo json_encode(['available' => false, 'message' => 'Room not found.', 'bookedRanges' => []]);
    exit;
}

$bookedRanges = get_room_booked_ranges($conn, $roomId, $excludeId);

$inDate = parse_strict_date($checkIn);
$outDate = parse_strict_date($checkOut);

if (!$inDate || !$outDate || $outDate <= $inDate) {
    echo json_encode([
        'available'    => false,
        'invalidDates' => true,
        'message'      => 'Check-out date must be after the check-in date.',
        'roomNumber'   => $room['room_number'],
        'bookedRanges' => $bookedRanges,
    ]);
    exit;
}

$conflict = find_room_booking_conflict($conn, $roomId, $checkIn, $checkOut, $excludeId, false);
$nights = (int) $inDate->diff($outDate)->days;

if ($conflict) {
    echo json_encode([
        'available'    => false,
        'conflict'     => [
            'booking_code'  => $conflict['booking_code'],
            'check_in'      => $conflict['check_in'],
            'check_out'     => $conflict['check_out'],
            'status'        => $conflict['status'],
            'customer_name' => $conflict['customer_name'],
        ],
        'roomNumber'   => $room['room_number'],
        'message'      => sprintf(
            'Double booking blocked: Room %s is already reserved (%s) from %s to %s (%s).',
            $room['room_number'],
            $conflict['booking_code'],
            $conflict['check_in'],
            $conflict['check_out'],
            $conflict['status']
        ),
        'bookedRanges' => $bookedRanges,
    ]);
    exit;
}

echo json_encode([
    'available'    => true,
    'nights'       => $nights,
    'roomNumber'   => $room['room_number'],
    'message'      => sprintf(
        'Room %s is available for %d night%s (%s to %s).',
        $room['room_number'],
        $nights,
        $nights === 1 ? '' : 's',
        $checkIn,
        $checkOut
    ),
    'bookedRanges' => $bookedRanges,
]);
