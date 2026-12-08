<?php
/**
 * Cuelinks Publisher API v3 helper:
 *  - Server-side affiliate link conversion (POST /pub_api/v3/links/convert)
 *  - Auto-import live Cuelinks offers/coupons into Admin / Website
 */

function cuelinks_get_channel_id(): string
{
    $id = trim(setting('cuelinks_id'));
    if ($id === '') {
        $id = trim(setting('cuelinks_pub_id'));
    }
    return $id;
}

function cuelinks_get_api_key(): string
{
    return trim(setting('cuelinks_api_key'));
}

/**
 * Call Cuelinks Publisher API v3 with Token authentication.
 *
 * @return array{ok: bool, data?: mixed, meta?: array<string, mixed>, error: string}
 */
function cuelinks_api_call(string $apiKey, string $method, string $path, array $payload = [], int $timeout = 12): array
{
    $apiKey = trim($apiKey);
    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'Cuelinks API Key is not configured.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension is not enabled.'];
    }

    $url = 'https://developers.cuelinks.com/pub_api/v3/' . ltrim($path, '/');
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => strtoupper($method),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Token ' . $apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => $timeout,
    ];
    if (defined('CURL_IPRESOLVE_V4')) {
        $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
    }
    if (strtoupper($method) === 'POST' && !empty($payload)) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $err = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        return ['ok' => false, 'error' => 'Connection error: ' . $err];
    }

    $decoded = json_decode((string) $resp, true);
    if ($httpCode >= 200 && $httpCode < 300 && is_array($decoded) && array_key_exists('data', $decoded)) {
        return [
            'ok'    => true,
            'data'  => $decoded['data'],
            'meta'  => is_array($decoded['meta'] ?? null) ? $decoded['meta'] : [],
            'error' => '',
        ];
    }

    $errMsg = '';
    if (is_array($decoded)) {
        $errMsg = (string) ($decoded['error']['message'] ?? $decoded['message'] ?? $decoded['error'] ?? '');
    }
    if ($errMsg === '') {
        $errMsg = 'HTTP ' . $httpCode;
    }
    return ['ok' => false, 'error' => $errMsg];
}

/**
 * Convert any raw product/store URL into a tracked Cuelinks link for your Channel ID.
 *
 * @return array{ok: bool, tracking_url: string, campaign_name: string, error: string}
 */
function cuelinks_convert_url(string $url, ?string $overrideApiKey = null, ?string $overrideChannelId = null): array
{
    $url = trim($url);
    if (!is_http_url($url)) {
        return ['ok' => false, 'tracking_url' => $url, 'campaign_name' => '', 'error' => 'Invalid URL'];
    }
    if (function_exists('is_partner_affiliate_url') && is_partner_affiliate_url($url)) {
        return ['ok' => true, 'tracking_url' => $url, 'campaign_name' => '', 'error' => ''];
    }

    $apiKey = $overrideApiKey !== null ? trim($overrideApiKey) : cuelinks_get_api_key();
    $channelId = $overrideChannelId !== null ? trim($overrideChannelId) : cuelinks_get_channel_id();
    if ($apiKey === '') {
        return ['ok' => false, 'tracking_url' => $url, 'campaign_name' => '', 'error' => 'Cuelinks API Key missing'];
    }

    $body = ['url' => $url];
    if ($channelId !== '' && ctype_digit($channelId)) {
        $body['channel_id'] = $channelId;
    }

    $res = cuelinks_api_call($apiKey, 'POST', 'links/convert', $body, 10);
    if (empty($res['ok']) || !is_array($res['data'] ?? null)) {
        return ['ok' => false, 'tracking_url' => $url, 'campaign_name' => '', 'error' => $res['error'] ?? 'Conversion failed'];
    }

    $d = $res['data'];
    $tracked = trim((string) ($d['tracking_url'] ?? $d['affiliate_url'] ?? $d['short_url'] ?? ''));
    if (!is_http_url($tracked)) {
        $tracked = $url;
    }

    $campName = trim((string) ($d['campaign']['name'] ?? ''));
    return [
        'ok'            => true,
        'tracking_url'  => $tracked,
        'campaign_name' => $campName,
        'error'         => '',
    ];
}

/**
 * Reject placeholder, tracking pixel, logo, favicon, and UI-chrome image URLs
 * when hunting for a real product/offer image.
 */
function cuelinks_is_junk_image_url(string $url): bool
{
    $lower = strtolower(trim($url));
    if ($lower === '' || !is_http_url($url)) {
        return true;
    }

    foreach ([
        'placeholder-campaign', 'placeholder', 'logo', 'favicon', 'sprite', '.svg',
        'icon-512', 'icon-192', 'icon-144', 'apple-touch', '/icons/', '/icon/',
        'spinner', 'loader', 'loading', '1x1', 'pixel.', 'pixel?',
        'avatar', 'badge', 'trust-badge', 'payment', 'visa', 'mastercard', 'rupay',
        'gift_messages', 'banner_temp', 'landing_page_banner', 'whatsapp', 'facebook-icon',
        'experience-fragments', '/header/', 'header-', 'footer-', 'nav-menu', 'megamenu',
        'image_backgrounds', 'essential-apps', 'price_3d', 'wishlist', 'cart-icon', 'search-icon',
        'we_accept', 'we-accept', 'static-pages/homepage', 'amazon_600', 'flipkart_600', 'available-on',
        'getitongoogle', 'google-play', 'playstore', 'app-store', 'appstore', 'mega-menu', 'topnav', 'symbol-icon',
        'empty_cart', 'empty-cart', 'dropdown', 'discount.png', 'no-image', 'size_chart', 'size-chart',
    ] as $tok) {
        if (str_contains($lower, $tok)) {
            return true;
        }
    }

    return false;
}

/**
 * Download an external Cuelinks merchant/offer image into uploads/deals/.
 * When $strictProductCheck is true, skips tiny icons (< 90px) and ultra-wide navbar/strip banners.
 */
function cuelinks_download_image(string $imageUrl, bool $strictProductCheck = false, string $referer = ''): ?string
{
    $imageUrl = str_replace([' ', "'"], ['%20', '%27'], trim($imageUrl));
    // Ensure Cloudinary auto-format CDN URLs deliver JPEG instead of AVIF (which PHP GD/getimagesize may reject)
    if (str_contains($imageUrl, '/image/upload/') && str_contains($imageUrl, 'f_auto')) {
        $imageUrl = str_replace('f_auto', 'f_jpg', $imageUrl);
    }
    if (!is_http_url($imageUrl) || !function_exists('curl_init') || str_contains(strtolower($imageUrl), 'placeholder-campaign')) {
        return null;
    }

    $headers = ['Accept: image/webp,image/png,image/jpeg,*/*;q=0.8'];
    if ($referer !== '' && is_http_url($referer)) {
        $headers[] = 'Referer: ' . $referer;
    }

    $ch = curl_init($imageUrl);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 4,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER     => $headers,
    ];
    if (defined('CURL_IPRESOLVE_V4')) {
        $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($raw) || $httpCode < 200 || $httpCode >= 300) {
        return null;
    }

    if ($strictProductCheck) {
        $info = @getimagesizefromstring($raw);
        if (!is_array($info) || empty($info[0]) || empty($info[1])) {
            return null;
        }
        $w = (int) $info[0];
        $h = (int) $info[1];
        if ($w < 90 || $h < 90 || ($h > 0 && ($w / $h) > 4.2)) {
            return null;
        }
    }

    return save_downloaded_deal_image_bytes($raw);
}

/**
 * Safely copy/validate an existing local image file (store logo or cached campaign image)
 * into uploads/deals/Y/m/ so no deal ever ships without an image.
 */
function cuelinks_clone_local_image_to_deal(string $relPath): ?string
{
    $relPath = ltrim(trim($relPath), '/\\');
    if ($relPath === '' || str_ends_with(strtolower($relPath), '.svg')) {
        return null;
    }
    $abs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
    if (!is_file($abs)) {
        return null;
    }
    $raw = @file_get_contents($abs);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    return save_downloaded_deal_image_bytes($raw);
}

/**
 * Bulk pre-warm open Cuelinks campaigns into an associative cache keyed by campaign_id.
 * Prevents per-offer GET campaigns/{id} 429 rate-limits during syncs.
 *
 * @return array<int, array<string, mixed>>
 */
function cuelinks_prewarm_campaigns(string $apiKey, int $maxPages = 6): array
{
    $cache = [];
    for ($cp = 1; $cp <= $maxPages; $cp++) {
        $cRes = cuelinks_api_call($apiKey, 'GET', 'campaigns?access_status=open&per_page=100&page=' . $cp, [], 15);
        if (empty($cRes['ok']) || empty($cRes['data']) || !is_array($cRes['data'])) {
            break;
        }
        foreach ($cRes['data'] as $cRow) {
            $cidNum = (int) ($cRow['id'] ?? 0);
            if ($cidNum > 0) {
                $cache[$cidNum] = $cRow;
            }
        }
        $totCampPages = (int) ($cRes['meta']['total_pages'] ?? 1);
        if ($cp >= $totCampPages) {
            break;
        }
    }
    return $cache;
}

/**
 * Map Cuelinks offer category IDs + title keywords to the exact website categories.id.
 */
