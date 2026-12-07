<?php
/**
 * Shared Admin Panel layout header (left sidebar + top bar + content wrapper).
 * Expects bootstrap.php + require_admin() before requiring this file.
 */

if (!defined('BASE_URL')) {
    http_response_code(403);
    exit;
}

$adminUser = current_admin_user();
$siteName = setting('site_name', 'DealSite');
$adminTitle = $adminPageTitle ?? 'Admin Panel';
$currentAdminFile = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$flashes = flash_get();

$pendingBadgeCount = 0;
$openReportsBadgeCount = 0;
$pendingRedemptionsBadgeCount = 0;
$topbarTotalClicks = 0;
try {
    $pendingBadgeCount = (int) $pdo->query("SELECT COUNT(*) FROM deals WHERE status = 'pending'")->fetchColumn();
    $openReportsBadgeCount = (int) $pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn();
    $pendingRedemptionsBadgeCount = (int) $pdo->query("SELECT COUNT(*) FROM gift_redemptions WHERE status = 'pending'")->fetchColumn();
    $topbarTotalClicks = (int) $pdo->query('SELECT COALESCE(SUM(clicks), 0) FROM deals')->fetchColumn();
} catch (Throwable $e) {
    error_log('Admin badge count failed: ' . $e->getMessage());
}

