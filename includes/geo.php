<?php
/**
 * Multi-region Geo-Location, Currency & URL Routing Helper for OfferDime (IN / US).
 * Supports Cloudflare HTTP_CF_IPCOUNTRY, cached IP lookup fallback, session/cookie persistence,
 * clean /us/ routing, SEO crawler/AI-bot exemption, and USD ($) / INR (₹) formatting.
 */

/**
 * Normalize any region code into a supported OfferDime market ('IN' or 'US').
 */
function geo_normalize_country(?string $code): string
{
    $c = strtoupper(trim((string) $code));
    return $c === 'US' ? 'US' : 'IN';
}

/**
 * Resolve default currency code for a country ('USD' for US, 'INR' for IN).
 */
function geo_currency_for_country(?string $country): string
{
    return geo_normalize_country($country) === 'US' ? 'USD' : 'INR';
}

/**
 * Return currency symbol (plain UTF-8 or safe HTML entity).
 */
function geo_currency_symbol(string $currency = 'INR', bool $htmlEntity = false): string
{
    if (strtoupper(trim($currency)) === 'USD') {
        return '$';
    }
    return $htmlEntity ? '&#8377;' : '₹';
}

/**
 * Detect search engine and AI answer crawlers so bots are never auto-redirected by geo IP.
 */
function geo_is_search_or_ai_bot(?string $userAgent = null): bool
{
    $ua = strtolower(trim((string) ($userAgent ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''))));
    if ($ua === '') {
        return true;
    }

    foreach ([
        'googlebot', 'googleother', 'google-inspectiontool', 'adsbot-google', 'mediapartners-google',
        'bingbot', 'bingpreview', 'msnbot', 'slurp', 'duckduckbot', 'duckduckgo', 'baiduspider',
        'yandexbot', 'applebot', 'oai-searchbot', 'oai-', 'chatgpt-user', 'gptbot', 'perplexitybot',
        'claudebot', 'anthropic-ai', 'cohere-ai', 'mistral', 'ccbot', 'diffbot', 'youbot',
        'bytespider', 'petalbot', 'amazonbot', 'isitagentready', 'lighthouse', 'pagespeed',
        'meta-externalagent', 'facebookexternalhit', 'twitterbot',
        'telegrambot', 'whatsapp', 'linkedinbot', 'pinterest', 'ahrefsbot',
        'semrushbot', 'screaming frog', 'uptimerobot',
        'curl/', 'wget/', 'undici', 'node-fetch', 'axios/', 'got/', 'python-requests', 'httpx', 'go-http-client',
    ] as $sig) {
        if (str_contains($ua, $sig)) {
            return true;
        }
    }

    return false;
}

/**
 * Check whether the current HTTP request targets a /us/... clean route or ?geo=US rewrite.
 */
function geo_is_us_route(): bool
{
    if (strtoupper(trim((string) ($_GET['geo'] ?? ''))) === 'US') {
        return true;
    }

    $reqPath = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
    $base = function_exists('base_path') ? base_path() : '';
    if ($base !== '' && str_starts_with($reqPath, $base)) {
        $reqPath = substr($reqPath, strlen($base)) ?: '/';
    }

    return preg_match('#^/us(/|$)#i', $reqPath) === 1;
}

/**
 * Persist explicit user country preference into session + 30-day HTTP cookie.
 */
function geo_persist_country_cookie(string $country): void
{
    $norm = geo_normalize_country($country);
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['user_country'] = $norm;
    }
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        $isHttps = (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
            || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
        );
        setcookie('od_country', $norm, [
            'expires'  => time() + (86400 * 30),
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps && defined('APP_ENV') && in_array(APP_ENV, ['live', 'production'], true),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE['od_country'] = $norm;
}

/**
 * Resolve real public client IP behind Hostinger / Cloudflare proxies.
 */
function geo_client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_TRUE_CLIENT_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
        $raw = trim((string) ($_SERVER[$key] ?? ''));
        if ($raw === '') {
            continue;
        }
        $candidates = ($key === 'HTTP_X_FORWARDED_FOR') ? explode(',', $raw) : [$raw];
        foreach ($candidates as $cand) {
            $ip = trim($cand);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                return $ip;
            }
        }
    }
    return trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
}

/**
 * Detect visitor market: 'IN' strictly for India IPs, 'US' (USA Deals tab) for all countries outside India.
 */