function cuelinks_match_site_category_id(PDO $pdo, array $offer, string $title, string $desc = ''): int
{
    $cats = get_categories();
    if (empty($cats)) {
        return 1;
    }

    $slugToId = [];
    $othersId = null;
    foreach ($cats as $c) {
        $slugKey = strtolower((string) $c['slug']);
        $slugToId[$slugKey] = (int) $c['id'];
        if ($slugKey === 'others') {
            $othersId = (int) $c['id'];
        }
    }

    // Direct mapping from Cuelinks category_id -> site category slug
    $cueIdToSlug = [
        '4'  => 'electronics',
        '25' => 'mobiles',
        '1'  => 'fashion',
        '9'  => 'kitchen-home',
        '8'  => 'health-beauty',
        '7'  => 'grocery',
        '2'  => 'baby-kids',
        '17' => 'sports',
        '18' => 'entertainment',
        '13' => 'gaming',
        '21' => 'software',
        '3'  => 'books',
        '11' => 'travel',
        '5'  => 'finance',
        '14' => 'services',
        '12' => 'others',
    ];

    // Check specific title/description keyword match first (fixes mis-tagged Cuelinks offers like sunglasses under 'Services')
    if (function_exists('telegram_match_category_id')) {
        $kwId = telegram_match_category_id($pdo, $title . ' ' . $desc);
        if ($kwId > 0 && ($othersId === null || $kwId !== $othersId)) {
            return $kwId;
        }
    }

    if (!empty($offer['categories']) && is_array($offer['categories'])) {
        // Prefer specific Cuelinks categories over generic '12:Others' or '14:Services'
        $fallbackCatId = null;
        foreach ($offer['categories'] as $oc) {
            $cid = (string) ($oc['id'] ?? '');
            if ($cid === '' || !isset($cueIdToSlug[$cid])) {
                continue;
            }
            $targetSlug = $cueIdToSlug[$cid];
            if (!isset($slugToId[$targetSlug])) {
                continue;
            }
            if ($cid !== '12' && $cid !== '14') {
                return $slugToId[$targetSlug];
            }
            $fallbackCatId ??= $slugToId[$targetSlug];
        }
        if ($fallbackCatId !== null) {
            return $fallbackCatId;
        }
    }

    if (function_exists('telegram_match_category_id')) {
        $catText = $title . ' ' . $desc;
        if (!empty($offer['categories']) && is_array($offer['categories'])) {
            foreach ($offer['categories'] as $oc) {
                $catText .= ' ' . (string) ($oc['name'] ?? '');
            }
        }
        return telegram_match_category_id($pdo, $catText);
    }

    return $othersId ?? (int) $cats[0]['id'];
}

/**
 * Cuelinks category ID catalog (matches GET /pub_api/v3/categories).
 *
 * @return array<string, string>
 */
function cuelinks_categories_catalog(): array
{
    return [
        '4'  => 'Electronics',
        '25' => 'Mobiles',
        '1'  => 'Fashion',
        '9'  => 'Home & Kitchen',
        '8'  => 'Health & Beauty',
        '7'  => 'Food & Grocery',
        '2'  => 'Baby & Kids',
        '17' => 'Sports',
        '18' => 'Entertainment',
        '13' => 'Gaming',
        '21' => 'Software',
        '3'  => 'Books',
        '11' => 'Travel',
        '5'  => 'Finance',
        '14' => 'Services',
        '12' => 'Others',
    ];
}

/**
 * Inspect live Cuelinks approval status for popular Indian shopping brands.
 *
 * @return array<int, array{brand: string, name: string, domain: string, access_status: string, campaign_id: int}>
 */
function cuelinks_check_major_brands(string $apiKey): array
{
    $targets = [
        ['brand' => 'Flipkart',     'id' => 1,    'domain' => 'flipkart.com'],
        ['brand' => 'Myntra',       'id' => 101,  'domain' => 'myntra.com'],
        ['brand' => 'Ajio',         'id' => 2589, 'domain' => 'ajio.com'],
        ['brand' => 'Ajio Gram',    'id' => 9568, 'domain' => 'ajio.com'],
        ['brand' => 'Nykaa Beauty', 'id' => 891,  'domain' => 'nykaa.com'],
        ['brand' => 'Vijay Sales',  'id' => 4164, 'domain' => 'vijaysales.com'],
        ['brand' => 'HealthKart',   'id' => 847,  'domain' => 'healthkart.com'],
    ];

    $report = [];
    foreach ($targets as $t) {
        $res = cuelinks_api_call($apiKey, 'GET', 'campaigns/' . $t['id'], [], 8);
        $d = (!empty($res['ok']) && is_array($res['data'] ?? null)) ? $res['data'] : [];
        $report[] = [
            'brand'         => $t['brand'],
            'name'          => (string) ($d['name'] ?? $t['brand']),
            'domain'        => (string) ($d['domain'] ?? $t['domain']),
            'access_status' => (string) ($d['access_status'] ?? 'unknown'),
            'campaign_id'   => (int) ($d['id'] ?? $t['id']),
        ];
    }

    return $report;
}

/**
 * Clean a Cuelinks offer title into a concise DesiDime-style deal headline.
 */
function cuelinks_clean_title(string $rawTitle, string $campName = ''): string
{
    $t = trim(preg_replace('/\s+/u', ' ', strip_tags($rawTitle)) ?? $rawTitle);
    $stripped = preg_replace(
        '/^(?:grab\s+the\s+future|discover\s+the\s+future|limited[\s-]+time\s+deal|don\'t\s+miss\s+out|unbeatable\s+pay\s+day\s+offer|seize\s+the\s+chance|amazing\s+deals?\s+on|big\s+savings\s+alert|unlock\s+the|experience\s+ultimate\s+sound\s+with|elevate\s+your(?:\s+meals|\s+beauty\s+routine)?\s+with)\s*[:\-–—]?\s*/iu',
        '',
        $t
    );
    if (is_string($stripped) && mb_strlen(trim($stripped), 'UTF-8') >= 14) {
        $t = trim($stripped);
    }
    $campName = trim($campName);
    if ($campName !== '' && !str_contains(mb_strtolower($t, 'UTF-8'), mb_strtolower($campName, 'UTF-8'))) {
        $t = $campName . ': ' . $t;
    }
    $t = trim(mb_substr($t, 0, 195, 'UTF-8'));
    if (mb_strlen($t, 'UTF-8') < 10) {
        $t = trim($t . ' - Deal Offer');
    }
    return $t;
}

/**
 * Format Cuelinks offer descriptions (which often join sentences without spaces)
 * into clean DesiDime-style bullet highlights.
 */
function cuelinks_format_description(string $rawDesc, ?string $terms = null): string
{
    $clean = trim(strip_tags($rawDesc));
    if ($clean === '' && ($terms === null || trim($terms) === '')) {
        return '';
    }

    // Add line breaks where Cuelinks concatenated sentences without whitespace (e.g. ".Experience", "!Receive")
    $normalized = preg_replace('/([a-z0-9%\)])([.!?])([A-Z])/u', "$1$2\n$3", $clean) ?? $clean;
    $lines = preg_split('/\r?\n+/', $normalized) ?: [];
    $bullets = [];
    foreach ($lines as $ln) {
        $ln = trim(preg_replace('/\s+/u', ' ', $ln) ?? $ln);
        if ($ln === '') {
            continue;
        }
        $bullets[] = '• ' . ltrim($ln, "•-* \t");
    }

    $out = implode("\n", $bullets);
    $cleanTerms = trim(strip_tags((string) $terms));
    if ($cleanTerms !== '') {
        $out = trim($out . "\n\nTerms: " . $cleanTerms);
    }
    return mb_substr($out, 0, 3000, 'UTF-8');
}

/**
 * Download and validate a store logo image from Cuelinks into uploads/stores/<slug>.<ext>.
 */
function cuelinks_save_store_logo(?string $logoUrl, string $slug): ?string
{
    $logoUrl = trim((string) $logoUrl);
    $safeSlug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower(trim($slug))) ?? '';
    $safeSlug = trim($safeSlug, '-');
    if ($safeSlug === '' || !is_http_url($logoUrl) || !function_exists('curl_init')) {
        return null;
    }

    $ch = curl_init($logoUrl);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; OfferDimeBot/1.0)',
    ];
    if (defined('CURL_IPRESOLVE_V4')) {
        $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($raw) || $httpCode < 200 || $httpCode >= 300 || strlen($raw) <= 0 || strlen($raw) > 2 * 1024 * 1024) {
        return null;
    }

    $info = @getimagesizefromstring($raw);
    $mime = is_array($info) ? strtolower((string) ($info['mime'] ?? '')) : '';
    $mimeMap = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!isset($mimeMap[$mime])) {
        return null;
    }

    $subDir = 'uploads/stores';
    $absDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $subDir);
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
        return null;
    }

    $filename = $safeSlug . '.' . $mimeMap[$mime];
    $absPath = $absDir . DIRECTORY_SEPARATOR . $filename;
    if (file_put_contents($absPath, $raw) === false) {
        return null;
    }

    return $subDir . '/' . $filename;
}

/**
 * Match an existing store by domain, or cleanly create a Cuelinks-affiliated store row
 * (with downloaded logo) so imported brand deals display store badges and Top Stores logos.
 */
