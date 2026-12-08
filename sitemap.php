<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/xml; charset=utf-8');

$xmlEsc = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$type = strtolower(trim((string) ($_GET['type'] ?? 'index')));
if (!in_array($type, ['index', 'stores', 'categories', 'deals', 'us'], true)) {
    $type = 'index';
}

$emitDealImageXml = static function (array $deal) use ($xmlEsc): void {
    $imgRel = trim((string) ($deal['image'] ?? ''));
    $resolved = ($imgRel !== '' && deal_image_exists($imgRel)) ? $imgRel : deal_store_logo($deal);
    if ($resolved === '' || !deal_image_exists($resolved)) {
        return;
    }
    $imgUrl = url($resolved);
    $imgTitle = seo_truncate_text((string) ($deal['title'] ?? 'OfferDime Deal'), 110);
    echo "        <image:image>\n";
    echo "            <image:loc>" . $xmlEsc($imgUrl) . "</image:loc>\n";
    if ($imgTitle !== '') {
        echo "            <image:title>" . $xmlEsc($imgTitle) . "</image:title>\n";
    }
    echo "        </image:image>\n";
};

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
    // Only include India stores that have >= 1 approved/expired deal so Googlebot avoids empty thin pages
    $stores = $pdo->query(
        "SELECT s.slug, COUNT(d.id) AS deal_count, MAX(d.created_at) AS last_deal_at
         FROM stores s
         JOIN deals d ON d.store_id = s.id AND d.country = 'IN' AND d.status IN ('approved', 'expired')
         WHERE (s.country IS NULL OR s.country != 'US')
         GROUP BY s.id, s.slug
         HAVING deal_count >= 1
         ORDER BY deal_count DESC, s.id ASC"
    )->fetchAll();
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc><?= $xmlEsc(url('store')) ?></loc>
        <lastmod><?= $xmlEsc(date('c')) ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php foreach ($stores as $st): ?>
    <url>
        <loc><?= $xmlEsc(store_url((string) $st['slug'], 'IN')) ?></loc>
<?php if (!empty($st['last_deal_at'])): ?>
        <lastmod><?= $xmlEsc(date('c', strtotime((string) $st['last_deal_at']))) ?></lastmod>
<?php endif; ?>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
<?php endforeach; ?>
</urlset>
<?php
    exit;
}

if ($type === 'categories') {
    $categories = $pdo->query(
        "SELECT c.slug, COUNT(d.id) AS deal_count, MAX(d.created_at) AS last_deal_at
         FROM categories c
         JOIN deals d ON d.category_id = c.id AND d.country = 'IN' AND d.status IN ('approved', 'expired')
         GROUP BY c.id, c.slug
         HAVING deal_count >= 1
         ORDER BY c.sort_order ASC, c.id ASC"
    )->fetchAll();
    ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc><?= $xmlEsc(url('category')) ?></loc>
        <lastmod><?= $xmlEsc(date('c')) ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php foreach ($categories as $cat): ?>
    <url>
        <loc><?= $xmlEsc(category_url((string) $cat['slug'], 'IN')) ?></loc>
<?php if (!empty($cat['last_deal_at'])): ?>
        <lastmod><?= $xmlEsc(date('c', strtotime((string) $cat['last_deal_at']))) ?></lastmod>
<?php endif; ?>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
<?php endforeach; ?>
</urlset>
<?php
    exit;
}

