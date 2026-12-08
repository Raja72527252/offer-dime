<?php
/**
 * Automated US Deals (USD $) Brand-by-Brand Cuelinks Autopilot & Logo Seeder for OfferDime (/us/).
 * - Seeds all 100 Top US Brands (#1-#100) into `stores` (country='US') with local brand logos.
 * - Rotates 5 US brands every 8 minutes across Top 100 US Brands ('hot' / Top Brand) and
 *   remaining Cuelinks US campaigns ('new' / New), while high-traffic deals auto-appear in 'trending'.
 * - Blocks third-party deal blogs (such as 9to5toys.com / slickdeals / dealnews) and NEVER posts to Telegram.
 */

/**
 * Default US RSS list is intentionally empty so third-party affiliate blogs (like 9to5toys.com) are not imported.
 *
 * @return string[]
 */
function us_default_rss_feeds(): array
{
    return [];
}

/**
 * Check whether a URL belongs to a third-party deal/affiliate blog that must never be reposted.
 */
function us_is_blocked_third_party_blog_url(string $url): bool
{
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    $host = preg_replace('/^www\./', '', $host) ?? $host;
    if ($host === '') {
        return false;
    }
    foreach ([
        '9to5toys.com', '9to5mac.com', 'slickdeals.net', 'dealnews.com',
        'techbargains.com', 'bensbargains.com', 'braddeals.com', 'kinjadeals.com',
    ] as $blocked) {
        if ($host === $blocked || str_ends_with($host, '.' . $blocked)) {
            return true;
        }
    }
    return false;
}

/**
 * Parse USD price and Regular/List Price ($XX.XX) from deal title and description,
 * ignoring savings amounts ("$100 off", "Save $50") so only actual product prices are captured.
 *
 * @return array{price: ?float, mrp: ?float}
 */
function us_extract_price_and_mrp(string $title, string $description = ''): array
{
    $clean = static function (string $s): string {
        $t = html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/\s+/u', ' ', $t) ?? $t;
        $t = preg_replace('/(?:save|saves|saving|take|extra|get|up\s+to)[^$.\n]{0,18}\$\s*[\d,]+(?:\.\d{1,2})?(?:\s*(?:off|discount|instant\s+savings|savings|cashback|coupon|rebate))?/iu', ' ', $t) ?? $t;
        $t = preg_replace('/\$\s*[\d,]+(?:\.\d{1,2})?\s*(?:off|discount|instant\s+savings|savings|cashback|coupon|rebate)/iu', ' ', $t) ?? $t;
        return $t;
    };

    $titleClean = $clean($title);
    $descClean = $clean($description);
    $text = trim($titleClean . ' ' . $descClean);

    $price = null;
    $mrp = null;

    if (preg_match('/(?:reg\.?|regular|list(?:\s*price)?|msrp|was|orig\.?|retail)\s*:?\s*\$\s*([\d,]+(?:\.\d{1,2})?)/iu', $text, $m)) {
        $val = (float) str_replace(',', '', $m[1]);
        if ($val > 0 && $val < 100000) {
            $mrp = round($val, 2);
        }
    }

    if (preg_match('/\b(?:for|at|now|just|only|from|starting\s+at|down\s+to|low\s+of)\s+\$\s*([\d,]+(?:\.\d{1,2})?)/iu', $titleClean, $pm)) {
        $v = (float) str_replace(',', '', $pm[1]);
        if ($v > 0 && $v < 100000) {
            $price = round($v, 2);
        }
    }

    $scanVals = [];
    foreach ([$titleClean, $descClean] as $chunk) {
        if (preg_match_all('/\$\s*([\d,]+(?:\.\d{1,2})?)/u', $chunk, $allM)) {
            foreach ($allM[1] as $rawNum) {
                $v = round((float) str_replace(',', '', $rawNum), 2);
                if ($v > 0 && $v < 100000) {
                    $scanVals[] = $v;
                }
            }
        }
    }

    if ($price === null && !empty($scanVals)) {
        $price = $scanVals[0];
    }
    if ($mrp === null && count($scanVals) >= 2 && $price !== null) {
        foreach ($scanVals as $sv) {
            if ($sv > $price && $sv <= ($price * 5)) {
                $mrp = max($mrp ?? 0.0, $sv);
            }
        }
        if ($mrp === 0.0) {
            $mrp = null;
        }
    }

    if ($price !== null && $mrp !== null && $mrp <= $price) {
        $mrp = null;
    }

    return ['price' => $price, 'mrp' => $mrp];
}

/**
 * Generate a crisp fallback SVG monogram logo under uploads/stores/<slug>.svg when remote icons fail.
 */
function us_generate_svg_logo(string $brandName, string $slug): ?string
{
    $safeSlug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower($slug));
    $safeSlug = trim((string) $safeSlug, '-') ?: 'store';
    $words = preg_split('/[^a-zA-Z0-9]+/', $brandName) ?: [];
    $words = array_values(array_filter($words));
    $abbr = '';
    if (count($words) >= 2) {
        $abbr = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
    } elseif (!empty($words)) {
        $abbr = strtoupper(substr($words[0], 0, 2));
    }
    if ($abbr === '') {
        $abbr = 'US';
    }

    $palette = ['#0C2947', '#F95B2B', '#0284C7', '#059669', '#7C3AED', '#B91C1C', '#1D4ED8', '#0F766E'];
    $bg = $palette[crc32($safeSlug) % count($palette)];
    $escaped = htmlspecialchars($abbr, ENT_XML1 | ENT_QUOTES, 'UTF-8');

    $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96" viewBox="0 0 96 96">'
        . '<rect width="96" height="96" rx="20" fill="' . $bg . '"/>'
        . '<text x="48" y="56" font-family="Arial,Helvetica,sans-serif" font-size="34" font-weight="700" fill="#FFFFFF" text-anchor="middle">'
        . $escaped . '</text></svg>';

    $subDir = 'uploads/stores';
    $absDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $subDir);
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
        return null;
    }

    $relPath = $subDir . '/' . $safeSlug . '.svg';
    $absPath = $absDir . DIRECTORY_SEPARATOR . $safeSlug . '.svg';
    if (file_put_contents($absPath, $svg) === false) {
        return null;
    }
    return $relPath;
}