function cuelinks_match_or_create_store(PDO $pdo, string $campName, string $campDomain, ?string $campLogoUrl = null, string $country = 'IN'): ?int
{
    $normCountry = (strtoupper(trim($country)) === 'US') ? 'US' : 'IN';
    $cleanDomain = strtolower(preg_replace('/^www\./i', '', trim($campDomain, "/ \t\n\r")));
    if ($cleanDomain === '' || !str_contains($cleanDomain, '.')) {
        return null;
    }

    $storeId = detect_store_id('https://' . $cleanDomain, null, $normCountry);
    if ($storeId !== null) {
        // Ensure store country matches requested region before accepting
        $chkSt = $pdo->prepare('SELECT country, slug, logo FROM stores WHERE id = ? LIMIT 1');
        $chkSt->execute([$storeId]);
        $stRow = $chkSt->fetch();
        if ($stRow && strtoupper((string) ($stRow['country'] ?? 'IN')) !== $normCountry) {
            $storeId = null;
        }
    }

    if ($storeId === null && $normCountry === 'US' && function_exists('us_match_top_brand_rank') && function_exists('us_top_brands_catalog')) {
        $campTrim = trim($campName);
        $matchedUsRank = us_match_top_brand_rank(slugify($campTrim), $cleanDomain, $campTrim);
        if ($matchedUsRank !== null) {
            foreach (us_top_brands_catalog() as $ub) {
                if ((int) $ub['rank'] === (int) $matchedUsRank) {
                    $ubStmt = $pdo->prepare("SELECT id FROM stores WHERE slug = ? AND country = 'US' LIMIT 1");
                    $ubStmt->execute([$ub['slug']]);
                    $ubId = (int) $ubStmt->fetchColumn();
                    if ($ubId > 0) {
                        $storeId = $ubId;
                    }
                    break;
                }
            }
        }
    } elseif ($storeId === null && $normCountry === 'IN' && function_exists('match_top_brand_rank') && function_exists('top_brands_catalog')) {
        $campTrim = trim($campName);
        $matchedRank = match_top_brand_rank(slugify($campTrim), $cleanDomain, $campTrim);
        if ($matchedRank !== null) {
            foreach (top_brands_catalog() as $tb) {
                if ((int) $tb['rank'] === (int) $matchedRank) {
                    $tbStmt = $pdo->prepare("SELECT id FROM stores WHERE (slug = ? OR domain = ?) AND country = 'IN' LIMIT 1");
                    $tbStmt->execute([$tb['slug'], $tb['domain']]);
                    $tbId = (int) $tbStmt->fetchColumn();
                    if ($tbId > 0) {
                        $storeId = $tbId;
                    }
                    break;
                }
            }
        }
    }
    if ($storeId !== null) {
        if ($campLogoUrl !== null && trim($campLogoUrl) !== '') {
            try {
                $row = $pdo->prepare('SELECT slug, logo FROM stores WHERE id = ? LIMIT 1');
                $row->execute([$storeId]);
                $st = $row->fetch();
                if ($st && trim((string) ($st['logo'] ?? '')) === '') {
                    $savedLogo = cuelinks_save_store_logo($campLogoUrl, (string) $st['slug']);
                    if ($savedLogo !== null) {
                        $pdo->prepare('UPDATE stores SET logo = ? WHERE id = ?')->execute([$savedLogo, $storeId]);
                        get_stores(true);
                    }
                }
            } catch (Throwable $e) {
                // ignore optional logo backfill failure
            }
        }
        return $storeId;
    }

    $brandName = trim($campName);
    if ($brandName === '' || mb_strlen($brandName, 'UTF-8') < 2) {
        return null;
    }

    $slug = mb_substr(slugify($brandName), 0, 90, 'UTF-8');
    if ($slug === '') {
        return null;
    }

    try {
        $chk = $pdo->prepare('SELECT id, logo, country FROM stores WHERE (domain = ? OR slug = ?) AND country = ? LIMIT 1');
        $chk->execute([$cleanDomain, $slug, $normCountry]);
        $existing = $chk->fetch();
        if ($existing) {
            if (trim((string) ($existing['logo'] ?? '')) === '' && $campLogoUrl !== null && trim($campLogoUrl) !== '') {
                $savedLogo = cuelinks_save_store_logo($campLogoUrl, $slug);
                if ($savedLogo !== null) {
                    $pdo->prepare('UPDATE stores SET logo = ? WHERE id = ?')->execute([$savedLogo, (int) $existing['id']]);
                    get_stores(true);
                }
            }
            return (int) $existing['id'];
        }

        // Prevent unique slug collision across IN vs US stores
        $slugCollision = $pdo->prepare('SELECT id FROM stores WHERE slug = ? LIMIT 1');
        $slugCollision->execute([$slug]);
        if ($slugCollision->fetchColumn()) {
            $slug .= ($normCountry === 'US' ? '-us' : '-in');
        }

        $savedLogo = ($campLogoUrl !== null && trim($campLogoUrl) !== '')
            ? cuelinks_save_store_logo($campLogoUrl, $slug)
            : null;

        $ins = $pdo->prepare(
            "INSERT INTO stores (name, slug, logo, domain, country, affiliate_type, affiliate_value)
             VALUES (?, ?, ?, ?, ?, 'cuelinks', NULL)"
        );
        $ins->execute([
            mb_substr($brandName, 0, 80, 'UTF-8'),
            $slug,
            $savedLogo,
            mb_substr($cleanDomain, 0, 120, 'UTF-8'),
            $normCountry,
        ]);
        $newId = (int) $pdo->lastInsertId();
        get_stores(true);
        return $newId > 0 ? $newId : null;
    } catch (Throwable $e) {
        error_log('Cuelinks store match/create failed: ' . $e->getMessage());
        return null;
    }
}

/**
 * Extract the real destination merchant URL wrapped inside a Cuelinks tracking_url (?url=...).
 */
function cuelinks_extract_dest_url(string $trackingUrl): string
{
    $qStr = (string) parse_url($trackingUrl, PHP_URL_QUERY);
    if ($qStr !== '') {
        parse_str($qStr, $qp);
        if (!empty($qp['url']) && is_http_url((string) $qp['url'])) {
            return (string) $qp['url'];
        }
    }
    return $trackingUrl;
}

/**
 * Determine if an offer links to a specific product / category deal rather than a generic brand homepage.
 */
function cuelinks_is_product_deal(array $offer, string $destUrl): bool
{
    $title = mb_strtolower(trim((string) ($offer['title'] ?? '')), 'UTF-8');
    $path = trim((string) parse_url($destUrl, PHP_URL_PATH), '/');
    if ($path === '' && !str_contains($destUrl, '/dp/') && !str_contains($destUrl, '/p/')) {
        return false;
    }
    if (str_contains($title, 'sitewide') && strlen($path) < 4) {
        return false;
    }
    return true;
}

/**
 * Resolve relative image URLs safely against the page's effective URL.
 */
function cuelinks_resolve_url(string $candidate, string $baseUrl): string
{
    $u = trim(stripslashes(html_entity_decode($candidate, ENT_QUOTES, 'UTF-8')));
    if ($u === '' || str_starts_with($u, 'data:')) {
        return '';
    }
    if (str_starts_with($u, '//')) {
        return 'https:' . $u;
    }
    if (str_starts_with($u, '/') && is_http_url($baseUrl)) {
        $p = parse_url($baseUrl);
        if (!empty($p['scheme']) && !empty($p['host'])) {
            return $p['scheme'] . '://' . $p['host'] . $u;
        }
    }
    return $u;
}

/**
 * Extract the real product/post image from a Cuelinks destination URL:
 *  1) Meta tags (og:image / twitter:image / itemprop="image")
 *  2) JSON-LD / preloaded product state ("image" / "imageUrl")
 *  3) Product <img> elements in body (supports extensionless CDNs like Puma/Shopify/Amazon)
 */