function geo_detect_ip_country(): string
{
    // 1. Cloudflare / CDN / GeoIP country headers (zero latency)
    foreach ([
        'HTTP_CF_IPCOUNTRY',
        'HTTP_X_COUNTRY_CODE',
        'GEOIP_COUNTRY_CODE',
        'HTTP_GEOIP_COUNTRY_CODE',
        'HTTP_X_VERCEL_IP_COUNTRY',
        'HTTP_X_APPENGINE_COUNTRY',
    ] as $hdr) {
        if (!empty($_SERVER[$hdr])) {
            $hc = strtoupper(trim((string) $_SERVER[$hdr]));
            if (preg_match('/^[A-Z]{2}$/', $hc) === 1 && !in_array($hc, ['XX', 'T1'], true)) {
                return $hc === 'IN' ? 'IN' : 'US';
            }
        }
    }

    // 2. Session cache keyed to current client IP
    $ip = geo_client_ip();
    if (
        !empty($_SESSION['geo_detected_country'])
        && in_array($_SESSION['geo_detected_country'], ['IN', 'US'], true)
        && ($_SESSION['geo_detected_ip'] ?? '') === $ip
    ) {
        return (string) $_SESSION['geo_detected_country'];
    }

    // 3. Fallback IP geolocation for public IPs (strict 1.5s timeout)
    if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'GET',
                'timeout' => 1.5,
                'header'  => "User-Agent: OfferDimeGeo/1.0\r\n",
            ],
        ]);

        $raw = @file_get_contents('http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode', false, $ctx);
        if (is_string($raw) && $raw !== '') {
            $data = json_decode($raw, true);
            $cc = strtoupper(trim((string) ($data['countryCode'] ?? '')));
            if (preg_match('/^[A-Z]{2}$/', $cc) === 1) {
                $detected = $cc === 'IN' ? 'IN' : 'US';
                $_SESSION['geo_detected_country'] = $detected;
                $_SESSION['geo_detected_ip'] = $ip;
                return $detected;
            }
        }

        $raw2 = @file_get_contents('https://ipwho.is/' . rawurlencode($ip) . '?fields=success,country_code', false, $ctx);
        if (is_string($raw2) && $raw2 !== '') {
            $data2 = json_decode($raw2, true);
            $cc2 = strtoupper(trim((string) ($data2['country_code'] ?? '')));
            if (!empty($data2['success']) && preg_match('/^[A-Z]{2}$/', $cc2) === 1) {
                $detected = $cc2 === 'IN' ? 'IN' : 'US';
                $_SESSION['geo_detected_country'] = $detected;
                $_SESSION['geo_detected_ip'] = $ip;
                return $detected;
            }
        }
    }

    return 'IN';
}

/**
 * Handle manual ?country=US or ?country=IN switch query cleanly in bootstrap.
 */
function geo_handle_country_switch(): void
{
    if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        return;
    }
    if (!isset($_GET['country'])) {
        return;
    }

    $req = strtoupper(trim((string) $_GET['country']));
    if (in_array($req, ['IN', 'US'], true)) {
        geo_persist_country_cookie($req);
    }
}

/**
 * Determine active region ('IN' or 'US') for the current request (compatibility alias: get_user_country).
 */
function geo_active_country(): string
{
    if (isset($_GET['country'])) {
        $req = strtoupper(trim((string) $_GET['country']));
        if (in_array($req, ['IN', 'US'], true)) {
            return $req;
        }
    }

    if (geo_is_us_route()) {
        return 'US';
    }

    if (!empty($_SESSION['user_country']) && in_array($_SESSION['user_country'], ['IN', 'US'], true)) {
        return (string) $_SESSION['user_country'];
    }
    if (!empty($_COOKIE['od_country']) && in_array(strtoupper((string) $_COOKIE['od_country']), ['IN', 'US'], true)) {
        $ck = strtoupper((string) $_COOKIE['od_country']);
        $_SESSION['user_country'] = $ck;
        return $ck;
    }

    return geo_detect_ip_country();
}

/**
 * Compatibility wrapper matching get_user_country().
 */
function get_user_country(): string
{
    return geo_active_country();
}

/**
 * Auto-route human visitors based on Geo-Location:
 * - Any visitor outside India (country != IN) landing on India browse pages redirects cleanly to /us/...
 * - Any visitor inside India landing on /us/ without manual US preference redirects cleanly to /...
 * Search/AI bots & OAuth/auth parameters are never redirected so both markets index and authenticate cleanly.
 */
