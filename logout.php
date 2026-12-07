<?php
require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check()) {
    flash_set('error', 'Please use the Logout button to sign out.');
    redirect('');
}

$isAdminLogout = (($_POST['redirect_to'] ?? '') === 'admin');
if ($isAdminLogout) {
    admin_logout_user();
} else {
    logout_user();
}

// Ensure an active session exists to carry the logout flash message
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
    session_regenerate_id(true);
}
flash_set('success', 'You have been logged out.');

if ($isAdminLogout) {
    redirect('admin/login.php');
}
redirect('');
