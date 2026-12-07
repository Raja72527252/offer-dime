<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_check()) {
    flash_set('error', 'Invalid comment request.');
    redirect('');
}

$dealId = (int) ($_POST['deal_id'] ?? 0);
$parentId = (int) ($_POST['parent_id'] ?? 0);
$body = trim((string) ($_POST['body'] ?? ''));

$dealStmt = $pdo->prepare("SELECT id, slug, status FROM deals WHERE id = ? AND status IN ('approved', 'expired') LIMIT 1");
$dealStmt->execute([$dealId]);
$deal = $dealStmt->fetch();

if (!$deal) {
    flash_set('error', 'Deal not found.');
    redirect('');
}

$redirectTarget = deal_url((string) $deal['slug']) . '#comments';

if (is_action_rate_limited('comment_post', (int) $user['id'], 20)) {
    flash_set('error', 'Rate limit reached: you can post up to 20 comments per hour.');
    header('Location: ' . $redirectTarget);
    exit;
}

$bodyLen = mb_strlen($body, 'UTF-8');
if ($bodyLen < 2 || $bodyLen > 2000) {
    flash_set('error', 'Comment must be between 2 and 2000 characters.');
    header('Location: ' . $redirectTarget);
    exit;
}
if (find_blocked_word($body) !== null) {
    flash_set('error', 'Your comment contains restricted words.');
    header('Location: ' . $redirectTarget);
    exit;
}

$finalParentId = null;
if ($parentId > 0) {
    $parentStmt = $pdo->prepare(
        "SELECT id, parent_id FROM comments WHERE id = ? AND deal_id = ? AND status = 'visible' LIMIT 1"
    );
    $parentStmt->execute([$parentId, $dealId]);
    $parent = $parentStmt->fetch();
    if ($parent) {
        $finalParentId = !empty($parent['parent_id']) ? (int) $parent['parent_id'] : (int) $parent['id'];
    }
}

$ins = $pdo->prepare(
    "INSERT INTO comments (deal_id, user_id, parent_id, body, status) VALUES (?, ?, ?, ?, 'visible')"
);
$ins->execute([$dealId, (int) $user['id'], $finalParentId, $body]);
$newCommentId = (int) $pdo->lastInsertId();
record_action_rate_hit('comment_post');

// Award +2 points for up to 5 comments per day
$dailyStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM point_transactions
     WHERE user_id = ? AND ref_type = 'comment_posted' AND DATE(created_at) = CURDATE()"
);
$dailyStmt->execute([(int) $user['id']]);
if ((int) $dailyStmt->fetchColumn() < 5) {
    award_points((int) $user['id'], 2, 'Comment posted on deal #' . $dealId, 'comment_posted', $newCommentId, true);
}

flash_set('success', 'Comment posted.');
header('Location: ' . $redirectTarget);
exit;
