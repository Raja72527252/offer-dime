<?php
require_once __DIR__ . '/includes/bootstrap.php';
auto_expire_overdue_deals();
stores_ensure_catalog_and_logos($pdo, false);
geo_maybe_redirect_homepage_to_us();

$slug = trim((string) ($_GET['slug'] ?? ''));
$activeCountry = geo_active_country();
$isUsRegion = ($activeCountry === 'US');
$sort = (string) ($_GET['sort'] ?? 'hot');
if (!in_array($sort, ['hot', 'new'], true)) {
    $sort = 'hot';
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

if ($slug === '') {
    $brandRankExpr = $isUsRegion ? us_top_brand_rank_sql('s') : top_brand_rank_sql('s');
    $storesList = $pdo->query(
        $isUsRegion
            ? "SELECT s.*,
                      {$brandRankExpr} AS top_rank,
                      (SELECT COUNT(*) FROM deals d WHERE d.store_id = s.id AND d.country = 'US' AND d.status IN ('approved', 'expired')) AS deal_count
               FROM stores s
               WHERE s.country = 'US'
               ORDER BY top_rank ASC, deal_count DESC, s.name ASC"
            : "SELECT s.*,
                      {$brandRankExpr} AS top_rank,
                      (SELECT COUNT(*) FROM deals d WHERE d.store_id = s.id AND d.country = 'IN' AND d.status IN ('approved', 'expired')) AS deal_count
               FROM stores s
               WHERE s.country = 'IN'
               ORDER BY top_rank ASC, deal_count DESC, s.name ASC"
    )->fetchAll();

    $siteNameDir = setting('site_name', 'OfferDime');
    $pageTitle = $isUsRegion ? 'All US Stores & Top Brands' : 'All Stores & Top Brands';
    $page_description = $isUsRegion
        ? "Browse 100+ top US retail stores, verified coupon codes & daily price drops across Amazon US, Walmart, Target & Best Buy on {$siteNameDir}."
        : "Browse 300+ top Indian online shopping brands, verified coupons & daily loot offers across Amazon, Flipkart, Myntra & Ajio on {$siteNameDir}.";
    $canonical_url = geo_region_url('store', $activeCountry);
    $hreflang_links = seo_hreflang_pairs('store');
    $json_ld = [
        seo_breadcrumb_schema([
            ['name' => 'Home', 'url' => geo_region_url('', $activeCountry)],
            ['name' => $isUsRegion ? 'US Stores' : 'All Stores', 'url' => $canonical_url],
        ]),
    ];
    if (seo_wants_markdown()) {
        $mdLines = ['# ' . ($isUsRegion ? 'All US Stores & Top Brands' : 'All Stores & Top Brands'), '', "> {$page_description}", ''];
        foreach (array_slice($storesList, 0, 50) as $st) {
            $mdLines[] = '- [' . (string) $st['name'] . '](' . store_url((string) $st['slug'], $activeCountry) . ') (' . (int) $st['deal_count'] . ' deals)';
        }
        seo_send_markdown_response(implode("\n", $mdLines) . "\n", $canonical_url);
    }
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div>
            <h1 class="h4 fw-bold mb-1"><?= $isUsRegion ? 'Top US Brands &amp; All Stores' : 'Top Brands &amp; All Stores' ?></h1>
            <p class="small text-muted-custom mb-0"><?= e($page_description) ?></p>
        </div>
        <span class="small text-muted-custom"><?= $isUsRegion ? 'Top 100 US Brands featured first' : 'Top 100 Indian Brands featured first' ?></span>
    </div>
    <div class="row g-3">
        <?php foreach ($storesList as $st): ?>
            <?php
            $isTopBrand = ((int) ($st['top_rank'] ?? 9999)) <= 100;
            $stLogo = deal_store_logo($st);
            ?>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="<?= e(store_url((string) $st['slug'], $activeCountry)) ?>"
                   class="card section-card-hover p-3 text-decoration-none text-dark h-100 d-flex flex-column justify-content-between">
                    <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
                        <?php if ($stLogo !== ''): ?>
                            <div class="d-flex align-items-center" style="height: 44px;">
                                <img src="<?= e(url($stLogo)) ?>"
                                     alt="<?= e((string) $st['name']) ?> Logo"
                                     style="max-height: 40px; max-width: 110px; width: auto; object-fit: contain;"
                                     loading="lazy">
                            </div>
                        <?php else: ?>
                            <div class="fw-bold"><?= e((string) $st['name']) ?></div>
                        <?php endif; ?>
                        <?php if ($isTopBrand): ?>
                            <span class="badge rounded-pill" style="background: var(--primary-soft); color: var(--primary-dark); font-size: 0.65rem;">Top Brand</span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="fw-bold"><?= e((string) $st['name']) ?> Deals</div>
                        <div class="small text-muted-custom"><?= e((string) $st['domain']) ?> &middot; <?= (int) $st['deal_count'] ?> deals</div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$storeStmt = $pdo->prepare('SELECT * FROM stores WHERE slug = ? LIMIT 1');
$storeStmt->execute([$slug]);
$store = $storeStmt->fetch();

if (!$store) {
    http_response_code(404);
    $pageTitle = 'Store Not Found';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="card p-4 text-center mx-auto" style="max-width: 480px;">
        <h1 class="h5 fw-bold mb-2">Store not found</h1>
        <p class="text-muted-custom mb-3">The store you are looking for does not exist.</p>
        <div><a href="<?= e(url('')) ?>" class="btn btn-primary-custom">Back to Home</a></div>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$storeId = (int) $store['id'];
$storeCountry = strtoupper(trim((string) ($store['country'] ?? '')));
if (!isset($_GET['geo']) && !isset($_GET['country']) && in_array($storeCountry, ['IN', 'US'], true) && $storeCountry === 'US') {
    $_GET['geo'] = 'US';
    $activeCountry = 'US';
    $isUsRegion = true;
}
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM deals WHERE store_id = ? AND country = ? AND status IN ('approved', 'expired')");
$countStmt->execute([$storeId, $activeCountry]);
$totalDeals = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalDeals / $perPage));
$offset = ($page - 1) * $perPage;

$orderBy = $sort === 'hot'
    ? "(d.status = 'approved') DESC, (d.heat / POW(GREATEST(TIMESTAMPDIFF(HOUR, d.created_at, NOW()), 0) + 2, 1.5)) DESC, d.created_at DESC"
    : 'd.created_at DESC';

$listStmt = $pdo->prepare(
    "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
            c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
            (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     JOIN users u ON u.id = d.user_id
     WHERE d.store_id = ? AND d.country = ? AND d.status IN ('approved', 'expired')
     ORDER BY {$orderBy}
     LIMIT {$perPage} OFFSET {$offset}"
);
$listStmt->execute([$storeId, $activeCountry]);
$deals = $listStmt->fetchAll();

$viewer = current_user();
$viewerId = $viewer ? (int) $viewer['id'] : null;
$dealIds = array_column($deals, 'id');
$userVotes = fetch_user_votes($dealIds, $viewerId);
$userBookmarks = fetch_user_bookmarks($dealIds, $viewerId);

$siteName = setting('site_name', 'OfferDime');
$storeName = (string) $store['name'];
$monthYear = date('M Y');
$page_title = "{$storeName} Deals, Promo Codes & Offers ({$monthYear}) | {$siteName}";
$page_description = $isUsRegion
    ? "Explore {$totalDeals} verified {$storeName} US deals, Rollbacks, $ markdowns & promo codes on {$siteName} (" . (string) $store['domain'] . ")."
    : "Explore {$totalDeals} verified {$storeName} deals, ₹ price drops, bank card offers & promo codes on {$siteName} (" . (string) $store['domain'] . ").";
$canonical_url = store_url($slug, $activeCountry);
$hreflang_links = [];
$robots_meta = ($totalDeals === 0 || $sort !== 'hot' || $page > 1) ? 'noindex, follow' : 'index, follow, max-image-preview:large';
$storeGuideText = seo_store_guide_text($store, $totalDeals, $siteName, $activeCountry);
$storeGuideLines = seo_store_rich_guide_lines($store, $activeCountry);
$storeFaqs = seo_store_faqs($store, $siteName, $activeCountry);
$json_ld = [
    seo_breadcrumb_schema([
        ['name' => 'Home', 'url' => geo_region_url('', $activeCountry)],
        ['name' => 'Stores', 'url' => geo_region_url('store', $activeCountry)],
        ['name' => $storeName, 'url' => $canonical_url],
    ]),
    seo_itemlist_schema($deals, $storeName . ($isUsRegion ? ' US Deals & Promo Codes on ' : ' Deals & Coupons in India on ') . $siteName),
    seo_faq_schema($storeFaqs),
];
if (seo_wants_markdown()) {
    seo_render_collection_markdown($storeName . ' Deals & Coupons', $storeGuideText, $canonical_url, $deals, $storeFaqs);
}
require_once __DIR__ . '/includes/header.php';
?>

<nav class="deal-breadcrumb mb-2" aria-label="Breadcrumb">
    <a href="<?= e(geo_region_url('', $activeCountry)) ?>">Home</a>
    <span class="mx-1">&rsaquo;</span>
    <a href="<?= e(geo_region_url('store', $activeCountry)) ?>">Stores</a>
    <span class="mx-1">&rsaquo;</span>
    <span><?= e($storeName) ?></span>
</nav>

<div class="card p-3 p-md-4 mb-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div class="d-flex align-items-center gap-3">
            <?php $singleStoreLogo = deal_store_logo($store); ?>
            <?php if ($singleStoreLogo !== ''): ?>
                <img src="<?= e(url($singleStoreLogo)) ?>"
                     alt="<?= e($storeName) ?> deals logo"
                     width="120"
                     height="36"
                     style="height: 36px; width: auto; max-width: 120px; object-fit: contain;">
            <?php endif; ?>
            <div>
                <h1 class="h4 fw-bold mb-0"><?= e($storeName) ?> Deals &amp; Coupons</h1>
                <div class="small text-muted-custom"><?= e((string) $store['domain']) ?> &middot; <?= $totalDeals ?> deals</div>
            </div>
        </div>
        <div class="btn-group btn-group-sm" role="group" aria-label="Sort">
            <a href="<?= e(store_url($slug, $activeCountry) . '?sort=hot') ?>"
               class="btn <?= $sort === 'hot' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">Hot</a>
            <a href="<?= e(store_url($slug, $activeCountry) . '?sort=new') ?>"
               class="btn <?= $sort === 'new' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">New</a>
        </div>
    </div>
    <p class="small text-muted-custom mb-2"><?= e($storeGuideText) ?></p>
    <ul class="small text-muted-custom mb-0 ps-3">
        <?php foreach ($storeGuideLines as $tipLine): ?>
            <li><?= e($tipLine) ?></li>
        <?php endforeach; ?>
    </ul>
</div>

<?php if (empty($deals)): ?>
    <div class="card p-4 text-center">
        <p class="text-muted-custom mb-3">No deals available for this store yet.</p>
        <div><a href="<?= e(url('post-deal.php')) ?>" class="btn btn-primary-custom btn-sm">+ Post a Deal</a></div>
    </div>
<?php else: ?>
    <div class="d-flex flex-column gap-3"
         data-infinite-feed
         data-feed-api="<?= e(url('feed-api.php?' . http_build_query(['mode' => 'store', 'slug' => $slug, 'sort' => $sort, 'country' => $activeCountry]))) ?>"
         data-next-page="<?= $page + 1 ?>">
        <?php foreach ($deals as $idx => $deal): ?>
            <?php $dId = (int) $deal['id']; ?>
            <?= deal_card($deal, $userVotes[$dId] ?? 0, !empty($userBookmarks[$dId]), $idx < 2) ?>
        <?php endforeach; ?>
    </div>
    <div id="feedScrollLoader" class="text-center py-3 d-none small text-muted-custom">
        <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
        Loading more deals...
    </div>
    <div id="feedScrollSentinel" style="height: 2px;"></div>
<?php endif; ?>

<?php if (!empty($storeFaqs)): ?>
    <section class="card p-4 mt-4">
        <h2 class="h6 fw-bold mb-3"><?= e((string) $store['name']) ?> Shopping FAQs</h2>
        <div class="d-flex flex-column gap-3">
            <?php foreach ($storeFaqs as $faq): ?>
                <div>
                    <h3 class="small fw-bold mb-1"><?= e($faq['q']) ?></h3>
                    <p class="small text-muted-custom mb-0"><?= e($faq['a']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