$navItems = [
    ['file' => 'index.php',       'label' => 'Dashboard',        'href' => url('admin/index.php'),       'perm' => 'dashboard'],
    ['file' => 'deals.php',       'label' => 'Deals Moderation', 'href' => url('admin/deals.php'),       'perm' => 'deals',       'badge' => $pendingBadgeCount],
    ['file' => 'reports.php',     'label' => 'Reports',          'href' => url('admin/reports.php'),     'perm' => 'reports',     'badge' => $openReportsBadgeCount],
    ['file' => 'redemptions.php', 'label' => 'Gift Redemptions', 'href' => url('admin/redemptions.php'), 'perm' => 'redemptions', 'badge' => $pendingRedemptionsBadgeCount],
    ['file' => 'categories.php',  'label' => 'Categories',       'href' => url('admin/categories.php'),  'perm' => 'categories'],
    ['file' => 'stores.php',      'label' => 'Stores',           'href' => url('admin/stores.php'),      'perm' => 'stores'],
    ['file' => 'users.php',        'label' => 'Users',            'href' => url('admin/users.php'),        'perm' => 'users'],
    ['file' => 'roles.php',        'label' => 'Roles & Staff',    'href' => url('admin/roles.php'),        'perm' => 'roles'],
    ['file' => 'activity-log.php', 'label' => 'Activity Log',     'href' => url('admin/activity-log.php'), 'perm' => 'logs'],
    ['file' => 'settings.php',     'label' => 'Settings',         'href' => url('admin/settings.php'),     'perm' => 'settings'],
];
$navItems = array_values(array_filter(
    $navItems,
    static fn (array $item): bool => has_admin_permission((string) $item['perm'], $adminUser)
));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($adminTitle) ?> - Admin | <?= e($siteName) ?></title>
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>" sizes="any">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
    <link rel="alternate icon" type="image/png" href="<?= e(url('favicon.png')) ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Noto+Sans+Devanagari:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="<?= e(asset_url('assets/vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
    <link href="<?= e(asset_url('assets/css/style.css')) ?>" rel="stylesheet">
    <style>
        body { padding-bottom: 0; background-color: #F1F5F9; }
        .admin-shell { min-height: 100vh; display: flex; }
        .admin-sidebar {
            width: 252px;
            background: linear-gradient(180deg, #0B2239 0%, #071626 100%);
            color: #E5E7EB;
            flex-shrink: 0;
            border-right: 1px solid rgba(255, 255, 255, 0.06);
        }
        .admin-brand-wrap {
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            padding: 10px 12px;
        }
        .admin-nav-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 9px 13px;
            border-radius: 9px;
            color: #CBD5E1;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            margin-bottom: 4px;
            transition: background-color 0.16s ease, color 0.16s ease, transform 0.16s ease;
        }
        .admin-nav-link:hover {
            background: rgba(255, 255, 255, 0.08);
            color: #FFFFFF;
            transform: translateX(2px);
        }
        .admin-nav-link.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: #FFFFFF;
            font-weight: 600;
            box-shadow: 0 4px 12px -3px rgba(249, 91, 43, 0.45);
        }
        .admin-main {
            flex: 1 1 auto;
            min-width: 0;
            display: flex;
            flex-direction: column;
        }
        .admin-topbar {
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(8px);
            border-bottom: 1px solid #E2E8F0;
            padding: 12px 24px;
            position: sticky;
            top: 0;
            z-index: 1020;
            box-shadow: 0 1px 4px rgba(12, 41, 71, 0.04);
        }
        .admin-kpi-card {
            border-top: 3px solid var(--border);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .admin-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 22px -10px rgba(12, 41, 71, 0.14);
        }
        .admin-table thead th {
            font-size: 0.74rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--muted);
            font-weight: 700;
            border-bottom-width: 1px;
        }
        .admin-table tbody tr {
            transition: background-color 0.15s ease;
        }
        .admin-table tbody tr:hover {
            background-color: #F8FAFC;
        }
        .admin-action-dropdown .dropdown-menu {
            min-width: 185px;
            border-radius: 10px;
            border-color: var(--border);
            box-shadow: 0 12px 28px -8px rgba(12, 41, 71, 0.18);
            padding: 6px;
            font-size: 0.87rem;
            z-index: 1055;
        }
        .admin-action-dropdown .dropdown-item {
            border-radius: 7px;
            padding: 7px 10px;
            font-weight: 500;
        }
        .admin-action-dropdown .dropdown-item:hover {
            background-color: var(--primary-soft);
            color: var(--primary-dark);
        }
        .admin-settings-tabs .nav-link {
            color: var(--muted);
            font-weight: 600;
            font-size: 0.88rem;
            border-radius: 9px;
            padding: 8px 14px;
            border: 1px solid transparent;
            transition: background-color 0.16s ease, color 0.16s ease, border-color 0.16s ease;
        }
        .admin-settings-tabs .nav-link:hover {
            color: var(--navy);
            background-color: #F8FAFC;
        }
        .admin-settings-tabs .nav-link.active {
            background-color: var(--primary-soft);
            color: var(--primary-dark);
            border-color: var(--primary-border);
        }
        .realtime-dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #16A34A;
            margin-right: 5px;
            animation: rtPulse 1.6s infinite ease-in-out;
        }
        .realtime-flash {
            animation: rtBump 0.8s ease;
        }
        @keyframes rtPulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(0.85); }
        }
        @keyframes rtBump {
            0% { background-color: #FEF3C7; border-radius: 4px; }
            100% { background-color: transparent; }
        }
    </style>
</head>
<body>

<div class="admin-shell">
    <!-- Desktop Left Sidebar -->
    <aside class="admin-sidebar d-none d-lg-flex flex-column p-3">
        <a href="<?= e(url('admin/index.php')) ?>" class="admin-brand-wrap d-flex align-items-center gap-2 text-white text-decoration-none mb-4">
            <span class="site-logo-badge flex-shrink-0">%</span>
            <div class="min-w-0">
                <div class="fw-bold lh-sm text-truncate"><?= e($siteName) ?></div>
                <div class="text-white-50" style="font-size: 0.72rem;">Admin Console</div>
            </div>
        </a>

        <nav class="flex-grow-1" aria-label="Admin Navigation">
            <?php foreach ($navItems as $item): ?>
                <?php
                $isActive = ($currentAdminFile === $item['file'])
                    || ($currentAdminFile === 'deal-edit.php' && $item['file'] === 'deals.php')
                    || ($currentAdminFile === 'user-manage.php' && $item['file'] === 'users.php');
                ?>
                <a href="<?= e($item['href']) ?>" class="admin-nav-link <?= $isActive ? 'active' : '' ?>">
                    <span><?= e($item['label']) ?></span>
                    <?php if (!empty($item['badge'])): ?>
                        <span class="badge rounded-pill text-bg-warning text-dark"><?= (int) $item['badge'] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="pt-3 border-top border-secondary-subtle">
            <a href="<?= e(url('')) ?>" class="admin-nav-link">
                <span>&larr; Back to Site</span>
            </a>
            <form action="<?= e(url('logout.php')) ?>" method="post" class="m-0">
                <?= csrf_field() ?>
                <input type="hidden" name="redirect_to" value="admin">
                <button type="submit" class="btn btn-outline-light btn-sm w-100 mt-2">Logout</button>
            </form>
        </div>
    </aside>

    <!-- Mobile Sidebar Offcanvas -->
    <div class="offcanvas offcanvas-start text-bg-dark" tabindex="-1" id="adminMobileNav" aria-labelledby="adminMobileNavLabel">
        <div class="offcanvas-header border-bottom border-secondary">
            <h5 class="offcanvas-title fw-bold" id="adminMobileNavLabel"><?= e($siteName) ?> Admin</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column">
            <nav class="flex-grow-1" aria-label="Mobile Admin Navigation">
                <?php foreach ($navItems as $item): ?>
                    <?php
                    $isActive = ($currentAdminFile === $item['file'])
                        || ($currentAdminFile === 'deal-edit.php' && $item['file'] === 'deals.php')
                        || ($currentAdminFile === 'user-manage.php' && $item['file'] === 'users.php');
                    ?>
                    <a href="<?= e($item['href']) ?>" class="admin-nav-link <?= $isActive ? 'active' : '' ?>">
                        <span><?= e($item['label']) ?></span>
                        <?php if (!empty($item['badge'])): ?>
                            <span class="badge rounded-pill text-bg-warning text-dark"><?= (int) $item['badge'] ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <div class="pt-3 border-top border-secondary">
                <a href="<?= e(url('')) ?>" class="admin-nav-link">&larr; Back to Site</a>
                <form action="<?= e(url('logout.php')) ?>" method="post" class="m-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="redirect_to" value="admin">
                    <button type="submit" class="btn btn-outline-light btn-sm w-100 mt-2">Logout</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Content Area -->
    <div class="admin-main">
        <header class="admin-topbar d-flex align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-2">
                <button type="button"
                        class="btn btn-light border btn-sm d-lg-none"
                        data-bs-toggle="offcanvas"
                        data-bs-target="#adminMobileNav"
                        aria-label="Open admin menu">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
                <h1 class="h5 fw-bold mb-0"><?= e($adminTitle) ?></h1>
            </div>

            <div class="d-flex align-items-center gap-2">
                <a href="<?= e(url('admin/deals.php')) ?>" class="badge rounded-pill text-bg-light border text-dark text-decoration-none px-2 py-1 d-none d-md-inline-flex align-items-center gap-1 tabular-nums" title="Total real-time clicks across all deals">
                    <span class="realtime-dot"></span>
                    <span>Clicks: <strong style="color: var(--primary);" data-realtime-total-clicks><?= number_format($topbarTotalClicks) ?></strong></span>
                </a>
                <a href="<?= e(url('')) ?>" target="_blank" class="btn btn-light border btn-sm d-none d-sm-inline-flex align-items-center gap-1">
                    <span>View Site</span>
                    <span aria-hidden="true">&nearr;</span>
                </a>
                <span class="small fw-semibold text-dark d-none d-md-inline">
                    <?= e((string) ($adminUser['name'] ?? '')) ?>
                </span>
                <span class="badge text-bg-dark text-uppercase">
                    <?= e((string) ($adminUser['role'] ?? 'admin')) ?>
                </span>
            </div>
        </header>

        <main class="p-3 p-md-4 flex-grow-1">
            <?php if (!empty($flashes)): ?>
                <div class="mb-3">
                    <?php foreach ($flashes as $flash): ?>
                        <?php
                        $alertClass = match ($flash['type']) {
                            'success' => 'alert-success',
                            'error'   => 'alert-danger',
                            'warning' => 'alert-warning',
                            default   => 'alert-info',
                        };
                        ?>
                        <div class="alert <?= e($alertClass) ?> alert-dismissible fade show flash-alert" role="alert">
                            <?= e($flash['message']) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
