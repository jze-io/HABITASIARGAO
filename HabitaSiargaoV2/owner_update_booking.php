<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

if ($_SESSION['role'] !== 'owner') {
    header('Location: dashboards/tourist_dashboard.php');
    exit;
}

$ownerId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $action    = $_POST['action'] ?? '';

    if ($bookingId > 0 && in_array($action, ['accept','reject'], true)) {
        $stmt = $pdo->prepare("\n            SELECT b.id\n            FROM bookings b\n            JOIN properties p ON b.property_id = p.id\n            WHERE b.id = :booking_id AND p.owner_id = :owner_id\n        ");
        $stmt->execute([
            ':booking_id' => $bookingId,
            ':owner_id'   => $ownerId
        ]);
        $booking = $stmt->fetch();

        if ($booking) {
            $newStatus = $action === 'accept' ? 'confirmed' : 'cancelled';

            $update = $pdo->prepare("\n                UPDATE bookings\n                SET status = :status\n                WHERE id = :booking_id\n            ");
            $update->execute([
                ':status'     => $newStatus,
                ':booking_id' => $bookingId
            ]);
        }
    }
}

header('Location: dashboards/owner_dashboard.php?booking_updated=1');
exit;