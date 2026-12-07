<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$mode = (string) ($_GET['mode'] ?? 'home');
if (!in_array($mode, ['home', 'category', 'store', 'search'], true)) {
    $mode = 'home';
}

$requestedPage = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$activeCountry = geo_normalize_country((string) ($_GET['country'] ?? geo_active_country()));

$brandTierExpr = deal_brand_tier_sql('s');
$brandRankExpr = top_brand_rank_sql('s');
$usTierExpr = us_brand_tier_sql('s');
$where = [];
$params = [];
$orderBy = "(d.status = 'approved') DESC, d.created_at DESC, d.id DESC";

if ($mode === 'home') {
    $activeTab = (string) ($_GET['tab'] ?? 'hot');
    if (!in_array($activeTab, ['hot', 'new', 'trending'], true)) {
        $activeTab = 'hot';
    }
    $categorySlug = trim((string) ($_GET['category'] ?? ''));
    $storeSlug = trim((string) ($_GET['store'] ?? ''));

    $where[] = "d.status IN ('approved', 'expired')";
    $where[] = 'd.country = ?';
    $params[] = $activeCountry;

    if ($activeTab === 'trending') {
        $where[] = "(d.clicks > 0 OR d.views > 0 OR d.feed_section = 'trending')";
        $orderBy = "(d.status = 'approved') DESC, (d.clicks * 5 + d.views) DESC, d.clicks DESC, d.views DESC, d.heat DESC, d.created_at DESC";
    } elseif ($activeTab === 'new') {
        if ($activeCountry === 'IN') {
            $where[] = "d.feed_section = 'new'";
        }
        $orderBy = "(d.status = 'approved') DESC, d.created_at DESC, d.id DESC";
    } else {
        if ($activeCountry === 'US') {
            $where[] = "({$usTierExpr} > 0 OR d.feed_section = 'hot')";
        } else {
            $where[] = "({$brandTierExpr} > 0)";
        }
        $orderBy = "(d.status = 'approved') DESC, d.created_at DESC, d.id DESC";
    }

    if ($categorySlug !== '') {
        $where[] = 'c.slug = ?';
        $params[] = $categorySlug;
    }
    if ($storeSlug !== '') {
        $where[] = 's.slug = ?';
        $params[] = $storeSlug;
    }
} elseif ($mode === 'category') {
    $slug = trim((string) ($_GET['slug'] ?? ''));
    $sort = (string) ($_GET['sort'] ?? 'hot');
    if ($sort === 'new') {
        $orderBy = 'd.created_at DESC';
    }
    $where[] = "c.slug = ?";
    $params[] = $slug;
    $where[] = 'd.country = ?';
    $params[] = $activeCountry;
    $where[] = "d.status IN ('approved', 'expired')";
} elseif ($mode === 'store') {
    $slug = trim((string) ($_GET['slug'] ?? ''));
    $sort = (string) ($_GET['sort'] ?? 'hot');
    if ($sort === 'new') {
        $orderBy = 'd.created_at DESC';
    }
    $where[] = "s.slug = ?";
    $params[] = $slug;
    $where[] = 'd.country = ?';
    $params[] = $activeCountry;
    $where[] = "d.status IN ('approved', 'expired')";
} elseif ($mode === 'search') {
    $q = trim((string) ($_GET['q'] ?? ''));
    $categoryId = (int) ($_GET['category_id'] ?? 0);
    $storeId = (int) ($_GET['store_id'] ?? 0);
    $maxPriceRaw = trim((string) ($_GET['max_price'] ?? ''));
    $hideExpired = (($_GET['hide_expired'] ?? '') === '1');

    if ($hideExpired) {
        $where[] = "d.status = 'approved'";
        $where[] = '(d.expires_at IS NULL OR d.expires_at >= NOW())';
    } else {
        $where[] = "d.status IN ('approved', 'expired')";
    }
    $where[] = 'd.country = ?';
    $params[] = $activeCountry;

    if ($q !== '') {
        $where[] = '(d.title LIKE ? OR d.description LIKE ?)';
        $like = '%' . $q . '%';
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
    $orderBy = "(d.status = 'approved') DESC, d.created_at DESC";
}

$whereSql = implode(' AND ', $where);
$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM deals d
     JOIN categories c ON c.id = d.category_id
     LEFT JOIN stores s ON s.id = d.store_id
     WHERE {$whereSql}"
);
$countStmt->execute($params);
$totalDeals = (int) $countStmt->fetchColumn();

if ($totalDeals <= 0) {
    echo json_encode(['success' => true, 'html' => '', 'next_page' => 1, 'total_deals' => 0]);
    exit;
}

$totalPages = max(1, (int) ceil($totalDeals / $perPage));
if ($requestedPage > $totalPages) {
    echo json_encode([
        'success'     => true,
        'html'        => '',
        'has_more'    => false,
        'next_page'   => $requestedPage,
        'total_deals' => $totalDeals,
    ]);
    exit;
}
$offset = ($requestedPage - 1) * $perPage;

$listStmt = $pdo->prepare(
    "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
            c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
            (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     JOIN users u ON u.id = d.user_id
     WHERE {$whereSql}
     ORDER BY {$orderBy}
     LIMIT {$perPage} OFFSET {$offset}"
);
$listStmt->execute($params);
$deals = $listStmt->fetchAll();

$viewer = current_user();
$viewerId = $viewer ? (int) $viewer['id'] : null;
$dealIds = array_column($deals, 'id');
$userVotes = fetch_user_votes($dealIds, $viewerId);
$userBookmarks = fetch_user_bookmarks($dealIds, $viewerId);

$html = '';
foreach ($deals as $idx => $deal) {
    $dId = (int) $deal['id'];
    $html .= deal_card($deal, $userVotes[$dId] ?? 0, !empty($userBookmarks[$dId]));
    if ($mode === 'home' && (($idx + 1) % 7 === 0)) {
        $html .= render_ad_slot();
    }
}

echo json_encode([
    'success'     => true,
    'html'        => $html,
    'has_more'    => ($requestedPage < $totalPages),
    'next_page'   => $requestedPage + 1,
    'total_deals' => $totalDeals,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