/**
 * Purge legacy 9to5toys.com test deals/RSS config, upsert all 100 Top US Brands into `stores`
 * (country='US'), and download real local brand logos for every US store.
 *
 * @return array{seeded: int, logos_updated: int, removed_9to5toys: int}
 */
function us_seed_top_brands_and_logos(PDO $pdo, bool $fetchRemoteLogos = true): array
{
    // 1. Delete legacy 9to5toys / external deal-blog test imports if present
    $delStmt = $pdo->prepare(
        "DELETE FROM deals WHERE country = 'US' AND (url LIKE '%9to5toys%' OR description LIKE '%9to5toys%' OR title LIKE '%9to5Toys%')"
    );
    $delStmt->execute();
    $removed = $delStmt->rowCount();

    // Clear legacy 9to5toys RSS config cleanly
    $pdo->prepare("INSERT INTO settings (`key`, `value`) VALUES ('us_rss_feeds', '') ON DUPLICATE KEY UPDATE `value` = ''")->execute();

    // 2. Fetch Cuelinks US campaign logos lookup map (country_id=231 + quick brand lookup)
    $cueLogoMap = [];
    if ($fetchRemoteLogos && function_exists('cuelinks_get_api_key') && cuelinks_get_api_key() !== '') {
        $apiKey = cuelinks_get_api_key();
        for ($p = 1; $p <= 3; $p++) {
            $r = cuelinks_api_call($apiKey, 'GET', 'campaigns?' . http_build_query(['page' => $p, 'per_page' => 100, 'country_id' => 231]), [], 10);
            if (empty($r['ok']) || empty($r['data'])) {
                break;
            }
            foreach ($r['data'] as $c) {
                $dom = strtolower(preg_replace('/^www\./i', '', trim((string) ($c['domain'] ?? ''))) ?? '');
                $img = trim((string) ($c['image'] ?? ''));
                if ($dom !== '' && is_http_url($img) && !str_contains(strtolower($img), 'placeholder')) {
                    $cueLogoMap[$dom] = $img;
                }
            }
        }
    }

    $chkSlug = $pdo->prepare('SELECT id, logo, country FROM stores WHERE slug = ? LIMIT 1');
    $ins = $pdo->prepare(
        "INSERT INTO stores (name, slug, logo, domain, country, affiliate_type, affiliate_value)
         VALUES (?, ?, ?, ?, 'US', ?, NULL)"
    );
    $upd = $pdo->prepare('UPDATE stores SET name = ?, domain = ?, country = \'US\', affiliate_type = ? WHERE id = ?');
    $updLogo = $pdo->prepare('UPDATE stores SET logo = ? WHERE id = ?');

    $seeded = 0;
    $logosUpdated = 0;

    foreach (us_top_brands_catalog() as $b) {
        $chkSlug->execute([$b['slug']]);
        $row = $chkSlug->fetch();

        if ($row) {
            $storeId = (int) $row['id'];
            $upd->execute([$b['name'], $b['domain'], $b['affiliate_type'], $storeId]);
            $currLogo = trim((string) ($row['logo'] ?? ''));
        } else {
            $ins->execute([$b['name'], $b['slug'], null, $b['domain'], $b['affiliate_type']]);
            $storeId = (int) $pdo->lastInsertId();
            $currLogo = '';
            $seeded++;
        }

        // Check existing logo file is actually present on disk, preferring tracked assets or raster store logos
        $needsLogo = ($currLogo === '' || !is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $currLogo)));
        if ($needsLogo || ($fetchRemoteLogos && str_ends_with($currLogo, '.svg'))) {
            $savedLogo = null;
            $safeBrandSlug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower($b['slug'])) ?: 'store';
            foreach (['assets/img/stores/' . $safeBrandSlug . '.svg', 'uploads/stores/' . $safeBrandSlug . '.png', 'uploads/stores/' . $safeBrandSlug . '.jpg', 'uploads/stores/' . $safeBrandSlug . '.webp', 'uploads/stores/' . $safeBrandSlug . '.gif'] as $candRel) {
                $candAbs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $candRel);
                if (is_file($candAbs) && filesize($candAbs) >= 120) {
                    $savedLogo = $candRel;
                    break;
                }
            }
            if ($savedLogo === null && $fetchRemoteLogos && function_exists('cuelinks_save_store_logo')) {
                $domKey = strtolower(preg_replace('/^www\./i', '', $b['domain']) ?? $b['domain']);
                if (!empty($cueLogoMap[$domKey])) {
                    $savedLogo = cuelinks_save_store_logo($cueLogoMap[$domKey], $b['slug']);
                }
                if ($savedLogo === null) {
                    $faviconUrl = 'https://t2.gstatic.com/faviconV2?client=SOCIAL&type=FAVICON&fallback_opts=TYPE,SIZE,URL&url=https://' . rawurlencode($domKey) . '&size=128';
                    $savedLogo = cuelinks_save_store_logo($faviconUrl, $b['slug']);
                }
            }
            if ($savedLogo === null) {
                $svgCand = 'uploads/stores/' . $safeBrandSlug . '.svg';
                if (is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $svgCand))) {
                    $savedLogo = $svgCand;
                } else {
                    $savedLogo = us_generate_svg_logo($b['name'], $b['slug']);
                }
            }
            if ($savedLogo !== null && $savedLogo !== $currLogo) {
                $updLogo->execute([$savedLogo, $storeId]);
                $logosUpdated++;
            }
        }
    }

    get_stores(true);
    setting_reset_cache();
    return ['seeded' => $seeded, 'logos_updated' => $logosUpdated, 'removed_9to5toys' => $removed];
}

