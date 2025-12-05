<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

if ($_SESSION['role'] !== 'tourist') {
    header('Location: dashboards/tourist_dashboard.php');
    exit;
}

$userId = (int)$_SESSION['user_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $rating    = (int)($_POST['rating'] ?? 0);
    $comment   = trim($_POST['comment'] ?? '');

    if ($bookingId <= 0 || $rating < 1 || $rating > 5) {
        $errors[] = 'Invalid review data.';
    } else {
        $stmt = $pdo->prepare("\n            SELECT b.property_id, b.user_id, b.check_out, b.status\n            FROM bookings b\n            WHERE b.id = :id AND b.user_id = :uid\n        ");
        $stmt->execute([':id' => $bookingId, ':uid' => $userId]);
        $booking = $stmt->fetch();

        if (!$booking) {
            $errors[] = 'Booking not found.';
        } else {
            $checkOut = new DateTime($booking['check_out']);
            $today = new DateTime('today');

            if ($booking['status'] !== 'confirmed' || $checkOut > $today) {
                $errors[] = 'You can only review confirmed stays that have ended.';
            } else {
                $propertyId = (int)$booking['property_id'];

                $revStmt = $pdo->prepare("SELECT id FROM reviews WHERE property_id = :pid AND user_id = :uid");
                $revStmt->execute([':pid' => $propertyId, ':uid' => $userId]);
                $existing = $revStmt->fetch();

                if ($existing) {
                    $upd = $pdo->prepare("\n                        UPDATE reviews\n                        SET rating = :rating, comment = :comment\n                        WHERE id = :id\n                    ");
                    $upd->execute([
                        ':rating'  => $rating,
                        ':comment' => $comment,
                        ':id'      => $existing['id'],
                    ]);
                } else {
                    $ins = $pdo->prepare("\n                        INSERT INTO reviews (property_id, user_id, rating, comment)\n                        VALUES (:pid, :uid, :rating, :comment)\n                    ");
                    $ins->execute([
                        ':pid'     => $propertyId,
                        ':uid'     => $userId,
                        ':rating'  => $rating,
                        ':comment' => $comment,
                    ]);
                }
            }
        }
    }
}

if (!empty($errors)) {
    $msg = urlencode($errors[0]);
    header("Location: dashboards/tourist_dashboard.php?review_error={$msg}");
    exit;
}

header('Location: dashboards/tourist_dashboard.php?review_saved=1');
exit;