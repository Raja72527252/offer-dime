<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (!google_oauth_is_configured()) {
    flash_set('error', 'Google Login is not configured yet. Please set Client ID and Secret in Admin Settings.');
    redirect('?auth=login');
}

$rawNext = (string) ($_GET['next'] ?? '');
if (is_safe_local_next($rawNext)) {
    $_SESSION['google_oauth_next'] = $rawNext;
} else {
    unset($_SESSION['google_oauth_next']);
}

$state = bin2hex(random_bytes(24));
$_SESSION['google_oauth_state'] = $state;

header('Location: ' . google_oauth_auth_url($state));
exit;