function cuelinks_extract_product_image_url(string $destUrl, string $titleHint = '', ?int &$outHttpCode = null): ?string
{
    $outHttpCode = 0;
    if (!is_http_url($destUrl) || !function_exists('curl_init')) {
        return null;
    }

    $buf = '';
    $httpCode = 0;
    $effectiveUrl = '';
    for ($attempt = 0; $attempt < 2; $attempt++) {
        if ($attempt > 0) {
            usleep(350000);
        }
        $buf = '';
        $ch = curl_init($destUrl);
        $opts = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_ENCODING       => '',
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 7,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36',
            CURLOPT_HTTPHEADER     => [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language: en-IN,en-US;q=0.9,en;q=0.8',
                'Referer: https://www.google.com/',
                'Upgrade-Insecure-Requests: 1',
            ],
            CURLOPT_WRITEFUNCTION  => static function ($ch, string $chunk) use (&$buf): int {
                $buf .= $chunk;
                if (strlen($buf) > 1500000) {
                    return 0;
                }
                return strlen($chunk);
            },
        ];
        if (defined('CURL_IPRESOLVE_V4')) {
            $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        curl_setopt_array($ch, $opts);
        @curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $effectiveUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        if ($httpCode >= 200 && $httpCode < 300 && $buf !== '') {
            break;
        }
        if ($httpCode !== 429 && $httpCode !== 0) {
            break;
        }
    }
    $outHttpCode = $httpCode;

    if ($httpCode < 200 || $httpCode >= 300 || $buf === '') {
        return null;
    }
    if (!is_http_url($effectiveUrl)) {
        $effectiveUrl = $destUrl;
    }

    $keywords = array_values(array_filter(
        preg_split('/[^a-z0-9]+/', strtolower($titleHint)) ?: [],
        static fn(string $w): bool => strlen($w) >= 4
    ));
    $scoreCandidate = static function (string $cand, int $sourceBaseScore, string $extraCtx = '') use ($keywords): int {
        $score = $sourceBaseScore;
        $lc = strtolower($cand . ' ' . $extraCtx);
        if (preg_match('/(?:\/catalog\/product|vsprod\.vijaysales\.com\/media\/catalog|images-static\.nykaa\.com\/media\/catalog\/product|m\.media-amazon\.com\/images\/I\/|rukminim|images\.puma\.com\/image\/upload|assets\.ajio\.com\/medias\/sys_master|cdn\.shopify\.com\/s\/files)/i', $lc) === 1) {
            $score += 20;
        } elseif (preg_match('/(?:\/products?\/|\/product\/|\/medias\/|shopify\.com)/i', $lc) === 1) {
            $score += 10;
        }
        if (preg_match('/\.(?:jpg|jpeg|webp|png)(?:\?|$)/i', $cand) === 1) {
            $score += 3;
        }
        foreach ($keywords as $kw) {
            if (str_contains($lc, $kw)) {
                $score += 4;
            }
        }
        return $score;
    };

    $candidates = [];

    // 1) Meta og:image / twitter:image / itemprop=image (only accept if not junk/icon/logo)
    $metaPatterns = [
        '/<meta[^>]+(?:property|name|itemprop)=["\'](?:og:image(?::secure_url)?|twitter:image(?::src)?|image)["\'][^>]+content=["\']([^"\']+)["\']/i',
        '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+(?:property|name|itemprop)=["\'](?:og:image(?::secure_url)?|twitter:image(?::src)?|image)["\']/i',
        '/<link[^>]+rel=["\']image_src["\'][^>]+href=["\']([^"\']+)["\']/i',
    ];
    foreach ($metaPatterns as $mp) {
        if (preg_match_all($mp, $buf, $mm)) {
            foreach ($mm[1] as $rawMeta) {
                $cand = cuelinks_resolve_url($rawMeta, $effectiveUrl);
                if (!cuelinks_is_junk_image_url($cand)) {
                    $sc = $scoreCandidate($cand, 12);
                    $candidates[$cand] = max($candidates[$cand] ?? -1, $sc);
                }
            }
        }
    }

    // 2) JSON-LD / preloaded product state images ("image" / "imageUrl" / "thumbnailUrl")
    $jsonPatterns = [
        '/"(?:image|imageUrl|image_url|small_image|thumbnailUrl|main_image|hiRes)"\s*:\s*\[\s*"((?:https?:|\/\/)[^"\s<>]+)"/i',
        '/"(?:image|imageUrl|image_url|small_image|thumbnailUrl|main_image|hiRes)"\s*:\s*"((?:https?:|\/\/)[^"\s<>]+)"/i',
    ];
    foreach ($jsonPatterns as $jp) {
        if (preg_match_all($jp, $buf, $jm)) {
            $jCnt = 0;
            foreach ($jm[1] as $rawJ) {
                if (++$jCnt > 80) {
                    break;
                }
                $cand = cuelinks_resolve_url($rawJ, $effectiveUrl);
                if (!cuelinks_is_junk_image_url($cand)) {
                    $sc = $scoreCandidate($cand, 8);
                    $candidates[$cand] = max($candidates[$cand] ?? -1, $sc);
                }
            }
        }
    }

    // 3) Product <img> / <source> elements in body (supports extensionless CDNs & srcset)
    if (preg_match_all('/<(?:img|source)\b([^>]+)>/i', $buf, $imgTags)) {
        $checked = 0;
        foreach ($imgTags[1] as $attrs) {
            if (++$checked > 220) {
                break;
            }
            if (preg_match('/\b(?:width|height)=["\']?(\d{1,3})["\']?/i', $attrs, $dimM) && (int) $dimM[1] > 0 && (int) $dimM[1] < 80) {
                continue;
            }
            $srcRaw = '';
            foreach (['data-src', 'data-lazy-src', 'data-original', 'src', 'srcset', 'data-srcset'] as $attrName) {
                if (preg_match('/\b' . $attrName . '=["\']([^"\']+)["\']/i', $attrs, $sm)) {
                    $val = trim($sm[1]);
                    if (str_contains($attrName, 'srcset') && $val !== '') {
                        $firstPart = explode(',', $val)[0];
                        $val = trim(preg_split('/\s+/', trim($firstPart))[0] ?? '');
                    }
                    if ($val !== '' && !str_starts_with($val, 'data:')) {
                        $srcRaw = $val;
                        break;
                    }
                }
            }
            if ($srcRaw === '') {
                continue;
            }
            $cand = cuelinks_resolve_url($srcRaw, $effectiveUrl);
            if (cuelinks_is_junk_image_url($cand)) {
                continue;
            }
            $sc = $scoreCandidate($cand, 4, $attrs);
            $candidates[$cand] = max($candidates[$cand] ?? -1, $sc);
        }
    }

    if (empty($candidates)) {
        return null;
    }

    arsort($candidates);
    return (string) array_key_first($candidates);
}

/**
 * Fetch live deals/offers from Cuelinks API v3 (round-robin across categories & brands,
 * prioritizing specific product deals with product photos) and import into deals table.
 *
 * @param string[]|null $categoryIdsOverride
 * @return array{ok: bool, imported: int, skipped: int, total: int, by_category?: array<string, int>, error: string}
 */
