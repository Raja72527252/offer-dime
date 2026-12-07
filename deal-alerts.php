<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();
$user = current_user();
$userId = (int) $user['id'];
$categories = get_categories();
$catIds = array_map(static fn (array $c): int => (int) $c['id'], $categories);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('deal-alerts.php');
    }

    $action = (string) ($_POST['action'] ?? 'create');

    if ($action === 'delete') {
        $alertId = (int) ($_POST['alert_id'] ?? 0);
        if ($alertId > 0) {
            $pdo->prepare('DELETE FROM deal_alerts WHERE id = ? AND user_id = ?')->execute([$alertId, $userId]);
            flash_set('success', 'Deal alert removed.');
        }
        redirect('deal-alerts.php');
    }

    $keyword = trim((string) ($_POST['keyword'] ?? ''));
    $categoryId = (int) ($_POST['category_id'] ?? 0);
    $maxPriceRaw = trim((string) ($_POST['max_price'] ?? ''));

    if (mb_strlen($keyword, 'UTF-8') < 2 || mb_strlen($keyword, 'UTF-8') > 100) {
        $errors['keyword'] = 'Keyword must be between 2 and 100 characters.';
    }

    $finalCatId = null;
    if ($categoryId > 0) {
        if (!in_array($categoryId, $catIds, true)) {
            $errors['category_id'] = 'Invalid category selected.';
        } else {
            $finalCatId = $categoryId;
        }
    }

    $maxPrice = null;
    if ($maxPriceRaw !== '') {
        if (!is_numeric($maxPriceRaw) || (float) $maxPriceRaw < 0) {
            $errors['max_price'] = 'Max price must be a valid non-negative number.';
        } else {
            $maxPrice = round((float) $maxPriceRaw, 2);
        }
    }

    if (empty($errors)) {
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM deal_alerts WHERE user_id = ?');
        $cntStmt->execute([$userId]);
        if ((int) $cntStmt->fetchColumn() >= 20) {
            $errors['form'] = 'You can create up to 20 deal alerts.';
        } else {
            $pdo->prepare(
                'INSERT INTO deal_alerts (user_id, keyword, category_id, max_price) VALUES (?, ?, ?, ?)'
            )->execute([$userId, $keyword, $finalCatId, $maxPrice]);

            flash_set('success', 'Deal alert created.');
            redirect('deal-alerts.php');
        }
    }
}

$alertsStmt = $pdo->prepare(
    'SELECT a.*, c.name AS category_name
     FROM deal_alerts a
     LEFT JOIN categories c ON c.id = a.category_id
     WHERE a.user_id = ?
     ORDER BY a.created_at DESC'
);
$alertsStmt->execute([$userId]);
$alerts = $alertsStmt->fetchAll();

