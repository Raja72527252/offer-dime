<?php
require_once __DIR__ . '/includes/bootstrap.php';

$viewer = current_user();
$requestedId = (int) ($_GET['id'] ?? 0);

if ($requestedId <= 0) {
    require_login();
    $viewer = current_user();
    $profileId = (int) $viewer['id'];
} else {
    $profileId = $requestedId;
}

$pStmt = $pdo->prepare(
    'SELECT id, name, email, role, avatar, bio, karma, points, status, last_login_at, created_at
     FROM users
     WHERE id = ?
     LIMIT 1'
);
$pStmt->execute([$profileId]);
$profileUser = $pStmt->fetch();

if (!$profileUser || ($profileUser['status'] === 'banned' && (!$viewer || (int) $viewer['id'] !== $profileId))) {
    http_response_code(404);
    $pageTitle = 'Profile Not Found';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="card p-4 text-center mx-auto" style="max-width: 480px;">
        <h1 class="h5 fw-bold mb-2">Profile not found</h1>
        <p class="text-muted-custom mb-3">This user profile does not exist or is unavailable.</p>
        <div><a href="<?= e(url('')) ?>" class="btn btn-primary-custom">Back to Home</a></div>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$isOwnProfile = ($viewer !== null && (int) $viewer['id'] === $profileId);

// Core counts
$publishedCountStmt = $pdo->prepare("SELECT COUNT(*) FROM deals WHERE user_id = ? AND status IN ('approved', 'expired')");
$publishedCountStmt->execute([$profileId]);
$dealsPublishedCount = (int) $publishedCountStmt->fetchColumn();

$hotCountStmt = $pdo->prepare("SELECT COUNT(*) FROM deals WHERE user_id = ? AND status IN ('approved', 'expired') AND heat > 0");
$hotCountStmt->execute([$profileId]);
$hotDealsCount = (int) $hotCountStmt->fetchColumn();

$commentsCountStmt = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE user_id = ? AND status = 'visible'");
$commentsCountStmt->execute([$profileId]);
$commentsCount = (int) $commentsCountStmt->fetchColumn();

$followersStmt = $pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE following_id = ?');
$followersStmt->execute([$profileId]);
$followersCount = (int) $followersStmt->fetchColumn();

$followingStmt = $pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE follower_id = ?');
$followingStmt->execute([$profileId]);
$followingCount = (int) $followingStmt->fetchColumn();

$isFollowing = false;
if ($viewer && !$isOwnProfile) {
    $fChk = $pdo->prepare('SELECT 1 FROM user_follows WHERE follower_id = ? AND following_id = ? LIMIT 1');
    $fChk->execute([(int) $viewer['id'], $profileId]);
    $isFollowing = (bool) $fChk->fetchColumn();
}

$userKarma = (int) ($profileUser['karma'] ?? 20);
$userDimes = (int) ($profileUser['points'] ?? 0);
$rankInfo  = user_rank_info($userKarma);
$rankTiers = user_rank_tiers();
$badges    = user_profile_badges([
    'deals_published' => $dealsPublishedCount,
    'hot_deals'       => $hotDealsCount,
    'comments_count'  => $commentsCount,
    'karma'           => $userKarma,
    'points'          => $userDimes,
]);

// Tabs
$allowedTabs = $isOwnProfile
    ? ['activity', 'ranks', 'badges', 'deals', 'discussions', 'bookmarks', 'comments', 'my-deals']
    : ['activity', 'ranks', 'badges', 'deals', 'discussions', 'comments'];
$activeTab = (string) ($_GET['tab'] ?? 'activity');
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'activity';
}

// Data per tab (fetched cleanly)
$pointHistory = [];
$publishedDeals = [];
$allSubmittedDeals = [];
$userBookmarks = [];
$userComments = [];
$userDiscussions = [];

