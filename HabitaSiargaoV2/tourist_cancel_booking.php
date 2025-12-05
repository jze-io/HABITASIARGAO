<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

// Log the start of cancellation
error_log("Starting cancellation process. Session data: " . print_r($_SESSION, true));

try {
    // Check user role
    if ($_SESSION['role'] !== 'tourist') {
        throw new Exception('Access denied. Only tourists can cancel bookings.');
    }

    // Verify request method
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method. Please use the cancellation form.');
    }

    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        throw new Exception('Security verification failed. Please try again.');
    }

    // Get and validate booking ID
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $userId = $_SESSION['user_id'];

    if ($bookingId <= 0) {
        throw new Exception('Invalid booking ID provided.');
    }

    error_log("Processing cancellation for booking ID: $bookingId, User ID: $userId");

    // Fetch booking and ensure it belongs to this user
    $stmt = $pdo->prepare("\n    SELECT b.*, p.owner_id \n    FROM bookings b
    JOIN properties p ON b.property_id = p.id
    WHERE b.id = :id AND b.user_id = :uid\n");
    $stmt->execute([':id' => $bookingId, ':uid' => $userId]);
    $booking = $stmt->fetch();

    if (!$booking) {
        throw new Exception('Booking not found.');
    }

    // Allow cancellation at any time for pending or confirmed bookings
    if (!in_array($booking['status'], ['pending','confirmed'], true)) {
        throw new Exception('This booking cannot be cancelled.');
    }

    // Start transaction
    $pdo->beginTransaction();

    // Update booking status to cancelled
    $cancelStmt = $pdo->prepare("\n        UPDATE bookings\n        SET status = 'cancelled'\n        WHERE id = :id\n    ");
    $cancelStmt->execute([':id' => $bookingId]);

    // Calculate 50% of downpayment for owner earnings and voucher
    $downpayment = (float)$booking['downpayment_amount'];
    $ownerEarnings = $downpayment * 0.5;
    $voucherAmount = $downpayment * 0.5;

    // Generate a unique reference for the cancellation
    $reference = 'CANCEL-' . uniqid();
    
    // Record payment transaction for the cancellation
    $txnStmt = $pdo->prepare("
        INSERT INTO payment_transactions (booking_id, user_id, amount, method, reference, created_at)
        VALUES (:booking_id, :user_id, :amount, 'refund', :reference, NOW())
    ");
    $txnStmt->execute([
        ':booking_id' => $bookingId,
        ':user_id' => $userId,
        ':amount' => -$voucherAmount, // Negative amount for refund
        ':reference' => $reference
    ]);
    $transactionId = $pdo->lastInsertId();

    // Record owner earnings (50% of downpayment)
    if ($ownerEarnings > 0) {
        $earningsStmt = $pdo->prepare("
            INSERT INTO owner_earnings (owner_id, booking_id, amount, transaction_id, status, created_at)
            VALUES (:owner_id, :booking_id, :amount, :transaction_id, 'pending', NOW())
        ");
        $earningsStmt->execute([
            ':owner_id' => $booking['owner_id'],
            ':booking_id' => $bookingId,
            ':amount' => $ownerEarnings,
            ':transaction_id' => $transactionId
        ]);
    }

    // Create voucher for the tourist's next booking with the 50% downpayment amount
    if ($voucherAmount > 0) {
        // Store the exact voucher amount in the database
        $voucherStmt = $pdo->prepare("
            INSERT INTO vouchers (
                user_id, 
                booking_id, 
                discount_percent, 
                voucher_amount,
                expires_at, 
                created_at
            ) VALUES (
                :uid, 
                :bid, 
                0, 
                :voucher_amount,
                DATE_ADD(NOW(), INTERVAL 6 MONTH), 
                NOW()
            )
        ");
        $voucherStmt->execute([
            ':uid' => $userId,
            ':bid' => $bookingId,
            ':voucher_amount' => $voucherAmount
        ]);
        
        // Store the amounts in the session for the success message
        $_SESSION['voucher_amount'] = $voucherAmount;
        $_SESSION['owner_earnings'] = $ownerEarnings;
    }

    $pdo->commit();
    
    // Set success message with details about the cancellation
    $_SESSION['success_message'] = sprintf(
        'Booking cancelled successfully. ' . 
        '₱%s has been credited to the owner. ' . 
        'A voucher worth ₱%s has been added to your account for your next booking.',
        number_format($ownerEarnings, 2),
        number_format($voucherAmount, 2)
    );
    
    header('Location: dashboards/tourist_dashboard.php?cancelled=1');
    exit;
} catch (Exception $e) {
    // Roll back any open transaction
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    
    // Log the error
    $errorMessage = $e->getMessage();
    error_log("Cancellation error (Booking ID: $bookingId): " . $errorMessage . "\n" . $e->getTraceAsString());
    
    // Redirect with error message
    header('Location: dashboards/tourist_dashboard.php?error=' . urlencode($errorMessage ?: 'Failed to process cancellation. Please try again.'));
    exit;
}