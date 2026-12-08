<?php
/**
 * Regional RSS 2.0 Deal Feed (/feed.xml, /us/feed.xml) & IndexNow Key Verification Endpoint.
 */
require_once __DIR__ . '/includes/bootstrap.php';

// 1. Dynamic IndexNow key verification file: /indexnow-<32hex>.txt
$inKeyParam = strtolower(trim((string) ($_GET['indexnow'] ?? '')));
if ($inKeyParam !== '') {
    header('Content-Type: text/plain; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow', true);
    $expected = seo_indexnow_key($pdo);
    if (preg_match('/^[a-f0-9]{32}$/', $inKeyParam) === 1 && hash_equals($expected, $inKeyParam)) {
        echo $expected;
        exit;
    }
    http_response_code(404);
    echo '404 Not Found';
    exit;
}

// 2. RSS 2.0 Feed for India (/feed.xml) or USA (/us/feed.xml)
$activeCountry = geo_active_country();
$isUs = ($activeCountry === 'US');
$siteName = setting('site_name', 'OfferDime');
$feedUrl = geo_region_url('feed.xml', $activeCountry);
$homeUrl = geo_region_url('', $activeCountry);
$feedTitle = $isUs
    ? "{$siteName} USA - Latest Verified US Deals & Promo Codes"
    : "{$siteName} India - Latest Verified Online Deals, Coupons & Price Drops";
$feedDesc = $isUs
    ? "Live US deals, Rollbacks, promo codes and verified discounts across Amazon US, Walmart, Target & Best Buy."
    : "Live Indian online shopping deals, ₹ price drops, bank card offers and coupons curated on {$siteName}.";

$stmt = $pdo->prepare(
    "SELECT d.id, d.title, d.slug, d.price, d.mrp, d.currency, d.country, d.coupon_code,
            d.image, d.description, d.created_at, s.name AS store_name, s.logo AS store_logo,
            s.slug AS store_slug, c.name AS category_name
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     WHERE d.status = 'approved'
       AND d.country = ?
       AND (d.expires_at IS NULL OR d.expires_at > NOW())
     ORDER BY d.created_at DESC
     LIMIT 35"
);
$stmt->execute([$activeCountry]);
$items = $stmt->fetchAll();

$xmlEsc = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
$lastBuild = !empty($items[0]['created_at']) ? date(DATE_RSS, strtotime((string) $items[0]['created_at'])) : date(DATE_RSS);

header('Content-Type: application/rss+xml; charset=utf-8');
header('Cache-Control: public, max-age=600');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0"
     xmlns:atom="http://www.w3.org/2005/Atom"
     xmlns:media="http://search.yahoo.com/mrss/">
    <channel>
        <title><?= $xmlEsc($feedTitle) ?></title>
        <link><?= $xmlEsc($homeUrl) ?></link>
        <description><?= $xmlEsc($feedDesc) ?></description>
        <language><?= $isUs ? 'en-us' : 'en-in' ?></language>
        <lastBuildDate><?= $xmlEsc($lastBuild) ?></lastBuildDate>
        <atom:link href="<?= $xmlEsc($feedUrl) ?>" rel="self" type="application/rss+xml" />
<?php foreach ($items as $item): ?>
<?php
    $dealLink = deal_url((string) $item['slug'], $activeCountry);
    $pubDate = date(DATE_RSS, strtotime((string) $item['created_at']));
    $summary = seo_deal_summary_text($item, $siteName);
    $imgRel = trim((string) ($item['image'] ?? ''));
    $resolvedImg = ($imgRel !== '' && deal_image_exists($imgRel)) ? $imgRel : deal_store_logo($item);
    $imgUrl = ($resolvedImg !== '' && deal_image_exists($resolvedImg)) ? url($resolvedImg) : '';
    $ext = $resolvedImg !== '' ? strtolower(pathinfo($resolvedImg, PATHINFO_EXTENSION)) : '';
    $mime = match ($ext) {
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
        'svg'  => 'image/svg+xml',
        default => 'image/jpeg',
    };
?>
        <item>
            <title><?= $xmlEsc((string) $item['title']) ?></title>
            <link><?= $xmlEsc($dealLink) ?></link>
            <guid isPermaLink="true"><?= $xmlEsc($dealLink) ?></guid>
            <pubDate><?= $xmlEsc($pubDate) ?></pubDate>
<?php if (!empty($item['category_name'])): ?>
            <category><?= $xmlEsc((string) $item['category_name']) ?></category>
<?php endif; ?>
            <description><?= $xmlEsc($summary) ?></description>
<?php if ($imgUrl !== ''): ?>
            <media:content url="<?= $xmlEsc($imgUrl) ?>" medium="image" type="<?= $xmlEsc($mime) ?>" />
<?php endif; ?>
        </item>
<?php endforeach; ?>
    </channel>
</rss>