if ($activeTab === 'activity') {
    $ptsStmt = $pdo->prepare(
        'SELECT delta, reason, ref_type, created_at
         FROM point_transactions
         WHERE user_id = ?
         ORDER BY created_at DESC
         LIMIT 25'
    );
    $ptsStmt->execute([$profileId]);
    $pointHistory = $ptsStmt->fetchAll();
} elseif ($activeTab === 'deals') {
    $dlStmt = $pdo->prepare(
        "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
                c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
                (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         JOIN categories c ON c.id = d.category_id
         JOIN users u ON u.id = d.user_id
         WHERE d.user_id = ? AND d.status IN ('approved', 'expired')
         ORDER BY d.created_at DESC
         LIMIT 20"
    );
    $dlStmt->execute([$profileId]);
    $publishedDeals = $dlStmt->fetchAll();
} elseif ($activeTab === 'my-deals' && $isOwnProfile) {
    $myStmt = $pdo->prepare(
        'SELECT id, title, slug, status, reject_reason, views, clicks, expires_at, created_at
         FROM deals
         WHERE user_id = ?
         ORDER BY created_at DESC'
    );
    $myStmt->execute([$profileId]);
    $allSubmittedDeals = $myStmt->fetchAll();
} elseif ($activeTab === 'bookmarks' && $isOwnProfile) {
    $bmStmt = $pdo->prepare(
        "SELECT d.*, s.name AS store_name, s.slug AS store_slug, s.affiliate_type,
                c.name AS category_name, c.slug AS category_slug, u.name AS user_name,
                (SELECT COUNT(*) FROM comments cm WHERE cm.deal_id = d.id AND cm.status = 'visible') AS comment_count
         FROM bookmarks b
         JOIN deals d ON d.id = b.deal_id
         LEFT JOIN stores s ON s.id = d.store_id
         JOIN categories c ON c.id = d.category_id
         JOIN users u ON u.id = d.user_id
         WHERE b.user_id = ? AND d.status IN ('approved', 'expired')
         ORDER BY b.created_at DESC"
    );
    $bmStmt->execute([$profileId]);
    $userBookmarks = $bmStmt->fetchAll();
} elseif ($activeTab === 'comments') {
    $cmStmt = $pdo->prepare(
        "SELECT cm.body, cm.created_at, d.title AS deal_title, d.slug AS deal_slug
         FROM comments cm
         JOIN deals d ON d.id = cm.deal_id
         WHERE cm.user_id = ? AND cm.status = 'visible' AND d.status IN ('approved', 'expired')
         ORDER BY cm.created_at DESC
         LIMIT 30"
    );
    $cmStmt->execute([$profileId]);
    $userComments = $cmStmt->fetchAll();
} elseif ($activeTab === 'discussions') {
    $discStmt = $pdo->prepare(
        "SELECT d.id, d.title, d.slug, d.price, d.heat,
                MAX(cm.created_at) AS last_comment_at, COUNT(cm.id) AS my_comment_count
         FROM comments cm
         JOIN deals d ON d.id = cm.deal_id
         WHERE cm.user_id = ? AND cm.status = 'visible' AND d.status IN ('approved', 'expired')
         GROUP BY d.id, d.title, d.slug, d.price, d.heat
         ORDER BY last_comment_at DESC
         LIMIT 20"
    );
    $discStmt->execute([$profileId]);
    $userDiscussions = $discStmt->fetchAll();
}

$viewerId = $viewer ? (int) $viewer['id'] : null;
$cardDealsForVotes = !empty($publishedDeals) ? $publishedDeals : $userBookmarks;
$cardDealIds = array_column($cardDealsForVotes, 'id');
$userVotes = fetch_user_votes($cardDealIds, $viewerId);
$viewerBookmarks = fetch_user_bookmarks($cardDealIds, $viewerId);

$initial = strtoupper(mb_substr((string) $profileUser['name'], 0, 1, 'UTF-8') ?: 'U');
$sinceText = time_ago((string) $profileUser['created_at']);
$isOnline = !empty($profileUser['last_login_at']) && strtotime((string) $profileUser['last_login_at']) >= (time() - 900);

$tabItems = [
    'activity'    => ['label' => 'Activity',    'icon' => '&#128202;'],
    'ranks'       => ['label' => 'Ranks',       'icon' => '&#127942;'],
    'badges'      => ['label' => 'Badges',      'icon' => '&#127894;'],
    'deals'       => ['label' => 'Deals',       'icon' => '&#127991;'],
    'discussions' => ['label' => 'Discussions', 'icon' => '&#128172;'],
];
if ($isOwnProfile) {
    $tabItems['bookmarks'] = ['label' => 'Bookmarks', 'icon' => '&#128278;'];
}
$tabItems['comments'] = ['label' => 'Comments', 'icon' => '&#9998;'];
if ($isOwnProfile) {
    $tabItems['my-deals'] = ['label' => 'My Deals', 'icon' => '&#128151;'];
}

$buildProfileUrl = static function (string $tab) use ($profileId, $isOwnProfile, $requestedId): string {
    $q = [];
    if ($requestedId > 0 || !$isOwnProfile) {
        $q['id'] = $profileId;
    }
    $q['tab'] = $tab;
    return url('profile.php?' . http_build_query($q));
};

$pageTitle = $isOwnProfile ? 'Profile' : ((string) $profileUser['name'] . ' - Profile');
require_once __DIR__ . '/includes/header.php';
?>

<!-- Breadcrumb matching reference screenshot -->
<nav class="deal-breadcrumb mb-3" aria-label="Breadcrumb">
    <a href="<?= e(url('')) ?>">Home</a>
    <span class="mx-1">/</span>
    <span>Profile</span>
</nav>

<div class="profile-shell">
    <!-- Left Profile Sidebar -->
    <aside class="profile-sidebar">
        <!-- Card 1: Main User Profile Card -->
        <div class="profile-hero-card mb-3">
            <div class="profile-hero-top">
                <div class="d-flex justify-content-start mb-2">
                    <span class="profile-online-pill">
                        <span class="profile-online-dot <?= $isOnline ? '' : 'is-away' ?>"></span>
                        <?= $isOnline ? 'Online' : 'Member' ?>
                    </span>
                </div>

                <div class="profile-avatar-wrap mx-auto mb-2">
                    <?php if (!empty($profileUser['avatar'])): ?>
                        <img src="<?= e(url((string) $profileUser['avatar'])) ?>"
                             alt="<?= e((string) $profileUser['name']) ?>"
                             class="profile-avatar-img">
                    <?php else: ?>
                        <span class="profile-avatar-circle"><?= e($initial) ?></span>
                    <?php endif; ?>
                    <span class="profile-avatar-shield" title="<?= e($rankInfo['name']) ?>">&#9733;</span>
                </div>

                <h1 class="h5 fw-bold mb-1 text-dark"><?= e((string) $profileUser['name']) ?></h1>
                <?php if (!empty($profileUser['bio'])): ?>
                    <p class="small text-muted-custom mb-2 px-2"><?= e((string) $profileUser['bio']) ?></p>
                <?php endif; ?>

                <div class="mt-2 mb-2">
                    <div class="fs-5 fw-bold lh-sm tabular-nums text-dark"><?= number_format($userKarma) ?></div>
                    <div class="small text-muted-custom">Karma</div>
                </div>

                <!-- Rank Progress Pill -->
                <div class="profile-rank-box mx-auto mb-2">
                    <div class="progress profile-rank-progress mb-1">
                        <div class="progress-bar" role="progressbar"
                             style="width: <?= (int) $rankInfo['progress_pct'] ?>%; background-color: var(--primary);"
                             aria-valuenow="<?= (int) $rankInfo['progress_pct'] ?>" aria-valuemin="0" aria-valuemax="100"></div>
                    </div>
                    <div class="small fw-semibold">
                        Rank: <span style="color: var(--primary);"><?= e($rankInfo['name']) ?></span>
                    </div>
                </div>

                <div class="small text-muted-custom mb-3">
                    On the site since <?= e($sinceText !== '' ? $sinceText : 'today') ?>
                </div>

                <a href="<?= e($buildProfileUrl('activity')) ?>#karma-logs" class="btn profile-karma-btn w-100 mb-2">
                    Karma Logs
                </a>

                <div class="d-flex align-items-center justify-content-center gap-1 fw-bold tabular-nums py-1">
                    <span class="profile-dime-coin">D</span>
                    <span><?= number_format($userDimes) ?> Dimes</span>
                    <?php if ($isOwnProfile): ?>
                        <a href="<?= e(url('gift-store.php')) ?>" class="small ms-1 text-decoration-none" style="color: var(--primary);">Redeem &rarr;</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="profile-hero-bottom">
                <div class="small text-center mb-3 tabular-nums">
                    <strong><?= number_format($followersCount) ?></strong> Followers
                    <span class="mx-2 text-muted-custom">|</span>
                    <strong><?= number_format($followingCount) ?></strong> Following
                </div>

                <?php if ($isOwnProfile): ?>
                    <a href="<?= e(url('account-settings.php')) ?>" class="btn profile-edit-btn w-100">
                        &#9998; Edit Profile
                    </a>
                <?php elseif ($viewer): ?>
                    <form method="post" action="<?= e(url('follow.php')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="user_id" value="<?= $profileId ?>">
                        <button type="submit" class="btn <?= $isFollowing ? 'profile-edit-btn' : 'btn-primary-custom' ?> w-100">
                            <?= $isFollowing ? 'Following &#10003;' : '+ Follow' ?>
                        </button>
                    </form>
                <?php else: ?>
                    <button type="button"
                            class="btn profile-edit-btn w-100"
                            data-open-auth="login"
                            data-auth-next="<?= e('/profile.php?id=' . $profileId) ?>">
                        + Follow
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Card 2: Deals Published & Hot Deals -->
        <div class="card profile-stats-card p-3">
            <div class="row g-2 text-start">
                <div class="col-6">
                    <div class="small text-muted-custom mb-1">Deals published</div>
                    <div class="fs-5 fw-bold tabular-nums text-dark"><?= number_format($dealsPublishedCount) ?></div>
                </div>
                <div class="col-6">
                    <div class="small text-muted-custom mb-1">Hot Deals</div>
                    <div class="fs-5 fw-bold tabular-nums text-dark">
                        <span class="text-hot">&#128293;</span> <?= number_format($hotDealsCount) ?>
                    </div>
                </div>
            </div>
        </div>
    </aside>

    <!-- Right Tabbed Main Content -->
    <div class="profile-main">
        <!-- Underline Tabs Navigation -->
        <div class="profile-tabs-wrap mb-4">
            <ul class="nav profile-tabs" role="tablist">
                <?php foreach ($tabItems as $tKey => $tMeta): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $activeTab === $tKey ? 'active' : '' ?>"
                           href="<?= e($buildProfileUrl($tKey)) ?>">
                            <span class="me-1"><?= $tMeta['icon'] ?></span><?= e($tMeta['label']) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>

        <!-- Tab 1: Activity & Karma Logs -->
        <?php if ($activeTab === 'activity'): ?>
            <div id="karma-logs">
                <?php if (empty($pointHistory)): ?>
                    <div class="card p-4 p-md-5 text-center border-0 shadow-sm">
                        <div class="mx-auto mb-3" style="width: 120px; height: 120px;">
                            <svg viewBox="0 0 120 120" fill="none" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="No activity">
                                <path d="M22 68C16 42 42 18 70 22C98 26 106 54 96 80C86 106 32 102 22 68Z" fill="#FFF3E0"/>
                                <circle cx="62" cy="24" r="7" fill="#93C5FD" stroke="#0C2947" stroke-width="2"/>
                                <path d="M52 36L72 36L76 62L48 62Z" fill="#93C5FD" stroke="#0C2947" stroke-width="2"/>
                                <rect x="40" y="42" width="28" height="24" rx="3" fill="#F59E0B" stroke="#0C2947" stroke-width="2"/>
                                <path d="M50 62L48 94M66 62L72 94" stroke="#0C2947" stroke-width="3" stroke-linecap="round"/>
                                <path d="M44 94H54M68 94H79" stroke="#0C2947" stroke-width="3" stroke-linecap="round"/>
                            </svg>
                        </div>
                        <div class="fw-semibold fs-6 text-dark mb-1">Activity will appear here when available.</div>
                        <div class="small text-muted-custom"><?= e((string) $profileUser['name']) ?></div>
                    </div>
                <?php else: ?>
                    <div class="card p-4">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <h2 class="h6 fw-bold mb-0">Karma &amp; Dimes Activity Logs</h2>
                            <?php if ($isOwnProfile): ?>
                                <a href="<?= e(url('gift-store.php')) ?>" class="small fw-semibold text-decoration-none" style="color: var(--primary);">
                                    Gift Store &rarr;
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light small">
                                    <tr>
                                        <th>Activity</th>
                                        <th class="text-end">Dimes / Karma</th>
                                        <th class="text-end">When</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pointHistory as $pt): ?>
                                        <?php $delta = (int) $pt['delta']; ?>
                                        <tr>
                                            <td class="small"><?= e((string) $pt['reason']) ?></td>
                                            <td class="text-end small fw-bold tabular-nums <?= $delta >= 0 ? 'text-success' : 'text-danger' ?>">
                                                <?= $delta >= 0 ? ('+' . $delta) : $delta ?>
                                            </td>
                                            <td class="text-end small text-muted-custom text-nowrap"><?= e(time_ago((string) $pt['created_at'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

        <!-- Tab 2: Ranks -->
        <?php elseif ($activeTab === 'ranks'): ?>
            <div class="card p-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <h2 class="h6 fw-bold mb-1">Community Rank Progression</h2>
                        <div class="small text-muted-custom">
                            Current Rank: <strong style="color: var(--primary);"><?= e($rankInfo['name']) ?></strong> (<?= number_format($userKarma) ?> Karma)
                        </div>
                    </div>
                    <?php if ($rankInfo['next_name'] !== null): ?>
                        <span class="badge rounded-pill text-bg-light border text-dark">
                            <?= number_format(max(0, (int) $rankInfo['next_karma'] - $userKarma)) ?> Karma to <?= e($rankInfo['next_name']) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <div class="d-flex flex-column gap-2">
                    <?php foreach ($rankTiers as $tier): ?>
                        <?php $reached = ($userKarma >= $tier['min_karma']); ?>
                        <div class="p-3 rounded-3 border d-flex align-items-center justify-content-between gap-3 <?= $rankInfo['name'] === $tier['name'] ? 'bg-light-subtle border-warning' : '' ?>">
                            <div>
                                <div class="fw-bold d-flex align-items-center gap-2">
                                    <span style="color: <?= e($tier['color']) ?>;"><?= e($tier['name']) ?></span>
                                    <?php if ($rankInfo['name'] === $tier['name']): ?>
                                        <span class="badge text-bg-success">Current</span>
                                    <?php elseif ($reached): ?>
                                        <span class="badge text-bg-light border text-success">Unlocked</span>
                                    <?php endif; ?>
                                </div>
                                <div class="small text-muted-custom"><?= e($tier['desc']) ?></div>
                            </div>
                            <span class="badge rounded-pill text-bg-light border text-dark tabular-nums">
                                <?= number_format($tier['min_karma']) ?>+ Karma
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

        <!-- Tab 3: Badges -->
        <?php elseif ($activeTab === 'badges'): ?>
            <div class="card p-4">
                <h2 class="h6 fw-bold mb-3">Community Badges</h2>
                <div class="row g-3">
                    <?php foreach ($badges as $bd): ?>
                        <div class="col-sm-6 col-md-4">
                            <div class="p-3 rounded-3 border h-100 <?= $bd['earned'] ? 'bg-white' : 'bg-light opacity-50' ?>">
                                <div class="fs-3 mb-2"><?= $bd['icon'] ?></div>
                                <div class="fw-bold small mb-1"><?= e($bd['title']) ?></div>
                                <div class="small text-muted-custom mb-2"><?= e($bd['desc']) ?></div>
                                <span class="badge <?= $bd['earned'] ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= $bd['earned'] ? 'Earned' : 'Locked' ?>
                                </span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

        <!-- Tab 4: Published Deals -->
        <?php elseif ($activeTab === 'deals'): ?>
            <?php if (empty($publishedDeals)): ?>
                <div class="card p-4 text-center text-muted-custom">No published deals yet.</div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($publishedDeals as $pd): ?>
                        <?= deal_card($pd, $userVotes[(int) $pd['id']] ?? 0, !empty($viewerBookmarks[(int) $pd['id']])) ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        <!-- Tab 5: Discussions -->
        <?php elseif ($activeTab === 'discussions'): ?>
            <div class="card p-4">
                <h2 class="h6 fw-bold mb-3">Discussions Joined</h2>
                <?php if (empty($userDiscussions)): ?>
                    <p class="small text-muted-custom mb-0">No discussions joined yet.</p>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($userDiscussions as $ds): ?>
                            <a href="<?= e(deal_url((string) $ds['slug']) . '#comments') ?>" class="list-group-item list-group-item-action px-0 d-flex justify-content-between align-items-center gap-3">
                                <div class="min-w-0">
                                    <div class="fw-semibold text-dark text-truncate"><?= e((string) $ds['title']) ?></div>
                                    <div class="small text-muted-custom"><?= (int) $ds['my_comment_count'] ?> comments &middot; <?= e(time_ago((string) $ds['last_comment_at'])) ?></div>
                                </div>
                                <span class="badge text-bg-light border text-dark tabular-nums"><?= (int) $ds['heat'] ?>&deg;</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        <!-- Tab 6: Bookmarks (own profile) -->
        <?php elseif ($activeTab === 'bookmarks' && $isOwnProfile): ?>
            <?php if (empty($userBookmarks)): ?>
                <div class="card p-4 text-center text-muted-custom">No saved bookmarks yet.</div>
            <?php else: ?>
                <div class="d-flex flex-column gap-3">
                    <?php foreach ($userBookmarks as $bm): ?>
                        <?= deal_card($bm, $userVotes[(int) $bm['id']] ?? 0, true) ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        <!-- Tab 7: Comments -->
        <?php elseif ($activeTab === 'comments'): ?>
            <div class="card p-4">
                <h2 class="h6 fw-bold mb-3">Recent Comments (<?= count($userComments) ?>)</h2>
                <?php if (empty($userComments)): ?>
                    <p class="small text-muted-custom mb-0">No comments posted yet.</p>
                <?php else: ?>
                    <div class="d-flex flex-column gap-3">
                        <?php foreach ($userComments as $cm): ?>
                            <div class="p-3 rounded-3 border bg-light-subtle">
                                <div class="d-flex justify-content-between gap-2 mb-1 small">
                                    <a href="<?= e(deal_url((string) $cm['deal_slug']) . '#comments') ?>" class="fw-semibold text-decoration-none" style="color: var(--primary);">
                                        <?= e((string) $cm['deal_title']) ?>
                                    </a>
                                    <span class="text-muted-custom text-nowrap"><?= e(time_ago((string) $cm['created_at'])) ?></span>
                                </div>
                                <div class="small text-break"><?= nl2br(e((string) $cm['body'])) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        <!-- Tab 8: My Deals (all submissions, own profile) -->
        <?php elseif ($activeTab === 'my-deals' && $isOwnProfile): ?>
            <div class="card p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <h2 class="h6 fw-bold mb-0">My Submitted Deals (<?= count($allSubmittedDeals) ?>)</h2>
                    <a href="<?= e(url('post-deal.php')) ?>" class="btn btn-primary-custom btn-sm">+ Post Deal</a>
                </div>
                <?php if (empty($allSubmittedDeals)): ?>
                    <p class="small text-muted-custom mb-0">You have not posted any deals yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th>Deal</th>
                                    <th>Status</th>
                                    <th>Date</th>
                                    <th class="text-end">Views</th>
                                    <th class="text-end">Clicks</th>
                                    <th class="text-end">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($allSubmittedDeals as $d): ?>
                                    <?php
                                    $status = (string) $d['status'];
                                    $expired = is_deal_expired($d);
                                    $canModify = user_can_modify_deal($d, $viewer);
                                    if ($status === 'rejected') {
                                        $badgeClass = 'text-bg-danger';
                                        $badgeLabel = 'Rejected';
                                    } elseif ($status === 'pending') {
                                        $badgeClass = 'text-bg-warning';
                                        $badgeLabel = 'Pending';
                                    } elseif ($expired) {
                                        $badgeClass = 'text-bg-secondary';
                                        $badgeLabel = 'Expired';
                                    } else {
                                        $badgeClass = 'text-bg-success';
                                        $badgeLabel = 'Approved';
                                    }
                                    ?>
                                    <tr>
                                        <td>
                                            <a href="<?= e(deal_url((string) $d['slug'])) ?>" class="fw-semibold text-dark text-decoration-none">
                                                <?= e((string) $d['title']) ?>
                                            </a>
                                            <?php if ($status === 'rejected' && !empty($d['reject_reason'])): ?>
                                                <div class="small text-danger mt-1">Reason: <?= e((string) $d['reject_reason']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge <?= e($badgeClass) ?>"><?= e($badgeLabel) ?></span></td>
                                        <td class="small text-muted-custom text-nowrap"><?= e(date('d M Y', strtotime((string) $d['created_at']))) ?></td>
                                        <td class="text-end small tabular-nums"><?= (int) $d['views'] ?></td>
                                        <td class="text-end small tabular-nums"><?= (int) $d['clicks'] ?></td>
                                        <td class="text-end text-nowrap">
                                            <?php if ($canModify): ?>
                                                <a href="<?= e(url('deal-edit.php?id=' . (int) $d['id'])) ?>" class="btn btn-outline-primary btn-sm">Edit</a>
                                            <?php else: ?>
                                                <span class="small text-muted-custom">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
