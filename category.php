<?php
require_once __DIR__ . '/includes/bootstrap.php';
auto_expire_overdue_deals();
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
    $catListStmt = $pdo->prepare(
        "SELECT c.*,
                (SELECT COUNT(*) FROM deals d WHERE d.category_id = c.id AND d.country = ? AND d.status IN ('approved', 'expired')) AS deal_count
         FROM categories c
         ORDER BY c.sort_order ASC, c.id ASC"
    );
    $catListStmt->execute([$activeCountry]);
    $cats = $catListStmt->fetchAll();

    $siteNameDir = setting('site_name', 'OfferDime');
    $pageTitle = $isUsRegion ? 'All US Deal Categories' : 'All Categories';
    $page_description = $isUsRegion
        ? "Explore all US deal categories on {$siteNameDir}: electronics, laptops, fashion, home & kitchen, beauty, and travel savings."
        : "Explore all Indian shopping deal categories on {$siteNameDir}: mobiles, electronics, fashion, grocery, home, health, and travel coupons.";
    $canonical_url = geo_region_url('category', $activeCountry);
    $hreflang_links = seo_hreflang_pairs('category');
    $json_ld = [
        seo_breadcrumb_schema([
            ['name' => 'Home', 'url' => geo_region_url('', $activeCountry)],
            ['name' => 'Categories', 'url' => $canonical_url],
        ]),
    ];
    if (seo_wants_markdown()) {
        $mdLines = ['# ' . ($isUsRegion ? 'All US Deal Categories' : 'All Categories'), '', "> {$page_description}", ''];
        foreach ($cats as $c) {
            $mdLines[] = '- [' . (string) $c['name'] . '](' . category_url((string) $c['slug'], $activeCountry) . ') (' . (int) $c['deal_count'] . ' deals)';
        }
        seo_send_markdown_response(implode("\n", $mdLines) . "\n", $canonical_url);
    }
    require_once __DIR__ . '/includes/header.php';
    ?>
    <h1 class="h4 fw-bold mb-1"><?= $isUsRegion ? 'All US Deal Categories' : 'All Categories' ?></h1>
    <p class="small text-muted-custom mb-3"><?= e($page_description) ?></p>
    <div class="row g-3">
        <?php foreach ($cats as $cat): ?>
            <div class="col-6 col-md-4 col-lg-3">
                <a href="<?= e(category_url((string) $cat['slug'], $activeCountry)) ?>"
                   class="card p-3 text-decoration-none text-dark h-100">
                    <div class="fw-bold mb-1"><?= e((string) $cat['name']) ?></div>
                    <div class="small text-muted-custom"><?= (int) $cat['deal_count'] ?> deals</div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$catStmt = $pdo->prepare('SELECT * FROM categories WHERE slug = ? LIMIT 1');
$catStmt->execute([$slug]);
$category = $catStmt->fetch();

if (!$category) {
    http_response_code(404);
    $pageTitle = 'Category Not Found';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="card p-4 text-center mx-auto" style="max-width: 480px;">
        <h1 class="h5 fw-bold mb-2">Category not found</h1>
        <p class="text-muted-custom mb-3">The category you are looking for does not exist.</p>
        <div><a href="<?= e(url('')) ?>" class="btn btn-primary-custom">Back to Home</a></div>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$catId = (int) $category['id'];
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM deals WHERE category_id = ? AND country = ? AND status IN ('approved', 'expired')");
$countStmt->execute([$catId, $activeCountry]);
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
     WHERE d.category_id = ? AND d.country = ? AND d.status IN ('approved', 'expired')
     ORDER BY {$orderBy}
     LIMIT {$perPage} OFFSET {$offset}"
);
$listStmt->execute([$catId, $activeCountry]);
$deals = $listStmt->fetchAll();

$viewer = current_user();
$viewerId = $viewer ? (int) $viewer['id'] : null;
$dealIds = array_column($deals, 'id');
$userVotes = fetch_user_votes($dealIds, $viewerId);
$userBookmarks = fetch_user_bookmarks($dealIds, $viewerId);

$siteName = setting('site_name', 'OfferDime');
$catName = (string) $category['name'];
$monthYear = date('M Y');
$page_title = $isUsRegion
    ? "{$catName} US Deals, Promo Codes & Discounts ({$monthYear}) | {$siteName}"
    : "{$catName} Deals, Coupons & Offers India ({$monthYear}) | {$siteName}";
