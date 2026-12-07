<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');

$dealId = (int) ($_GET['id'] ?? 0);
$countOnly = (($_GET['count'] ?? '') === '1');

if ($dealId <= 0) {
    if ($countOnly) {
        http_response_code(204);
        exit;
    }
    redirect('');
}

$stmt = $pdo->prepare(
    'SELECT d.id, d.url, d.status, s.affiliate_type, s.affiliate_value
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     WHERE d.id = ?
     LIMIT 1'
);
$stmt->execute([$dealId]);
$deal = $stmt->fetch();

if (!$deal || !in_array($deal['status'], ['approved', 'expired'], true)) {
    if ($countOnly) {
        http_response_code(204);
        exit;
    }
    redirect('');
}

// Deduplicate repeat outbound clicks from the same ip_hash per deal within 15 minutes
$ipHash = hash('sha256', client_ip() . APP_SECRET);

try {
    $recentStmt = $pdo->prepare(
        'SELECT id
         FROM clicks
         WHERE deal_id = ? AND ip_hash = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)
         LIMIT 1'
    );
    $recentStmt->execute([$dealId, $ipHash]);

    if (!$recentStmt->fetch()) {
        $viewer = current_user();
        $viewerId = $viewer ? (int) $viewer['id'] : null;

        $ins = $pdo->prepare('INSERT INTO clicks (deal_id, user_id, ip_hash) VALUES (?, ?, ?)');
        $ins->execute([$dealId, $viewerId, $ipHash]);

        $pdo->prepare('UPDATE deals SET clicks = clicks + 1 WHERE id = ?')->execute([$dealId]);
        maybe_promote_deal_to_trending($pdo, $dealId);
    }
} catch (Throwable $e) {
    error_log('Click tracking error: ' . $e->getMessage());
}

if ($countOnly) {
    http_response_code(204);
    exit;
}

// Always build redirect target strictly from DB URL
$targetUrl = make_affiliate_url(
    (string) $deal['url'],
    $deal['affiliate_type'] ?? null,
    $deal['affiliate_value'] ?? null
);

if (!is_http_url($targetUrl)) {
    redirect('');
}

header('Location: ' . $targetUrl, true, 302);
exit;
