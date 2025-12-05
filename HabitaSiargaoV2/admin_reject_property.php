<?php
session_start();
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

// Enable error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if user is admin
if ($_SESSION['role'] !== 'admin') {
    $_SESSION['error_message'] = 'Unauthorized access.';
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $propertyId = (int)($_POST['property_id'] ?? 0);
    
    if ($propertyId <= 0) {
        $_SESSION['error_message'] = 'Invalid property ID.';
        header('Location: dashboards/admin_dashboard.php');
        exit;
    }

    try {
        // Verify the property exists and is pending
        $checkStmt = $pdo->prepare("SELECT id FROM properties WHERE id = :id AND status = 'pending'");
        $checkStmt->execute([':id' => $propertyId]);
        
        if ($checkStmt->rowCount() === 0) {
            $_SESSION['error_message'] = 'Property not found or already processed.';
            header('Location: dashboards/admin_dashboard.php');
            exit;
        }

        // Update property status to rejected
        $updateStmt = $pdo->prepare("UPDATE properties SET status = 'rejected' WHERE id = :id");
        $updateStmt->execute([':id' => $propertyId]);
        
        if ($updateStmt->rowCount() > 0) {
            $_SESSION['success_message'] = 'Property has been rejected successfully.';
        } else {
            throw new Exception('Failed to update property status.');
        }
    } catch (Exception $e) {
        error_log('Error rejecting property: ' . $e->getMessage());
        $_SESSION['error_message'] = 'An error occurred while rejecting the property: ' . $e->getMessage();
    }
} else {
    $_SESSION['error_message'] = 'Invalid request method.';
}

// Redirect back to admin dashboard
header('Location: dashboards/admin_dashboard.php');
exit;
