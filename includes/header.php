<?php
/**
 * Common site header + category chips + flash messages.
 * Optional SEO/meta vars: $page_title, $pageTitle, $page_description,
 * $meta_description, $og_image, $og_url, $og_type, $canonical_url, $canonical,
 * $robots_meta, $noindex, $json_ld.
 */

$siteName = setting('site_name', 'OfferDime');
$activeCountry = geo_active_country();
$isUsRegion = ($activeCountry === 'US');
$activeLocaleCode = $isUsRegion ? 'en-US' : 'en-IN';
$activeOgLocale = $isUsRegion ? 'en_US' : 'en_IN';
$currentUser = current_user();
$categories = get_categories();
$allStoresForNav = get_stores();
$regionalStoresNav = array_values(array_filter(
    $allStoresForNav,
    static fn (array $s): bool => strtoupper((string) ($s['country'] ?? 'IN')) === $activeCountry
));
$navStores = array_slice(!empty($regionalStoresNav) ? $regionalStoresNav : $allStoresForNav, 0, 12);
$flashes = flash_get();

if (isset($page_title) && $page_title !== '') {
    $pageHeading = (string) $page_title;
} elseif (isset($pageTitle) && $pageTitle !== '') {
    $pageHeading = $pageTitle . ' | ' . $siteName;
} else {
    $pageHeading = $siteName;
}

$metaDesc = isset($page_description) && $page_description !== ''
    ? trim((string) $page_description)
    : (isset($meta_description) ? trim((string) $meta_description) : '');
$canonicalUrl = isset($canonical_url) && $canonical_url !== ''
    ? trim((string) $canonical_url)
    : (isset($canonical) ? trim((string) $canonical) : '');
$ogImage = isset($og_image) ? trim((string) $og_image) : '';
$ogUrl = isset($og_url) && $og_url !== '' ? trim((string) $og_url) : '';
$ogType = isset($og_type) && $og_type !== '' ? trim((string) $og_type) : 'website';

$seoHeadHtml = render_seo_head([
    'site_name'   => $siteName,
    'title'       => $pageHeading,
    'description' => $metaDesc,
    'robots'      => isset($robots_meta) ? (string) $robots_meta : '',
    'noindex'     => !empty($noindex),
    'canonical'   => $canonicalUrl,
    'og_image'    => $ogImage,
    'og_url'      => $ogUrl,
    'og_type'     => $ogType,
    'og_locale'   => $activeOgLocale,
    'hreflang'    => $hreflang_links ?? [],
    'json_ld'     => $json_ld ?? [],
]);

$currentScript = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$activeCategorySlug = (string) ($_GET['category'] ?? ($currentScript === 'category.php' ? ($_GET['slug'] ?? '') : ''));
$switchToInUrl = geo_switch_target_url('IN');
$switchToUsUrl = geo_switch_target_url('US');
?>
<!doctype html>
<html lang="<?= e($activeLocaleCode) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="vote-url" content="<?= e(url('vote.php')) ?>">
    <meta name="bookmark-url" content="<?= e(url('bookmark.php')) ?>">
    <meta name="auth-api-url" content="<?= e(url('auth-api.php')) ?>">
    <link rel="icon" href="<?= e(url('favicon.ico')) ?>" sizes="any">
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
    <link rel="alternate icon" type="image/png" href="<?= e(url('favicon.png')) ?>">
    <link rel="sitemap" type="application/xml" title="Sitemap" href="<?= e(url('sitemap.xml')) ?>">
    <link rel="alternate" type="application/rss+xml" title="<?= e($siteName) ?> (<?= $isUsRegion ? 'USA' : 'India' ?>) RSS Feed" href="<?= e(geo_region_url('feed.xml', $activeCountry)) ?>">

    <?php $gscMetaTag = render_google_search_console_meta(); ?>
    <?php if ($gscMetaTag !== ''): ?>
        <?= $gscMetaTag ?>
    <?php endif; ?>
    <?php $customMetaTags = render_custom_verification_meta_tags(); ?>
    <?php if ($customMetaTags !== ''): ?>
        <?= $customMetaTags ?>
    <?php endif; ?>
    <?php if (!str_contains($customMetaTags, 'VERIFY-CL-1IYLLWK2')): ?>
        <meta name="cuelinks-verification" content="VERIFY-CL-1IYLLWK2">
    <?php endif; ?>
    <?= $seoHeadHtml ?>

    <!-- Google Fonts: Plus Jakarta Sans + Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5 CSS (Local) -->
    <link href="<?= e(asset_url('assets/vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">

    <!-- Site Styles -->
    <link href="<?= e(asset_url('assets/css/style.css')) ?>" rel="stylesheet">

    <?php $gaHeadCode = render_google_analytics_head(); ?>
    <?php if ($gaHeadCode !== ''): ?>
        <!-- Google Analytics -->
        <?= $gaHeadCode ?>
    <?php endif; ?>
