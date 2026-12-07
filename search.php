<?php
require_once __DIR__ . '/includes/bootstrap.php';
auto_expire_overdue_deals();
geo_maybe_redirect_homepage_to_us();

$activeCountry = geo_active_country();
$isUsRegion = ($activeCountry === 'US');
$q = trim((string) ($_GET['q'] ?? ''));
$categoryId = (int) ($_GET['category_id'] ?? 0);
$storeId = (int) ($_GET['store_id'] ?? 0);
$maxPriceRaw = trim((string) ($_GET['max_price'] ?? ''));
$hideExpired = (($_GET['hide_expired'] ?? '') === '1');
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$categories = get_categories();
$stores = array_values(array_filter(get_stores(), static fn (array $s): bool => strtoupper((string) ($s['country'] ?? 'IN')) === $activeCountry));

$where = ['d.country = ?'];
$params = [$activeCountry];

if ($hideExpired) {
    $where[] = "d.status = 'approved'";
    $where[] = '(d.expires_at IS NULL OR d.expires_at >= NOW())';
} else {
    $where[] = "d.status IN ('approved', 'expired')";
}

if ($q !== '') {
    $where[] = '(d.title LIKE ? OR d.description LIKE ? OR d.coupon_code LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($categoryId > 0) {
    $where[] = 'd.category_id = ?';
    $params[] = $categoryId;
}

if ($storeId > 0) {
    $where[] = 'd.store_id = ?';
    $params[] = $storeId;
}

if ($maxPriceRaw !== '' && is_numeric($maxPriceRaw) && (float) $maxPriceRaw >= 0) {
    $where[] = 'd.price IS NOT NULL AND d.price <= ?';
    $params[] = (float) $maxPriceRaw;
}

$whereSql = implode(' AND ', $where);

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM deals d WHERE {$whereSql}");
$countStmt->execute($params);
$totalDeals = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalDeals / $perPage));
$offset = ($page - 1) * $perPage;

