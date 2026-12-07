<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$user = current_user();
if (!$user) {
    http_response_code(401);
    echo json_encode([
        'success'   => false,
        'message'   => 'Please log in to bookmark deals.',
        'login_url' => url('?auth=login'),
    ]);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!csrf_check(is_string($csrfToken) ? $csrfToken : '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
    exit;
}

$dealId = (int) ($_POST['deal_id'] ?? 0);
if ($dealId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid deal ID.']);
    exit;
}

$dealStmt = $pdo->prepare("SELECT id FROM deals WHERE id = ? AND status IN ('approved', 'expired') LIMIT 1");
$dealStmt->execute([$dealId]);
if (!$dealStmt->fetch()) {
    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Deal not found.']);
    exit;
}

$userId = (int) $user['id'];

$chk = $pdo->prepare('SELECT id FROM bookmarks WHERE user_id = ? AND deal_id = ? LIMIT 1');
$chk->execute([$userId, $dealId]);
$existingId = $chk->fetchColumn();

if ($existingId) {
    $pdo->prepare('DELETE FROM bookmarks WHERE id = ?')->execute([(int) $existingId]);
    $bookmarked = false;
} else {
    $pdo->prepare('INSERT INTO bookmarks (user_id, deal_id) VALUES (?, ?)')->execute([$userId, $dealId]);
    $bookmarked = true;
}

echo json_encode([
    'success'    => true,
    'bookmarked' => $bookmarked,
]);