/**
 * One-time idempotent auto-sync ensuring all 100 Top US Brands exist in `stores` and every
 * India & US store has a verified local logo file on disk (no blank logos on Hostinger or local).
 */
function stores_ensure_catalog_and_logos(PDO $pdo, bool $allowRemoteFetch = false): void
{
    static $checkedThisReq = false;
    if ($checkedThisReq) {
        return;
    }
    $checkedThisReq = true;

    $targetVer = '20261207_v3';
    if (setting('stores_sync_ver', '') === $targetVer) {
        return;
    }

    try {
        us_seed_top_brands_and_logos($pdo, $allowRemoteFetch);

        $rootDir = dirname(__DIR__);
        $rows = $pdo->query('SELECT id, name, slug, logo FROM stores')->fetchAll(PDO::FETCH_ASSOC);
        $updLogo = $pdo->prepare('UPDATE stores SET logo = ? WHERE id = ?');

        foreach ($rows as $row) {
            $slug = trim((string) ($row['slug'] ?? ''));
            $curr = trim((string) ($row['logo'] ?? ''));
            $currAbs = $curr !== '' ? ($rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($curr, '/'))) : '';
            if ($curr !== '' && is_file($currAbs) && filesize($currAbs) >= 100) {
                continue;
            }

            $safeSlug = preg_replace('/[^a-z0-9_-]/i', '-', strtolower($slug)) ?: 'store';
            $resolved = null;
            foreach ([
                'assets/img/stores/' . $safeSlug . '.svg',
                'uploads/stores/' . $safeSlug . '.png',
                'uploads/stores/' . $safeSlug . '.jpg',
                'uploads/stores/' . $safeSlug . '.webp',
                'uploads/stores/' . $safeSlug . '.gif',
                'uploads/stores/' . $safeSlug . '.svg',
            ] as $candRel) {
                if (is_file($rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $candRel))) {
                    $resolved = $candRel;
                    break;
                }
            }
            if ($resolved === null) {
                $resolved = us_generate_svg_logo((string) ($row['name'] ?? $safeSlug), $safeSlug);
            }
            if ($resolved !== null) {
                $updLogo->execute([$resolved, (int) $row['id']]);
            }
        }

        $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
            ->execute(['stores_sync_ver', $targetVer]);
        get_stores(true);
        setting_reset_cache();
    } catch (Throwable $e) {
        error_log('stores_ensure_catalog_and_logos failed: ' . $e->getMessage());
    }
}

/**
 * Load & cache all Cuelinks US campaigns (country_id = 231) keyed by campaign_id.
 *
 * @return array<int, array<string, mixed>>
 */
function us_cuelinks_us_campaigns_map(string $apiKey): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }

    $cache = [];
    for ($p = 1; $p <= 3; $p++) {
        $res = cuelinks_api_call($apiKey, 'GET', 'campaigns?' . http_build_query(['page' => $p, 'per_page' => 100, 'country_id' => 231]), [], 10);
        if (empty($res['ok']) || !is_array($res['data'] ?? null) || empty($res['data'])) {
            break;
        }
        foreach ($res['data'] as $c) {
            if (!is_array($c)) {
                continue;
            }
            $cid = (int) ($c['id'] ?? 0);
            if ($cid > 0) {
                $cache[$cid] = $c;
            }
        }
    }

    return $cache;
}

/**
 * Check whether a Cuelinks offer is strictly eligible for the US store (/us/),
 * rejecting Indian rupee (₹ / Rs. / .in) offers and external blog links.
 */
function us_offer_is_strictly_us(array $offer, array $usCampMap): bool
{
    $title = trim((string) ($offer['title'] ?? ''));
    $desc  = trim((string) ($offer['description'] ?? ''));
    $camp  = trim((string) ($offer['campaign_name'] ?? ''));
    $tUrl  = trim((string) ($offer['tracking_url'] ?? $offer['url'] ?? ''));
    $dest  = function_exists('cuelinks_extract_dest_url') ? cuelinks_extract_dest_url($tUrl) : $tUrl;

    if (us_is_blocked_third_party_blog_url($dest) || us_is_blocked_third_party_blog_url($tUrl)) {
        return false;
    }

    $hay = $camp . ' ' . $title . ' ' . $desc;
    // Reject obvious India-market markers & .in domains
    if (preg_match('/(?:₹|rs\.?\s*\d|inr\b|\bindia\b|flipkart|myntra|ajio|meesho|tata\s*cliq|firstcry|nykaa|croma|paytm|rupay|\bupi\b|\bsbi\b|\bhdfc\b|\bicici\b|\baxis\s*bank\b)/iu', $hay) === 1) {
        return false;
    }
    $destHost = strtolower((string) parse_url($dest, PHP_URL_HOST));
    $destHost = preg_replace('/^www\./', '', $destHost) ?? $destHost;
    $destPath = strtolower((string) parse_url($dest, PHP_URL_PATH));
    if ($destHost !== '' && (str_ends_with($destHost, '.in') || str_ends_with($destHost, '.co.in'))) {
        return false;
    }
    // Reject global .com domains targeting explicit India country subdirectories (/in/, /en-in/, /en_in/)
    if ($destPath !== '' && preg_match('#(?:^|/)(?:in|en[-_]in|in[-_]en)(?:/|$)#i', $destPath) === 1) {
        return false;
    }

    // Reject India-only Top 100 brands (e.g. Pepperfry, Flipkart, Nykaa) even if campaign description mentions $ typos
    if (function_exists('match_top_brand_rank') && function_exists('us_match_top_brand_rank')) {
        $inRank = match_top_brand_rank('', $destHost, $camp);
        $usRank = us_match_top_brand_rank('', $destHost, $camp);
        if ($inRank !== null && $usRank === null) {
            return false;
        }
    }

    $cid = (int) ($offer['campaign_id'] ?? 0);
    if ($cid > 0 && isset($usCampMap[$cid])) {
        return true;
    }

    if (preg_match('/\$\s*\d|\busd\b|\busa\b/iu', $hay) === 1) {
        return true;
    }

    // Match explicit US Top 100 .com storefront domains without INR/India markers
    if ($destHost !== '' && function_exists('us_match_top_brand_rank')) {
        if (us_match_top_brand_rank('', $destHost, $camp) !== null) {
            return true;
        }
    }

    return false;
}

