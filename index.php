<?php
require_once __DIR__ . '/includes/bootstrap.php';
auto_expire_overdue_deals();
stores_ensure_catalog_and_logos($pdo, false);
geo_maybe_redirect_homepage_to_us();

$siteName = setting('site_name', 'OfferDime');
$activeCountry = geo_active_country();
$isUsRegion = ($activeCountry === 'US');
$curMonthYear = date('M Y');
if ($isUsRegion) {
    $page_title = "Today's Best US Deals, Promo Codes & Online Sales ({$curMonthYear}) | {$siteName}";
    $page_description = "Discover today's best US deals, promo codes & verified markdowns across Amazon, Walmart, Target, Best Buy & Costco on {$siteName}.";
} else {
    $page_title = "Today's Best Online Deals, Loot Offers & Coupons ({$curMonthYear}) | {$siteName}";
    $page_description = "Discover best online deals India, today loot deals, price drops & verified coupons across Amazon, Flipkart, Myntra, Ajio & Top Brands on {$siteName}.";
}
$canonical_url = geo_region_url('', $activeCountry);
$hreflang_links = seo_hreflang_pairs('');

$activeTab = (string) ($_GET['tab'] ?? 'hot');
if (!in_array($activeTab, ['hot', 'new', 'trending'], true)) {
    $activeTab = 'hot';
}

