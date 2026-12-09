<?php
require_once __DIR__ . '/includes/bootstrap.php';
auto_expire_overdue_deals();

$slug = trim((string) ($_GET['slug'] ?? ''));
$deal = null;

if ($slug !== '') {
    $stmt = $pdo->prepare(
        'SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type, s.domain AS store_domain,
                c.name AS category_name, c.slug AS category_slug, u.name AS user_name, u.points AS user_points
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         JOIN categories c ON c.id = d.category_id
         JOIN users u ON u.id = d.user_id
         WHERE d.slug = ?
         LIMIT 1'
    );
    $stmt->execute([$slug]);
    $deal = $stmt->fetch();
}

$viewer = current_user();
$canViewUnpublished = false;
if ($deal && $viewer) {
    $isOwner = ((int) $viewer['id'] === (int) $deal['user_id']);
    $canViewUnpublished = ($isOwner || current_admin_user() !== null);
}

$isPublic = $deal && in_array($deal['status'], ['approved', 'expired'], true);
if (!$deal || (!$isPublic && !$canViewUnpublished)) {
    http_response_code(404);
    $pageTitle = 'Deal Not Found';
    $noindex = true;
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="card p-4 p-md-5 text-center mx-auto" style="max-width: 520px;">
        <div class="display-6 fw-bold text-muted-custom mb-2">404</div>
        <h1 class="h4 fw-bold mb-2">Deal not found</h1>
        <p class="text-muted-custom mb-4">
            This deal may have been removed or is not publicly available yet.
        </p>
        <div>
            <a href="<?= e(url('')) ?>" class="btn btn-primary-custom px-4">Back to Home</a>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// Count view once per session per deal
$dealId = (int) $deal['id'];
if (!isset($_SESSION['viewed_deals']) || !is_array($_SESSION['viewed_deals'])) {
    $_SESSION['viewed_deals'] = [];
}
if (empty($_SESSION['viewed_deals'][$dealId])) {
    $_SESSION['viewed_deals'][$dealId] = true;
    $pdo->prepare('UPDATE deals SET views = views + 1 WHERE id = ?')->execute([$dealId]);
    $deal['views'] = (int) $deal['views'] + 1;
    maybe_promote_deal_to_trending($pdo, $dealId);
}

// Comment sort order
$commentSort = (string) ($_GET['csort'] ?? 'newest');
if (!in_array($commentSort, ['newest', 'oldest'], true)) {
    $commentSort = 'newest';
}
$topOrderSql = $commentSort === 'newest' ? 'DESC' : 'ASC';

// Fetch comments (top-level + 1-level nested replies)
$commentsStmt = $pdo->prepare(
    "SELECT c.id, c.deal_id, c.user_id, c.parent_id, c.body, c.created_at, u.name AS user_name
     FROM comments c
     JOIN users u ON u.id = c.user_id
     WHERE c.deal_id = ? AND c.status = 'visible'
     ORDER BY c.created_at ASC"
);
$commentsStmt->execute([$dealId]);
$allComments = $commentsStmt->fetchAll();

$topComments = [];
$repliesByParent = [];
foreach ($allComments as $cm) {
    if (empty($cm['parent_id'])) {
        $topComments[] = $cm;
    } else {
        $repliesByParent[(int) $cm['parent_id']][] = $cm;
    }
}
if ($commentSort === 'newest') {
    $topComments = array_reverse($topComments);
}

// Determine deal country ('IN' or 'US') and format currency accordingly
$dealCountry = geo_normalize_country($deal['country'] ?? 'IN');
$dealCurrency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($dealCountry))));
$isUsDeal = ($dealCountry === 'US' || $dealCurrency === 'USD');

// Ensure /us/... header & chrome matches the deal's own country
if ($isUsDeal) {
    $_GET['geo'] = 'US';
}