function geo_maybe_redirect_homepage_to_us(): void
{
    if (PHP_SAPI === 'cli' || strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
        return;
    }
    if (setting('us_auto_redirect', '1') !== '1') {
        return;
    }
    if (isset($_GET['country']) || geo_is_search_or_ai_bot() || (function_exists('seo_wants_markdown') && seo_wants_markdown())) {
        return;
    }

    // Never hijack auth/login flows or Google OAuth callbacks
    foreach (['auth', 'next', 'code', 'state'] as $qKey) {
        if (isset($_GET[$qKey]) && (string) $_GET[$qKey] !== '') {
            return;
        }
    }

    $reqUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $reqPath = (string) (parse_url($reqUri, PHP_URL_PATH) ?? '/');
    $base = function_exists('base_path') ? base_path() : '';
    if ($base !== '' && str_starts_with($reqPath, $base)) {
        $reqPath = substr($reqPath, strlen($base)) ?: '/';
    }

    $manualPref = strtoupper(trim((string) ($_COOKIE['od_country'] ?? ($_SESSION['user_country'] ?? ''))));
    $isUsPath = geo_is_us_route();
    $detected = in_array($manualPref, ['IN', 'US'], true) ? $manualPref : geo_detect_ip_country();

    // Preserve safe query params (dropping internal geo/rewrite params)
    $rawQuery = (string) (parse_url($reqUri, PHP_URL_QUERY) ?? '');
    $qParams = [];
    if ($rawQuery !== '') {
        parse_str($rawQuery, $qParams);
        unset($qParams['geo'], $qParams['country']);
    }
    $qs = !empty($qParams) ? ('?' . http_build_query($qParams)) : '';

    // 1. Visitor outside India (or manually set to US) opening India browse URL -> redirect to /us/...
    if ($detected === 'US' && !$isUsPath && $manualPref !== 'IN') {
        $rel = ltrim($reqPath, '/');
        if ($rel === 'index.php') {
            $rel = '';
        } elseif ($rel === 'category.php') {
            $rel = !empty($_GET['slug']) ? ('category/' . rawurlencode((string) $_GET['slug'])) : 'category';
            unset($qParams['slug']);
            $qs = !empty($qParams) ? ('?' . http_build_query($qParams)) : '';
        } elseif ($rel === 'store.php') {
            if (!empty($_GET['slug'])) {
                return;
            }
            $rel = 'store';
        } elseif ($rel === 'search.php') {
            $rel = 'search';
        } elseif (preg_match('#^store/.+#i', $rel) === 1) {
            // Specific India store page remains viewable without forcing 0-result US redirect
            return;
        }

        if (!headers_sent()) {
            header('Vary: CF-IPCountry, Cookie');
            header('Location: ' . url($rel === '' ? 'us/' : ('us/' . $rel)) . $qs, true, 302);
        }
        exit;
    }

    // 2. Visitor inside India without manual US toggle opening /us/ -> keep on India region
    if ($detected === 'IN' && $isUsPath && $manualPref !== 'US') {
        $reqHostOnly = strtolower((string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        if (function_exists('is_local_or_ip_host') && is_local_or_ip_host($reqHostOnly)) {
            return;
        }
        $inRel = ltrim((string) preg_replace('#^/us/?#i', '', $reqPath), '/');
        if (!headers_sent()) {
            header('Vary: CF-IPCountry, Cookie');
            header('Location: ' . url($inRel) . $qs, true, 302);
        }
        exit;
    }
}

/**
 * Build a region-aware URL (/us/<path> for US, /<path> for India).
 */
function geo_region_url(string $path = '', ?string $country = null): string
{
    $c = $country !== null ? geo_normalize_country($country) : geo_active_country();
    $clean = ltrim($path, '/');
    if ($c === 'US') {
        return $clean === '' ? url('us/') : url('us/' . $clean);
    }
    return url($clean);
}

/**
 * Build header switcher destination preserving category/store context when valid.
 */
function geo_switch_target_url(string $targetCountry): string
{
    $target = geo_normalize_country($targetCountry);
    $script = basename((string) ($_SERVER['PHP_SELF'] ?? 'index.php'));
    $slug = trim((string) ($_GET['slug'] ?? ''));

    if ($script === 'category.php' && $slug !== '') {
        return geo_region_url('category/' . rawurlencode($slug), $target) . '?country=' . $target;
    }
    if ($script === 'store.php' && $slug !== '') {
        // Note: on store page, India-only stores might be empty on US; switch to clean store list or same store
        return geo_region_url('', $target) . '?country=' . $target;
    }
    if ($script === 'search.php') {
        return geo_region_url('search', $target) . '?country=' . $target;
    }

    return ($target === 'US' ? url('us/') : url('')) . '?country=' . $target;
}

/**
 * Format numeric deal price cleanly with INR (₹) or USD ($).
 */
function format_deal_price($amount, string $currency = 'INR', bool $htmlEntity = false): string
{
    if ($amount === null || $amount === '') {
        return '';
    }
    $num = (float) $amount;
    $cur = strtoupper(trim($currency)) === 'USD' ? 'USD' : 'INR';
    $sym = geo_currency_symbol($cur, $htmlEntity);
    if ($cur === 'USD') {
        $formatted = abs($num - round($num)) < 0.005
            ? number_format($num, 0, '.', ',')
            : number_format($num, 2, '.', ',');
        return $sym . $formatted;
    }

    $formatted = abs($num - round($num)) < 0.005
        ? number_format($num, 0, '.', ',')
        : number_format($num, 2, '.', ',');
    return $sym . $formatted;
}

/**
 * Complete Top 100 US Brands catalog (#1 to #100) organized across 8 major retail & DTC verticals.
 * Mirrors the Top 100 Indian Brands architecture for /us/ Top Brand prioritization, /us/store directory,
 * and 8-minute 5-brand autopilot rotation.
 *
 * @return array<int, array{rank: int, name: string, slug: string, domain: string, group: string, slugs: string[], domains: string[], regex: string, affiliate_type: string}>
 */
function us_top_brands_catalog(): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }

    $defs = [
        // 1. Mega US Marketplaces & Department Stores (1-15)
        [1,  'Amazon US',           'amazon-us',      'amazon.com',          'Mega US Marketplaces', ['amazon-us'],                 ['amazon.com', 'smile.amazon.com'], '\bamazon(?:\.com|\s+us)?\b', 'tag'],
        [2,  'Walmart',             'walmart',        'walmart.com',         'Mega US Marketplaces', ['walmart', 'walmart-us'],     ['walmart.com'], '\bwalmart\b', 'none'],
        [3,  'Target',              'target',         'target.com',          'Mega US Marketplaces', ['target', 'target-us'],       ['target.com'], '\btarget\b', 'none'],
        [4,  'Best Buy',            'best-buy',       'bestbuy.com',         'Mega US Marketplaces', ['best-buy', 'bestbuy'],       ['bestbuy.com'], '\bbest\s*buy\b', 'none'],
        [5,  'Costco',              'costco',         'costco.com',          'Mega US Marketplaces', ['costco'],                    ['costco.com'], '\bcostco\b', 'none'],
        [6,  'eBay US',             'ebay',           'ebay.com',            'Mega US Marketplaces', ['ebay', 'ebay-us'],           ['ebay.com'], '\bebay\b', 'none'],
        [7,  "Macy's",              'macys',          'macys.com',           'Mega US Marketplaces', ['macys'],                     ['macys.com'], "\bmacy'?s\b", 'none'],
        [8,  "Kohl's",              'kohls',          'kohls.com',           'Mega US Marketplaces', ['kohls'],                     ['kohls.com'], "\bkohl'?s\b", 'none'],
        [9,  'JCPenney',            'jcpenney',       'jcpenney.com',        'Mega US Marketplaces', ['jcpenney'],                  ['jcpenney.com'], '\bjcpenney\b', 'none'],
        [10, 'Nordstrom',           'nordstrom',      'nordstrom.com',       'Mega US Marketplaces', ['nordstrom'],                 ['nordstrom.com'], '\bnordstrom(?!\s+rack)\b', 'none'],
        [11, 'Nordstrom Rack',      'nordstrom-rack', 'nordstromrack.com',   'Mega US Marketplaces', ['nordstrom-rack'],            ['nordstromrack.com'], '\bnordstrom\s*rack\b', 'none'],
        [12, "Bloomingdale's",      'bloomingdales',  'bloomingdales.com',   'Mega US Marketplaces', ['bloomingdales'],             ['bloomingdales.com'], "\bbloomingdale'?s\b", 'none'],
        [13, "Sam's Club",          'sams-club',      'samsclub.com',        'Mega US Marketplaces', ['sams-club', 'samsclub'],     ['samsclub.com'], "\bsam'?s\s*club\b", 'none'],
        [14, 'QVC',                 'qvc',            'qvc.com',             'Mega US Marketplaces', ['qvc'],                       ['qvc.com'], '\bqvc\b', 'none'],
        [15, 'HSN',                 'hsn',            'hsn.com',             'Mega US Marketplaces', ['hsn'],                       ['hsn.com'], '\bhsn\b', 'none'],

        // 2. US Tech, Electronics & PC Hardware (16-30)
        [16, 'Apple Store US',      'apple-us',       'apple.com',           'US Tech & Electronics', ['apple-us', 'apple'],        ['apple.com'], '\bapple\b', 'none'],
        [17, 'Samsung US',          'samsung-us',     'samsung.com',         'US Tech & Electronics', ['samsung-us'],               ['samsung.com'], '\bsamsung\b', 'none'],
        [18, 'Dell US',             'dell-us',        'dell.com',            'US Tech & Electronics', ['dell-us'],                  ['dell.com'], '\bdell\b', 'cuelinks'],
        [19, 'HP US',               'hp-us',          'hp.com',              'US Tech & Electronics', ['hp-us'],                    ['hp.com'], '\bhp(?:\s+us|\s+store|\s+laptop|\s+pavilion|\s+envy|\s+omen)?\b', 'cuelinks'],
        [20, 'Lenovo US',           'lenovo-us',      'lenovo.com',          'US Tech & Electronics', ['lenovo-us'],                ['lenovo.com'], '\blenovo\b', 'cuelinks'],
        [21, 'Newegg',              'newegg',         'newegg.com',          'US Tech & Electronics', ['newegg'],                   ['newegg.com'], '\bnewegg\b', 'none'],
        [22, 'B&H Photo Video',     'bh-photo',       'bhphotovideo.com',    'US Tech & Electronics', ['bh-photo', 'bhphotovideo'], ['bhphotovideo.com'], '\bb\s*&?\s*h\s*(?:photo|video)?\b', 'none'],
        [23, 'Adorama',             'adorama',        'adorama.com',         'US Tech & Electronics', ['adorama'],                  ['adorama.com'], '\badorama\b', 'none'],
        [24, 'Microsoft Store US',  'microsoft-us',   'microsoft.com',       'US Tech & Electronics', ['microsoft-us', 'microsoft'],['microsoft.com'], '\bmicrosoft\b', 'cuelinks'],
        [25, 'Dyson US',            'dyson-us',       'dyson.com',           'US Tech & Electronics', ['dyson-us'],                 ['dyson.com'], '\bdyson\b', 'cuelinks'],
        [26, 'Bose US',             'bose-us',        'bose.com',            'US Tech & Electronics', ['bose-us', 'bose'],          ['bose.com'], '\bbose\b', 'cuelinks'],
        [27, 'JBL US',              'jbl-us',         'jbl.com',             'US Tech & Electronics', ['jbl-us'],                   ['jbl.com'], '\bjbl\b', 'cuelinks'],
        [28, 'Anker US',            'anker-us',       'anker.com',           'US Tech & Electronics', ['anker-us', 'anker'],        ['anker.com'], '\banker\b', 'cuelinks'],
        [29, 'Logitech US',         'logitech-us',    'logitech.com',        'US Tech & Electronics', ['logitech-us', 'logitech'],  ['logitech.com'], '\blogitech\b', 'cuelinks'],
        [30, 'Razer US',            'razer-us',       'razer.com',           'US Tech & Electronics', ['razer-us', 'razer'],        ['razer.com'], '\brazer\b', 'cuelinks'],

        // 3. US Footwear & Sportswear (31-45)
        [31, 'Nike US',             'nike-us',             'nike.com',               'US Footwear & Sportswear', ['nike-us'],                        ['nike.com'], '\bnike\b', 'none'],
        [32, 'Adidas US',           'adidas-us',           'adidas.com',             'US Footwear & Sportswear', ['adidas-us'],                      ['adidas.com'], '\badidas\b', 'cuelinks'],
        [33, 'Reebok US',           'reebok-us',           'reebok.com',             'US Footwear & Sportswear', ['reebok-us', 'reebok'],            ['reebok.com'], '\breebok\b', 'cuelinks'],
        [34, 'Puma US',             'puma-us',             'us.puma.com',            'US Footwear & Sportswear', ['puma-us'],                        ['us.puma.com', 'puma.com'], '\bpuma\b', 'cuelinks'],
        [35, 'Under Armour',        'under-armour',        'underarmour.com',        'US Footwear & Sportswear', ['under-armour', 'underarmour'],    ['underarmour.com'], '\bunder\s*armour\b', 'cuelinks'],
        [36, 'New Balance',         'new-balance',         'newbalance.com',         'US Footwear & Sportswear', ['new-balance', 'newbalance'],      ['newbalance.com'], '\bnew\s*balance\b', 'cuelinks'],
        [37, 'Skechers US',         'skechers-us',         'skechers.com',           'US Footwear & Sportswear', ['skechers-us', 'skechers'],        ['skechers.com'], '\bskechers\b', 'cuelinks'],
        [38, 'Foot Locker',         'foot-locker',         'footlocker.com',         'US Footwear & Sportswear', ['foot-locker', 'footlocker'],      ['footlocker.com'], '\bfoot\s*locker\b', 'cuelinks'],
        [39, 'Finish Line',         'finish-line',         'finishline.com',         'US Footwear & Sportswear', ['finish-line', 'finishline'],      ['finishline.com'], '\bfinish\s*line\b', 'cuelinks'],
        [40, 'Champs Sports',       'champs-sports',       'champssports.com',       'US Footwear & Sportswear', ['champs-sports', 'champssports'],  ['champssports.com'], '\bchamps\s*sports\b', 'cuelinks'],
        [41, "Dick's Sporting Goods",'dicks-sporting-goods','dickssportinggoods.com','US Footwear & Sportswear', ['dicks-sporting-goods'],          ['dickssportinggoods.com'], "\bdick'?s\s*sporting\b", 'cuelinks'],
        [42, 'REI',                 'rei',                 'rei.com',                'US Footwear & Sportswear', ['rei'],                            ['rei.com'], '\brei(?:\s+co-op)?\b', 'cuelinks'],
        [43, 'Crocs US',            'crocs-us',            'crocs.com',              'US Footwear & Sportswear', ['crocs-us', 'crocs'],              ['crocs.com'], '\bcrocs\b', 'cuelinks'],
        [44, 'Converse US',         'converse-us',         'converse.com',           'US Footwear & Sportswear', ['converse-us', 'converse'],        ['converse.com'], '\bconverse\b', 'cuelinks'],
        [45, 'Vans US',             'vans-us',             'vans.com',               'US Footwear & Sportswear', ['vans-us', 'vans'],                ['vans.com'], '\bvans\b', 'cuelinks'],

        // 4. US Fashion, Apparel & Accessories (46-62)
        [46, 'Gap',                 'gap',                 'gap.com',                'US Fashion & Apparel', ['gap'],                              ['gap.com'], '\bgap\b', 'cuelinks'],
        [47, 'Old Navy',            'old-navy',            'oldnavy.gap.com',        'US Fashion & Apparel', ['old-navy', 'oldnavy'],              ['oldnavy.gap.com', 'oldnavy.com'], '\bold\s*navy\b', 'cuelinks'],
        [48, 'Banana Republic',     'banana-republic',     'bananarepublic.gap.com', 'US Fashion & Apparel', ['banana-republic', 'bananarepublic'],['bananarepublic.gap.com', 'bananarepublic.com'], '\bbanana\s*republic\b', 'cuelinks'],
        [49, "Levi's US",           'levis-us',            'levi.com',               'US Fashion & Apparel', ['levis-us'],                         ['levi.com'], "\blevi'?s\b", 'cuelinks'],
        [50, 'American Eagle',      'american-eagle',      'ae.com',                 'US Fashion & Apparel', ['american-eagle', 'ae'],             ['ae.com'], '\bamerican\s*eagle\b', 'cuelinks'],
        [51, 'Abercrombie & Fitch', 'abercrombie',         'abercrombie.com',        'US Fashion & Apparel', ['abercrombie', 'abercrombie-fitch'], ['abercrombie.com'], '\babercrombie\b', 'cuelinks'],
        [52, 'Hollister',           'hollister',           'hollisterco.com',        'US Fashion & Apparel', ['hollister'],                        ['hollisterco.com'], '\bhollister\b', 'cuelinks'],
        [53, 'H&M US',              'hm-us',               'hm.com',                 'US Fashion & Apparel', ['hm-us'],                            ['hm.com', 'www2.hm.com'], '\bh\s*&\s*m\b', 'cuelinks'],
        [54, 'Zara US',             'zara-us',             'zara.com',               'US Fashion & Apparel', ['zara-us', 'zara'],                  ['zara.com'], '\bzara\b', 'cuelinks'],
        [55, 'Uniqlo US',           'uniqlo-us',           'uniqlo.com',             'US Fashion & Apparel', ['uniqlo-us', 'uniqlo'],              ['uniqlo.com'], '\buniqlo\b', 'cuelinks'],
        [56, "Victoria's Secret",   'victorias-secret',    'victoriassecret.com',    'US Fashion & Apparel', ['victorias-secret'],                 ['victoriassecret.com'], "\bvictoria'?s\s*secret\b", 'cuelinks'],
        [57, 'Coach',               'coach',               'coach.com',              'US Fashion & Apparel', ['coach'],                            ['coach.com'], '\bcoach\b', 'cuelinks'],
        [58, 'Michael Kors',        'michael-kors',        'michaelkors.com',        'US Fashion & Apparel', ['michael-kors', 'michaelkors'],      ['michaelkors.com'], '\bmichael\s*kors\b', 'cuelinks'],
        [59, 'Kate Spade',          'kate-spade',          'katespade.com',          'US Fashion & Apparel', ['kate-spade', 'katespade'],          ['katespade.com'], '\bkate\s*spade\b', 'cuelinks'],
        [60, 'Ray-Ban US',          'ray-ban-us',          'ray-ban.com',            'US Fashion & Apparel', ['ray-ban-us', 'ray-ban'],            ['ray-ban.com'], '\bray-?\s*ban\b', 'cuelinks'],
        [61, 'Sunglass Hut',        'sunglass-hut',        'sunglasshut.com',        'US Fashion & Apparel', ['sunglass-hut', 'sunglasshut'],      ['sunglasshut.com'], '\bsunglass\s*hut\b', 'cuelinks'],
        [62, 'Baleaf',              'baleaf',              'baleaf.com',             'US Fashion & Apparel', ['baleaf'],                           ['baleaf.com'], '\bbaleaf\b', 'cuelinks'],

        // 5. US Beauty, Skincare & Wellness (63-74)
        [63, 'Sephora',             'sephora',             'sephora.com',            'US Beauty & Wellness', ['sephora'],                          ['sephora.com'], '\bsephora\b', 'none'],
        [64, 'Ulta Beauty',         'ulta-beauty',         'ulta.com',               'US Beauty & Wellness', ['ulta-beauty', 'ulta'],              ['ulta.com'], '\bulta(?:\s+beauty)?\b', 'cuelinks'],
        [65, 'Bath & Body Works',   'bath-body-works',     'bathandbodyworks.com',   'US Beauty & Wellness', ['bath-body-works'],                  ['bathandbodyworks.com'], '\bbath\s*(?:&|and)\s*body\s*works\b', 'cuelinks'],
        [66, 'MAC Cosmetics',       'mac-cosmetics',       'maccosmetics.com',       'US Beauty & Wellness', ['mac-cosmetics'],                    ['maccosmetics.com'], '\bmac\s*cosmetics\b', 'cuelinks'],
        [67, 'Estee Lauder',        'estee-lauder',        'esteelauder.com',        'US Beauty & Wellness', ['estee-lauder', 'esteelauder'],      ['esteelauder.com'], '\bestee\s*lauder\b', 'cuelinks'],
        [68, 'Clinique',            'clinique',            'clinique.com',           'US Beauty & Wellness', ['clinique'],                         ['clinique.com'], '\bclinique\b', 'cuelinks'],
        [69, "Kiehl's",             'kiehls',              'kiehls.com',             'US Beauty & Wellness', ['kiehls'],                           ['kiehls.com'], "\bkiehl'?s\b", 'cuelinks'],
        [70, 'Glossier',            'glossier',            'glossier.com',           'US Beauty & Wellness', ['glossier'],                         ['glossier.com'], '\bglossier\b', 'cuelinks'],
        [71, 'ColourPop',           'colourpop',           'colourpop.com',          'US Beauty & Wellness', ['colourpop'],                        ['colourpop.com'], '\bcolourpop\b', 'cuelinks'],
        [72, 'Tarte Cosmetics',     'tarte-cosmetics',     'tartecosmetics.com',     'US Beauty & Wellness', ['tarte-cosmetics', 'tarte'],         ['tartecosmetics.com'], '\btarte(?:\s+cosmetics)?\b', 'cuelinks'],
        [73, 'GNC',                 'gnc',                 'gnc.com',                'US Beauty & Wellness', ['gnc'],                              ['gnc.com'], '\bgnc\b', 'cuelinks'],
        [74, 'iHerb',               'iherb',               'iherb.com',              'US Beauty & Wellness', ['iherb'],                            ['iherb.com'], '\biherb\b', 'cuelinks'],

        // 6. US Home, Kitchen & Furniture (75-84)
        [75, 'Wayfair',             'wayfair',             'wayfair.com',            'US Home & Furniture', ['wayfair'],                           ['wayfair.com'], '\bwayfair\b', 'cuelinks'],
        [76, 'Overstock',           'overstock',           'bedbathandbeyond.com',    'US Home & Furniture', ['overstock', 'bed-bath-beyond'],      ['overstock.com', 'bedbathandbeyond.com'], '\b(?:overstock|bed\s*bath)\b', 'cuelinks'],
        [77, 'Home Depot',          'home-depot',          'homedepot.com',          'US Home & Furniture', ['home-depot', 'homedepot'],           ['homedepot.com'], '\bhome\s*depot\b', 'none'],
        [78, "Lowe's",              'lowes',               'lowes.com',              'US Home & Furniture', ['lowes'],                             ['lowes.com'], "\blowe'?s\b", 'cuelinks'],
        [79, 'Williams Sonoma',     'williams-sonoma',     'williams-sonoma.com',    'US Home & Furniture', ['williams-sonoma'],                   ['williams-sonoma.com'], '\bwilliams[\s-]+sonoma\b', 'cuelinks'],
        [80, 'Pottery Barn',        'pottery-barn',        'potterybarn.com',        'US Home & Furniture', ['pottery-barn', 'potterybarn'],       ['potterybarn.com'], '\bpottery\s*barn\b', 'cuelinks'],
        [81, 'West Elm',            'west-elm',            'westelm.com',            'US Home & Furniture', ['west-elm', 'westelm'],               ['westelm.com'], '\bwest\s*elm\b', 'cuelinks'],
        [82, 'Crate & Barrel',      'crate-and-barrel',    'crateandbarrel.com',     'US Home & Furniture', ['crate-and-barrel', 'crateandbarrel'],['crateandbarrel.com'], '\bcrate\s*(?:&|and)\s*barrel\b', 'cuelinks'],
        [83, 'Chewy',               'chewy',               'chewy.com',              'US Home & Furniture', ['chewy'],                             ['chewy.com'], '\bchewy\b', 'cuelinks'],
        [84, 'SharkNinja',          'sharkninja',          'sharkclean.com',         'US Home & Furniture', ['sharkninja', 'shark', 'ninja'],      ['sharkclean.com', 'ninjakitchen.com'], '\b(?:shark\s*ninja|sharkclean|ninjakitchen)\b', 'cuelinks'],

        // 7. US Travel, Food Delivery & Ticketing (85-92)
        [85, 'Expedia US',          'expedia-us',          'expedia.com',            'US Travel & Dining', ['expedia-us', 'expedia'],              ['expedia.com'], '\bexpedia\b', 'cuelinks'],
        [86, 'Booking.com US',      'booking-us',          'booking.com',            'US Travel & Dining', ['booking-us'],                         ['booking.com'], '\bbooking(?:\.com)?\b', 'cuelinks'],
        [87, 'Hotels.com',          'hotels-com',          'hotels.com',             'US Travel & Dining', ['hotels-com', 'hotels'],               ['hotels.com'], '\bhotels\.com\b', 'cuelinks'],
        [88, 'Priceline',           'priceline',           'priceline.com',          'US Travel & Dining', ['priceline'],                          ['priceline.com'], '\bpriceline\b', 'cuelinks'],
        [89, 'TripAdvisor',         'tripadvisor',         'tripadvisor.com',        'US Travel & Dining', ['tripadvisor'],                        ['tripadvisor.com'], '\btripadvisor\b', 'cuelinks'],
        [90, 'Uber Eats US',        'uber-eats-us',        'ubereats.com',           'US Travel & Dining', ['uber-eats-us', 'ubereats'],           ['ubereats.com'], '\buber\s*eats\b', 'cuelinks'],
        [91, 'DoorDash',            'doordash',            'doordash.com',           'US Travel & Dining', ['doordash'],                           ['doordash.com'], '\bdoordash\b', 'cuelinks'],
        [92, 'StubHub',             'stubhub',             'stubhub.com',            'US Travel & Dining', ['stubhub'],                            ['stubhub.com'], '\bstubhub\b', 'cuelinks'],

        // 8. US Software, Hosting & Digital Subscriptions (93-100)
        [93, 'NordVPN',             'nordvpn',             'nordvpn.com',            'US Software & SaaS', ['nordvpn'],                            ['nordvpn.com'], '\bnordvpn\b', 'cuelinks'],
        [94, 'ExpressVPN',          'expressvpn',          'expressvpn.com',         'US Software & SaaS', ['expressvpn'],                         ['expressvpn.com'], '\bexpressvpn\b', 'cuelinks'],
        [95, 'Surfshark',           'surfshark',           'surfshark.com',          'US Software & SaaS', ['surfshark'],                          ['surfshark.com'], '\bsurfshark\b', 'cuelinks'],
        [96, 'Norton',              'norton',              'norton.com',             'US Software & SaaS', ['norton'],                             ['norton.com'], '\bnorton(?:\s+360|\s+lifelock)?\b', 'cuelinks'],
        [97, 'McAfee',              'mcafee',              'mcafee.com',             'US Software & SaaS', ['mcafee'],                             ['mcafee.com'], '\bmcafee\b', 'cuelinks'],
        [98, 'Adobe Creative Cloud','adobe',               'adobe.com',              'US Software & SaaS', ['adobe', 'adobe-creative-cloud'],      ['adobe.com'], '\badobe\b', 'cuelinks'],
        [99, 'Grammarly',           'grammarly',           'grammarly.com',          'US Software & SaaS', ['grammarly'],                          ['grammarly.com'], '\bgrammarly\b', 'cuelinks'],
        [100,'Hostinger US',        'hostinger-us',        'hostinger.com',          'US Software & SaaS', ['hostinger-us'],                       ['hostinger.com'], '\bhostinger\b', 'cuelinks'],
    ];

    $catalog = [];
    foreach ($defs as [$rank, $name, $slug, $domain, $group, $slugs, $domains, $regex, $affType]) {
        $catalog[] = [
            'rank'           => $rank,
            'name'           => $name,
            'slug'           => $slug,
            'domain'         => $domain,
            'group'          => $group,
            'slugs'          => $slugs,
            'domains'        => $domains,
            'regex'          => $regex,
            'affiliate_type' => $affType,
        ];
    }

    return $catalog;
}