$listStmt = $pdo->prepare(
    "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
            c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
            (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     JOIN users u ON u.id = d.user_id
     WHERE {$whereSql}
     ORDER BY (d.status = 'approved') DESC, d.created_at DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$listStmt->execute($params);
$deals = $listStmt->fetchAll();

$viewer = current_user();
$viewerId = $viewer ? (int) $viewer['id'] : null;
$dealIds = array_column($deals, 'id');
$userVotes = fetch_user_votes($dealIds, $viewerId);
$userBookmarks = fetch_user_bookmarks($dealIds, $viewerId);

$buildSearchPageUrl = static function (int $targetPage) use ($q, $categoryId, $storeId, $maxPriceRaw, $hideExpired, $activeCountry): string {
    $query = ['page' => $targetPage];
    if ($q !== '') $query['q'] = $q;
    if ($categoryId > 0) $query['category_id'] = $categoryId;
    if ($storeId > 0) $query['store_id'] = $storeId;
    if ($maxPriceRaw !== '') $query['max_price'] = $maxPriceRaw;
    if ($hideExpired) $query['hide_expired'] = '1';
    return geo_region_url('search?' . http_build_query($query), $activeCountry);
};

$siteName = setting('site_name', 'OfferDime');
$pageTitle = $q !== '' ? ('Search: ' . $q) : ($isUsRegion ? 'Search US Deals' : 'Search Deals');
$page_description = 'Search and filter the latest ' . ($isUsRegion ? 'US ' : '') . 'shopping deals, coupons, and price drops on ' . $siteName . '.';
$canonical_url = geo_region_url('search', $activeCountry);
$robots_meta = 'noindex, follow';
require_once __DIR__ . '/includes/header.php';
?>

<div class="card p-3 p-md-4 mb-4">
    <h1 class="h5 fw-bold mb-3">Search &amp; Filter <?= $isUsRegion ? 'US ' : '' ?>Deals</h1>
    <form method="get" action="<?= e(geo_region_url('search', $activeCountry)) ?>" class="row g-3 align-items-end">
        <div class="col-md-4">
            <label for="searchQ" class="form-label small fw-semibold">Keyword</label>
            <input type="search" id="searchQ" name="q" class="form-control"
                   value="<?= e($q) ?>" placeholder="Product, brand, or coupon...">
        </div>

        <div class="col-6 col-md-2">
            <label for="searchCat" class="form-label small fw-semibold">Category</label>
            <select id="searchCat" name="category_id" class="form-select">
                <option value="0">All</option>
                <?php foreach ($categories as $ct): ?>
                    <option value="<?= (int) $ct['id'] ?>" <?= $categoryId === (int) $ct['id'] ? 'selected' : '' ?>>
                        <?= e((string) $ct['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-6 col-md-2">
            <label for="searchStore" class="form-label small fw-semibold">Store</label>
            <select id="searchStore" name="store_id" class="form-select">
                <option value="0">All</option>
                <?php foreach ($stores as $st): ?>
                    <option value="<?= (int) $st['id'] ?>" <?= $storeId === (int) $st['id'] ? 'selected' : '' ?>>
                        <?= e((string) $st['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-6 col-md-2">
            <label for="searchMaxPrice" class="form-label small fw-semibold">Max Price (<?= $isUsRegion ? '$' : '&#8377;' ?>)</label>
            <input type="number" min="0" step="1" id="searchMaxPrice" name="max_price" class="form-control"
                   value="<?= e($maxPriceRaw) ?>" placeholder="<?= $isUsRegion ? 'e.g. 50' : 'e.g. 999' ?>">
        </div>

        <div class="col-6 col-md-2">
            <button type="submit" class="btn btn-primary-custom w-100">Search</button>
        </div>

        <div class="col-12 d-flex flex-wrap align-items-center justify-content-between gap-2 pt-1">
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" value="1" id="hideExpired" name="hide_expired"
                       <?= $hideExpired ? 'checked' : '' ?>>
                <label class="form-check-label small" for="hideExpired">
                    Hide expired deals
                </label>
            </div>
            <a href="<?= e(geo_region_url('search', $activeCountry)) ?>" class="small text-decoration-none" style="color: var(--primary);">
                Reset filters
            </a>
        </div>
    </form>
</div>

<div class="d-flex align-items-center justify-content-between mb-3">
    <div class="small text-muted-custom">
        <strong><?= $totalDeals ?></strong> deals found<?= $q !== '' ? (' for "' . e($q) . '"') : '' ?>
    </div>
</div>

<?php if (empty($deals)): ?>
    <div class="card p-4 text-center">
        <p class="text-muted-custom mb-2">No deals matched your search criteria.</p>
        <div><a href="<?= e(geo_region_url('search', $activeCountry)) ?>" class="btn btn-outline-secondary btn-sm">View all deals</a></div>
    </div>
<?php else: ?>
    <?php
    $searchApiParams = [
        'mode'         => 'search',
        'q'            => $q,
        'category_id'  => $categoryId,
        'store_id'     => $storeId,
        'max_price'    => $maxPriceRaw,
        'hide_expired' => $hideExpired ? '1' : '',
    ];
    ?>
    <div class="d-flex flex-column gap-3"
         data-infinite-feed
         data-feed-api="<?= e(url('feed-api.php?' . http_build_query($searchApiParams))) ?>"
         data-next-page="<?= $page + 1 ?>">
        <?php foreach ($deals as $deal): ?>
            <?php $dId = (int) $deal['id']; ?>
            <?= deal_card($deal, $userVotes[$dId] ?? 0, !empty($userBookmarks[$dId])) ?>
        <?php endforeach; ?>
    </div>
    <div id="feedScrollLoader" class="text-center py-3 d-none small text-muted-custom">
        <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
        Loading more deals...
    </div>
    <div id="feedScrollSentinel" style="height: 2px;"></div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