</head>
<body>

<header class="site-header">
    <div class="container site-header-main">
        <div class="d-flex align-items-center justify-content-between gap-3">
            <!-- Logo (left) -->
            <a href="<?= e(geo_region_url('', $activeCountry)) ?>" class="site-logo flex-shrink-0" title="<?= e($siteName) ?>">
                <img src="<?= e(url('assets/img/logo.png')) ?>" alt="<?= e($siteName) ?>" width="140" height="44" class="site-logo-img">
            </a>

            <!-- Desktop Search Box -->
            <form action="<?= e(geo_region_url('search', $activeCountry)) ?>" method="get" class="d-none d-lg-flex flex-grow-1 mx-2" style="max-width: 500px;" role="search">
                <div class="input-group header-search-group">
                    <input type="search" name="q" class="form-control header-search-input"
                           placeholder="<?= $isUsRegion ? 'Search US deals, promo codes, stores...' : 'Search deals, coupons, or stores...' ?>"
                           value="<?= e($_GET['q'] ?? '') ?>" aria-label="Search deals">
                    <button class="btn header-search-btn px-3" type="submit" aria-label="Search">
                        <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                            <circle cx="11" cy="11" r="8"></circle>
                            <path d="m21 21-4.3-4.3"></path>
                        </svg>
                    </button>
                </div>
            </form>

            <!-- Desktop Right Actions -->
            <div class="d-none d-lg-flex align-items-center gap-2 flex-shrink-0">
                <div class="region-switch" role="group" aria-label="Region Switcher">
                    <a href="<?= e($switchToInUrl) ?>" class="region-switch-btn <?= !$isUsRegion ? 'active' : '' ?>" title="India Deals (INR)">
                        🇮🇳 <span>IN</span>
                    </a>
                    <a href="<?= e($switchToUsUrl) ?>" class="region-switch-btn <?= $isUsRegion ? 'active' : '' ?>" title="USA Deals (USD)">
                        🇺🇸 <span>US</span>
                    </a>
                </div>
                <a href="<?= e(url('post-deal.php')) ?>" class="btn btn-primary-custom header-action-btn header-post-btn px-3">
                    + Post Deal
                </a>

                <?php if ($currentUser): ?>
                    <div class="dropdown">
                        <button class="btn btn-light border header-action-btn dropdown-toggle px-3 fw-semibold d-inline-flex align-items-center gap-2"
                                type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php if (!empty($currentUser['avatar'])): ?>
                                <img src="<?= e(url((string) $currentUser['avatar'])) ?>"
                                     alt="<?= e((string) $currentUser['name']) ?>"
                                     class="header-user-avatar">
                            <?php else: ?>
                                <span class="avatar-circle" style="background-color: var(--primary-soft); color: var(--primary-dark);">
                                    <?= e(strtoupper(mb_substr((string) $currentUser['name'], 0, 1, 'UTF-8') ?: 'U')) ?>
                                </span>
                            <?php endif; ?>
                            <span><?= e($currentUser['name']) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="min-width: 210px;">
                            <li>
                                <a class="dropdown-item" href="<?= e(url('profile.php')) ?>">My Account</a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center justify-content-between" href="<?= e(url('gift-store.php')) ?>">
                                    <span>Gift Store</span>
                                    <span class="badge rounded-pill text-bg-light border text-dark tabular-nums"><?= (int) ($currentUser['points'] ?? 0) ?> pts</span>
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?= e(url('account-settings.php')) ?>">Account Settings</a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?= e(url('bookmarks.php')) ?>">My Bookmarks</a>
                            </li>
                            <li>
                                <a class="dropdown-item" href="<?= e(url('deal-alerts.php')) ?>">Deal Alerts</a>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form action="<?= e(url('logout.php')) ?>" method="post" class="m-0">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="dropdown-item text-danger">Logout</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                <?php else: ?>
                    <button type="button" class="btn btn-outline-secondary header-action-btn px-3" data-open-auth="login">Login</button>
                    <button type="button" class="btn btn-outline-primary-custom header-action-btn px-3" data-open-auth="register">Register</button>
                <?php endif; ?>
            </div>

            <!-- Mobile Right Icons -->
            <div class="d-flex d-lg-none align-items-center gap-1">
                <div class="region-switch region-switch--compact" role="group" aria-label="Region Switcher">
                    <a href="<?= e($switchToInUrl) ?>" class="region-switch-btn <?= !$isUsRegion ? 'active' : '' ?>" aria-label="India Deals">🇮🇳 IN</a>
                    <a href="<?= e($switchToUsUrl) ?>" class="region-switch-btn <?= $isUsRegion ? 'active' : '' ?>" aria-label="USA Deals">🇺🇸 US</a>
                </div>
                <button type="button" id="mobileSearchToggle" class="btn header-icon-btn btn-sm p-2" aria-label="Search toggle">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.1" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="8"></circle>
                        <path d="m21 21-4.3-4.3"></path>
                    </svg>
                </button>
                <button type="button" class="btn header-icon-btn btn-sm p-2"
                        data-bs-toggle="offcanvas" data-bs-target="#mobileMenu" aria-controls="mobileMenu" aria-label="Open menu">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.1" viewBox="0 0 24 24">
                        <path d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile Search Drawer -->
        <div id="mobileSearchBar" class="d-none d-lg-none pt-2">
            <form action="<?= e(geo_region_url('search', $activeCountry)) ?>" method="get" role="search">
                <div class="input-group input-group-sm">
                    <input type="search" name="q" class="form-control header-search-input"
                           placeholder="<?= $isUsRegion ? 'Search US deals...' : 'Search deals...' ?>" value="<?= e($_GET['q'] ?? '') ?>">
                    <button class="btn header-search-btn" type="submit">Search</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Category Navigation with Dropdowns (Desktop) & Scrollable Chips (Mobile) -->
    <?php if (!empty($categories)): ?>
        <div id="category-bar" class="category-strip">
            <div class="container">
                <!-- Desktop Dropdown Bar -->
                <div class="d-none d-lg-flex align-items-center justify-content-between gap-2">
                    <nav class="header-cat-nav" aria-label="Categories Navigation">
                        <div class="dropdown header-cat-dropdown">
                            <a href="<?= e(url('category.php')) ?>"
                               class="header-cat-link dropdown-toggle <?= $currentScript === 'index.php' && $activeCategorySlug === '' ? 'active' : '' ?>"
                               data-bs-toggle="dropdown"
                               aria-expanded="false">
                                Categories
                            </a>
                            <ul class="dropdown-menu shadow-sm">
                                <li><a class="dropdown-item fw-semibold" href="<?= e(geo_region_url('', $activeCountry)) ?>">All Deals</a></li>
                                <li><hr class="dropdown-divider my-1"></li>
                                <?php foreach ($categories as $cat): ?>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(category_url((string) $cat['slug'])) ?>">
                                            <?= e((string) $cat['name']) ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                        <?php foreach (array_slice($categories, 0, 5) as $cat): ?>
                            <?php $isActive = ($activeCategorySlug === $cat['slug']); ?>
                            <div class="dropdown header-cat-dropdown">
                                <a href="<?= e(category_url((string) $cat['slug'])) ?>"
                                   class="header-cat-link dropdown-toggle <?= $isActive ? 'active' : '' ?>"
                                   aria-expanded="false">
                                    <?= e((string) $cat['name']) ?>
                                </a>
                                <ul class="dropdown-menu shadow-sm">
                                    <li>
                                        <a class="dropdown-item fw-semibold" href="<?= e(category_url((string) $cat['slug'])) ?>">
                                            All <?= e((string) $cat['name']) ?> Deals
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(category_url((string) $cat['slug']) . '?sort=hot') ?>">
                                            Hot <?= e((string) $cat['name']) ?> Deals
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(category_url((string) $cat['slug']) . '?sort=new') ?>">
                                            Latest <?= e((string) $cat['name']) ?> Deals
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider my-1"></li>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(geo_region_url('search?category_id=' . (int) $cat['id'] . ($isUsRegion ? '&max_price=25' : '&max_price=999'), $activeCountry)) ?>">
                                            <?= $isUsRegion ? 'Under $25' : 'Under &#8377;999' ?>
                                        </a>
                                    </li>
                                    <li>
                                        <a class="dropdown-item" href="<?= e(geo_region_url('search?category_id=' . (int) $cat['id'] . ($isUsRegion ? '&max_price=50' : '&max_price=1999'), $activeCountry)) ?>">
                                            <?= $isUsRegion ? 'Under $50' : 'Under &#8377;1,999' ?>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        <?php endforeach; ?>

                        <?php if (!empty($navStores)): ?>
                            <div class="dropdown header-cat-dropdown">
                                <a href="<?= e(geo_region_url('store', $activeCountry)) ?>"
                                   class="header-cat-link dropdown-toggle <?= $currentScript === 'store.php' ? 'active' : '' ?>"
                                   aria-expanded="false">
                                    Stores
                                </a>
                                <ul class="dropdown-menu shadow-sm">
                                    <li><a class="dropdown-item fw-semibold" href="<?= e(geo_region_url('store', $activeCountry)) ?>">All Stores</a></li>
                                    <li><hr class="dropdown-divider my-1"></li>
                                    <?php foreach ($navStores as $st): ?>
                                        <li>
                                            <a class="dropdown-item" href="<?= e(store_url((string) $st['slug'])) ?>">
                                                <?= e((string) $st['name']) ?> Deals
                                            </a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>

                        <div class="dropdown header-cat-dropdown">
                            <a href="<?= e(geo_region_url('', $activeCountry)) ?>" class="header-cat-link dropdown-toggle" aria-expanded="false">
                                Deals
                            </a>
                            <ul class="dropdown-menu shadow-sm">
                                <li><a class="dropdown-item" href="<?= e(geo_region_url('?tab=hot', $activeCountry)) ?>">Top Brand</a></li>
                                <li><a class="dropdown-item" href="<?= e(geo_region_url('?tab=new', $activeCountry)) ?>">New Deals</a></li>
                                <li><a class="dropdown-item" href="<?= e(geo_region_url('?tab=trending', $activeCountry)) ?>">Trending</a></li>
                                <li><hr class="dropdown-divider my-1"></li>
                                <li><a class="dropdown-item" href="<?= e(geo_region_url('search', $activeCountry)) ?>">Search &amp; Filters</a></li>
                            </ul>
                        </div>
                    </nav>

                    <a href="<?= e(geo_region_url('search', $activeCountry)) ?>" class="header-cat-link header-filter-pill flex-shrink-0 <?= $currentScript === 'search.php' ? 'active' : '' ?>">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path d="M3 6h18M7 12h10M10 18h4"></path>
                        </svg>
                        Filters
                    </a>
                </div>

                <!-- Mobile Scrollable Category Chips -->
                <nav class="category-scroll d-flex d-lg-none" aria-label="Mobile Categories">
                    <a href="<?= e(geo_region_url('', $activeCountry)) ?>" class="category-chip <?= $currentScript === 'index.php' && $activeCategorySlug === '' ? 'active' : '' ?>">
                        All Deals
                    </a>
                    <?php foreach ($categories as $cat): ?>
                        <?php $isActive = ($activeCategorySlug === $cat['slug']); ?>
                        <a href="<?= e(category_url((string) $cat['slug'])) ?>"
                           class="category-chip <?= $isActive ? 'active' : '' ?>">
                            <?= e((string) $cat['name']) ?>
                        </a>
                    <?php endforeach; ?>
                    <a href="<?= e(geo_region_url('store', $activeCountry)) ?>" class="category-chip <?= $currentScript === 'store.php' ? 'active' : '' ?>">
                        Stores
                    </a>
                </nav>
            </div>
        </div>
    <?php endif; ?>
