<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: auth/login.php');
    exit;
}

// Generate or get existing CSRF token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Get the current CSRF token
 * @return string CSRF token
 */
function csrf_token() {
    return $_SESSION['csrf_token'] ?? '';
}

/**
 * Generate a CSRF token input field for forms
 * @return string HTML input field with CSRF token
 */
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify CSRF token from POST data
 * @throws Exception if token is invalid
 */
function verify_csrf_token() {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        error_log('CSRF token validation failed. Session token: ' . ($_SESSION['csrf_token'] ?? 'none') . ', Received: ' . $token);
        throw new Exception('Security verification failed. Please try again.');
    }
}