// Fetch 6-8 live similar active deals in the same Country + Category / Store
$storeIdForSim = (int) ($deal['store_id'] ?? 0);
$relatedStmt = $pdo->prepare(
    "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
            c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
            (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     JOIN users u ON u.id = d.user_id
     WHERE d.id != ?
       AND d.country = ?
       AND d.status = 'approved'
       AND (d.expires_at IS NULL OR d.expires_at > NOW())
       AND (d.category_id = ? OR (? > 0 AND d.store_id = ?))
     ORDER BY (d.category_id = ?) DESC, (d.store_id = ?) DESC, d.heat DESC, d.created_at DESC
     LIMIT 8"
);
$relatedStmt->execute([
    $dealId,
    $dealCountry,
    (int) $deal['category_id'],
    $storeIdForSim,
    $storeIdForSim,
    (int) $deal['category_id'],
    $storeIdForSim,
]);
$relatedDeals = $relatedStmt->fetchAll();

// Fallback if same category/store had < 4 active offers in this region
if (count($relatedDeals) < 4) {
    $excludeIds = array_merge([$dealId], array_column($relatedDeals, 'id'));
    $inPh = implode(',', array_fill(0, count($excludeIds), '?'));
    $moreStmt = $pdo->prepare(
        "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
                c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
                (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         JOIN categories c ON c.id = d.category_id
         JOIN users u ON u.id = d.user_id
         WHERE d.id NOT IN ({$inPh})
           AND d.country = ?
           AND d.status = 'approved'
           AND (d.expires_at IS NULL OR d.expires_at > NOW())
         ORDER BY d.heat DESC, d.created_at DESC
         LIMIT " . (8 - count($relatedDeals))
    );
    $moreStmt->execute(array_merge($excludeIds, [$dealCountry]));
    $relatedDeals = array_merge($relatedDeals, $moreStmt->fetchAll());
}

// Sidebar data scoped cleanly to deal country
$sidebarHotStmt = $pdo->prepare(
    "SELECT d.id, d.title, d.slug, d.price, d.currency, d.country, d.heat, d.image
     FROM deals d
     WHERE d.status = 'approved' AND d.country = ?
     ORDER BY d.heat DESC, d.created_at DESC
     LIMIT 5"
);
$sidebarHotStmt->execute([$dealCountry]);
$sidebarHottest = $sidebarHotStmt->fetchAll();

$sidebarDiscStmt = $pdo->prepare(
    "SELECT cm.body, cm.created_at, d.title AS deal_title, d.slug AS deal_slug, d.country, u.name AS user_name
     FROM comments cm
     JOIN deals d ON d.id = cm.deal_id
     JOIN users u ON u.id = cm.user_id
     WHERE cm.status = 'visible' AND d.status IN ('approved', 'expired') AND d.country = ?
     ORDER BY cm.created_at DESC
     LIMIT 5"
);
$sidebarDiscStmt->execute([$dealCountry]);
$sidebarDiscussions = $sidebarDiscStmt->fetchAll();

$allStores = array_values(array_filter(get_stores(), static fn (array $s): bool => strtoupper((string) ($s['country'] ?? 'IN')) === $dealCountry));

// Fetch user votes & bookmarks for this deal + related deals in one query each
$voteDealIds = array_merge([$dealId], array_column($relatedDeals, 'id'));
$viewerId = $viewer ? (int) $viewer['id'] : null;
$userVotes = fetch_user_votes($voteDealIds, $viewerId);
$userBookmarks = fetch_user_bookmarks($voteDealIds, $viewerId);
$currentDealVote = $userVotes[$dealId] ?? 0;
$isCurrentBookmarked = !empty($userBookmarks[$dealId]);

// Community Working / Not Working deal feedback counts
$fbStmt = $pdo->prepare(
    "SELECT
        SUM(status = 'working') AS working_count,
        SUM(status = 'not_working') AS not_working_count
     FROM deal_feedback
     WHERE deal_id = ?"
);
$fbStmt->execute([$dealId]);
$fbRow = $fbStmt->fetch() ?: [];
$workingCount = (int) ($fbRow['working_count'] ?? 0);
$notWorkingCount = (int) ($fbRow['not_working_count'] ?? 0);

$userFbStmt = $pdo->prepare('SELECT status FROM deal_feedback WHERE deal_id = ? AND ip_hash = ? LIMIT 1');
$userFbStmt->execute([$dealId, hash('sha256', client_ip() . APP_SECRET)]);
$currentUserFeedback = (string) ($userFbStmt->fetchColumn() ?: '');
$canOwnerModify = user_can_modify_deal($deal, $viewer);

// Build SEO metadata, Product + INR Offer + BreadcrumbList JSON-LD
$siteName = setting('site_name', 'OfferDime');
$pct = discount_percent($deal['price'], $deal['mrp']);
$hasPrice = ($deal['price'] !== null && $deal['price'] !== '');
$hasMrp = ($deal['mrp'] !== null && $deal['mrp'] !== '' && (float) $deal['mrp'] > (float) ($deal['price'] ?? 0));
$expired = is_deal_expired($deal);

$page_title = seo_deal_title($deal, $siteName, $expired);

$dealSummaryText = seo_deal_summary_text($deal, $siteName);
$descPlain = preg_replace('/\s+/', ' ', trim((string) ($deal['description'] ?? '')));
if ($descPlain === '' || mb_strlen($descPlain, 'UTF-8') < 70) {
    $descPlain = $dealSummaryText;
}
$page_description = $descPlain;
$canonical_url = deal_url((string) $deal['slug'], $dealCountry);
$og_url = $canonical_url;
$og_type = 'product';
$dealStoreLogo = deal_store_logo($deal);
$og_image = (!empty($deal['image']) && deal_image_exists((string) $deal['image']))
    ? url((string) $deal['image'])
    : ($dealStoreLogo !== '' ? url($dealStoreLogo) : '');
$noindex = !$isPublic;
$robots_meta = $isPublic ? 'index, follow, max-image-preview:large' : 'noindex, nofollow';

$action = deal_action_link($deal);
$coupon = trim((string) ($deal['coupon_code'] ?? ''));
$authorInitial = strtoupper(mb_substr((string) $deal['user_name'], 0, 1, 'UTF-8') ?: 'M');
$dealImages = get_deal_images($dealId, $deal['image'] ?? null, $dealStoreLogo);
$hasMultiGallery = count($dealImages) > 1;

// Expiry banner text
$expiryStripText = '';
if ($expired) {
    $expiryStripText = 'This deal has expired';
} elseif (!empty($deal['expires_at'])) {
    $daysLeft = (int) ceil((strtotime((string) $deal['expires_at']) - time()) / 86400);
    if ($daysLeft >= 0) {
        $expiryStripText = $daysLeft === 0
            ? 'Expires today'
            : ('Expires in ' . $daysLeft . ($daysLeft === 1 ? ' day' : ' days') . ' (' . date('d M Y', strtotime((string) $deal['expires_at'])) . ')');
    }
}

$dealHighlights = seo_deal_highlights($deal, $workingCount, $notWorkingCount);
$productSchema = seo_product_schema(
    $deal,
    $dealImages,
    $canonical_url,
    $dealSummaryText,
    $expired,
    [
        'working_count'     => $workingCount,
        'not_working_count' => $notWorkingCount,
        'comment_count'     => count($allComments),
    ]
);

$crumbItems = [
    ['name' => 'Home', 'url' => geo_region_url('', $dealCountry)],
    ['name' => (string) $deal['category_name'], 'url' => category_url((string) $deal['category_slug'], $dealCountry)],
];
if (!empty($deal['store_name']) && !empty($deal['store_slug'])) {
    $crumbItems[] = ['name' => (string) $deal['store_name'], 'url' => store_url((string) $deal['store_slug'], $dealCountry)];
}
$crumbItems[] = ['name' => (string) $deal['title'], 'url' => $canonical_url];

$json_ld = [$productSchema, seo_breadcrumb_schema($crumbItems)];

if ($isPublic && seo_wants_markdown()) {
    seo_render_deal_markdown($deal, $siteName, $canonical_url, $dealSummaryText, $expired, $dealHighlights);
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Breadcrumb -->
<nav class="deal-breadcrumb text-truncate" aria-label="Breadcrumb">
    <a href="<?= e(geo_region_url('', $dealCountry)) ?>">Home</a>
    <span class="mx-1">&rsaquo;</span>
    <a href="<?= e(category_url((string) $deal['category_slug'], $dealCountry)) ?>"><?= e((string) $deal['category_name']) ?></a>
    <span class="mx-1">&rsaquo;</span>
    <span><?= e((string) $deal['title']) ?></span>
</nav>

<?php if ($deal['status'] === 'pending'): ?>
    <div class="alert alert-warning fw-semibold mb-3" role="alert">
        This deal is currently pending review. It will appear on the homepage once approved.
    </div>
<?php elseif ($deal['status'] === 'rejected'): ?>
    <div class="alert alert-danger mb-3" role="alert">
        <strong>This deal was rejected.</strong>
        <?php if (!empty($deal['reject_reason'])): ?>
            <div class="small mt-1">Reason: <?= e((string) $deal['reject_reason']) ?></div>
        <?php endif; ?>
    </div>
<?php elseif ($expired): ?>
    <div class="alert alert-danger d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3" role="alert">
        <div>
            <strong>&#9888;&#65039; This Deal Has Expired</strong>
            <span class="small ms-1">Explore live similar deals in <?= e((string) $deal['category_name']) ?><?= !empty($deal['store_name']) ? (' / ' . e((string) $deal['store_name'])) : '' ?> below.</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if (!empty($deal['store_slug']) && !empty($deal['store_name'])): ?>
                <a href="<?= e(store_url((string) $deal['store_slug'], $dealCountry)) ?>" class="btn btn-sm btn-outline-danger fw-semibold">
                    Live <?= e((string) $deal['store_name']) ?> Deals
                </a>
            <?php endif; ?>
            <a href="<?= e(category_url((string) $deal['category_slug'], $dealCountry)) ?>" class="btn btn-sm btn-danger fw-semibold">
                Live <?= e((string) $deal['category_name']) ?> Deals
            </a>
        </div>
    </div>

    <?php if (!empty($relatedDeals)): ?>
        <section class="card p-3 p-md-4 mb-3 border-danger-subtle bg-light-subtle">
            <h2 class="h6 fw-bold mb-3">Live Similar Deals in <?= e((string) $deal['category_name']) ?><?= !empty($deal['store_name']) ? (' &amp; ' . e((string) $deal['store_name'])) : '' ?></h2>
            <div class="d-flex flex-column" style="gap: 12px;">
                <?php foreach ($relatedDeals as $rIdx => $rel): ?>
                    <?php $rId = (int) $rel['id']; ?>
                    <?= deal_card($rel, $userVotes[$rId] ?? 0, !empty($userBookmarks[$rId]), $rIdx === 0) ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
<?php endif; ?>

<!-- Two-Column Layout: 924px Left Content + 316px Right Sidebar (inside 1260px container) -->
<div class="feed-layout">
    <!-- Left Main Column (924px) -->
    <div class="feed-main-col d-flex flex-column gap-3">

        <!-- Box 1: Main Deal Summary Card -->
        <div class="card deal-hero-card overflow-hidden <?= $expired ? 'deal-card-expired' : '' ?>">
            <?php if ($expiryStripText !== ''): ?>
                <div class="deal-expiry-strip">
                    <?= e($expiryStripText) ?>
                </div>
            <?php endif; ?>

            <div class="p-3 p-md-4">
                <div class="deal-hero-grid <?= $hasMultiGallery ? 'has-multi-gallery' : '' ?>">
                    <!-- Flipkart-style Multi-Image Gallery (Uncropped Square Frame) -->
                    <?php if (!empty($dealImages)): ?>
                        <div class="deal-gallery <?= $hasMultiGallery ? '' : 'is-single' ?>" data-deal-gallery>
                            <?php if ($hasMultiGallery): ?>
                                <div class="deal-gallery-thumbs" role="tablist" aria-label="Product thumbnails">
                                    <?php foreach ($dealImages as $idx => $gImg): ?>
                                        <?php $imgUrl = url((string) $gImg['image_path']); ?>
                                        <button type="button"
                                                class="deal-gallery-thumb <?= $idx === 0 ? 'active' : '' ?>"
                                                data-gallery-index="<?= $idx ?>"
                                                data-gallery-src="<?= e($imgUrl) ?>"
                                                aria-label="View image <?= $idx + 1 ?>"
                                                aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>">
                                            <img src="<?= e($imgUrl) ?>" alt="<?= e((string) $deal['title']) ?> thumbnail <?= $idx + 1 ?>">
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="deal-detail-img-box deal-gallery-stage">
                                <img id="dealMainImage"
                                     src="<?= e(url((string) $dealImages[0]['image_path'])) ?>"
                                     alt="<?= e((string) $deal['title'] . ($isUsDeal ? ' US deal' : ' price in India') . (!empty($deal['store_name']) ? (' at ' . (string) $deal['store_name']) : '')) ?>"
                                     width="280"
                                     height="280"
                                     fetchpriority="high"
                                     decoding="async">

                                <?php if ($hasMultiGallery): ?>
                                    <button type="button" class="deal-gallery-arrow prev" data-gallery-prev aria-label="Previous image">&lsaquo;</button>
                                    <button type="button" class="deal-gallery-arrow next" data-gallery-next aria-label="Next image">&rsaquo;</button>
                                    <span class="deal-gallery-counter" id="dealGalleryCounter">1 / <?= count($dealImages) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="deal-detail-img-box">
                            <div class="text-center p-4 text-muted-custom">
                                <div class="fw-bold fs-4 mb-1"><?= e((string) $deal['category_name']) ?></div>
                                <div class="small">No image available</div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Deal Info Block -->
                    <div class="min-w-0 d-flex flex-column justify-content-between">
                        <div>
                            <!-- Top Meta Row: Heat + Time on left, Stats + Bookmark + Report on right -->
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <?= render_vote_widget($dealId, (int) $deal['heat'], $currentDealVote) ?>
                                    <span class="small text-muted-custom">Posted <?= e(time_ago((string) $deal['created_at'])) ?></span>
                                </div>

                                <div class="d-flex align-items-center gap-2">
                                    <a href="#comments" class="btn btn-light border btn-sm d-inline-flex align-items-center gap-1 text-muted-custom" title="Comments">
                                        <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                                        </svg>
                                        <span class="tabular-nums"><?= count($allComments) ?></span>
                                    </a>

                                    <span class="small text-muted-custom tabular-nums d-none d-sm-inline" title="Views">
                                        <?= (int) $deal['views'] ?> views
                                    </span>

                                    <?php if ($isPublic): ?>
                                        <button type="button"
                                                class="btn btn-light border btn-sm bookmark-btn <?= $isCurrentBookmarked ? 'active' : '' ?>"
                                                data-bookmark-deal="<?= $dealId ?>"
                                                title="<?= $isCurrentBookmarked ? 'Remove bookmark' : 'Save bookmark' ?>">
                                            <svg width="14" height="14" fill="<?= $isCurrentBookmarked ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                                            </svg>
                                        </button>

                                        <div class="dropdown">
                                            <button class="btn btn-light border btn-sm"
                                                    type="button"
                                                    data-bs-toggle="dropdown"
                                                    aria-expanded="false"
                                                    title="Report deal">
                                                &vellip;
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                <li>
                                                    <button type="button"
                                                            class="dropdown-item report-btn"
                                                            data-report-url="<?= e(url('report.php')) ?>"
                                                            data-deal-id="<?= $dealId ?>"
                                                            data-reason="expired">
                                                        Report Expired
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button"
                                                            class="dropdown-item report-btn"
                                                            data-report-url="<?= e(url('report.php')) ?>"
                                                            data-deal-id="<?= $dealId ?>"
                                                            data-reason="wrong_price">
                                                        Wrong Price
                                                    </button>
                                                </li>
                                                <li>
                                                    <button type="button"
                                                            class="dropdown-item report-btn text-danger"
                                                            data-report-url="<?= e(url('report.php')) ?>"
                                                            data-deal-id="<?= $dealId ?>"
                                                            data-reason="spam">
                                                        Spam / Fake
                                                    </button>
                                                </li>
                                            </ul>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div id="reportFeedback" class="small fw-semibold d-none mb-2"></div>

                            <!-- Deal Title -->
                            <h1 class="deal-detail-title fw-bold mb-2">
                                <?= e((string) $deal['title']) ?>
                            </h1>

                            <!-- Price, MRP/Reg., Discount & Store/Category -->
                            <div class="d-flex flex-wrap align-items-baseline gap-2 mb-3 tabular-nums">
                                <?php if ($hasPrice): ?>
                                    <?php if ((float) $deal['price'] <= 0): ?>
                                        <span class="fs-2 fw-bold text-success">FREE</span>
                                    <?php else: ?>
                                        <span class="fs-2 fw-bold deal-detail-price"><?= e(format_deal_price($deal['price'], $dealCurrency, false)) ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>

                                <?php if ($hasMrp): ?>
                                    <span class="fs-6 text-muted-custom text-decoration-line-through">
                                        <?= $isUsDeal ? 'Reg. ' : '' ?><?= e(format_deal_price($deal['mrp'], $dealCurrency, false)) ?>
                                    </span>
                                <?php endif; ?>

                                <?php if ($pct > 0): ?>
                                    <span class="fw-bold" style="color: var(--discount);"><?= $isUsDeal ? ('Save ' . $pct . '%') : ($pct . '% Off') ?></span>
                                <?php endif; ?>

                                <?php if ($hasPrice && !empty($deal['previous_price']) && (float) $deal['previous_price'] > (float) $deal['price']): ?>
                                    <span class="badge rounded-pill text-bg-success-subtle text-success border border-success-subtle">
                                        &darr; Price Dropped from <?= e(format_deal_price($deal['previous_price'], $dealCurrency, false)) ?>
                                    </span>
                                <?php endif; ?>

                                <?php if (!empty($deal['store_name'])): ?>
                                    <span class="text-muted-custom">&middot;</span>
                                    <a href="<?= e(store_url((string) $deal['store_slug'], $dealCountry)) ?>"
                                       class="small fw-semibold text-decoration-none d-inline-flex align-items-center gap-1" style="color: var(--primary-dark);">
                                        <?php if ($dealStoreLogo !== ''): ?>
                                            <img src="<?= e(url($dealStoreLogo)) ?>" alt="" width="18" height="18" class="rounded-1 object-fit-contain" loading="lazy">
                                        <?php endif; ?>
                                        <span><?= e((string) $deal['store_name']) ?></span>
                                    </a>
                                <?php endif; ?>
                            </div>

                            <!-- Coupon Code -->
                            <?php if ($coupon !== ''): ?>
                                <div class="d-flex align-items-center gap-2 mb-3">
                                    <span class="coupon-chip px-3 py-1" id="couponCodeText"><?= e($coupon) ?></span>
                                    <button type="button"
                                            class="btn btn-outline-secondary btn-sm px-3"
                                            data-copy-target="couponCodeText">
                                        Copy
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Bottom Row: Posted By + Get Deal CTA -->
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 pt-3 border-top">
                            <div class="d-flex align-items-center gap-2">
                                <span class="avatar-circle" style="width: 30px; height: 30px; font-size: 0.8rem;">
                                    <?= e($authorInitial) ?>
                                </span>
                                <div class="small lh-sm">
                                    <div class="text-muted-custom" style="font-size: 0.72rem;">Posted by</div>
                                    <div class="fw-semibold">
                                        <?= e((string) $deal['user_name']) ?>
                                        <span class="text-muted-custom fw-normal tabular-nums">&middot; <?= number_format((int) ($deal['user_points'] ?? 0)) ?> pts</span>
                                    </div>
                                </div>
                            </div>

                            <div class="d-none d-md-block">
                                <?php if ($expired): ?>
                                    <button type="button" class="btn btn-secondary px-4 py-2" disabled aria-disabled="true">
                                        Get Deal (Expired)
                                    </button>
                                <?php else: ?>
                                    <a href="<?= e($action['href']) ?>"
                                       <?php if ($action['track_url'] !== ''): ?>data-track-url="<?= e($action['track_url']) ?>"<?php endif; ?>
                                       target="_blank"
                                       rel="nofollow sponsored noopener"
                                       class="btn btn-primary-custom px-4 py-2">
                                        Get Deal &rarr;
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3 pt-2 border-top small text-muted-custom" style="font-size: 0.78rem;">
                            <span>
                                <strong>Affiliate Disclosure:</strong> Buying through this link may earn <?= e($siteName) ?> a commission. As an Amazon Associate, we earn from qualifying purchases.
                                <a href="<?= e(url('affiliate-disclosure.php')) ?>" class="text-decoration-none">Learn more</a>
                            </span>
                            <?php if ($canOwnerModify): ?>
                                <a href="<?= e(url('deal-edit.php?id=' . $dealId)) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2 flex-shrink-0">
                                    Edit / Delete
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Vote & Working Status Prompt Strip -->
        <?php if ($isPublic): ?>
            <div class="vote-prompt-bar vote-widget flex-wrap" data-deal-id="<?= $dealId ?>">
                <span class="small fw-semibold">
                    Your vote helps everyone find the best deals faster. Hot or Cold?
                </span>
                <div class="d-flex align-items-center gap-2">
                    <button type="button"
                            class="vote-pill-btn vote-btn vote-down <?= $currentDealVote === -1 ? 'active' : '' ?>"
                            data-vote="-1"
                            data-deal-id="<?= $dealId ?>">
                        &#10052;&#65039; Cold
                    </button>
                    <button type="button"
                            class="vote-pill-btn vote-btn vote-up <?= $currentDealVote === 1 ? 'active' : '' ?>"
                            data-vote="1"
                            data-deal-id="<?= $dealId ?>">
                        &#128293; Hot
                    </button>
                </div>
            </div>

            <div class="card px-3 py-2 d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2"
                 data-feedback-wrap="<?= $dealId ?>"
                 data-feedback-url="<?= e(url('feedback.php')) ?>">
                <span class="small fw-semibold text-muted-custom">Is this deal still working?</span>
                <div class="d-flex align-items-center gap-2">
                    <button type="button"
                            class="btn btn-sm <?= $currentUserFeedback === 'working' ? 'btn-success' : 'btn-outline-success' ?>"
                            data-deal-feedback="working"
                            data-deal-id="<?= $dealId ?>">
                        &#10003; Working (<span data-working-count="<?= $dealId ?>"><?= $workingCount ?></span>)
                    </button>
                    <button type="button"
                            class="btn btn-sm <?= $currentUserFeedback === 'not_working' ? 'btn-danger' : 'btn-outline-danger' ?>"
                            data-deal-feedback="not_working"
                            data-deal-id="<?= $dealId ?>">
                        &times; Not Working (<span data-not-working-count="<?= $dealId ?>"><?= $notWorkingCount ?></span>)
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Box 2: More Information About the Deal -->
        <div class="card section-card-hover p-4">
            <h2 class="h6 fw-bold mb-3">More information about the deal</h2>

            <?php if (!empty($deal['description'])): ?>
                <div class="text-break mb-3" style="line-height: 1.65;">
                    <?= nl2br(e((string) $deal['description'])) ?>
                </div>
            <?php endif; ?>
            <p class="small text-muted-custom mb-3" style="line-height: 1.65;">
                <?= e($dealSummaryText) ?>
            </p>

            <?php if (!empty($dealHighlights['highlights']) || !empty($dealHighlights['steps'])): ?>
                <div class="rounded-3 border bg-light-subtle p-3 mb-3">
                    <?php if (!empty($dealHighlights['highlights'])): ?>
                        <div class="row g-2 mb-2">
                            <?php foreach ($dealHighlights['highlights'] as $hl): ?>
                                <div class="col-md-4">
                                    <div class="small text-muted-custom"><?= e($hl['label']) ?></div>
                                    <div class="small fw-semibold"><?= e($hl['value']) ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($dealHighlights['steps'])): ?>
                        <div class="small fw-bold mb-1 mt-2">How to grab this offer</div>
                        <ol class="small text-muted-custom mb-2 ps-3">
                            <?php foreach ($dealHighlights['steps'] as $stepLine): ?>
                                <li><?= e($stepLine) ?></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <?php if (!empty($deal['store_slug']) && !empty($deal['store_name'])): ?>
                            <a href="<?= e(store_url((string) $deal['store_slug'], $dealCountry)) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">
                                All <?= e((string) $deal['store_name']) ?> Deals
                            </a>
                        <?php endif; ?>
                        <?php if (!empty($deal['category_slug']) && !empty($deal['category_name'])): ?>
                            <a href="<?= e(category_url((string) $deal['category_slug'], $dealCountry)) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">
                                <?= e((string) $deal['category_name']) ?> Offers
                            </a>
                        <?php endif; ?>
                        <?php if ($dealHighlights['combo_url'] !== ''): ?>
                            <a href="<?= e($dealHighlights['combo_url']) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">
                                <?= e($dealHighlights['combo_label']) ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($dealHighlights['bracket_url'] !== ''): ?>
                            <a href="<?= e($dealHighlights['bracket_url']) ?>" class="badge rounded-pill sidebar-tech-pill text-decoration-none">
                                <?= e($dealHighlights['bracket_label']) ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap align-items-center gap-2 pt-3 border-top">
                <span class="small text-muted-custom fw-semibold me-1">Share:</span>
                <?php if (!$isUsDeal): ?>
                    <a href="<?= e('https://wa.me/?text=' . rawurlencode((string) $deal['title'] . ' - ' . $canonical_url)) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="btn btn-light border btn-sm">
                        WhatsApp
                    </a>
                    <a href="<?= e('https://t.me/share/url?url=' . rawurlencode($canonical_url) . '&text=' . rawurlencode((string) $deal['title'])) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="btn btn-light border btn-sm">
                        Telegram
                    </a>
                <?php endif; ?>
                <button type="button"
                        class="btn btn-light border btn-sm"
                        data-copy-text="<?= e($canonical_url) ?>">
                    Copy Link
                </button>
            </div>
        </div>

        <!-- Safe Ad Slot below description, away from Get Deal CTA -->
        <?= render_ad_slot() ?>

        <!-- Box 3: Threaded Comments Section -->
        <section id="comments" class="card section-card-hover p-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h2 class="h6 fw-bold mb-0"><?= count($allComments) ?> Comments</h2>
                <div class="btn-group btn-group-sm" role="group" aria-label="Sort comments">
                    <a href="<?= e($canonical_url . '?csort=newest#comments') ?>"
                       class="btn <?= $commentSort === 'newest' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">
                        Newest
                    </a>
                    <a href="<?= e($canonical_url . '?csort=oldest#comments') ?>"
                       class="btn <?= $commentSort === 'oldest' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">
                        Oldest
                    </a>
                </div>
            </div>

            <?php if ($isPublic): ?>
                <?php if ($viewer): ?>
                    <form method="post" action="<?= e(url('comment.php')) ?>" class="mb-4">
                        <?= csrf_field() ?>
                        <input type="hidden" name="deal_id" value="<?= $dealId ?>">
                        <div class="mb-2">
                            <textarea name="body"
                                      rows="3"
                                      maxlength="2000"
                                      class="form-control"
                                      placeholder="Write a comment..."
                                      required></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary-custom btn-sm px-4">
                            Post Comment
                        </button>
                    </form>
                <?php else: ?>
                    <div class="alert alert-light border d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                        <span class="small text-muted-custom">Log in to post a comment or reply.</span>
                        <button type="button"
                                class="btn btn-outline-primary-custom btn-sm"
                                data-open-auth="login"
                                data-auth-next="<?= e('/deal/' . (string) $deal['slug'] . '#comments') ?>">
                            Log In
                        </button>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (empty($topComments)): ?>
                <p class="text-muted-custom small mb-0">No comments yet. Be the first to comment!</p>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($topComments as $cm): ?>
                        <?php
                        $cmId = (int) $cm['id'];
                        $cmInit = strtoupper(mb_substr((string) $cm['user_name'], 0, 1, 'UTF-8') ?: 'U');
                        ?>
                        <div class="comment-card p-3 rounded-3 border bg-light-subtle">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="avatar-circle" style="background-color: var(--primary-soft); color: var(--primary-dark);">
                                        <?= e($cmInit) ?>
                                    </span>
                                    <strong class="small"><?= e((string) $cm['user_name']) ?></strong>
                                </div>
                                <span class="small text-muted-custom"><?= e(time_ago((string) $cm['created_at'])) ?></span>
                            </div>
                            <div class="small text-break mb-2" style="line-height: 1.55;">
                                <?= nl2br(e((string) $cm['body'])) ?>
                            </div>

                            <?php if ($viewer && $isPublic): ?>
                                <button type="button"
                                        class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold reply-toggle-btn"
                                        style="color: var(--primary);"
                                        data-reply-target="replyForm-<?= $cmId ?>">
                                    Reply
                                </button>

                                <form method="post"
                                      action="<?= e(url('comment.php')) ?>"
                                      id="replyForm-<?= $cmId ?>"
                                      class="d-none mt-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="deal_id" value="<?= $dealId ?>">
                                    <input type="hidden" name="parent_id" value="<?= $cmId ?>">
                                    <div class="input-group input-group-sm">
                                        <input type="text" name="body" maxlength="2000" class="form-control"
                                               placeholder="Reply to <?= e((string) $cm['user_name']) ?>..." required>
                                        <button type="submit" class="btn btn-primary-custom">Reply</button>
                                    </div>
                                </form>
                            <?php endif; ?>

                            <!-- 1-Level Nested Replies -->
                            <?php if (!empty($repliesByParent[$cmId])): ?>
                                <div class="ms-3 ms-md-4 ps-3 border-start mt-3 d-flex flex-column gap-2">
                                    <?php foreach ($repliesByParent[$cmId] as $rep): ?>
                                        <div class="p-2 rounded-3 bg-white border">
                                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                                <strong class="small"><?= e((string) $rep['user_name']) ?></strong>
                                                <span class="small text-muted-custom"><?= e(time_ago((string) $rep['created_at'])) ?></span>
                                            </div>
                                            <div class="small text-break" style="line-height: 1.5;">
                                                <?= nl2br(e((string) $rep['body'])) ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Related Deals (shown below comments for active deals; expired deals show similar live cards above right below the expired banner) -->
        <?php if (!$expired && !empty($relatedDeals)): ?>
            <section class="mt-2">
                <h2 class="h5 fw-bold mb-3">Active Similar Deals in <?= e((string) $deal['category_name']) ?><?= !empty($deal['store_name']) ? (' &amp; ' . e((string) $deal['store_name'])) : '' ?></h2>
                <div class="d-flex flex-column" style="gap: 13px;">
                    <?php foreach ($relatedDeals as $rel): ?>
                        <?php $rId = (int) $rel['id']; ?>
                        <?= deal_card($rel, $userVotes[$rId] ?? 0, !empty($userBookmarks[$rId])) ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <!-- Right Sidebar Column (316px) -->
    <aside class="feed-sidebar-col d-none d-lg-flex flex-column gap-3">
        <!-- Sidebar Widget 1: Hottest Deals -->
        <?php if (!empty($sidebarHottest)): ?>
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">
                    <span>Hottest Deals</span>
                    <span class="badge rounded-pill badge-hot">Hot</span>
                </div>
                <div>
                    <?php foreach ($sidebarHottest as $hd): ?>
                        <a href="<?= e(deal_url((string) $hd['slug'], (string) ($hd['country'] ?? $dealCountry))) ?>" class="sidebar-mini-item">
                            <span class="sidebar-thumb-box">
                                <?php if (!empty($hd['image'])): ?>
                                    <img src="<?= e(url((string) $hd['image'])) ?>"
                                         alt="<?= e((string) $hd['title']) ?>"
                                         width="52" height="52"
                                         class="sidebar-mini-thumb"
                                         loading="lazy"
                                         decoding="async">
                                <?php else: ?>
                                    <span class="sidebar-mini-thumb d-flex align-items-center justify-content-center fw-bold text-muted-custom">%</span>
                                <?php endif; ?>
                            </span>
                            <div class="min-w-0 flex-grow-1">
                                <div class="small fw-bold tabular-nums text-hot" style="font-size: 0.78rem;">
                                    <?= (int) $hd['heat'] ?>&deg;
                                </div>
                                <div class="hottest-mini-title"><?= e((string) $hd['title']) ?></div>
                                <div class="sidebar-mini-price fw-bold tabular-nums" style="color: var(--primary);">
                                    <?= ($hd['price'] !== null && (float) $hd['price'] > 0) ? e(format_deal_price($hd['price'], (string) ($hd['currency'] ?? $dealCurrency), false)) : 'FREE' ?>
                                </div>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <a href="<?= e(geo_region_url('?tab=hot', $dealCountry)) ?>" class="sidebar-widget-footer">
                    View All Deals &rarr;
                </a>
            </div>
        <?php endif; ?>

        <!-- Sidebar Widget 2: Related Stores -->
        <?php if (!empty($allStores)): ?>
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">
                    <span>Related Stores</span>
                </div>
                <div class="sidebar-store-grid">
                    <?php foreach (array_slice($allStores, 0, 12) as $st): ?>
                        <a href="<?= e(store_url((string) $st['slug'], $dealCountry)) ?>"
                           class="sidebar-store-tile justify-content-center <?= ((string) $deal['store_slug'] === $st['slug']) ? 'active' : '' ?>"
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
                <a href="<?= e(geo_region_url('store', $dealCountry)) ?>" class="sidebar-widget-footer">
                    View All Stores &rarr;
                </a>
            </div>
        <?php endif; ?>

        <!-- Sidebar Widget 3: Hottest Discussions -->
        <?php if (!empty($sidebarDiscussions)): ?>
            <div class="sidebar-widget">
                <div class="sidebar-widget-header">
                    <span>Hottest Discussions</span>
                </div>
                <div>
                    <?php foreach ($sidebarDiscussions as $disc): ?>
                        <a href="<?= e(deal_url((string) $disc['deal_slug'], (string) ($disc['country'] ?? $dealCountry)) . '#comments') ?>" class="sidebar-mini-item align-items-start">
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

        <!-- Sidebar Widget 4: Telegram (India ONLY) & Ad Slot -->
        <?php
        $dealTgHandle = ltrim(trim(setting('telegram_channel_id')), '@');
        $dealTgUrl = (!$isUsDeal && $dealTgHandle !== '' && preg_match('/^[a-zA-Z0-9_]{4,}$/', $dealTgHandle))
            ? ('https://t.me/' . $dealTgHandle)
            : '';
        ?>
        <?php if ($dealTgUrl !== ''): ?>
            <div class="sidebar-widget p-3">
                <h3 class="h6 fw-bold mb-1">Join our Telegram</h3>
                <p class="small text-muted-custom mb-3">
                    Never miss an India loot deal, price drop or coupon code.
                </p>
                <a href="<?= e($dealTgUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary-custom btn-sm w-100">
                    Join @<?= e($dealTgHandle) ?>
                </a>
            </div>
        <?php endif; ?>

        <?= render_ad_slot() ?>
    </aside>
</div>

<!-- Mobile Fixed Bottom Get Deal Bar -->
<div class="mobile-deal-bar d-md-none">
    <div class="d-flex align-items-center justify-content-between gap-2 w-100 px-3">
        <div>
            <?php if ($hasPrice): ?>
                <div class="fw-bold fs-5 lh-1 tabular-nums" style="color: var(--primary);">
                    <?= ((float) $deal['price'] <= 0) ? 'FREE' : e(format_deal_price($deal['price'], $dealCurrency, false)) ?>
                </div>
            <?php endif; ?>
            <?php if ($pct > 0): ?>
                <small class="fw-semibold" style="color: var(--discount);"><?= $isUsDeal ? ('Save ' . $pct . '%') : ($pct . '% Off') ?></small>
            <?php endif; ?>
        </div>
        <?php if ($expired): ?>
            <button type="button" class="btn btn-secondary flex-grow-1" style="max-width: 220px;" disabled aria-disabled="true">
                Get Deal (Expired)
            </button>
        <?php else: ?>
            <a href="<?= e($action['href']) ?>"
               <?php if ($action['track_url'] !== ''): ?>data-track-url="<?= e($action['track_url']) ?>"<?php endif; ?>
               target="_blank"
               rel="nofollow sponsored noopener"
               class="btn btn-primary-custom flex-grow-1"
               style="max-width: 220px;">
                Get Deal &rarr;
            </a>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