/**
 * Return the Top US Brand rank (1-100) for a US store by slug/domain/name, or null if not in Top 100 US.
 */
function us_match_top_brand_rank(string $slug, string $domain = '', string $name = ''): ?int
{
    $slugLow = strtolower(trim($slug));
    $domLow = strtolower(preg_replace('/^www\./i', '', trim($domain)) ?? '');
    $nameLow = strtolower(trim($name));

    foreach (us_top_brands_catalog() as $b) {
        if ($slugLow !== '' && in_array($slugLow, $b['slugs'], true)) {
            return $b['rank'];
        }
        if ($domLow !== '') {
            foreach ($b['domains'] as $d) {
                if ($domLow === $d || str_ends_with($domLow, '.' . $d)) {
                    return $b['rank'];
                }
            }
        }
    }

    if ($nameLow !== '') {
        foreach (us_top_brands_catalog() as $b) {
            if (preg_match('/' . $b['regex'] . '/iu', $nameLow) === 1) {
                return $b['rank'];
            }
        }
    }

    return null;
}

/**
 * Shared SQL CASE expression ranking the Top 100 US Brands (Tier 2: 1-15, Tier 1: 16-100, Tier 0: others).
 */
function us_brand_tier_sql(string $storeAlias = 's'): string
{
    $t2Slugs = [];
    $t2Domains = [];
    $t1Slugs = [];
    $t1Domains = [];

    foreach (us_top_brands_catalog() as $b) {
        $qSlugs = array_map(static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'", $b['slugs']);
        $qDoms = array_map(static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'", $b['domains']);
        if ($b['rank'] <= 15) {
            array_push($t2Slugs, ...$qSlugs);
            array_push($t2Domains, ...$qDoms);
        } else {
            array_push($t1Slugs, ...$qSlugs);
            array_push($t1Domains, ...$qDoms);
        }
    }

    $sCol = "LOWER(COALESCE({$storeAlias}.slug, ''))";
    $dCol = "LOWER(REPLACE(COALESCE({$storeAlias}.domain, ''), 'www.', ''))";
    $t2Cond = "({$sCol} IN (" . implode(',', $t2Slugs) . ") OR {$dCol} IN (" . implode(',', $t2Domains) . "))";
    $t1Cond = "({$sCol} IN (" . implode(',', $t1Slugs) . ") OR {$dCol} IN (" . implode(',', $t1Domains) . "))";

    return "CASE WHEN {$t2Cond} THEN 2 WHEN {$t1Cond} THEN 1 ELSE 0 END";
}

/**
 * SQL CASE expression returning exact US rank (1-100) for Top 100 US Brands, else 9999.
 */
function us_top_brand_rank_sql(string $storeAlias = 's'): string
{
    $sCol = "LOWER(COALESCE({$storeAlias}.slug, ''))";
    $dCol = "LOWER(REPLACE(COALESCE({$storeAlias}.domain, ''), 'www.', ''))";
    $parts = [];
    foreach (us_top_brands_catalog() as $b) {
        $qSlugs = implode(',', array_map(static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'", $b['slugs']));
        $qDoms = implode(',', array_map(static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'", $b['domains']));
        $parts[] = "WHEN ({$sCol} IN ({$qSlugs}) OR {$dCol} IN ({$qDoms})) THEN " . (int) $b['rank'];
    }
    return 'CASE ' . implode(' ', $parts) . ' ELSE 9999 END';
}