function cuelinks_sync_offers(
    PDO $pdo,
    int $limit = 10,
    ?string $modeOverride = null,
    ?array $categoryIdsOverride = null,
    ?string $keywordOverride = null
): array {
    $apiKey = cuelinks_get_api_key();
    $channelId = cuelinks_get_channel_id();
    if ($apiKey === '') {
        return ['ok' => false, 'imported' => 0, 'skipped' => 0, 'total' => 0, 'error' => 'Cuelinks API Key is not configured.'];
    }

    $limit = max(1, min(30, $limit));

    if ($categoryIdsOverride !== null) {
        $catIds = $categoryIdsOverride;
    } else {
        $rawCats = trim(setting('cuelinks_category_ids', ''));
        $catIds = $rawCats !== '' ? array_filter(array_map('trim', explode(',', $rawCats)), 'ctype_digit') : [];
    }
    $catIds = array_values(array_unique(array_map('strval', $catIds)));

    $brandQuery = $keywordOverride !== null ? trim($keywordOverride) : trim(setting('cuelinks_brand_query', ''));
    $productDealsOnly = setting('cuelinks_product_deals_only', '1') === '1';

    $buckets = [];
    $lastErr = '';

    if (count($catIds) > 0) {
        $perCat = max(6, min(20, (int) ceil(($limit * 2) / count($catIds)) + 4));
        foreach ($catIds as $catId) {
            $qs = 'page=1&per_page=' . $perCat . '&category_ids[]=' . rawurlencode($catId);
            if ($channelId !== '' && ctype_digit($channelId)) {
                $qs .= '&channel_id=' . rawurlencode($channelId);
            }
            if ($brandQuery !== '') {
                $qs .= '&q=' . rawurlencode($brandQuery);
            }
            $r = cuelinks_api_call($apiKey, 'GET', 'offers?' . $qs, [], 12);
            if (empty($r['ok'])) {
                $lastErr = (string) ($r['error'] ?? 'API error');
                continue;
            }
            $buckets[$catId] = is_array($r['data'] ?? null) ? $r['data'] : [];
        }
        if (empty($buckets) && $lastErr !== '') {
            return ['ok' => false, 'imported' => 0, 'skipped' => 0, 'total' => 0, 'error' => $lastErr];
        }
    } else {
        $query = ['page' => 1, 'per_page' => max(30, min(60, $limit * 3))];
        if ($channelId !== '' && ctype_digit($channelId)) {
            $query['channel_id'] = $channelId;
        }
        if ($brandQuery !== '') {
            $query['q'] = $brandQuery;
        }
        $offersRes = cuelinks_api_call($apiKey, 'GET', 'offers?' . http_build_query($query), [], 15);
        if (empty($offersRes['ok']) || !is_array($offersRes['data'] ?? null)) {
            return [
                'ok'       => false,
                'imported' => 0,
                'skipped'  => 0,
                'total'    => 0,
                'error'    => $offersRes['error'] ?? 'Failed to fetch Cuelinks offers.',
            ];
        }
        $buckets['all'] = $offersRes['data'];
    }

    // Round-robin interleave across selected categories + diversify brands (max 1 per brand in Pass 1)
    $interleaved = [];
    $seenIds = [];
    $maxLen = 0;
    foreach ($buckets as $bList) {
        if (count($bList) > $maxLen) {
            $maxLen = count($bList);
        }
    }
    for ($idx = 0; $idx < $maxLen; $idx++) {
        foreach ($buckets as $bList) {
            if (!isset($bList[$idx]) || !is_array($bList[$idx])) {
                continue;
            }
            $o = $bList[$idx];
            $oid = (int) ($o['id'] ?? 0);
            if ($oid > 0 && isset($seenIds[$oid])) {
                continue;
            }
            if ($oid > 0) {
                $seenIds[$oid] = true;
            }
            $interleaved[] = $o;
        }
    }

    // Order offers by brand priority + product specificity:
    // Pass 1: Tier-2 mega-brands (up to 4 product deals each) -> Tier-1 popular brands (up to 3 each) -> general brands (1 each)
    // Pass 2: remaining product deals (mega/popular brands sorted first)
    // Pass 3: homepage deals (if allowed, mega/popular brands sorted first)
    $tier2Pass1 = [];
    $tier1Pass1 = [];
    $tier0Pass1 = [];
    $pass2 = [];
    $pass3 = [];
    $seenPass1Count = [];
    foreach ($interleaved as $o) {
        $tUrl = trim((string) ($o['tracking_url'] ?? ''));
        $dest = cuelinks_extract_dest_url($tUrl);
        $isProd = cuelinks_is_product_deal($o, $dest);
        $cidKey = (int) ($o['campaign_id'] ?? 0);
        $brandTier = function_exists('deal_brand_priority_tier')
            ? deal_brand_priority_tier(((string) ($o['campaign_name'] ?? '')) . ' ' . ((string) ($o['title'] ?? '')) . ' ' . $dest)
            : 0;
        $maxPass1ForBrand = $brandTier === 2 ? 4 : ($brandTier === 1 ? 3 : 1);
        $o['_brand_tier'] = $brandTier;

        if ($isProd) {
            $curCnt = $cidKey > 0 ? ($seenPass1Count[$cidKey] ?? 0) : 0;
            if ($cidKey > 0 && $curCnt < $maxPass1ForBrand) {
                $seenPass1Count[$cidKey] = $curCnt + 1;
                if ($brandTier === 2) {
                    $tier2Pass1[] = $o;
                } elseif ($brandTier === 1) {
                    $tier1Pass1[] = $o;
                } else {
                    $tier0Pass1[] = $o;
                }
            } else {
                $pass2[] = $o;
            }
        } elseif (!$productDealsOnly) {
            $pass3[] = $o;
        }
    }
    $sortByBrandTier = static function (array $a, array $b): int {
        return ((int) ($b['_brand_tier'] ?? 0)) <=> ((int) ($a['_brand_tier'] ?? 0));
    };
    usort($pass2, $sortByBrandTier);
    usort($pass3, $sortByBrandTier);
    $offers = array_merge($tier2Pass1, $tier1Pass1, $tier0Pass1, $pass2, $pass3);

    $authorId = function_exists('telegram_get_ingest_user_id')
        ? telegram_get_ingest_user_id($pdo)
        : (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($authorId <= 0) {
        return ['ok' => false, 'imported' => 0, 'skipped' => 0, 'total' => count($offers), 'error' => 'No active admin user found.'];
    }

    $importMode = $modeOverride ?? setting('cuelinks_import_mode', 'approved');
    $status = ($importMode === 'pending') ? 'pending' : 'approved';

    $campaignCache = cuelinks_prewarm_campaigns($apiKey, 6);
    $blockedScrapeHosts = [];
    $campDealImgCache = [];

    $res = cuelinks_import_offer_list(
        $pdo,
        $offers,
        $apiKey,
        $authorId,
        $status,
        $limit,
        true,
        $campaignCache,
        $blockedScrapeHosts,
        $campDealImgCache
    );

    // If Page 1 had only already-imported duplicates, scan Pages 2-3 so un-imported offers deeper in Cuelinks still sync
    $totalChecked = count($offers);
    if ((int) $res['imported'] === 0 && (int) ($res['skipped_duplicate'] ?? 0) > 0 && $brandQuery === '') {
        for ($extraPage = 2; $extraPage <= 3; $extraPage++) {
            $eq = ['page' => $extraPage, 'per_page' => 50];
            if ($channelId !== '' && ctype_digit($channelId)) {
                $eq['channel_id'] = $channelId;
            }
            if (count($catIds) > 0) {
                $qsExtra = http_build_query($eq);
                foreach ($catIds as $cid) {
                    $qsExtra .= '&category_ids[]=' . rawurlencode($cid);
                }
                $eRes = cuelinks_api_call($apiKey, 'GET', 'offers?' . $qsExtra, [], 12);
            } else {
                $eRes = cuelinks_api_call($apiKey, 'GET', 'offers?' . http_build_query($eq), [], 12);
            }
            if (empty($eRes['ok']) || empty($eRes['data']) || !is_array($eRes['data'])) {
                break;
            }
            $totalChecked += count($eRes['data']);
            $extraImp = cuelinks_import_offer_list(
                $pdo,
                $eRes['data'],
                $apiKey,
                $authorId,
                $status,
                $limit,
                true,
                $campaignCache,
                $blockedScrapeHosts,
                $campDealImgCache
            );
            $res['imported'] += (int) $extraImp['imported'];
            $res['skipped'] += (int) $extraImp['skipped'];
            $res['skipped_duplicate'] = (int) ($res['skipped_duplicate'] ?? 0) + (int) ($extraImp['skipped_duplicate'] ?? 0);
            $res['skipped_inactive'] = (int) ($res['skipped_inactive'] ?? 0) + (int) ($extraImp['skipped_inactive'] ?? 0);
            $res['skipped_blocked'] = (int) ($res['skipped_blocked'] ?? 0) + (int) ($extraImp['skipped_blocked'] ?? 0);
            foreach ($extraImp['by_category'] as $cn => $cnt) {
                $res['by_category'][$cn] = ($res['by_category'][$cn] ?? 0) + $cnt;
            }
            if ((int) $res['imported'] > 0) {
                break;
            }
        }
    }

    return [
        'ok'                => true,
        'imported'          => $res['imported'],
        'skipped'           => $res['skipped'],
        'skipped_duplicate' => (int) ($res['skipped_duplicate'] ?? 0),
        'skipped_inactive'  => (int) ($res['skipped_inactive'] ?? 0),
        'skipped_blocked'   => (int) ($res['skipped_blocked'] ?? 0),
        'total'             => $totalChecked,
        'by_category'       => $res['by_category'],
        'error'             => '',
    ];
}

/**
 * Shared offer-ingestion pipeline used by both cuelinks_sync_offers() and cuelinks_sync_all_catalog().
 *
 * @param array<int, array<string, mixed>> $offers
 * @param array<int, array<string, mixed>> $campaignCache
 * @param array<string, bool> $blockedScrapeHosts
 * @param array<int, string> $campDealImgCache
 * @return array{imported: int, skipped: int, by_category: array<string, int>}
 */
function cuelinks_import_offer_list(
    PDO $pdo,
    array $offers,
    string $apiKey,
    int $authorId,
    string $status,
    int $limit,
    bool $notifyTelegram,
    array &$campaignCache,
    array &$blockedScrapeHosts,
    array &$campDealImgCache
): array {
    $imported = 0;
    $skipped = 0;
    $skippedDuplicate = 0;
    $skippedInactive = 0;
    $skippedBlocked = 0;
    $telegramPosted = 0;
    $byCategory = [];
    $importedIds = [];

    if (function_exists('deal_brand_priority_tier') && count($offers) > 1) {
        usort($offers, static function (array $a, array $b): int {
            $ta = isset($a['_brand_tier'])
                ? (int) $a['_brand_tier']
                : deal_brand_priority_tier(((string) ($a['campaign_name'] ?? '')) . ' ' . ((string) ($a['title'] ?? '')) . ' ' . ((string) ($a['tracking_url'] ?? '')));
            $tb = isset($b['_brand_tier'])
                ? (int) $b['_brand_tier']
                : deal_brand_priority_tier(((string) ($b['campaign_name'] ?? '')) . ' ' . ((string) ($b['title'] ?? '')) . ' ' . ((string) ($b['tracking_url'] ?? '')));
            return $tb <=> $ta;
        });
    }

    $dupStmt = $pdo->prepare(
        'SELECT id FROM deals
         WHERE (url = ? OR LOWER(TRIM(title)) = LOWER(TRIM(?)))
           AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
         LIMIT 1'
    );
    $ins = $pdo->prepare(
        'INSERT INTO deals
            (user_id, category_id, store_id, title, slug, url, price, mrp, coupon_code, image, description, status, feed_section, heat, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $updSlug = $pdo->prepare('UPDATE deals SET slug = ? WHERE id = ?');

    foreach ($offers as $offer) {
        if ($limit > 0 && $imported >= $limit) {
            break;
        }
        if (!is_array($offer)) {
            $skipped++;
            $skippedInactive++;
            continue;
        }
        if (strtolower((string) ($offer['status'] ?? 'live')) !== 'live') {
            $skipped++;
            $skippedInactive++;
            continue;
        }

        $campName = trim((string) ($offer['campaign_name'] ?? ''));
        $title = cuelinks_clean_title((string) ($offer['title'] ?? ''), $campName);

        $trackingUrl = trim((string) ($offer['tracking_url'] ?? ''));
        if (!is_http_url($trackingUrl)) {
            $skipped++;
            $skippedInactive++;
            continue;
        }

        $rawDesc = (string) ($offer['description'] ?? '');
        $desc = cuelinks_format_description($rawDesc, isset($offer['terms']) ? (string) $offer['terms'] : null);

        if (is_blocked_domain_url($trackingUrl) || find_blocked_word($title . ' ' . $desc) !== null) {
            $skipped++;
            $skippedBlocked++;
            continue;
        }

        $dupStmt->execute([$trackingUrl, $title]);
        if ($dupStmt->fetch()) {
            $skipped++;
            $skippedDuplicate++;
            continue;
        }

        // Parse price & MRP (use explicit fields first, else strict context-aware INR parser)
        $price = (isset($offer['discount_price']) && is_numeric($offer['discount_price']))
            ? round((float) $offer['discount_price'], 2)
            : null;
        $mrp = (isset($offer['original_price']) && is_numeric($offer['original_price']))
            ? round((float) $offer['original_price'], 2)
            : null;
        if ($price === null) {
            $parsedPm = extract_deal_price_and_mrp($title, $rawDesc);
            $price = $parsedPm['price'];
            if ($mrp === null) {
                $mrp = $parsedPm['mrp'];
            }
        }
        if ($mrp !== null && $price !== null && $mrp <= $price) {
            $mrp = null;
        }

        $coupon = trim((string) ($offer['coupon_code'] ?? ''));
        $coupon = $coupon !== '' ? mb_substr(strtoupper($coupon), 0, 60, 'UTF-8') : null;

        // Fetch campaign metadata (cached per campaign_id) for merchant domain + logo
        $campId = (int) ($offer['campaign_id'] ?? 0);
        if ($campId > 0 && !array_key_exists($campId, $campaignCache)) {
            $campRes = cuelinks_api_call($apiKey, 'GET', 'campaigns/' . $campId, [], 8);
            $campaignCache[$campId] = (!empty($campRes['ok']) && is_array($campRes['data'] ?? null))
                ? $campRes['data']
                : [];
        }
        $campData = ($campId > 0 && isset($campaignCache[$campId])) ? $campaignCache[$campId] : [];

        // Match or create Store row with Cuelinks logo
        $campDomain = trim((string) ($campData['domain'] ?? ''));
        if ($campDomain === '') {
            $destHost = (string) parse_url(cuelinks_extract_dest_url($trackingUrl), PHP_URL_HOST);
            if ($destHost !== '') {
                $campDomain = $destHost;
            }
        }
        $campLogo = trim((string) ($campData['image'] ?? ''));
        $storeId = cuelinks_match_or_create_store($pdo, $campName, $campDomain, $campLogo !== '' ? $campLogo : null);

        // Category match from Cuelinks category IDs + offer title/description keywords
        $siteCats = get_categories();
        $categoryId = cuelinks_match_site_category_id($pdo, $offer, $title, $desc);
        $matchedCatName = 'Category #' . $categoryId;
        foreach ($siteCats as $sc) {
            if ((int) $sc['id'] === $categoryId) {
                $matchedCatName = (string) $sc['name'];
                break;
            }
        }

        // Expiry date
        $expiresAt = null;
        $endRaw = trim((string) ($offer['end_date'] ?? ''));
        if ($endRaw !== '') {
            $ts = strtotime($endRaw);
            if ($ts !== false && $ts > time()) {
                $expiresAt = date('Y-m-d 23:59:59', $ts);
            }
        }

        // Real product/post image first (strict dimensions check), fallback to non-placeholder Cuelinks merchant image
        $savedImage = null;
        $directImgUrl = trim((string) ($offer['image_url'] ?? ''));
        if (is_http_url($directImgUrl) && !cuelinks_is_junk_image_url($directImgUrl)) {
            $savedImage = cuelinks_download_image($directImgUrl, true);
        }
        if ($savedImage === null) {
            $destForImg = cuelinks_extract_dest_url($trackingUrl);
            $imgHost = strtolower((string) parse_url($destForImg, PHP_URL_HOST));
            if ($imgHost !== '' && ($blockedScrapeHosts[$imgHost] ?? 0) < 3) {
                $scrapeHttp = 0;
                $prodImgUrl = cuelinks_extract_product_image_url($destForImg, $title, $scrapeHttp);
                if ($prodImgUrl !== null) {
                    $savedImage = cuelinks_download_image($prodImgUrl, true, $destForImg);
                } elseif (in_array($scrapeHttp, [0, 403, 429], true)) {
                    $blockedScrapeHosts[$imgHost] = (int) ($blockedScrapeHosts[$imgHost] ?? 0) + 1;
                }
            }
        }
        if ($savedImage === null && $campLogo !== '' && is_http_url($campLogo) && !str_contains(strtolower($campLogo), 'placeholder-campaign')) {
            if ($campId > 0 && isset($campDealImgCache[$campId])) {
                $savedImage = cuelinks_clone_local_image_to_deal($campDealImgCache[$campId]);
            }
            if ($savedImage === null) {
                $savedImage = cuelinks_download_image($campLogo, false);
                if ($savedImage !== null && $campId > 0) {
                    $campDealImgCache[$campId] = $savedImage;
                }
            }
        }
        // Final guaranteed non-empty image fallback from matched store logo on disk
        if ($savedImage === null && $storeId !== null && $storeId > 0) {
            $stLogoStmt = $pdo->prepare('SELECT logo FROM stores WHERE id = ? LIMIT 1');
            $stLogoStmt->execute([$storeId]);
            $stLogoRel = trim((string) $stLogoStmt->fetchColumn());
            if ($stLogoRel !== '') {
                $savedImage = cuelinks_clone_local_image_to_deal($stLogoRel);
            }
        }

        $cls = classify_deal_feed_section($title, $desc, $price, $mrp, $coupon, $campName, $matchedCatName);
        $tmpSlug = 'cue-tmp-' . bin2hex(random_bytes(8));
        $ins->execute([
            $authorId,
            $categoryId,
            $storeId,
            $title,
            $tmpSlug,
            $trackingUrl,
            $price,
            $mrp,
            $coupon,
            $savedImage,
            $desc !== '' ? $desc : null,
            $status,
            $cls['feed_section'],
            $cls['initial_heat'],
            $expiresAt,
        ]);

        $dealId = (int) $pdo->lastInsertId();
        $finalSlug = mb_substr(slugify($title), 0, 190, 'UTF-8') . '-' . $dealId;
        $updSlug->execute([$finalSlug, $dealId]);

        if ($savedImage !== null) {
            add_deal_images($dealId, [$savedImage]);
        }

        if ($notifyTelegram && $status === 'approved' && function_exists('send_deal_to_telegram')) {
            $tgRes = send_deal_to_telegram($dealId, 'approved');
            if (!empty($tgRes['ok'])) {
                $telegramPosted++;
            }
        }

        $imported++;
        $importedIds[] = $dealId;
        $byCategory[$matchedCatName] = ($byCategory[$matchedCatName] ?? 0) + 1;
    }

    if (!empty($importedIds) && $status === 'approved' && function_exists('seo_indexnow_ping_deals')) {
        seo_indexnow_ping_deals($pdo, $importedIds);
    }

    return [
        'imported'          => $imported,
        'skipped'           => $skipped,
        'skipped_duplicate' => $skippedDuplicate,
        'skipped_inactive'  => $skippedInactive,
        'skipped_blocked'   => $skippedBlocked,
        'telegram_posted'   => $telegramPosted,
        'by_category'       => $byCategory,
    ];
}

/**
 * Full-catalog paginated sync across ALL Cuelinks categories and open brands.
 *
 * @return array{ok: bool, imported: int, skipped: int, total: int, pages: int, by_category: array<string, int>, error: string}
 */
function cuelinks_sync_all_catalog(
    PDO $pdo,
    int $maxPages = 15,
    int $perPage = 100,
    bool $notifyTelegram = false,
    ?string $modeOverride = null
): array {
    $apiKey = cuelinks_get_api_key();
    $channelId = cuelinks_get_channel_id();
    if ($apiKey === '') {
        return ['ok' => false, 'imported' => 0, 'skipped' => 0, 'total' => 0, 'pages' => 0, 'by_category' => [], 'error' => 'Cuelinks API Key is not configured.'];
    }

    $authorId = function_exists('telegram_get_ingest_user_id')
        ? telegram_get_ingest_user_id($pdo)
        : (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($authorId <= 0) {
        return ['ok' => false, 'imported' => 0, 'skipped' => 0, 'total' => 0, 'pages' => 0, 'by_category' => [], 'error' => 'No active admin user found.'];
    }

    $importMode = $modeOverride ?? setting('cuelinks_import_mode', 'approved');
    $status = ($importMode === 'pending') ? 'pending' : 'approved';

    // Pre-warm open campaigns cache in bulk (fast: 100 per call)
    $campaignCache = cuelinks_prewarm_campaigns($apiKey, 6);

    $blockedScrapeHosts = [];
    $campDealImgCache = [];
    $totalImported = 0;
    $totalSkipped = 0;
    $totalFetched = 0;
    $pagesDone = 0;
    $byCategory = [];

    $perPage = max(20, min(100, $perPage));
    $maxPages = max(1, min(30, $maxPages));

    for ($page = 1; $page <= $maxPages; $page++) {
        $q = ['page' => $page, 'per_page' => $perPage];
        if ($channelId !== '' && ctype_digit($channelId)) {
            $q['channel_id'] = $channelId;
        }
        $oRes = cuelinks_api_call($apiKey, 'GET', 'offers?' . http_build_query($q), [], 15);
        if (empty($oRes['ok']) || !is_array($oRes['data'] ?? null)) {
            if ($page === 1) {
                return [
                    'ok'          => false,
                    'imported'    => 0,
                    'skipped'     => 0,
                    'total'       => 0,
                    'pages'       => 0,
                    'by_category' => [],
                    'error'       => $oRes['error'] ?? 'Failed to fetch offers.',
                ];
            }
            break;
        }

        $pageOffers = $oRes['data'];
        if (empty($pageOffers)) {
            break;
        }

        $pagesDone++;
        $totalFetched += count($pageOffers);
        $batchRes = cuelinks_import_offer_list(
            $pdo,
            $pageOffers,
            $apiKey,
            $authorId,
            $status,
            0,
            $notifyTelegram,
            $campaignCache,
            $blockedScrapeHosts,
            $campDealImgCache
        );
        $totalImported += $batchRes['imported'];
        $totalSkipped += $batchRes['skipped'];
        foreach ($batchRes['by_category'] as $cn => $cnt) {
            $byCategory[$cn] = ($byCategory[$cn] ?? 0) + $cnt;
        }

        $totalPagesMeta = (int) ($oRes['meta']['total_pages'] ?? $page);
        if ($page >= $totalPagesMeta) {
            break;
        }
    }

    return [
        'ok'          => true,
        'imported'    => $totalImported,
        'skipped'     => $totalSkipped,
        'total'       => $totalFetched,
        'pages'       => $pagesDone,
        'by_category' => $byCategory,
        'error'       => '',
    ];
}

/**
 * Derive a clean Cuelinks search term for a brand name (e.g. "Samsung India" -> "Samsung").
 */
function cuelinks_brand_search_term(string $name, string $slug = ''): string
{
    $custom = [
        'xiaomi'               => 'Xiaomi',
        'boat'                 => 'boAt',
        'gonoise'              => 'Noise',
        'tata-cliq'            => 'Tata CLiQ',
        'tata-neu'             => 'Tata Neu',
        'nykaa-fashion'        => 'Nykaa Fashion',
        'levis'                => 'Levi',
        'marks-and-spencer'    => 'Marks & Spencer',
        'bombay-shaving-company' => 'Bombay Shaving',
        'the-man-company'      => 'Man Company',
        'the-souled-store'     => 'Souled Store',
        'apollo-247'           => 'Apollo 24',
        'tata-1mg'             => '1mg',
        'booking'              => 'Booking',
        'wow-skin-science'     => 'WOW Skin',
        'sugar-cosmetics'      => 'Sugar Cosmetics',
        'campus-shoes'         => 'Campus',
        'urban-ladder'         => 'Urban Ladder',
        'reliance-digital'     => 'Reliance Digital',
        'vijay-sales'          => 'Vijay Sales',
        'home-centre'          => 'Home Centre',
        'the-derma-co'         => 'Derma Co',
        'dot-and-key'          => 'Dot & Key',
        'pizza-hut'            => 'Pizza Hut',
        'red-tape'             => 'Red Tape',
    ];
    if (isset($custom[$slug])) {
        return $custom[$slug];
    }

    $clean = preg_replace('/\b(?:India|Lifestyle|Audio|Goodness|Cosmetics|Shoes)\b/iu', '', $name) ?? $name;
    $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? $clean);
    return $clean !== '' ? $clean : trim($name);
}

/**
 * Build the complete ordered daily brand-rotation queue:
 * - Top 100 Indian Brands in priority rank order, interleaved every 6 brands with a Cuelinks category sweep
 *   so BOTH "Top Brand" (Top 100) and "New" (Other Brands) tabs receive continuous fresh deals every hour.
 * Resets daily at midnight IST.
 *
 * @return array<int, array{slot_type: string, label: string, query: string, slug: string, domains: string[], regex: string, category_id: ?string}>
 */
function cuelinks_rotation_brands_queue(): array
{
    static $queue = null;
    if ($queue !== null) {
        return $queue;
    }

    $queue = [];
    $sweeps = [];
    foreach (cuelinks_categories_catalog() as $cid => $cLabel) {
        $sweeps[] = [
            'slot_type'   => 'category_sweep',
            'label'       => 'Other Brands: ' . $cLabel,
            'query'       => '',
            'slug'        => '',
            'domains'     => [],
            'regex'       => '',
            'category_id' => (string) $cid,
        ];
    }

    $sweepIdx = 0;
    if (function_exists('top_brands_catalog')) {
        foreach (top_brands_catalog() as $i => $b) {
            $queue[] = [
                'slot_type'   => 'top_brand',
                'label'       => $b['name'] . ' (#' . $b['rank'] . ')',
                'query'       => cuelinks_brand_search_term($b['name'], $b['slug']),
                'slug'        => $b['slug'],
                'domains'     => $b['domains'],
                'regex'       => $b['regex'],
                'category_id' => null,
            ];
            if ((($i + 1) % 6) === 0 && isset($sweeps[$sweepIdx])) {
                $queue[] = $sweeps[$sweepIdx++];
            }
        }
    }

    while (isset($sweeps[$sweepIdx])) {
        $queue[] = $sweeps[$sweepIdx++];
    }

    return $queue;
}

/**
 * Read or initialize the URL cron secret for automatic Cuelinks sync triggers.
 */
function cuelinks_get_or_create_cron_secret(PDO $pdo): string
{
    $secret = trim(setting('cuelinks_cron_secret', ''));
    if ($secret !== '' && strlen($secret) >= 16) {
        return $secret;
    }
    $secret = bin2hex(random_bytes(16));
    $pdo->prepare(
        'INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
    )->execute(['cuelinks_cron_secret', $secret]);
    setting_reset_cache();
    return $secret;
}

/**
 * Check if a Cuelinks offer matches a specific brand slot by campaign/title/domain.
 */
function cuelinks_offer_matches_brand_slot(array $offer, array $slot): bool
{
    if (($slot['slot_type'] ?? '') !== 'top_brand') {
        return true;
    }

    $camp = strtolower(trim((string) ($offer['campaign_name'] ?? '')));
    $title = strtolower(trim((string) ($offer['title'] ?? '')));
    $tUrl = trim((string) ($offer['tracking_url'] ?? ''));
    $destHost = strtolower((string) parse_url(cuelinks_extract_dest_url($tUrl), PHP_URL_HOST));

    foreach (($slot['domains'] ?? []) as $dom) {
        $dom = strtolower($dom);
        if ($destHost !== '' && ($destHost === $dom || str_ends_with($destHost, '.' . $dom))) {
            return true;
        }
    }

    $regex = trim((string) ($slot['regex'] ?? ''));
    if ($regex !== '' && @preg_match('/' . $regex . '/iu', $camp . ' ' . $title) === 1) {
        return true;
    }

    return false;
}

/**
 * Fetch and import offers for a single rotation slot and post approved deals to Telegram.
 *
 * @return array{ok: bool, imported: int, skipped: int, telegram_posted: int, total: int, error: string}
 */
function cuelinks_sync_single_brand_slot(
    PDO $pdo,
    array $slot,
    int $batchLimit = 2,
    ?array &$genFeedCache = null,
    ?array &$campaignCache = null,
    array &$blockedHosts = [],
    array &$imgCache = []
): array {
    $apiKey = cuelinks_get_api_key();
    $channelId = cuelinks_get_channel_id();
    if ($apiKey === '') {
        return ['ok' => false, 'imported' => 0, 'skipped' => 0, 'telegram_posted' => 0, 'total' => 0, 'error' => 'Cuelinks API Key missing.'];
    }

    $authorId = function_exists('telegram_get_ingest_user_id')
        ? telegram_get_ingest_user_id($pdo)
        : (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($authorId <= 0) {
        return ['ok' => false, 'imported' => 0, 'skipped' => 0, 'telegram_posted' => 0, 'total' => 0, 'error' => 'No active admin user found.'];
    }

    $importMode = setting('cuelinks_import_mode', 'approved');
    $status = ($importMode === 'pending') ? 'pending' : 'approved';
    $productDealsOnly = setting('cuelinks_product_deals_only', '1') === '1';
    $batchLimit = max(1, min(15, $batchLimit));

    $matchedOffers = [];
    $lastErr = '';
    $baseQ = ['page' => 1, 'per_page' => 40];
    if ($channelId !== '' && ctype_digit($channelId)) {
        $baseQ['channel_id'] = $channelId;
    }

    if (($slot['slot_type'] ?? '') === 'category_sweep' && !empty($slot['category_id'])) {
        $qs = http_build_query($baseQ) . '&category_ids[]=' . rawurlencode((string) $slot['category_id']);
        $res = cuelinks_api_call($apiKey, 'GET', 'offers?' . $qs, [], 12);
        if (!empty($res['ok']) && is_array($res['data'] ?? null)) {
            $matchedOffers = $res['data'];
        } else {
            $lastErr = (string) ($res['error'] ?? '');
        }
    } else {
        $qTerm = trim((string) ($slot['query'] ?? ''));
        if ($qTerm !== '') {
            $qRes = cuelinks_api_call($apiKey, 'GET', 'offers?' . http_build_query($baseQ + ['q' => $qTerm]), [], 10);
            if (!empty($qRes['ok']) && is_array($qRes['data'] ?? null)) {
                foreach ($qRes['data'] as $o) {
                    if (is_array($o) && cuelinks_offer_matches_brand_slot($o, $slot)) {
                        $matchedOffers[] = $o;
                    }
                }
            } else {
                $lastErr = (string) ($qRes['error'] ?? '');
            }
        }

        // Reuse cached latest feed page if `q=` returned no direct brand match
        if (empty($matchedOffers)) {
            if ($genFeedCache === null) {
                $genRes = cuelinks_api_call($apiKey, 'GET', 'offers?' . http_build_query(['page' => 1, 'per_page' => 100] + ($channelId !== '' && ctype_digit($channelId) ? ['channel_id' => $channelId] : [])), [], 10);
                $genFeedCache = (!empty($genRes['ok']) && is_array($genRes['data'] ?? null)) ? $genRes['data'] : [];
            }
            foreach ($genFeedCache as $o) {
                if (is_array($o) && cuelinks_offer_matches_brand_slot($o, $slot)) {
                    $matchedOffers[] = $o;
                }
            }
        }
    }

    if (empty($matchedOffers)) {
        return [
            'ok'              => ($lastErr === ''),
            'imported'        => 0,
            'skipped'         => 0,
            'telegram_posted' => 0,
            'total'           => 0,
            'error'           => $lastErr,
        ];
    }

    // Prioritize specific product deals before generic landing deals
    $prodDeals = [];
    $otherDeals = [];
    foreach ($matchedOffers as $o) {
        $dest = cuelinks_extract_dest_url((string) ($o['tracking_url'] ?? ''));
        if (cuelinks_is_product_deal($o, $dest)) {
            $prodDeals[] = $o;
        } elseif (!$productDealsOnly) {
            $otherDeals[] = $o;
        }
    }
    $ordered = array_merge($prodDeals, $otherDeals);
    if (empty($ordered)) {
        $ordered = $matchedOffers;
    }

    if ($campaignCache === null) {
        $campaignCache = cuelinks_prewarm_campaigns($apiKey, 2);
    }

    $res = cuelinks_import_offer_list(
        $pdo,
        $ordered,
        $apiKey,
        $authorId,
        $status,
        $batchLimit,
        true,
        $campaignCache,
        $blockedHosts,
        $imgCache
    );

    return [
        'ok'              => true,
        'imported'        => (int) $res['imported'],
        'skipped'         => (int) $res['skipped'],
        'telegram_posted' => (int) ($res['telegram_posted'] ?? 0),
        'total'           => count($ordered),
        'error'           => '',
    ];
}

/**
 * Automatic 5-minute multi-brand Cuelinks + Telegram autopilot runner.
 * Picks 3 active brands per 5-minute run sequentially across all brands (skipping empty brands via
 * bounded lookahead), posts new approved deals to Telegram, and resets to Slot #1 every new day.
 *
 * @return array{ok: bool, skipped?: bool, reason?: string, brand?: string, brands?: string[], brands_count?: int, slot?: int, total_slots?: int, imported?: int, skipped_deals?: int, telegram_posted?: int, total?: int, error?: string}
 */
function cuelinks_run_brand_rotation_sync(PDO $pdo, bool $force = false): array
{
    if (!$force && setting('cuelinks_auto_enabled', '1') !== '1') {
        return ['ok' => true, 'skipped' => true, 'reason' => 'disabled'];
    }
    if (cuelinks_get_api_key() === '') {
        return ['ok' => false, 'skipped' => true, 'reason' => 'no_api_key', 'error' => 'Cuelinks API Key is not configured.'];
    }

    $queue = cuelinks_rotation_brands_queue();
    $totalSlots = count($queue);
    if ($totalSlots === 0) {
        return ['ok' => false, 'skipped' => true, 'reason' => 'empty_queue', 'error' => 'No brands in rotation queue.'];
    }

    $today = date('Y-m-d');
    $now = time();
    $lastDate = trim(setting('cuelinks_rot_date', ''));
    $lastRun = (int) setting('cuelinks_rot_last_run', '0');
    $curIdx = (int) setting('cuelinks_rot_index', '0');

    // New day resets back to Brand #1 automatically
    if ($lastDate !== $today) {
        $curIdx = 0;
    }
    $curIdx = (($curIdx % $totalSlots) + $totalSlots) % $totalSlots;

    // Enforce ~5 minute interval (280s allows small cron jitter on */5 schedules)
    if (!$force && $lastDate === $today && ($now - $lastRun) < 280) {
        return [
            'ok'      => true,
            'skipped' => true,
            'reason'  => 'cooldown',
            'brand'   => setting('cuelinks_rot_last_brand', ''),
        ];
    }

    // Atomic DB lock (120 seconds) prevents concurrent double-runs
    $upsertSetting = $pdo->prepare(
        'INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
    );
    $pdo->prepare("INSERT IGNORE INTO settings (`key`, `value`) VALUES ('cuelinks_rot_lock_until', '0')")->execute();
    $lockStmt = $pdo->prepare(
        "UPDATE settings SET `value` = ? WHERE `key` = 'cuelinks_rot_lock_until' AND CAST(`value` AS UNSIGNED) < ?"
    );
    $lockStmt->execute([(string) ($now + 120), (string) $now]);
    if ($lockStmt->rowCount() === 0) {
        return ['ok' => true, 'skipped' => true, 'reason' => 'locked'];
    }

    @set_time_limit(120);
    $batchLimRaw = trim(setting('cuelinks_rot_batch_limit', '2'));
    $batchLim = ctype_digit($batchLimRaw) ? max(1, min(15, (int) $batchLimRaw)) : 2;
    $brandsTargetRaw = trim(setting('cuelinks_rot_brands_per_tick', '3'));
    $brandsTarget = ctype_digit($brandsTargetRaw) ? max(1, min(5, (int) $brandsTargetRaw)) : 3;
    $maxLookahead = min(max(12, $brandsTarget * 6), $totalSlots);

    $genFeedCache = null;
    $campaignCache = null;
    $blockedHosts = [];
    $imgCache = [];
    $triedIdx = $curIdx;
    $lastSlot = $queue[$curIdx];
    $syncedBrands = [];
    $checkedLabels = [];
    $totalImported = 0;
    $totalSkipped = 0;
    $totalTg = 0;
    $totalFetched = 0;
    $anyOk = false;
    $lastErr = '';
    $startedAt = microtime(true);

    try {
        for ($attempt = 0; $attempt < $maxLookahead; $attempt++) {
            if ($attempt >= $brandsTarget && (microtime(true) - $startedAt) >= 38.0) {
                break;
            }
            $tryIdx = ($curIdx + $attempt) % $totalSlots;
            $slot = $queue[$tryIdx];
            $checkedLabels[] = $slot['label'];
            $res = cuelinks_sync_single_brand_slot(
                $pdo,
                $slot,
                $batchLim,
                $genFeedCache,
                $campaignCache,
                $blockedHosts,
                $imgCache
            );
            $triedIdx = $tryIdx;
            $lastSlot = $slot;
            if (!empty($res['ok'])) {
                $anyOk = true;
            } elseif (!empty($res['error'])) {
                $lastErr = (string) $res['error'];
            }

            $imp = (int) ($res['imported'] ?? 0);
            $totalImported += $imp;
            $totalSkipped += (int) ($res['skipped'] ?? 0);
            $totalTg += (int) ($res['telegram_posted'] ?? 0);
            $totalFetched += (int) ($res['total'] ?? 0);

            if ($imp > 0) {
                $syncedBrands[] = $slot['label'];
                if (count($syncedBrands) >= $brandsTarget) {
                    break;
                }
            }
        }

        $nextIdx = ($triedIdx + 1) % $totalSlots;
        $brandsText = !empty($syncedBrands)
            ? implode(', ', $syncedBrands)
            : $lastSlot['label'];
        $summary = sprintf(
            '%s | %s: +%d deal(s), %d Telegram posted, %d skipped (%d brands checked)',
            date('d M h:i A'),
            $brandsText,
            $totalImported,
            $totalTg,
            $totalSkipped,
            count($checkedLabels)
        );
        if ($totalImported === 0 && $lastErr !== '') {
            $summary .= ' [Err: ' . $lastErr . ']';
        }

        $upsertSetting->execute(['cuelinks_rot_date', $today]);
        $upsertSetting->execute(['cuelinks_rot_index', (string) $nextIdx]);
        $upsertSetting->execute(['cuelinks_rot_last_run', (string) time()]);
        $upsertSetting->execute(['cuelinks_rot_last_brand', mb_substr($brandsText, 0, 240, 'UTF-8')]);
        $upsertSetting->execute(['cuelinks_rot_last_summary', mb_substr($summary, 0, 250, 'UTF-8')]);
        $upsertSetting->execute(['cuelinks_rot_lock_until', '0']);
        setting_reset_cache();

        return [
            'ok'              => ($anyOk || $totalImported > 0 || $lastErr === ''),
            'skipped'         => false,
            'brand'           => $brandsText,
            'brands'          => $syncedBrands,
            'brands_count'    => count($syncedBrands),
            'slot'            => $triedIdx + 1,
            'total_slots'     => $totalSlots,
            'imported'        => $totalImported,
            'skipped_deals'   => $totalSkipped,
            'telegram_posted' => $totalTg,
            'total'           => $totalFetched,
            'error'           => ($totalImported === 0 && !$anyOk) ? $lastErr : '',
        ];
    } catch (Throwable $e) {
        $upsertSetting->execute(['cuelinks_rot_lock_until', '0']);
        setting_reset_cache();
        error_log('Cuelinks brand rotation sync failed: ' . $e->getMessage());
        return [
            'ok'    => false,
            'brand' => $lastSlot['label'],
            'error' => $e->getMessage(),
        ];
    }
}

/**
 * Non-blocking zero-touch fallback: if Hostinger LiteSpeed/FPM flush exists and >=5 min elapsed since
 * the last autopilot tick, flush the HTTP response to the visitor first and sync the next 3 brands in background.
 */
function cuelinks_maybe_schedule_background_rotation(PDO $pdo): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    $scriptPath = str_replace('\\', '/', (string) ($_SERVER['PHP_SELF'] ?? ''));
    if (str_contains($scriptPath, '/admin/') || str_ends_with($scriptPath, '/auto-sync.php')) {
        return;
    }
    if (setting('cuelinks_auto_enabled', '1') !== '1' || cuelinks_get_api_key() === '') {
        return;
    }
    $canFlush = function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request');
    if (!$canFlush) {
        return;
    }

    $today = date('Y-m-d');
    $lastDate = trim(setting('cuelinks_rot_date', ''));
    $lastRun = (int) setting('cuelinks_rot_last_run', '0');
    if ($lastDate === $today && (time() - $lastRun) < 280) {
        return;
    }

    static $scheduled = false;
    if ($scheduled) {
        return;
    }
    $scheduled = true;

    register_shutdown_function(static function () use ($pdo): void {
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }
        if (function_exists('litespeed_finish_request')) {
            @litespeed_finish_request();
        } elseif (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        cuelinks_run_brand_rotation_sync($pdo, false);
    });
}