</header>

<!-- Mobile Offcanvas Menu (Responsive Category & Store Dropdown Accordions + Account) -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="mobileMenu" aria-labelledby="mobileMenuLabel">
    <div class="offcanvas-header border-bottom">
        <a href="<?= e(geo_region_url('', $activeCountry)) ?>" class="site-logo" id="mobileMenuLabel">
            <img src="<?= e(url('assets/img/logo.png')) ?>" alt="<?= e($siteName) ?>" class="site-logo-img">
        </a>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column gap-2">
        <div class="d-flex align-items-center justify-content-between gap-2 p-2 rounded-3 bg-light border mb-1">
            <span class="small fw-semibold text-muted-custom">Region &amp; Currency</span>
            <div class="region-switch" role="group" aria-label="Region Switcher">
                <a href="<?= e($switchToInUrl) ?>" class="region-switch-btn <?= !$isUsRegion ? 'active' : '' ?>">🇮🇳 IN (₹)</a>
                <a href="<?= e($switchToUsUrl) ?>" class="region-switch-btn <?= $isUsRegion ? 'active' : '' ?>">🇺🇸 US ($)</a>
            </div>
        </div>
        <a href="<?= e(url('post-deal.php')) ?>" class="btn btn-primary-custom w-100 mb-1">+ Post Deal</a>

        <!-- Mobile Collapsible Browse Dropdowns -->
        <div class="accordion accordion-flush border rounded-3 overflow-hidden mb-2" id="mobileNavAccordion">
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed py-2 px-3 small fw-bold" type="button"
                            data-bs-toggle="collapse" data-bs-target="#mobCatList" aria-expanded="false">
                        Categories
                    </button>
                </h2>
                <div id="mobCatList" class="accordion-collapse collapse" data-bs-parent="#mobileNavAccordion">
                    <div class="accordion-body p-2 d-flex flex-column gap-1">
                        <a href="<?= e(geo_region_url('', $activeCountry)) ?>" class="btn btn-sm btn-light text-start fw-semibold">All Deals</a>
                        <?php foreach ($categories as $cat): ?>
                            <a href="<?= e(category_url((string) $cat['slug'])) ?>" class="btn btn-sm btn-light text-start">
                                <?= e((string) $cat['name']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <?php if (!empty($navStores)): ?>
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed py-2 px-3 small fw-bold" type="button"
                                data-bs-toggle="collapse" data-bs-target="#mobStoreList" aria-expanded="false">
                            Stores
                        </button>
                    </h2>
                    <div id="mobStoreList" class="accordion-collapse collapse" data-bs-parent="#mobileNavAccordion">
                        <div class="accordion-body p-2 d-flex flex-column gap-1">
                            <a href="<?= e(geo_region_url('store', $activeCountry)) ?>" class="btn btn-sm btn-light text-start fw-semibold">All Stores</a>
                            <?php foreach ($navStores as $st): ?>
                                <a href="<?= e(store_url((string) $st['slug'])) ?>" class="btn btn-sm btn-light text-start">
                                    <?= e((string) $st['name']) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button collapsed py-2 px-3 small fw-bold" type="button"
                            data-bs-toggle="collapse" data-bs-target="#mobDealFeed" aria-expanded="false">
                        Browse Deals
                    </button>
                </h2>
                <div id="mobDealFeed" class="accordion-collapse collapse" data-bs-parent="#mobileNavAccordion">
                    <div class="accordion-body p-2 d-flex flex-column gap-1">
                        <a href="<?= e(geo_region_url('?tab=hot', $activeCountry)) ?>" class="btn btn-sm btn-light text-start">Top Brand</a>
                        <a href="<?= e(geo_region_url('?tab=new', $activeCountry)) ?>" class="btn btn-sm btn-light text-start">New Deals</a>
                        <a href="<?= e(geo_region_url('?tab=trending', $activeCountry)) ?>" class="btn btn-sm btn-light text-start">Trending</a>
                        <a href="<?= e(geo_region_url('search', $activeCountry)) ?>" class="btn btn-sm btn-light text-start">Search &amp; Filters</a>
                    </div>
                </div>
            </div>
        </div>
        <?php if ($currentUser): ?>
            <div class="p-2 rounded bg-light small mb-1 d-flex align-items-center gap-2">
                <?php if (!empty($currentUser['avatar'])): ?>
                    <img src="<?= e(url((string) $currentUser['avatar'])) ?>"
                         alt="<?= e((string) $currentUser['name']) ?>"
                         class="header-user-avatar">
                <?php else: ?>
                    <span class="avatar-circle" style="background-color: var(--primary-soft); color: var(--primary-dark);">
                        <?= e(strtoupper(mb_substr((string) $currentUser['name'], 0, 1, 'UTF-8') ?: 'U')) ?>
                    </span>
                <?php endif; ?>
                <span>Signed in as <strong><?= e($currentUser['name']) ?></strong></span>
            </div>
            <a href="<?= e(url('profile.php')) ?>" class="btn btn-outline-secondary w-100 text-start">My Account</a>
            <a href="<?= e(url('gift-store.php')) ?>" class="btn btn-outline-secondary w-100 text-start d-flex justify-content-between align-items-center">
                <span>Gift Store</span>
                <span class="badge text-bg-light border text-dark"><?= (int) ($currentUser['points'] ?? 0) ?> pts</span>
            </a>
            <a href="<?= e(url('account-settings.php')) ?>" class="btn btn-outline-secondary w-100 text-start">Account Settings</a>
            <a href="<?= e(url('bookmarks.php')) ?>" class="btn btn-outline-secondary w-100 text-start">My Bookmarks</a>
            <a href="<?= e(url('deal-alerts.php')) ?>" class="btn btn-outline-secondary w-100 text-start">Deal Alerts</a>
            <form action="<?= e(url('logout.php')) ?>" method="post" class="mt-2">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger w-100">Logout</button>
            </form>
        <?php else: ?>
            <button type="button" class="btn btn-outline-secondary w-100" data-open-auth="login">Login</button>
            <button type="button" class="btn btn-outline-primary-custom w-100" data-open-auth="register">Register</button>
        <?php endif; ?>
    </div>
</div>

<main class="py-3 py-md-4">
    <div class="container">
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