// Find matching approved deals across user's active alerts
$matchingDeals = [];
if (!empty($alerts)) {
    $orClauses = [];
    $params = [];
    foreach ($alerts as $al) {
        $conds = ['(d.title LIKE ? OR d.description LIKE ?)'];
        $like = '%' . $al['keyword'] . '%';
        $params[] = $like;
        $params[] = $like;
        if (!empty($al['category_id'])) {
            $conds[] = 'd.category_id = ?';
            $params[] = (int) $al['category_id'];
        }
        if ($al['max_price'] !== null) {
            $conds[] = '(d.price IS NOT NULL AND d.price <= ?)';
            $params[] = (float) $al['max_price'];
        }
        $orClauses[] = '(' . implode(' AND ', $conds) . ')';
    }

    $matchSql = "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
                        c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
                        (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
                 FROM deals d
                 LEFT JOIN stores s ON s.id = d.store_id
                 JOIN categories c ON c.id = d.category_id
                 JOIN users u ON u.id = d.user_id
                 WHERE d.status = 'approved' AND (" . implode(' OR ', $orClauses) . ")
                 ORDER BY d.created_at DESC
                 LIMIT 20";
    $mStmt = $pdo->prepare($matchSql);
    $mStmt->execute($params);
    $matchingDeals = $mStmt->fetchAll();
}

$userVotes = fetch_user_votes(array_column($matchingDeals, 'id'), $userId);
$userBookmarks = fetch_user_bookmarks(array_column($matchingDeals, 'id'), $userId);

$pageTitle = 'Deal Alerts';
require_once __DIR__ . '/includes/header.php';
?>

<div class="mx-auto" style="max-width: 924px;">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <div>
            <h1 class="h4 fw-bold mb-0">Deal Alerts</h1>
            <div class="small text-muted-custom">Track keywords and instantly see matching live deals</div>
        </div>
        <a href="<?= e(url('profile.php')) ?>" class="btn btn-outline-secondary btn-sm">My Account</a>
    </div>

    <!-- Create Alert Form -->
    <div class="card p-4 mb-4">
        <h2 class="h6 fw-bold mb-3">Create New Alert</h2>
        <?php if (!empty($errors['form'])): ?>
            <div class="alert alert-danger py-2 small"><?= e($errors['form']) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('deal-alerts.php')) ?>" class="row g-3 align-items-end" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">

            <div class="col-md-5">
                <label for="alertKeyword" class="form-label small fw-semibold">Keyword <span class="text-danger">*</span></label>
                <input type="text" id="alertKeyword" name="keyword"
                       class="form-control <?= !empty($errors['keyword']) ? 'is-invalid' : '' ?>"
                       value="<?= e(old('keyword')) ?>" placeholder="e.g. OnePlus, Air Fryer, boAt" maxlength="100">
                <?php if (!empty($errors['keyword'])): ?><div class="field-error"><?= e($errors['keyword']) ?></div><?php endif; ?>
            </div>

            <div class="col-6 col-md-3">
                <label for="alertCategory" class="form-label small fw-semibold">Category (optional)</label>
                <select id="alertCategory" name="category_id" class="form-select">
                    <option value="0">All Categories</option>
                    <?php foreach ($categories as $ct): ?>
                        <option value="<?= (int) $ct['id'] ?>" <?= ((string) old('category_id') === (string) $ct['id']) ? 'selected' : '' ?>>
                            <?= e((string) $ct['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-6 col-md-2">
                <label for="alertMaxPrice" class="form-label small fw-semibold">Max Price (&#8377;)</label>
                <input type="number" min="0" step="1" id="alertMaxPrice" name="max_price"
                       class="form-control <?= !empty($errors['max_price']) ? 'is-invalid' : '' ?>"
                       value="<?= e(old('max_price')) ?>" placeholder="Any">
                <?php if (!empty($errors['max_price'])): ?><div class="field-error"><?= e($errors['max_price']) ?></div><?php endif; ?>
            </div>

            <div class="col-md-2">
                <button type="submit" class="btn btn-primary-custom w-100">Add Alert</button>
            </div>
        </form>
    </div>

    <!-- Active Alerts List -->
    <div class="card p-4 mb-4">
        <h2 class="h6 fw-bold mb-3">Your Active Alerts (<?= count($alerts) ?>)</h2>
        <?php if (empty($alerts)): ?>
            <p class="text-muted-custom small mb-0">No alerts created yet. Add a keyword above to start tracking deals.</p>
        <?php else: ?>
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($alerts as $al): ?>
                    <div class="d-inline-flex align-items-center gap-2 px-3 py-2 rounded-pill border bg-light small">
                        <strong><?= e((string) $al['keyword']) ?></strong>
                        <?php if (!empty($al['category_name'])): ?>
                            <span class="text-muted-custom">&middot; <?= e((string) $al['category_name']) ?></span>
                        <?php endif; ?>
                        <?php if ($al['max_price'] !== null): ?>
                            <span class="text-muted-custom">&middot; &le; &#8377;<?= e(format_rupees($al['max_price'])) ?></span>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('deal-alerts.php')) ?>" class="m-0 d-inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="alert_id" value="<?= (int) $al['id'] ?>">
                            <button type="submit" class="btn-close btn-close-sm ms-1" style="font-size: 0.65rem;" aria-label="Remove alert"></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Matching Deals -->
    <?php if (!empty($alerts)): ?>
        <h2 class="h5 fw-bold mb-3">Matching Deals (<?= count($matchingDeals) ?>)</h2>
        <?php if (empty($matchingDeals)): ?>
            <div class="card p-4 text-center text-muted-custom">
                No currently approved deals match your alert keywords yet.
            </div>
        <?php else: ?>
            <div class="d-flex flex-column" style="gap: 10px;">
                <?php foreach ($matchingDeals as $deal): ?>
                    <?php $dId = (int) $deal['id']; ?>
                    <?= deal_card($deal, $userVotes[$dId] ?? 0, !empty($userBookmarks[$dId])) ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
