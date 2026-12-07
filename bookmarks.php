<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();
$user = current_user();
$userId = (int) $user['id'];

$stmt = $pdo->prepare(
    "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
            c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
            (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count,
            b.created_at AS bookmarked_at
     FROM bookmarks b
     JOIN deals d ON d.id = b.deal_id
     LEFT JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     JOIN users u ON u.id = d.user_id
     WHERE b.user_id = ? AND d.status IN ('approved', 'expired')
     ORDER BY b.created_at DESC"
);
$stmt->execute([$userId]);
$deals = $stmt->fetchAll();

$userVotes = fetch_user_votes(array_column($deals, 'id'), $userId);

$pageTitle = 'My Bookmarks';
require_once __DIR__ . '/includes/header.php';
?>

<div class="mx-auto" style="max-width: 924px;">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <div>
            <h1 class="h4 fw-bold mb-0">My Bookmarks</h1>
            <div class="small text-muted-custom"><?= count($deals) ?> saved deals</div>
        </div>
        <a href="<?= e(url('profile.php')) ?>" class="btn btn-outline-secondary btn-sm">My Account</a>
    </div>

    <?php if (empty($deals)): ?>
        <div class="card p-4 p-md-5 text-center">
            <h2 class="h5 fw-bold mb-2">No bookmarked deals yet</h2>
            <p class="text-muted-custom mb-3">
                Click the bookmark icon on any deal card to save it here for later.
            </p>
            <div>
                <a href="<?= e(url('')) ?>" class="btn btn-primary-custom px-4">Browse Deals</a>
            </div>
        </div>
    <?php else: ?>
        <div class="d-flex flex-column" style="gap: 10px;">
            <?php foreach ($deals as $deal): ?>
                <?= deal_card($deal, $userVotes[(int) $deal['id']] ?? 0, true) ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
