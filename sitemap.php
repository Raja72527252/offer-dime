<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');

$xmlEsc = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$type = strtolower(trim((string) ($_GET['type'] ?? 'index')));
if (!in_array($type, ['index', 'stores', 'categories', 'deals', 'us'], true)) {
    $type = 'index';
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

if ($type === 'index') {
    $nowIso = date('c');
    $subSitemaps = [
        url('sitemap-stores.xml'),
        url('sitemap-categories.xml'),
        url('sitemap-deals.xml'),
        url('sitemap-us.xml'),
    ];
    ?>
<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($subSitemaps as $loc): ?>
    <sitemap>
        <loc><?= $xmlEsc($loc) ?></loc>
        <lastmod><?= $xmlEsc($nowIso) ?></lastmod>
    </sitemap>
<?php endforeach; ?>
</sitemapindex>
<?php
    exit;
}

if ($type === 'stores') {
    $stores = array_filter(get_stores(), static fn (array $s): bool => strtoupper((string) ($s['country'] ?? 'IN')) !== 'US');
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc><?= $xmlEsc(url('store.php')) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php foreach ($stores as $st): ?>
    <url>
        <loc><?= $xmlEsc(store_url((string) $st['slug'], 'IN')) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
<?php endforeach; ?>
</urlset>
<?php
    exit;
}

if ($type === 'categories') {
    $categories = get_categories();
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc><?= $xmlEsc(url('category.php')) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php foreach ($categories as $cat): ?>
    <url>
        <loc><?= $xmlEsc(category_url((string) $cat['slug'], 'IN')) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
<?php endforeach; ?>
</urlset>
<?php
    exit;
}

if ($type === 'us') {
    $usStores = array_filter(get_stores(), static fn (array $s): bool => strtoupper((string) ($s['country'] ?? 'IN')) === 'US');
    $usCategories = get_categories();
    $usHubs = seo_programmatic_hubs('US');
    $usDeals = $pdo->query(
        "SELECT slug, created_at
         FROM deals
         WHERE status = 'approved'
           AND country = 'US'
           AND (expires_at IS NULL OR expires_at > NOW())
         ORDER BY created_at DESC
         LIMIT 10000"
    )->fetchAll();
    $usDynCombos = $pdo->query(
        "SELECT s.slug AS store_slug, c.slug AS cat_slug, COUNT(*) AS cnt
         FROM deals d
         JOIN stores s ON s.id = d.store_id
         JOIN categories c ON c.id = d.category_id
         WHERE d.status = 'approved'
           AND d.country = 'US'
           AND (d.expires_at IS NULL OR d.expires_at > NOW())
         GROUP BY s.slug, c.slug
         HAVING cnt >= 2
         ORDER BY cnt DESC
         LIMIT 40"
    )->fetchAll();
    $seenUsHubs = [];
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc><?= $xmlEsc(url('us/')) ?></loc>
        <changefreq>hourly</changefreq>
        <priority>1.0</priority>
    </url>
    <url>
        <loc><?= $xmlEsc(url('us/store')) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
    <url>
        <loc><?= $xmlEsc(url('us/category')) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php foreach ($usStores as $ust): ?>
    <url>
        <loc><?= $xmlEsc(store_url((string) $ust['slug'], 'US')) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($usCategories as $ucat): ?>
    <url>
        <loc><?= $xmlEsc(category_url((string) $ucat['slug'], 'US')) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($usHubs['combos'] as $cSlug => $meta): $seenUsHubs[$cSlug] = true; ?>
    <url>
        <loc><?= $xmlEsc(url('us/deals/' . $cSlug)) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($usDynCombos as $dc): $dSlug = (string) $dc['store_slug'] . '-' . (string) $dc['cat_slug']; if (isset($seenUsHubs[$dSlug])) continue; $seenUsHubs[$dSlug] = true; ?>
    <url>
        <loc><?= $xmlEsc(url('us/deals/' . $dSlug)) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($usHubs['sales'] as $sSlug => $meta): ?>
    <url>
        <loc><?= $xmlEsc(url('us/sale/' . $sSlug)) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($usDeals as $deal): ?>
    <url>
        <loc><?= $xmlEsc(deal_url((string) $deal['slug'], 'US')) ?></loc>
        <lastmod><?= $xmlEsc(date('c', strtotime((string) $deal['created_at']))) ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php endforeach; ?>
</urlset>
<?php
    exit;
}

// type === 'deals': India Homepage + Trust Pages + Evergreen IN Hubs + Live IN Deals
$staticPages = [
    ['loc' => url(''),                         'changefreq' => 'hourly',  'priority' => '1.0'],
    ['loc' => url('about.php'),                'changefreq' => 'monthly', 'priority' => '0.4'],
    ['loc' => url('contact.php'),              'changefreq' => 'monthly', 'priority' => '0.4'],
    ['loc' => url('privacy.php'),              'changefreq' => 'monthly', 'priority' => '0.3'],
    ['loc' => url('disclaimer.php'),           'changefreq' => 'monthly', 'priority' => '0.3'],
    ['loc' => url('affiliate-disclosure.php'), 'changefreq' => 'monthly', 'priority' => '0.3'],
];

$hubs = seo_programmatic_hubs('IN');
$deals = $pdo->query(
    "SELECT slug, created_at
     FROM deals
     WHERE status = 'approved'
       AND country = 'IN'
       AND (expires_at IS NULL OR expires_at > NOW())
     ORDER BY created_at DESC
     LIMIT 10000"
)->fetchAll();

// Active store+category combo hubs with >= 2 live India deals (strict ONLY_FULL_GROUP_BY safe)
$dynCombos = $pdo->query(
    "SELECT s.slug AS store_slug, c.slug AS cat_slug, COUNT(*) AS cnt
     FROM deals d
     JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     WHERE d.status = 'approved'
       AND d.country = 'IN'
       AND (d.expires_at IS NULL OR d.expires_at > NOW())
     GROUP BY s.slug, c.slug
     HAVING cnt >= 2
     ORDER BY cnt DESC
     LIMIT 40"
)->fetchAll();
$seenHubPaths = [];
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($staticPages as $sp): ?>
    <url>
        <loc><?= $xmlEsc((string) $sp['loc']) ?></loc>
        <changefreq><?= $xmlEsc((string) $sp['changefreq']) ?></changefreq>
        <priority><?= $xmlEsc((string) $sp['priority']) ?></priority>
    </url>
<?php endforeach; ?>
<?php foreach ($hubs['combos'] as $cSlug => $meta): $seenHubPaths[$cSlug] = true; ?>
    <url>
        <loc><?= $xmlEsc(url('deals/' . $cSlug)) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($dynCombos as $dc): $dSlug = (string) $dc['store_slug'] . '-' . (string) $dc['cat_slug']; if (isset($seenHubPaths[$dSlug])) continue; $seenHubPaths[$dSlug] = true; ?>
    <url>
        <loc><?= $xmlEsc(url('deals/' . $dSlug)) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($hubs['sales'] as $sSlug => $meta): ?>
    <url>
        <loc><?= $xmlEsc(url('sale/' . $sSlug)) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($deals as $deal): ?>
    <url>
        <loc><?= $xmlEsc(deal_url((string) $deal['slug'], 'IN')) ?></loc>
        <lastmod><?= $xmlEsc(date('c', strtotime((string) $deal['created_at']))) ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php endforeach; ?>
</urlset>