$categorySlug = trim((string) ($_GET['category'] ?? ''));
$storeSlug = trim((string) ($_GET['store'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$stores = get_stores();
$categories = get_categories();

$filterParts = [];
if ($categorySlug !== '') {
    $catName = $categorySlug;
    foreach ($categories as $ct) {
        if ($ct['slug'] === $categorySlug) {
            $catName = (string) $ct['name'];
            break;
        }
    }
    $filterParts[] = $catName;
}
if ($storeSlug !== '') {
    $stName = $storeSlug;
    foreach ($stores as $st) {
        if ($st['slug'] === $storeSlug) {
            $stName = (string) $st['name'];
            break;
        }
    }
    $filterParts[] = $stName;
}

// Brand traffic priority SQL expressions (MariaDB & MySQL safe)
$brandTierExpr = deal_brand_tier_sql('s');
$brandRankExpr = top_brand_rank_sql('s');
$usTierExpr = us_brand_tier_sql('s');

// Tab-specific WHERE & ORDER BY scoped cleanly to active country ('IN' or 'US')
$where = ["d.status IN ('approved', 'expired')", 'd.country = ?'];
$params = [$activeCountry];

if ($activeTab === 'hot') {
    if ($isUsRegion) {
        $where[] = "({$usTierExpr} > 0 OR d.feed_section = 'hot')";
    } else {
        $where[] = "({$brandTierExpr} > 0)";
    }
    $orderBy = " (d.status = 'approved') DESC, d.created_at DESC, d.id DESC ";
} elseif ($activeTab === 'trending') {
    $where[] = "(d.clicks > 0 OR d.views > 0 OR d.feed_section = 'trending')";
    $orderBy = " (d.status = 'approved') DESC, (d.clicks * 5 + d.views) DESC, d.clicks DESC, d.views DESC, d.heat DESC, d.created_at DESC ";
} else {
    if (!$isUsRegion) {
        $where[] = "d.feed_section = 'new'";
    }
    $orderBy = " (d.status = 'approved') DESC, d.created_at DESC, d.id DESC ";
}

if ($categorySlug !== '') {
    $where[] = 'c.slug = ?';
    $params[] = $categorySlug;
}
if ($storeSlug !== '') {
    $where[] = 's.slug = ?';
    $params[] = $storeSlug;
}

$whereSql = implode(' AND ', $where);

$countSql = "SELECT COUNT(*)
             FROM deals d
             JOIN categories c ON c.id = d.category_id
             LEFT JOIN stores s ON s.id = d.store_id
             WHERE {$whereSql}";
$countStmt = $pdo->prepare($countSql);
$countStmt->execute($params);
$totalDeals = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalDeals / $perPage));

$offset = ($page - 1) * $perPage;
$listSql = "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
                   c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
                   (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
            FROM deals d
            LEFT JOIN stores s ON s.id = d.store_id
            JOIN categories c ON c.id = d.category_id
            JOIN users u ON u.id = d.user_id
            WHERE {$whereSql}
            ORDER BY {$orderBy}
            LIMIT {$perPage} OFFSET {$offset}";
$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$deals = $listStmt->fetchAll();

// Fallback for US homepage while initial US feed builds up (< 5 US deals in filtered tab -> backfill other US approved deals)
if ($isUsRegion && $page === 1 && $categorySlug === '' && $storeSlug === '' && count($deals) < 5) {
    $existingUsIds = array_column($deals, 'id');
    $notInSql = !empty($existingUsIds)
        ? (' AND d.id NOT IN (' . implode(',', array_map('intval', $existingUsIds)) . ')')
        : '';
    $needLim = 8 - count($deals);
    $usBackfill = $pdo->query(
        "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
                c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
                (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         JOIN categories c ON c.id = d.category_id
         JOIN users u ON u.id = d.user_id
         WHERE d.status IN ('approved', 'expired')
           AND d.country = 'US'{$notInSql}
         ORDER BY (d.status = 'approved') DESC, d.created_at DESC
         LIMIT {$needLim}"
    )->fetchAll();
    if (!empty($usBackfill)) {
        $deals = array_merge($deals, $usBackfill);
    }
}

// Hottest Deals auto-scroll carousel (up to 12 deals, shown on page 1 when unfiltered)
$hottestDeals = [];
if ($page === 1 && $categorySlug === '' && $storeSlug === '') {
    $hotCarouselStmt = $pdo->prepare(
        "SELECT d.id, d.title, d.slug, d.price, d.currency, d.country, d.heat, d.image
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         WHERE d.status = 'approved'
           AND d.country = ?
         ORDER BY " . ($isUsRegion ? $usTierExpr : $brandTierExpr) . " DESC, d.heat DESC, d.created_at DESC
         LIMIT 12"
    );
    $hotCarouselStmt->execute([$activeCountry]);
    $hottestDeals = $hotCarouselStmt->fetchAll();
}

// Sidebar Widget 2: Top 16 Regional Stores
$usRankExpr = us_top_brand_rank_sql('s');
$topSidebarStores = $pdo->query(
    $isUsRegion
        ? "SELECT s.*,
                  (SELECT COUNT(*) FROM deals d WHERE d.store_id = s.id AND d.country = 'US' AND d.status IN ('approved', 'expired')) AS deal_count
           FROM stores s
           WHERE s.country = 'US'
           ORDER BY {$usRankExpr} ASC,
                    (s.logo IS NOT NULL AND s.logo != '') DESC,
                    deal_count DESC,
                    s.id ASC
           LIMIT 16"
        : "SELECT s.*,
                  (SELECT COUNT(*) FROM deals d WHERE d.store_id = s.id AND d.country = 'IN' AND d.status IN ('approved', 'expired')) AS deal_count
           FROM stores s
           WHERE s.country = 'IN'
           ORDER BY {$brandRankExpr} ASC,
                    (s.logo IS NOT NULL AND s.logo != '') DESC,
                    deal_count DESC,
                    s.id ASC
           LIMIT 16"
)->fetchAll();

$sidebarNewStmt = $pdo->prepare(
    "SELECT d.id, d.title, d.slug, d.price, d.mrp, d.currency, d.country, d.image
     FROM deals d
     WHERE d.status = 'approved' AND d.country = ?
     ORDER BY d.created_at DESC
     LIMIT 5"
);
$sidebarNewStmt->execute([$activeCountry]);
$sidebarNewDeals = $sidebarNewStmt->fetchAll();

// Sidebar Widget: Mobile & Electronics Deals
$sidebarMobileStmt = $pdo->prepare(
    "SELECT d.id, d.title, d.slug, d.price, d.mrp, d.currency, d.country, d.image,
            c.name AS category_name, c.slug AS category_slug, s.name AS store_name
     FROM deals d
     JOIN categories c ON c.id = d.category_id
     LEFT JOIN stores s ON s.id = d.store_id
     WHERE d.status = 'approved'
       AND d.country = ?
       AND LOWER(COALESCE(c.slug, '')) IN ('mobiles', 'electronics')
     ORDER BY (LOWER(c.slug) = 'mobiles') DESC, " . ($isUsRegion ? $usTierExpr : $brandTierExpr) . " DESC, d.created_at DESC
     LIMIT 6"
);
$sidebarMobileStmt->execute([$activeCountry]);
$sidebarMobileElecDeals = $sidebarMobileStmt->fetchAll();

// Sidebar Widget 3: Latest 4 Discussions / Comments scoped to active region
$sidebarDiscStmt = $pdo->prepare(
    "SELECT cm.body, cm.created_at, d.title AS deal_title, d.slug AS deal_slug, d.country, u.name AS user_name
     FROM comments cm
     JOIN deals d ON d.id = cm.deal_id
     JOIN users u ON u.id = cm.user_id
     WHERE cm.status = 'visible' AND d.status IN ('approved', 'expired') AND d.country = ?
     ORDER BY cm.created_at DESC
     LIMIT 4"
);
$sidebarDiscStmt->execute([$activeCountry]);
$sidebarDiscussions = $sidebarDiscStmt->fetchAll();

$viewer = current_user();
$viewerId = $viewer ? (int) $viewer['id'] : null;
$dealIds = array_column($deals, 'id');
$userVotes = fetch_user_votes($dealIds, $viewerId);
$userBookmarks = fetch_user_bookmarks($dealIds, $viewerId);

$buildTabUrl = static function (string $tab) use ($categorySlug, $storeSlug, $activeCountry): string {
    $query = ['tab' => $tab];
    if ($categorySlug !== '') {
        $query['category'] = $categorySlug;
    }
    if ($storeSlug !== '') {
        $query['store'] = $storeSlug;
    }
    return geo_region_url('?' . http_build_query($query), $activeCountry);
};

$buildPageUrl = static function (int $targetPage) use ($activeTab, $categorySlug, $storeSlug, $activeCountry): string {
    $query = ['tab' => $activeTab, 'page' => $targetPage];
    if ($categorySlug !== '') {
        $query['category'] = $categorySlug;
    }
    if ($storeSlug !== '') {
        $query['store'] = $storeSlug;
    }
    return geo_region_url('?' . http_build_query($query), $activeCountry);
};

$postDealHref = is_logged_in()
    ? url('post-deal.php')
    : url('?auth=login&next=' . rawurlencode('/post-deal.php'));

$canonical_url = ($activeTab === 'hot')
    ? geo_region_url('', $activeCountry)
    : geo_region_url('?tab=' . urlencode($activeTab), $activeCountry);
$robots_meta = ($categorySlug !== '' || $storeSlug !== '' || $page > 1)
    ? 'noindex, follow'
    : 'index, follow, max-image-preview:large';
$json_ld = [
    seo_website_schema($siteName, $activeCountry),
    seo_organization_schema($siteName),
    seo_itemlist_schema($deals, ($isUsRegion ? 'Featured US Deals on ' : 'Featured Deals in India on ') . $siteName),
];

if (seo_wants_markdown()) {
    seo_render_homepage_markdown($siteName, $activeCountry, $page_description, $canonical_url, $deals, $categories, $topSidebarStores);
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="seo-home-hero card p-3 px-md-4 mb-3">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <div class="min-w-0">
            <?php if ($isUsRegion): ?>
                <h1 class="h5 fw-bold mb-1 seo-home-h1">Today&rsquo;s Best US Deals, Promo Codes &amp; Clearance Sales</h1>
                <p class="small text-muted-custom mb-0">
                    Live $ price drops, Rollbacks &amp; verified coupons from Amazon US, Walmart, Target, Best Buy &amp; Costco.
                </p>
            <?php else: ?>
                <h1 class="h5 fw-bold mb-1 seo-home-h1">Today&rsquo;s Best Deals, Coupons &amp; Loot Offers in India</h1>
                <p class="small text-muted-custom mb-0">
                    Live &#8377; price drops, bank card discounts &amp; promo codes from Amazon India, Flipkart, Myntra, Ajio, boAt &amp; Top 100 Brands.
                </p>
            <?php endif; ?>
        </div>
        <div class="d-flex flex-wrap gap-1 flex-shrink-0">
            <?php if ($isUsRegion): ?>
                <a href="<?= e(url('us/deals/under-10')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Under $10</a>
                <a href="<?= e(url('us/deals/under-25')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Under $25</a>
                <a href="<?= e(url('us/deals/amazon-lightning-deals')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Amazon Lightning</a>
                <a href="<?= e(url('us/deals/laptop-deals-under-500')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Laptops Under $500</a>
                <a href="<?= e(url('us/sale/black-friday-deals')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Black Friday</a>
                <a href="<?= e(url('us/store')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">US Stores</a>
            <?php else: ?>
                <a href="<?= e(url('deals/under-499')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Under &#8377;499</a>
                <a href="<?= e(url('deals/under-999')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Under &#8377;999</a>
                <a href="<?= e(url('deals/best-5g-phones-under-15000')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">5G Phones &lt; &#8377;15K</a>
                <a href="<?= e(url('deals/laptops-under-50000')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Laptops &lt; &#8377;50K</a>
                <a href="<?= e(url('deals/amazon-bank-offers')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Amazon Bank Offers</a>
                <a href="<?= e(url('store')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Top 100 Brands</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<div class="feed-layout">
    <!-- Left Main Feed Column (924px on desktop) -->
    <div class="feed-main-col">
        <!-- Feed Tabs Bar -->
        <div class="card mb-3 overflow-hidden">
            <div class="feed-tabs-bar">
                <ul class="nav feed-tabs">
                    <li class="nav-item">
                        <a class="nav-link <?= $activeTab === 'hot' ? 'active' : '' ?>" href="<?= e($buildTabUrl('hot')) ?>">
                            Top Brand
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $activeTab === 'new' ? 'active' : '' ?>" href="<?= e($buildTabUrl('new')) ?>">
                            New
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $activeTab === 'trending' ? 'active' : '' ?>" href="<?= e($buildTabUrl('trending')) ?>">
                            Trending
                        </a>
                    </li>
                </ul>
                <span class="feed-deal-count-pill tabular-nums d-none d-sm-inline">
                    <?= $totalDeals ?> deals
                </span>
            </div>

            <?php if (!empty($hottestDeals)): ?>
                <div class="p-3 p-md-4 hottest-strip-section" data-hottest-carousel>
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="small fw-bold text-uppercase hottest-section-label d-inline-flex align-items-center gap-2">
                            <span class="hottest-live-dot" aria-hidden="true"></span>
                            &#128293; Hottest Deals Today
                        </span>
                        <div class="d-flex align-items-center gap-1">
                            <button type="button" class="btn btn-light border btn-sm hottest-nav-btn" data-hottest-prev aria-label="Scroll hottest deals left">&lsaquo;</button>
                            <button type="button" class="btn btn-light border btn-sm hottest-nav-btn" data-hottest-next aria-label="Scroll hottest deals right">&rsaquo;</button>
                        </div>
                    </div>
                    <div class="hottest-strip" data-hottest-track>
                        <?php foreach ($hottestDeals as $hd): ?>
                            <a href="<?= e(deal_url((string) $hd['slug'])) ?>" class="hottest-mini-card">
                                <span class="hottest-thumb-box">
                                    <?php if (!empty($hd['image'])): ?>
                                        <img src="<?= e(url((string) $hd['image'])) ?>"
                                             alt="<?= e((string) $hd['title']) ?>"
                                             width="56" height="56"
                                             class="hottest-mini-thumb"
                                             loading="lazy"
                                             decoding="async">
                                    <?php else: ?>
                                        <span class="hottest-mini-thumb d-flex align-items-center justify-content-center fw-bold text-muted-custom">%</span>
                                    <?php endif; ?>
                                </span>
                                <div class="min-w-0 flex-grow-1">
                                    <div class="small fw-bold tabular-nums text-hot" style="font-size: 0.78rem;">
                                        <?= (int) $hd['heat'] ?>&deg;
                                    </div>
                                    <div class="hottest-mini-title"><?= e((string) $hd['title']) ?></div>
                                    <div class="fw-bold tabular-nums hottest-mini-price">
                                        <?= ($hd['price'] !== null && (float) $hd['price'] > 0) ? e(format_deal_price($hd['price'], (string) ($hd['currency'] ?? geo_currency_for_country($activeCountry)), false)) : 'FREE' ?>
                                    </div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($filterParts)): ?>
            <div class="d-flex align-items-center justify-content-between bg-white border rounded-3 px-3 py-2 mb-3">
                <div class="fw-semibold">
                    <?= e(implode(' • ', $filterParts)) ?> Deals
                </div>
                <a href="<?= e(url('?tab=' . urlencode($activeTab))) ?>" class="small text-decoration-none fw-semibold" style="color: var(--primary);">
                    Clear filter
                </a>
            </div>
        <?php endif; ?>

        <?php if (empty($deals)): ?>
            <div class="card p-4 p-md-5 text-center">
                <?php if ($page > 1 && $totalDeals > 0): ?>
                    <h1 class="h5 fw-bold mb-2">No more deals</h1>
                    <p class="text-muted-custom mb-3">There are no deals on this page.</p>
                    <div>
                        <a href="<?= e($buildPageUrl(1)) ?>" class="btn btn-primary-custom px-4">Go to Page 1</a>
                    </div>
                <?php elseif ($activeTab === 'trending'): ?>
                    <h1 class="h5 fw-bold mb-2">No trending deals right now</h1>
                    <p class="text-muted-custom mb-3">Browse all active offers in the Top Brand or New tab.</p>
                    <div>
                        <a href="<?= e($buildTabUrl('new')) ?>" class="btn btn-primary-custom px-4">View New Deals</a>
                    </div>
                <?php else: ?>
                    <div class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle"
                         style="width: 64px; height: 64px; background-color: var(--primary-soft); color: var(--primary);">
                        <svg width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path d="M20.59 13.41 13.42 20.58a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82Z"></path>
                            <circle cx="7" cy="7" r="1.5"></circle>
                        </svg>
                    </div>
                    <h1 class="h5 fw-bold mb-2">No deals yet. Post the first deal!</h1>
                    <p class="text-muted-custom mb-4">
                        Found a great discount? Share it with the community.
                    </p>
                    <div>
                        <a href="<?= e($postDealHref) ?>" class="btn btn-primary-custom px-4 py-2">
                            + Post Deal
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <?php
            $apiQuery = [
                'mode'     => 'home',
                'tab'      => $activeTab,
                'country'  => $activeCountry,
                'category' => $categorySlug,
                'store'    => $storeSlug,
            ];
            ?>
            <div class="d-flex flex-column"
                 style="gap: 13px;"
                 data-infinite-feed
                 data-feed-api="<?= e(url('feed-api.php?' . http_build_query($apiQuery))) ?>"
                 data-has-more="<?= $page < $totalPages ? '1' : '0' ?>"
                 data-next-page="<?= $page + 1 ?>">
                <?php foreach ($deals as $idx => $deal): ?>
                    <?php $dId = (int) $deal['id']; ?>
                    <?= deal_card($deal, $userVotes[$dId] ?? 0, !empty($userBookmarks[$dId]), $idx < 2) ?>
                    <?php if (($idx + 1) % 7 === 0): ?>
                        <?= render_ad_slot() ?>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <div id="feedScrollLoader" class="text-center py-3 d-none small text-muted-custom">
                <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                Loading more deals...
            </div>
            <div id="feedScrollSentinel" style="height: 2px;"></div>

            <?php if ($totalPages > 1 || $page > 1): ?>
                <noscript>
                <nav class="d-flex align-items-center justify-content-between card p-3 mt-3 flex-row" aria-label="Pagination">
                    <?php if ($page > 1): ?>
                        <a href="<?= e($buildPageUrl($page - 1)) ?>" class="btn btn-outline-secondary btn-sm px-3">
                            &larr; Previous
                        </a>
                    <?php else: ?>
                        <span class="btn btn-outline-secondary btn-sm px-3 disabled">&larr; Previous</span>
                    <?php endif; ?>

                    <span class="small fw-semibold text-muted-custom tabular-nums">
                        Page <?= $page ?> of <?= $totalPages ?>
                    </span>

                    <?php if ($page < $totalPages): ?>
                        <a href="<?= e($buildPageUrl($page + 1)) ?>" class="btn btn-outline-secondary btn-sm px-3">
                            Next &rarr;
                        </a>
                    <?php else: ?>
                        <span class="btn btn-outline-secondary btn-sm px-3 disabled">Next &rarr;</span>
                    <?php endif; ?>
                </nav>
                </noscript>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <!-- Right Sidebar Column (316px on desktop) -->
    <aside class="feed-sidebar-col d-none d-lg-flex flex-column gap-3">
        <!-- Widget 1: New Deals -->
        <?php if (!empty($sidebarNewDeals)): ?>
            <div class="sidebar-widget sidebar-widget--new">
                <div class="sidebar-widget-header">
                    <span>New Deals</span>
                    <span class="badge rounded-pill badge-fresh">Fresh</span>
                </div>
                <div>
                    <?php foreach ($sidebarNewDeals as $nd): ?>
                        <?php $ndPct = discount_percent($nd['price'], $nd['mrp']); ?>
                        <a href="<?= e(deal_url((string) $nd['slug'])) ?>" class="sidebar-mini-item">
                            <span class="sidebar-thumb-box">
                                <?php if (!empty($nd['image'])): ?>
                                    <img src="<?= e(url((string) $nd['image'])) ?>"
                                         alt="<?= e((string) $nd['title']) ?>"
                                         width="52" height="52"
                                         class="sidebar-mini-thumb"
                                         loading="lazy"
                                         decoding="async">
                                <?php else: ?>
                                    <span class="sidebar-mini-thumb d-flex align-items-center justify-content-center fw-bold text-muted-custom">%</span>
                                <?php endif; ?>
                            </span>
                            <div class="min-w-0 flex-grow-1">
                                <div class="hottest-mini-title mb-1"><?= e((string) $nd['title']) ?></div>
                                <div class="sidebar-mini-price tabular-nums">
                                    <strong style="color: var(--primary);">
                                        <?= ($nd['price'] !== null && (float) $nd['price'] > 0) ? e(format_deal_price($nd['price'], (string) ($nd['currency'] ?? geo_currency_for_country($activeCountry)), false)) : 'FREE' ?>
                                    </strong>
                                    <?php if ($ndPct > 0): ?>
                                        <span class="ms-1 fw-bold" style="color: var(--discount); font-size: 0.78rem;">
                                            <?= $ndPct ?>% Off
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <a href="<?= e($buildTabUrl('new')) ?>" class="sidebar-widget-footer">
                    View All New Deals &rarr;
                </a>
            </div>
        <?php endif; ?>

        <!-- Widget 1B: Mobile & Electronics Deals -->
        <?php if (!empty($sidebarMobileElecDeals)): ?>
            <div class="sidebar-widget sidebar-widget--tech">
                <div class="sidebar-widget-header">
                    <span>Mobile &amp; Electronics</span>
                    <div class="d-flex align-items-center gap-1">
                        <a href="<?= e(category_url('mobiles')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Mobiles</a>
                        <a href="<?= e(category_url('electronics')) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">Electronics</a>
                    </div>
                </div>
                <div>
                    <?php foreach ($sidebarMobileElecDeals as $md): ?>
                        <?php $mdPct = discount_percent($md['price'], $md['mrp']); ?>
                        <a href="<?= e(deal_url((string) $md['slug'])) ?>" class="sidebar-mini-item">
                            <span class="sidebar-thumb-box">
                                <?php if (!empty($md['image'])): ?>
                                    <img src="<?= e(url((string) $md['image'])) ?>"
                                         alt="<?= e((string) $md['title']) ?>"
                                         width="52" height="52"
                                         class="sidebar-mini-thumb"
                                         loading="lazy"
                                         decoding="async">
                                <?php else: ?>
                                    <span class="sidebar-mini-thumb d-flex align-items-center justify-content-center fw-bold text-muted-custom">%</span>
                                <?php endif; ?>
                            </span>
                            <div class="min-w-0 flex-grow-1">
                                <div class="hottest-mini-title mb-1"><?= e((string) $md['title']) ?></div>
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <div class="sidebar-mini-price tabular-nums">
                                        <strong style="color: var(--primary);">
                                            <?= ($md['price'] !== null && (float) $md['price'] > 0) ? e(format_deal_price($md['price'], (string) ($md['currency'] ?? geo_currency_for_country($activeCountry)), false)) : 'Check Deal' ?>
                                        </strong>
                                        <?php if ($mdPct > 0): ?>
                                            <span class="ms-1 fw-bold" style="color: var(--discount); font-size: 0.78rem;">
                                                <?= $mdPct ?>% Off
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="small text-muted-custom text-truncate" style="font-size: 0.7rem;">
                                        <?= e((string) ($md['category_name'] ?? '')) ?>
                                    </span>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex border-top">
                    <a href="<?= e(category_url('mobiles')) ?>" class="sidebar-widget-footer flex-grow-1 border-top-0 border-end">
                        Mobiles &rarr;
                    </a>
                    <a href="<?= e(category_url('electronics')) ?>" class="sidebar-widget-footer flex-grow-1 border-top-0">
                        Electronics &rarr;
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Widget 2: Top Stores Grid -->
        <?php if (!empty($topSidebarStores)): ?>
            <div class="sidebar-widget sidebar-widget--stores">
                <div class="sidebar-widget-header">
                    <span>Top Stores</span>
                </div>
                <div class="sidebar-store-grid">
                    <?php foreach ($topSidebarStores as $st): ?>
                        <a href="<?= e(store_url((string) $st['slug'])) ?>"
                           class="sidebar-store-tile justify-content-center <?= $storeSlug === $st['slug'] ? 'active' : '' ?>"
                           title="<?= e((string) $st['name']) ?> Deals">
                            <?php if (!empty($st['logo'])): ?>
                                <img src="<?= e(url((string) $st['logo'])) ?>"
                                     alt="<?= e((string) $st['name']) ?>"
                                     class="sidebar-store-logo"
                                     loading="lazy">
                            <?php else: ?>
                                <span class="avatar-circle" style="background-color: var(--primary-soft); color: var(--primary-dark);">
                                    <?= e(strtoupper(mb_substr((string) $st['name'], 0, 1, 'UTF-8'))) ?>
                                </span>
                                <span class="text-truncate"><?= e((string) $st['name']) ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                <a href="<?= e(geo_region_url('store', $activeCountry)) ?>" class="sidebar-widget-footer">
                    View All Stores &rarr;
                </a>
            </div>
        <?php endif; ?>

        <!-- Widget 3: Latest Discussions -->
        <?php if (!empty($sidebarDiscussions)): ?>
            <div class="sidebar-widget sidebar-widget--chat">
                <div class="sidebar-widget-header">
                    <span>Latest Discussions</span>
                </div>
                <div>
                    <?php foreach ($sidebarDiscussions as $disc): ?>
                        <a href="<?= e(deal_url((string) $disc['deal_slug'], (string) ($disc['country'] ?? $activeCountry)) . '#comments') ?>" class="sidebar-mini-item align-items-start">
                            <span class="avatar-circle mt-1">
                                <?= e(strtoupper(mb_substr((string) $disc['user_name'], 0, 1, 'UTF-8'))) ?>
                            </span>
                            <div class="min-w-0 flex-grow-1">
                                <div class="hottest-mini-title mb-1"><?= e((string) $disc['deal_title']) ?></div>
                                <div class="small text-muted-custom text-truncate" style="font-size: 0.75rem;">
                                    <?= e((string) $disc['body']) ?>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Widget 4: Telegram (India ONLY) & Safe Ad Slot -->
        <?php
        $tgChannelHandle = ltrim(trim(setting('telegram_channel_id')), '@');
        $tgInviteUrl = (!$isUsRegion && $tgChannelHandle !== '' && preg_match('/^[a-zA-Z0-9_]{4,}$/', $tgChannelHandle))
            ? ('https://t.me/' . $tgChannelHandle)
            : '';
        ?>
        <?php if ($tgInviteUrl !== ''): ?>
            <div class="sidebar-widget sidebar-widget--tg p-3">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle text-white flex-shrink-0"
                          style="width: 32px; height: 32px; background-color: #0284C7;">
                        <svg width="16" height="16" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M9.78 18.65l.28-4.23 7.68-6.92c.34-.31-.07-.46-.52-.19L7.74 13.3 3.64 12c-.88-.25-.89-.86.2-1.3l15.97-6.16c.73-.33 1.43.18 1.15 1.3l-2.72 12.81c-.19.91-.74 1.13-1.5.71L12.6 16.3l-1.99 1.93c-.23.23-.42.42-.83.42z"/>
                        </svg>
                    </span>
                    <h2 class="h6 fw-bold mb-0">Join our Telegram</h2>
                </div>
                <p class="small text-muted-custom mb-3">
                    Get instant alerts for loot deals, flash sales, and price drops.
                </p>
                <a href="<?= e($tgInviteUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary-custom btn-sm w-100">
                    Join @<?= e($tgChannelHandle) ?>
                </a>
            </div>
        <?php endif; ?>

        <?= render_ad_slot() ?>
    </aside>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