if ($type === 'us') {
    $usStores = $pdo->query(
        "SELECT s.slug, COUNT(d.id) AS deal_count, MAX(d.created_at) AS last_deal_at
         FROM stores s
         JOIN deals d ON d.store_id = s.id AND d.country = 'US' AND d.status IN ('approved', 'expired')
         WHERE s.country = 'US'
         GROUP BY s.id, s.slug
         HAVING deal_count >= 1
         ORDER BY deal_count DESC, s.id ASC"
    )->fetchAll();
    $usCategories = $pdo->query(
        "SELECT c.slug, COUNT(d.id) AS deal_count, MAX(d.created_at) AS last_deal_at
         FROM categories c
         JOIN deals d ON d.category_id = c.id AND d.country = 'US' AND d.status IN ('approved', 'expired')
         GROUP BY c.id, c.slug
         HAVING deal_count >= 1
         ORDER BY c.sort_order ASC, c.id ASC"
    )->fetchAll();
    $usHubs = seo_programmatic_hubs('US');
    $usDeals = $pdo->query(
        "SELECT d.slug, d.title, d.image, d.created_at, s.logo AS store_logo, s.slug AS store_slug
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         WHERE d.status = 'approved'
           AND d.country = 'US'
           AND (d.expires_at IS NULL OR d.expires_at > NOW())
         ORDER BY d.created_at DESC
         LIMIT 10000"
    )->fetchAll();
    $usDynCombos = $pdo->query(
        "SELECT s.slug AS store_slug, c.slug AS cat_slug, COUNT(*) AS cnt, MAX(d.created_at) AS last_deal_at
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
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
    <url>
        <loc><?= $xmlEsc(url('us/')) ?></loc>
        <lastmod><?= $xmlEsc(date('c')) ?></lastmod>
        <changefreq>hourly</changefreq>
        <priority>1.0</priority>
    </url>
    <url>
        <loc><?= $xmlEsc(url('us/store')) ?></loc>
        <lastmod><?= $xmlEsc(date('c')) ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
    <url>
        <loc><?= $xmlEsc(url('us/category')) ?></loc>
        <lastmod><?= $xmlEsc(date('c')) ?></lastmod>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php foreach ($usStores as $ust): ?>
    <url>
        <loc><?= $xmlEsc(store_url((string) $ust['slug'], 'US')) ?></loc>
<?php if (!empty($ust['last_deal_at'])): ?>
        <lastmod><?= $xmlEsc(date('c', strtotime((string) $ust['last_deal_at']))) ?></lastmod>
<?php endif; ?>
        <changefreq>daily</changefreq>
        <priority>0.9</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($usCategories as $ucat): ?>
    <url>
        <loc><?= $xmlEsc(category_url((string) $ucat['slug'], 'US')) ?></loc>
<?php if (!empty($ucat['last_deal_at'])): ?>
        <lastmod><?= $xmlEsc(date('c', strtotime((string) $ucat['last_deal_at']))) ?></lastmod>
<?php endif; ?>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($usHubs['combos'] as $cSlug => $meta): if (seo_hub_deal_count($pdo, $meta, 'US') < 1) continue; $seenUsHubs[$cSlug] = true; ?>
    <url>
        <loc><?= $xmlEsc(url('us/deals/' . $cSlug)) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($usDynCombos as $dc): $dSlug = (string) $dc['store_slug'] . '-' . (string) $dc['cat_slug']; if (isset($seenUsHubs[$dSlug])) continue; $seenUsHubs[$dSlug] = true; ?>
    <url>
        <loc><?= $xmlEsc(url('us/deals/' . $dSlug)) ?></loc>
<?php if (!empty($dc['last_deal_at'])): ?>
        <lastmod><?= $xmlEsc(date('c', strtotime((string) $dc['last_deal_at']))) ?></lastmod>
<?php endif; ?>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($usHubs['sales'] as $sSlug => $meta): if (seo_hub_deal_count($pdo, $meta, 'US') < 1) continue; ?>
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
<?php $emitDealImageXml($deal); ?>
    </url>
<?php endforeach; ?>
</urlset>
<?php
    exit;
}

// type === 'deals': India Homepage + Trust Pages + Evergreen IN Hubs + Live IN Deals (with Image tags)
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
    "SELECT d.slug, d.title, d.image, d.created_at, s.logo AS store_logo, s.slug AS store_slug
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     WHERE d.status = 'approved'
       AND d.country = 'IN'
       AND (d.expires_at IS NULL OR d.expires_at > NOW())
     ORDER BY d.created_at DESC
     LIMIT 10000"
)->fetchAll();

// Active store+category combo hubs with >= 2 live India deals (strict ONLY_FULL_GROUP_BY safe)
$dynCombos = $pdo->query(
    "SELECT s.slug AS store_slug, c.slug AS cat_slug, COUNT(*) AS cnt, MAX(d.created_at) AS last_deal_at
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
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"
        xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
<?php foreach ($staticPages as $sp): ?>
    <url>
        <loc><?= $xmlEsc((string) $sp['loc']) ?></loc>
        <changefreq><?= $xmlEsc((string) $sp['changefreq']) ?></changefreq>
        <priority><?= $xmlEsc((string) $sp['priority']) ?></priority>
    </url>
<?php endforeach; ?>
<?php foreach ($hubs['combos'] as $cSlug => $meta): if (seo_hub_deal_count($pdo, $meta, 'IN') < 1) continue; $seenHubPaths[$cSlug] = true; ?>
    <url>
        <loc><?= $xmlEsc(url('deals/' . $cSlug)) ?></loc>
        <changefreq>daily</changefreq>
        <priority>0.85</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($dynCombos as $dc): $dSlug = (string) $dc['store_slug'] . '-' . (string) $dc['cat_slug']; if (isset($seenHubPaths[$dSlug])) continue; $seenHubPaths[$dSlug] = true; ?>
    <url>
        <loc><?= $xmlEsc(url('deals/' . $dSlug)) ?></loc>
<?php if (!empty($dc['last_deal_at'])): ?>
        <lastmod><?= $xmlEsc(date('c', strtotime((string) $dc['last_deal_at']))) ?></lastmod>
<?php endif; ?>
        <changefreq>daily</changefreq>
        <priority>0.8</priority>
    </url>
<?php endforeach; ?>
<?php foreach ($hubs['sales'] as $sSlug => $meta): if (seo_hub_deal_count($pdo, $meta, 'IN') < 1) continue; ?>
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
<?php $emitDealImageXml($deal); ?>
    </url>
<?php endforeach; ?>
</urlset>
