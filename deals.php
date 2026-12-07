<?php
/**
 * Programmatic SEO Landing Pages:
 *  - /deals/<slug>  (Store+Category combos & Price-Bracket pages)
 *  - /sale/<slug>   (Evergreen Festival & Mega Sale Hubs)
 */
require_once __DIR__ . '/includes/bootstrap.php';
auto_expire_overdue_deals();
geo_maybe_redirect_homepage_to_us();

$activeCountry = geo_active_country();
$isUsRegion = ($activeCountry === 'US');
$comboSlug = trim((string) ($_GET['slug'] ?? ''));
$saleSlug = trim((string) ($_GET['sale'] ?? ''));

$isSaleHub = ($saleSlug !== '');
$activeSlug = $isSaleHub ? $saleSlug : $comboSlug;
$hub = seo_resolve_programmatic_hub($pdo, $activeSlug, $isSaleHub, $activeCountry);

if ($hub === null) {
    require __DIR__ . '/404.php';
    exit;
}

$siteName = setting('site_name', 'OfferDime');
$canonical_url = geo_region_url(($isSaleHub ? 'sale/' : 'deals/') . $activeSlug, $activeCountry);
$page_title = (string) $hub['title'] . ' | ' . $siteName;
$page_description = (string) $hub['desc'];

$where = ["d.status IN ('approved', 'expired')", 'd.country = ?'];
$params = [$activeCountry];

if (!empty($hub['store_slug'])) {
    $where[] = 's.slug = ?';
    $params[] = (string) $hub['store_slug'];
}
if (!empty($hub['cat_slug'])) {
    $where[] = 'c.slug = ?';
    $params[] = (string) $hub['cat_slug'];
}
if (!empty($hub['max_price'])) {
    $where[] = 'd.price IS NOT NULL AND d.price > 0 AND d.price <= ?';
    $params[] = (float) $hub['max_price'];
}
if (!empty($hub['keyword'])) {
    $where[] = '(d.title LIKE ? OR d.description LIKE ?)';
    $kw = '%' . (string) $hub['keyword'] . '%';
    $params[] = $kw;
    $params[] = $kw;
}

$whereSql = implode(' AND ', $where);
$brandExpr = $isUsRegion ? us_brand_tier_sql('s') : deal_brand_tier_sql('s');
$stmt = $pdo->prepare(
    "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
            c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
            (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     JOIN users u ON u.id = d.user_id
     WHERE {$whereSql}
     ORDER BY (d.status = 'approved') DESC, {$brandExpr} DESC, d.heat DESC, d.created_at DESC
     LIMIT 30"
);
$stmt->execute($params);
$exactDeals = $stmt->fetchAll();
$deals = $exactDeals;
$isDynamicEmpty = (!empty($hub['is_dynamic']) && empty($exactDeals));
$robots_meta = $isDynamicEmpty ? 'noindex, follow' : 'index, follow, max-image-preview:large';

// Fallback to latest active regional deals if exact filter currently has < 1 deal
if (empty($deals)) {
    $fallbackStmt = $pdo->prepare(
        "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
                c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
                (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         JOIN categories c ON c.id = d.category_id
         JOIN users u ON u.id = d.user_id
         WHERE d.status = 'approved' AND d.country = ? AND (d.expires_at IS NULL OR d.expires_at > NOW())
         ORDER BY {$brandExpr} DESC, d.heat DESC, d.created_at DESC
         LIMIT 12"
    );
    $fallbackStmt->execute([$activeCountry]);
    $deals = $fallbackStmt->fetchAll();
}

$viewer = current_user();
$viewerId = $viewer ? (int) $viewer['id'] : null;
$dealIds = array_column($deals, 'id');
$userVotes = fetch_user_votes($dealIds, $viewerId);
$userBookmarks = fetch_user_bookmarks($dealIds, $viewerId);

$hubFaqs = $isUsRegion
    ? [
        [
            'q' => "How are US deals curated for {$hub['h1']}?",
            'a' => "US offers on {$siteName} are continuously updated from verified retail feeds and community submissions with live USD price checks.",
        ],
        [
            'q' => "Do these US offers include promo codes and store Rollbacks?",
            'a' => "Yes, verified coupon codes, digital clip-on coupons, and store markdowns from Walmart, Amazon, Target, and Best Buy are highlighted clearly.",
        ],
    ]
    : [
        [
            'q' => "How are deals curated for {$hub['h1']}?",
            'a' => "Deals on {$siteName} are continuously updated from verified affiliate feeds and community submissions with live price checks.",
        ],
        [
            'q' => "Do these offers include bank card discounts?",
            'a' => "Yes, whenever an offer supports instant SBI, HDFC, ICICI, or Axis card savings, we highlight the discount inside the deal details.",
        ],
    ];

$json_ld = [
    seo_breadcrumb_schema([
        ['name' => 'Home', 'url' => geo_region_url('', $activeCountry)],
        ['name' => (string) $hub['h1'], 'url' => $canonical_url],
    ]),
    seo_itemlist_schema($deals, (string) $hub['title']),
    seo_faq_schema($hubFaqs),
];

require_once __DIR__ . '/includes/header.php';
?>

<nav class="deal-breadcrumb mb-2" aria-label="Breadcrumb">
    <a href="<?= e(geo_region_url('', $activeCountry)) ?>">Home</a>
    <span class="mx-1">&rsaquo;</span>
    <span><?= e((string) $hub['h1']) ?></span>
</nav>

<div class="card p-3 p-md-4 mb-3">
    <h1 class="h4 fw-bold mb-2"><?= e((string) $hub['h1']) ?></h1>
    <p class="small text-muted-custom mb-0"><?= e((string) $hub['desc']) ?></p>
</div>

<div class="d-flex flex-column gap-3">
    <?php foreach ($deals as $idx => $deal): ?>
        <?php $dId = (int) $deal['id']; ?>
        <?= deal_card($deal, $userVotes[$dId] ?? 0, !empty($userBookmarks[$dId]), $idx < 2) ?>
    <?php endforeach; ?>
</div>

<section class="card p-4 mt-4">
    <h2 class="h6 fw-bold mb-3">Frequently Asked Questions</h2>
    <div class="d-flex flex-column gap-3">
        <?php foreach ($hubFaqs as $faq): ?>
            <div>
                <h3 class="small fw-bold mb-1"><?= e($faq['q']) ?></h3>
                <p class="small text-muted-custom mb-0"><?= e($faq['a']) ?></p>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
