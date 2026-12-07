<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();
$viewer = current_user();
$viewerId = (int) $viewer['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check()) {
    flash_set('error', 'Invalid follow request.');
    redirect('profile.php');
}

$targetId = (int) ($_POST['user_id'] ?? 0);
if ($targetId <= 0 || $targetId === $viewerId) {
    redirect('profile.php');
}

$existsStmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND status = 'active' LIMIT 1");
$existsStmt->execute([$targetId]);
if (!$existsStmt->fetchColumn()) {
    flash_set('error', 'User not found.');
    redirect('profile.php');
}

$chk = $pdo->prepare('SELECT id FROM user_follows WHERE follower_id = ? AND following_id = ? LIMIT 1');
$chk->execute([$viewerId, $targetId]);
$rowId = $chk->fetchColumn();

if ($rowId) {
    $pdo->prepare('DELETE FROM user_follows WHERE id = ?')->execute([(int) $rowId]);
    flash_set('success', 'Unfollowed user.');
} else {
    $pdo->prepare('INSERT INTO user_follows (follower_id, following_id) VALUES (?, ?)')
        ->execute([$viewerId, $targetId]);
    flash_set('success', 'Following user.');
}

redirect('profile.php?id=' . $targetId);