$page_description = $isUsRegion
    ? "Browse {$totalDeals} live {$catName} US deals, $ markdowns & verified promo codes across Amazon, Walmart, Target & Best Buy on {$siteName}."
    : "Browse {$totalDeals} live {$catName} deals, ₹ price drops, bank card offers & coupons on Amazon, Flipkart, Myntra & Top Brands on {$siteName}.";
$canonical_url = category_url($slug, $activeCountry);
$hreflang_links = seo_hreflang_pairs('category/' . rawurlencode($slug));
$robots_meta = ($totalDeals === 0 || $sort !== 'hot' || $page > 1) ? 'noindex, follow' : 'index, follow, max-image-preview:large';
$categoryGuideText = seo_category_guide_text($category, $totalDeals, $siteName, $activeCountry);
$categoryFaqs = seo_category_faqs($category, $siteName, $activeCountry);
$json_ld = [
    seo_breadcrumb_schema([
        ['name' => 'Home', 'url' => geo_region_url('', $activeCountry)],
        ['name' => 'Categories', 'url' => geo_region_url('category', $activeCountry)],
        ['name' => $catName, 'url' => $canonical_url],
    ]),
    seo_itemlist_schema($deals, $catName . ($isUsRegion ? ' US Deals on ' : ' Deals in India on ') . $siteName),
    seo_faq_schema($categoryFaqs),
];
if (seo_wants_markdown()) {
    seo_render_collection_markdown($catName . ($isUsRegion ? ' US Deals & Offers' : ' Deals & Offers in India'), $categoryGuideText, $canonical_url, $deals, $categoryFaqs);
}
require_once __DIR__ . '/includes/header.php';
?>

<nav class="deal-breadcrumb mb-2" aria-label="Breadcrumb">
    <a href="<?= e(geo_region_url('', $activeCountry)) ?>">Home</a>
    <span class="mx-1">&rsaquo;</span>
    <a href="<?= e(geo_region_url('category', $activeCountry)) ?>">Categories</a>
    <span class="mx-1">&rsaquo;</span>
    <span><?= e($catName) ?></span>
</nav>

<div class="card p-3 p-md-4 mb-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div>
            <h1 class="h4 fw-bold mb-0"><?= e($catName) ?> Deals &amp; Offers <?= $isUsRegion ? 'in the US' : 'in India' ?></h1>
            <div class="small text-muted-custom"><?= $totalDeals ?> deals found</div>
        </div>
        <div class="btn-group btn-group-sm" role="group" aria-label="Sort">
            <a href="<?= e(category_url($slug, $activeCountry) . '?sort=hot') ?>"
               class="btn <?= $sort === 'hot' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">Hot</a>
            <a href="<?= e(category_url($slug, $activeCountry) . '?sort=new') ?>"
               class="btn <?= $sort === 'new' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">New</a>
        </div>
    </div>
    <p class="small text-muted-custom mb-0"><?= e($categoryGuideText) ?></p>
</div>

<?php if (empty($deals)): ?>
    <div class="card p-4 text-center">
        <p class="text-muted-custom mb-3">No deals available in this category yet.</p>
        <div><a href="<?= e(url('post-deal.php')) ?>" class="btn btn-primary-custom btn-sm">+ Post a Deal</a></div>
    </div>
<?php else: ?>
    <div class="d-flex flex-column gap-3"
         data-infinite-feed
         data-feed-api="<?= e(url('feed-api.php?' . http_build_query(['mode' => 'category', 'slug' => $slug, 'sort' => $sort, 'country' => $activeCountry]))) ?>"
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

<?php if (!empty($categoryFaqs)): ?>
    <section class="card p-4 mt-4">
        <h2 class="h6 fw-bold mb-3"><?= e($catName) ?> Deals FAQs</h2>
        <div class="d-flex flex-column gap-3">
            <?php foreach ($categoryFaqs as $faq): ?>
                <div>
                    <h3 class="small fw-bold mb-1"><?= e($faq['q']) ?></h3>
                    <p class="small text-muted-custom mb-0"><?= e($faq['a']) ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
