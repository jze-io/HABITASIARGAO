<?php
require_once __DIR__ . '/includes/auth_check.php';
require_once __DIR__ . '/config/db_connect.php';

if ($_SESSION['role'] !== 'admin') {
    header('Location: dashboards/tourist_dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int)($_POST['user_id'] ?? 0);

    if ($userId > 0 && $userId !== (int)$_SESSION['user_id']) {
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute([':id' => $userId]);
    }
}

header('Location: dashboards/admin_dashboard.php?user_deleted=1');
exit;