/**
 * Derive clean Cuelinks search term for a US brand.
 */
function us_brand_search_term(string $name, string $slug = ''): string
{
    $custom = [
        'amazon-us'           => 'Amazon',
        'ebay'                => 'eBay',
        'apple-us'            => 'Apple',
        'samsung-us'          => 'Samsung',
        'dell-us'             => 'Dell',
        'hp-us'               => 'HP',
        'lenovo-us'           => 'Lenovo',
        'bh-photo'            => 'B&H',
        'microsoft-us'        => 'Microsoft',
        'dyson-us'            => 'Dyson',
        'bose-us'             => 'Bose',
        'jbl-us'              => 'JBL',
        'anker-us'            => 'Anker',
        'logitech-us'         => 'Logitech',
        'razer-us'            => 'Razer',
        'nike-us'             => 'Nike',
        'adidas-us'           => 'Adidas',
        'reebok-us'           => 'Reebok',
        'puma-us'             => 'Puma',
        'skechers-us'         => 'Skechers',
        'dicks-sporting-goods'=> 'Dicks Sporting',
        'crocs-us'            => 'Crocs',
        'converse-us'         => 'Converse',
        'vans-us'             => 'Vans',
        'levis-us'            => 'Levi',
        'abercrombie'         => 'Abercrombie',
        'hm-us'               => 'H&M',
        'zara-us'             => 'Zara',
        'uniqlo-us'           => 'Uniqlo',
        'ray-ban-us'          => 'Ray-Ban',
        'bath-body-works'     => 'Bath & Body Works',
        'estee-lauder'        => 'Estee Lauder',
        'tarte-cosmetics'     => 'Tarte',
        'expedia-us'          => 'Expedia',
        'booking-us'          => 'Booking',
        'uber-eats-us'        => 'Uber Eats',
        'adobe'               => 'Adobe',
        'hostinger-us'        => 'Hostinger',
    ];
    if (isset($custom[$slug])) {
        return $custom[$slug];
    }
    return trim(preg_replace('/\bUS\b/u', '', $name) ?? $name);
}

/**
 * Build the ordered daily US Brand rotation queue:
 * - All 100 Top US Brands (#1-#100) for 'hot' (Top Brand)
 * - Interleaved every 5 Top Brands with Cuelinks US Other Brands sweeps for 'new' (New)
 *
 * @return array<int, array{slot_type: string, label: string, query: string, slug: string, domains: string[], regex: string, sweep_page?: int}>
 */
function us_rotation_brands_queue(): array
{
    static $queue = null;
    if ($queue !== null) {
        return $queue;
    }

    $queue = [];
    $sweepPage = 1;
    foreach (us_top_brands_catalog() as $i => $b) {
        $queue[] = [
            'slot_type' => 'us_top_brand',
            'label'     => $b['name'] . ' (#' . $b['rank'] . ')',
            'query'     => us_brand_search_term($b['name'], $b['slug']),
            'slug'      => $b['slug'],
            'domains'   => $b['domains'],
            'regex'     => $b['regex'],
        ];
        if ((($i + 1) % 5) === 0) {
            $queue[] = [
                'slot_type'  => 'us_other_sweep',
                'label'      => 'Other US Brands (Page ' . $sweepPage . ')',
                'query'      => '',
                'slug'       => '',
                'domains'    => [],
                'regex'      => '',
                'sweep_page' => $sweepPage,
            ];
            $sweepPage = ($sweepPage >= 20) ? 1 : ($sweepPage + 1);
        }
    }

    return $queue;
}

/**
 * Persist an eligible Cuelinks US offer into `deals` with country='US', currency='USD', never posting to Telegram.
 */
