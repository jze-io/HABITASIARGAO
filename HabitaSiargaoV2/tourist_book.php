<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

if ($_SESSION['role'] !== 'tourist') {
    header('Location: dashboards/tourist_dashboard.php');
    exit;
}

$userId = $_SESSION['user_id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $propertyId = (int)($_POST['property_id'] ?? 0);
    $checkInRaw = $_POST['check_in'] ?? '';
    $checkOutRaw = $_POST['check_out'] ?? '';
    $timeInRaw = $_POST['time_in'] ?? '';
    $timeOutRaw = $_POST['time_out'] ?? '';

    if ($propertyId <= 0 || $checkInRaw === '' || $checkOutRaw === '') {
        $errors[] = 'Property, check-in, and check-out dates are required.';
    } else {
        try {
            $checkIn  = new DateTime($checkInRaw);
            $checkOut = new DateTime($checkOutRaw);
        } catch (Exception $e) {
            $errors[] = 'Invalid date format.';
        }
    }

    if (empty($errors)) {
        $today = new DateTime('today');

        if ($checkIn < $today) {
            $errors[] = 'Check-in date cannot be in the past.';
        }
        if ($checkOut <= $checkIn) {
            $errors[] = 'Check-out must be after check-in.';
        }
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare("\n            SELECT id, price_per_night\n            FROM properties\n            WHERE id = :id AND status = 'approved'\n        ");
        $stmt->execute([':id' => $propertyId]);
        $property = $stmt->fetch();

        if (!$property) {
            $errors[] = 'Selected property is not available.';
        } else {
            // Option 1: once a property has any confirmed booking, it is no longer bookable
            $existingStmt = $pdo->prepare("\n                SELECT COUNT(*) AS c\n                FROM bookings\n                WHERE property_id = :pid AND status = 'confirmed'\n            ");
            $existingStmt->execute([':pid' => $propertyId]);
            $row = $existingStmt->fetch();
            if (!empty($row['c']) && (int)$row['c'] > 0) {
                $errors[] = 'This property has already been booked and is no longer available.';
            } else {
                $nights = $checkIn->diff($checkOut)->days;
                if ($nights <= 0) {
                    $errors[] = 'Stay length must be at least 1 night.';
                } else {
                    // Base total
                    $baseTotal = $nights * (float)$property['price_per_night'];

                    // Look for active voucher for this user
                    $voucherStmt = $pdo->prepare("\n                        SELECT * FROM vouchers\n                        WHERE user_id = :uid AND used_at IS NULL AND expires_at > NOW()\n                        ORDER BY created_at ASC\n                        LIMIT 1\n                    ");
                    $voucherStmt->execute([':uid' => $userId]);
                    $voucher = $voucherStmt->fetch();

                    $totalPrice = $baseTotal;
                    if ($voucher) {
                        $discountPercent = (int)$voucher['discount_percent'];
                        if ($discountPercent > 0 && $discountPercent < 100) {
                            $totalPrice = $baseTotal * (1 - $discountPercent / 100);
                        }
                    }

                    $pdo->beginTransaction();
                    try {
                        // If a voucher was applied, we do not require a downpayment.
                        $downpayment = $voucher ? 0 : ($totalPrice * 0.5);

                        $insert = $pdo->prepare("\n                            INSERT INTO bookings (property_id, user_id, check_in, check_out, time_in, time_out, total_price, downpayment_amount, payment_status, status)\n                            VALUES (:property_id, :user_id, :check_in, :check_out, :time_in, :time_out, :total_price, :downpayment, 'unpaid', 'pending')\n                        ");
                        $insert->execute([
                            ':property_id' => $propertyId,
                            ':user_id'     => $userId,
                            ':check_in'    => $checkIn->format('Y-m-d'),
                            ':check_out'   => $checkOut->format('Y-m-d'),
                            ':time_in'     => $timeInRaw !== '' ? $timeInRaw : null,
                            ':time_out'    => $timeOutRaw !== '' ? $timeOutRaw : null,
                            ':total_price' => $totalPrice,
                            ':downpayment' => $downpayment
                        ]);

                        // Mark voucher as used if one was applied
                        if ($voucher) {
                            $useStmt = $pdo->prepare("\n                                UPDATE vouchers\n                                SET used_at = NOW()\n                                WHERE id = :id\n                            ");
                            $useStmt->execute([':id' => $voucher['id']]);
                        }

                        $pdo->commit();
                        header('Location: dashboards/tourist_dashboard.php?booked=1');
                        exit;
                    } catch (Exception $e) {
                        $pdo->rollBack();
                        $errors[] = 'Failed to place booking.';
                    }
                }
            }
        }
    }
}

if (!empty($errors)) {
    $msg = urlencode($errors[0]);
    header("Location: dashboards/tourist_dashboard.php?error={$msg}");
    exit;
}

header('Location: dashboards/tourist_dashboard.php');
exit;