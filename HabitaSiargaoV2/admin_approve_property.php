<?php
session_start();
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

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
        // First, verify the property exists and is pending
        $checkStmt = $pdo->prepare("SELECT id FROM properties WHERE id = :id AND status = 'pending'");
        $checkStmt->execute([':id' => $propertyId]);
        
        if ($checkStmt->rowCount() === 0) {
            $_SESSION['error_message'] = 'Property not found or already processed.';
            header('Location: dashboards/admin_dashboard.php');
            exit;
        }

        // Update the property status to approved
        $updateStmt = $pdo->prepare("UPDATE properties SET status = 'approved' WHERE id = :id");
        $updateStmt->execute([':id' => $propertyId]);
        
        if ($updateStmt->rowCount() > 0) {
            $_SESSION['success_message'] = 'Property approved successfully!';
        } else {
            $_SESSION['error_message'] = 'Failed to update property status.';
        }
    } catch (PDOException $e) {
        error_log('Error approving property: ' . $e->getMessage());
        $_SESSION['error_message'] = 'An error occurred while processing your request.';
    }
} else {
    $_SESSION['error_message'] = 'Invalid request method.';
}

header('Location: dashboards/admin_dashboard.php');
exit;