function us_import_cuelinks_offer(
    PDO $pdo,
    array $offer,
    array $usCampMap,
    int $authorId,
    string $status = 'approved',
    array &$imgCache = [],
    array &$blockedHosts = []
): bool {
    $rawTitle = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($offer['title'] ?? ''))) ?? '');
    if (mb_strlen($rawTitle, 'UTF-8') < 10) {
        return false;
    }
    $title = mb_substr($rawTitle, 0, 195, 'UTF-8');

    if (find_blocked_word($title) !== null) {
        return false;
    }

    $trackingUrl = trim((string) ($offer['tracking_url'] ?? ($offer['url'] ?? '')));
    if (!is_http_url($trackingUrl)) {
        return false;
    }
    $destUrl = function_exists('cuelinks_extract_dest_url') ? cuelinks_extract_dest_url($trackingUrl) : $trackingUrl;
    if (is_blocked_domain_url($destUrl) || us_is_blocked_third_party_blog_url($destUrl)) {
        return false;
    }

    $cleanDest = clean_deal_url($destUrl);
    $dupCheck = $pdo->prepare(
        "SELECT id FROM deals
         WHERE country = 'US'
           AND (url = ? OR url LIKE ? OR LOWER(TRIM(title)) = ?)
         LIMIT 1"
    );
    $dupCheck->execute([$trackingUrl, $cleanDest !== '' ? ('%' . urlencode($cleanDest) . '%') : $trackingUrl, mb_strtolower($title, 'UTF-8')]);
    if ($dupCheck->fetchColumn()) {
        return false;
    }

    $prefix = mb_substr(mb_strtolower($title, 'UTF-8'), 0, 38, 'UTF-8');
    $dupTitle = $pdo->prepare(
        "SELECT id FROM deals
         WHERE country = 'US'
           AND created_at >= DATE_SUB(NOW(), INTERVAL 72 HOUR)
           AND LEFT(LOWER(TRIM(title)), 38) = ?
         LIMIT 1"
    );
    $dupTitle->execute([$prefix]);
    if ($dupTitle->fetchColumn()) {
        return false;
    }

    $desc = trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($offer['description'] ?? ''))) ?? '');
    $campId = (int) ($offer['campaign_id'] ?? 0);
    $campInfo = $usCampMap[$campId] ?? [];
    $campName = trim((string) ($offer['campaign_name'] ?? ($campInfo['name'] ?? '')));
    $campDomain = trim((string) ($campInfo['domain'] ?? parse_url($cleanDest, PHP_URL_HOST) ?? ''));
    $campLogo = trim((string) ($campInfo['image'] ?? ''));

    // Determine Top 100 US Brand vs Other US Brand
    $usRank = function_exists('us_match_top_brand_rank')
        ? us_match_top_brand_rank('', $campDomain, $campName . ' ' . $title)
        : null;

    $storeId = cuelinks_match_or_create_store($pdo, $campName, $campDomain, $campLogo !== '' ? $campLogo : null, 'US');
    $catId = function_exists('telegram_match_category_id')
        ? telegram_match_category_id($pdo, $title . ' ' . $desc)
        : 1;

    $pm = us_extract_price_and_mrp($title, $desc);
    $price = $pm['price'];
    $mrp = $pm['mrp'];
    if ($price === null && !empty($offer['discount_price']) && is_numeric($offer['discount_price']) && (float) $offer['discount_price'] > 0 && preg_match('/\$\s*\d/u', $title . ' ' . $desc) === 1) {
        $price = round((float) $offer['discount_price'], 2);
    }
    if ($mrp === null && !empty($offer['original_price']) && is_numeric($offer['original_price']) && (float) $offer['original_price'] > ($price ?? 0) && preg_match('/\$\s*\d/u', $title . ' ' . $desc) === 1) {
        $mrp = round((float) $offer['original_price'], 2);
    }

    $coupon = trim((string) ($offer['coupon_code'] ?? ''));
    $expiresAt = null;
    if (!empty($offer['end_date'])) {
        $ts = strtotime((string) $offer['end_date']);
        if ($ts !== false && $ts > time()) {
            $expiresAt = date('Y-m-d 23:59:59', $ts);
        }
    }

    // Real product/post image first (strict dimensions check), then page og:image scrape, then store/campaign brand logo
    $localImage = null;
    $directImgUrl = trim((string) ($offer['image_url'] ?? ''));
    if (is_http_url($directImgUrl) && !cuelinks_is_junk_image_url($directImgUrl)) {
        if (!array_key_exists($directImgUrl, $imgCache)) {
            $imgCache[$directImgUrl] = cuelinks_download_image($directImgUrl, true, $cleanDest);
        }
        $localImage = $imgCache[$directImgUrl];
    }
    if ($localImage === null && is_http_url($cleanDest) && function_exists('cuelinks_extract_product_image_url')) {
        $imgHost = strtolower((string) parse_url($cleanDest, PHP_URL_HOST));
        if ($imgHost !== '' && ($blockedHosts[$imgHost] ?? 0) < 3) {
            $scrapeHttp = 0;
            $prodImgUrl = cuelinks_extract_product_image_url($cleanDest, $title, $scrapeHttp);
            if ($prodImgUrl !== null) {
                if (!array_key_exists($prodImgUrl, $imgCache)) {
                    $imgCache[$prodImgUrl] = cuelinks_download_image($prodImgUrl, true, $cleanDest);
                }
                $localImage = $imgCache[$prodImgUrl];
            } elseif (in_array($scrapeHttp, [0, 403, 429], true)) {
                $blockedHosts[$imgHost] = (int) ($blockedHosts[$imgHost] ?? 0) + 1;
            }
        }
    }
    if ($localImage === null && is_http_url($directImgUrl) && !str_contains(strtolower($directImgUrl), 'placeholder')) {
        if (!array_key_exists('ns:' . $directImgUrl, $imgCache)) {
            $imgCache['ns:' . $directImgUrl] = cuelinks_download_image($directImgUrl, false, $cleanDest);
        }
        $localImage = $imgCache['ns:' . $directImgUrl];
    }
    if ($localImage === null && $campLogo !== '' && is_http_url($campLogo) && !str_contains(strtolower($campLogo), 'placeholder-campaign')) {
        if (!array_key_exists('camp:' . $campLogo, $imgCache)) {
            $imgCache['camp:' . $campLogo] = cuelinks_download_image($campLogo, false, $cleanDest);
        }
        $localImage = $imgCache['camp:' . $campLogo];
    }
    if ($localImage === null && $storeId !== null && $storeId > 0) {
        $stLogoStmt = $pdo->prepare('SELECT logo FROM stores WHERE id = ? LIMIT 1');
        $stLogoStmt->execute([$storeId]);
        $stLogoRel = trim((string) $stLogoStmt->fetchColumn());
        if ($stLogoRel !== '') {
            $localImage = cuelinks_clone_local_image_to_deal($stLogoRel);
        }
    }

    $feedSection = ($usRank !== null) ? 'hot' : 'new';
    $heat = ($usRank !== null && $usRank <= 15) ? 80 : (($usRank !== null) ? 72 : 58);

    // For amazon.com direct links when user has amazon_us_tag configured
    $finalUrl = $trackingUrl;
    $hostClean = strtolower((string) parse_url($cleanDest, PHP_URL_HOST));
    if (($hostClean === 'amazon.com' || str_ends_with($hostClean, '.amazon.com')) && trim(setting('amazon_us_tag')) !== '') {
        $finalUrl = make_affiliate_url($cleanDest, 'tag', null) ?: $trackingUrl;
    }

    try {
        $pdo->beginTransaction();
        $tmpSlug = 'pending-us-' . bin2hex(random_bytes(8));
        $ins = $pdo->prepare(
            "INSERT INTO deals
             (user_id, category_id, store_id, title, slug, url, price, mrp, coupon_code, image, description, status, feed_section, country, currency, heat, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'US', 'USD', ?, ?)"
        );
        $ins->execute([
            $authorId,
            $catId,
            $storeId,
            $title,
            $tmpSlug,
            $finalUrl,
            $price,
            $mrp,
            $coupon !== '' ? mb_substr($coupon, 0, 60, 'UTF-8') : null,
            $localImage,
            $desc !== '' ? mb_substr($desc, 0, 2000, 'UTF-8') : null,
            $status,
            $feedSection,
            $heat,
            $expiresAt,
        ]);

        $dealId = (int) $pdo->lastInsertId();
        $finalSlug = mb_substr(slugify($title), 0, 190, 'UTF-8') . '-' . $dealId;
        $pdo->prepare('UPDATE deals SET slug = ? WHERE id = ?')->execute([$finalSlug, $dealId]);

        if ($localImage !== null) {
            $pdo->prepare('INSERT INTO deal_images (deal_id, image_path, sort_order) VALUES (?, ?, 0)')
                ->execute([$dealId, $localImage]);
        }

        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('US Cuelinks insert failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Sync offers for a single US queue slot (Top 100 US Brand or Other US Brands Cuelinks Sweep).
 *
 * @return array{ok: bool, imported: int, brands_matched: string[], total: int, error: string}
 */
function us_sync_single_brand_slot(
    PDO $pdo,
    array $slot,
    int $batchLimit,
    array $usCampMap,
    ?array &$offersPoolCache,
    array &$imgCache,
    array &$blockedHosts
): array {
    $apiKey = cuelinks_get_api_key();
    $chId = cuelinks_get_channel_id();
    $authorId = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($authorId <= 0) {
        return ['ok' => false, 'imported' => 0, 'brands_matched' => [], 'total' => 0, 'error' => 'No active admin user found.'];
    }

    $candidates = [];
    if (($slot['slot_type'] ?? '') === 'us_other_sweep') {
        $pNum = max(1, (int) ($slot['sweep_page'] ?? 1));
        $qParams = ['page' => $pNum, 'per_page' => 50] + ($chId !== '' && ctype_digit($chId) ? ['channel_id' => $chId] : []);
        $res = cuelinks_api_call($apiKey, 'GET', 'offers?' . http_build_query($qParams), [], 10);
        if (!empty($res['ok']) && is_array($res['data'] ?? null)) {
            foreach ($res['data'] as $o) {
                if (is_array($o) && us_offer_is_strictly_us($o, $usCampMap)) {
                    $candidates[] = $o;
                }
            }
        }
    } else {
        $qTerm = trim((string) ($slot['query'] ?? ''));
        if ($qTerm !== '') {
            $qParams = ['page' => 1, 'per_page' => 40, 'q' => $qTerm] + ($chId !== '' && ctype_digit($chId) ? ['channel_id' => $chId] : []);
            $qRes = cuelinks_api_call($apiKey, 'GET', 'offers?' . http_build_query($qParams), [], 10);
            if (!empty($qRes['ok']) && is_array($qRes['data'] ?? null)) {
                foreach ($qRes['data'] as $o) {
                    if (!is_array($o) || !us_offer_is_strictly_us($o, $usCampMap)) {
                        continue;
                    }
                    $hay = ((string) ($o['campaign_name'] ?? '')) . ' ' . ((string) ($o['title'] ?? ''));
                    if (@preg_match('/' . $slot['regex'] . '/iu', $hay) === 1) {
                        $candidates[] = $o;
                    }
                }
            }
        }

        // Fallback search across cached latest offers pool if q= returned nothing
        if (empty($candidates)) {
            if ($offersPoolCache === null) {
                $offersPoolCache = [];
                for ($p = 1; $p <= 4; $p++) {
                    $pParams = ['page' => $p, 'per_page' => 50] + ($chId !== '' && ctype_digit($chId) ? ['channel_id' => $chId] : []);
                    $pRes = cuelinks_api_call($apiKey, 'GET', 'offers?' . http_build_query($pParams), [], 10);
                    if (empty($pRes['ok']) || empty($pRes['data'])) {
                        break;
                    }
                    foreach ($pRes['data'] as $po) {
                        if (is_array($po) && us_offer_is_strictly_us($po, $usCampMap)) {
                            $offersPoolCache[] = $po;
                        }
                    }
                }
            }
            foreach ($offersPoolCache as $o) {
                $hay = ((string) ($o['campaign_name'] ?? '')) . ' ' . ((string) ($o['title'] ?? ''));
                if (@preg_match('/' . $slot['regex'] . '/iu', $hay) === 1) {
                    $candidates[] = $o;
                }
            }
        }
    }

    $imported = 0;
    $brandsMatched = [];
    foreach ($candidates as $offer) {
        if ($imported >= $batchLimit) {
            break;
        }
        if (us_import_cuelinks_offer($pdo, $offer, $usCampMap, $authorId, 'approved', $imgCache, $blockedHosts)) {
            $imported++;
            $cname = trim((string) ($offer['campaign_name'] ?? $slot['label']));
            if ($cname !== '' && !in_array($cname, $brandsMatched, true)) {
                $brandsMatched[] = $cname;
            }
        }
    }

    return [
        'ok'             => true,
        'imported'       => $imported,
        'brands_matched' => $brandsMatched,
        'total'          => count($candidates),
        'error'          => '',
    ];
}

/**
 * 8-Minute × 5-Brand US Brand Rotation Autopilot (Cuelinks US ONLY, zero 9to5toys, zero Telegram).
 *
 * @return array{ok: bool, skipped?: bool, reason?: string, brand?: string, brands?: string[], brands_count?: int, slot?: int, total_slots?: int, imported?: int, rss_imported?: int, cuelinks_imported?: int, checked?: int, error?: string}
 */
function us_deals_run_rotation_sync(PDO $pdo, bool $force = false): array
{
    if (!$force && setting('us_auto_enabled', '1') !== '1') {
        return ['ok' => true, 'skipped' => true, 'reason' => 'disabled'];
    }
    $apiKey = cuelinks_get_api_key();
    if ($apiKey === '') {
        return ['ok' => false, 'skipped' => true, 'reason' => 'no_api_key', 'error' => 'Cuelinks API Key is not configured.'];
    }

    $queue = us_rotation_brands_queue();
    $totalSlots = count($queue);
    if ($totalSlots === 0) {
        return ['ok' => false, 'skipped' => true, 'reason' => 'empty_queue', 'error' => 'Empty US brand queue.'];
    }

    $today = date('Y-m-d');
    $now = time();
    $lastDate = trim(setting('us_rot_date', ''));
    $lastRun = (int) setting('us_rot_last_run', '0');
    $curIdx = (int) setting('us_rot_index', '0');

    if ($lastDate !== $today) {
        $curIdx = 0;
    }
    $curIdx = (($curIdx % $totalSlots) + $totalSlots) % $totalSlots;

    // 8-minute interval enforcement (460s allows small cron jitter on */8 schedules)
    if (!$force && $lastDate === $today && ($now - $lastRun) < 460) {
        return [
            'ok'      => true,
            'skipped' => true,
            'reason'  => 'cooldown',
            'brand'   => setting('us_rot_last_brand', ''),
        ];
    }

    $upsertSetting = $pdo->prepare(
        'INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
    );
    $pdo->prepare("INSERT IGNORE INTO settings (`key`, `value`) VALUES ('us_rot_lock_until', '0')")->execute();
    $lockStmt = $pdo->prepare(
        "UPDATE settings SET `value` = ? WHERE `key` = 'us_rot_lock_until' AND CAST(`value` AS UNSIGNED) < ?"
    );
    $lockStmt->execute([(string) ($now + 120), (string) $now]);
    if ($lockStmt->rowCount() === 0) {
        return ['ok' => true, 'skipped' => true, 'reason' => 'locked'];
    }

    @set_time_limit(120);
    $brandsTargetRaw = trim(setting('us_rot_brands_per_tick', '5'));
    $brandsTarget = ctype_digit($brandsTargetRaw) ? max(1, min(10, (int) $brandsTargetRaw)) : 5;
    $batchLimRaw = trim(setting('us_rot_batch_limit', '2'));
    $batchLim = ctype_digit($batchLimRaw) ? max(1, min(10, (int) $batchLimRaw)) : 2;
    $maxLookahead = min(28, $totalSlots);

    $usCampMap = us_cuelinks_us_campaigns_map($apiKey);
    $offersPoolCache = null;
    $imgCache = [];
    $blockedHosts = [];
    $syncedBrands = [];
    $totalImported = 0;
    $checkedSlots = 0;
    $lastTriedIdx = $curIdx;
    $maxIdBefore = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM deals')->fetchColumn();
    $startedAt = microtime(true);

    try {
        for ($attempt = 0; $attempt < $maxLookahead; $attempt++) {
            if ($attempt >= $brandsTarget && (microtime(true) - $startedAt) >= 40.0) {
                break;
            }
            $tryIdx = ($curIdx + $attempt) % $totalSlots;
            $slot = $queue[$tryIdx];
            $checkedSlots++;
            $lastTriedIdx = $tryIdx;

            $slotRes = us_sync_single_brand_slot(
                $pdo,
                $slot,
                $batchLim,
                $usCampMap,
                $offersPoolCache,
                $imgCache,
                $blockedHosts
            );

            $imp = (int) ($slotRes['imported'] ?? 0);
            if ($imp > 0) {
                $totalImported += $imp;
                if ($slot['slot_type'] === 'us_other_sweep' && !empty($slotRes['brands_matched'])) {
                    foreach ($slotRes['brands_matched'] as $bm) {
                        if (!in_array($bm, $syncedBrands, true)) {
                            $syncedBrands[] = $bm;
                        }
                    }
                } elseif (!in_array($slot['label'], $syncedBrands, true)) {
                    $syncedBrands[] = $slot['label'];
                }
                if (count($syncedBrands) >= $brandsTarget) {
                    break;
                }
            }
        }

        // If Top-Brand direct slots yielded fewer than 5 brands, sweep remaining live US Cuelinks pages
        // so US shoppers keep receiving fresh deals across approved US campaigns every 8-minute cycle
        if (count($syncedBrands) < $brandsTarget && !empty($usCampMap)) {
            $chId = cuelinks_get_channel_id();
            $authorId = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
            $sweepOffset = (int) setting('us_sweep_page_cursor', '1');
            $sweepOffset = max(1, min(21, $sweepOffset));
            for ($sp = 0; $sp < 6 && count($syncedBrands) < $brandsTarget; $sp++) {
                $curPage = (($sweepOffset - 1 + $sp) % 21) + 1;
                $qParams = ['page' => $curPage, 'per_page' => 50] + ($chId !== '' && ctype_digit($chId) ? ['channel_id' => $chId] : []);
                $pRes = cuelinks_api_call($apiKey, 'GET', 'offers?' . http_build_query($qParams), [], 10);
                if (empty($pRes['ok']) || empty($pRes['data'])) {
                    continue;
                }
                foreach ($pRes['data'] as $o) {
                    if (count($syncedBrands) >= $brandsTarget) {
                        break;
                    }
                    if (!is_array($o) || !us_offer_is_strictly_us($o, $usCampMap)) {
                        continue;
                    }
                    $cn = trim((string) ($o['campaign_name'] ?? 'US Brand'));
                    if ($authorId > 0 && us_import_cuelinks_offer($pdo, $o, $usCampMap, $authorId, 'approved', $imgCache, $blockedHosts)) {
                        $totalImported++;
                        if ($cn !== '' && !in_array($cn, $syncedBrands, true)) {
                            $syncedBrands[] = $cn;
                        }
                    }
                }
            }
            $nextSweep = ($sweepOffset % 21) + 1;
            $upsertSetting->execute(['us_sweep_page_cursor', (string) $nextSweep]);
        }

        $nextIdx = ($lastTriedIdx + 1) % $totalSlots;
        $brandsText = !empty($syncedBrands) ? implode(', ', array_slice($syncedBrands, 0, 5)) : $queue[$lastTriedIdx]['label'];
        $summary = sprintf(
            '%s | %s: +%d US deal(s) (%d brands checked, no Telegram)',
            date('d M h:i A'),
            $brandsText,
            $totalImported,
            $checkedSlots
        );

        $upsertSetting->execute(['us_rot_date', $today]);
        $upsertSetting->execute(['us_rot_index', (string) $nextIdx]);
        $upsertSetting->execute(['us_rot_last_run', (string) time()]);
        $upsertSetting->execute(['us_rot_last_brand', mb_substr($brandsText, 0, 240, 'UTF-8')]);
        $upsertSetting->execute(['us_rot_last_summary', mb_substr($summary, 0, 250, 'UTF-8')]);
        $upsertSetting->execute(['us_rot_lock_until', '0']);
        setting_reset_cache();

        if ($totalImported > 0 && function_exists('seo_indexnow_ping_deals')) {
            $newStmt = $pdo->prepare("SELECT id FROM deals WHERE id > ? AND country = 'US' AND status = 'approved' ORDER BY id ASC LIMIT 50");
            $newStmt->execute([$maxIdBefore]);
            $newIds = array_map('intval', $newStmt->fetchAll(PDO::FETCH_COLUMN));
            if (!empty($newIds)) {
                seo_indexnow_ping_deals($pdo, $newIds);
            }
        }

        return [
            'ok'                => true,
            'skipped'           => false,
            'brand'             => $brandsText,
            'brands'            => $syncedBrands,
            'brands_count'      => count($syncedBrands),
            'slot'              => $lastTriedIdx + 1,
            'total_slots'       => $totalSlots,
            'imported'          => $totalImported,
            'rss_imported'      => 0,
            'cuelinks_imported' => $totalImported,
            'checked'           => $checkedSlots,
            'error'             => '',
        ];
    } catch (Throwable $e) {
        $upsertSetting->execute(['us_rot_lock_until', '0']);
        setting_reset_cache();
        error_log('US 8-min brand rotation sync failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Compatibility alias calling the 8-minute 5-brand US rotation runner.
 */
function us_deals_run_sync(PDO $pdo, bool $force = false): array
{
    return us_deals_run_rotation_sync($pdo, $force);
}

/**
 * Non-blocking zero-touch fallback: if Hostinger LiteSpeed/FPM flush exists and >=8 min elapsed since
 * the last US brand rotation tick, flush HTTP response and sync 5 US brands in background.
 */
function us_maybe_schedule_background_rotation(PDO $pdo): void
{
    if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    $scriptPath = str_replace('\\', '/', (string) ($_SERVER['PHP_SELF'] ?? ''));
    if (str_contains($scriptPath, '/admin/') || str_ends_with($scriptPath, '/us-sync.php') || str_ends_with($scriptPath, '/auto-sync.php')) {
        return;
    }
    if (setting('us_auto_enabled', '1') !== '1' || cuelinks_get_api_key() === '') {
        return;
    }
    $canFlush = function_exists('litespeed_finish_request') || function_exists('fastcgi_finish_request');
    if (!$canFlush) {
        return;
    }

    $today = date('Y-m-d');
    $lastDate = trim(setting('us_rot_date', ''));
    $lastRun = (int) setting('us_rot_last_run', '0');
    if ($lastDate === $today && (time() - $lastRun) < 460) {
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
        us_deals_run_rotation_sync($pdo, false);
    });
}
