<?php
/**
 * Deals helper functions: URL cleaning, store detection, affiliate links,
 * image upload/resizing, formatting, and deal card rendering.
 */

/**
 * Known URL shortener domains to reject during deal submission.
 *
 * @return string[]
 */
function shortener_domains(): array
{
    return [
        'bit.ly',
        'amzn.to',
        'amzn.in',
        'fkrt.it',
        'fkrt.cc',
        'tinyurl.com',
        'cutt.ly',
        't.co',
    ];
}

/**
 * Check whether a URL belongs to a URL shortener domain.
 */
function is_shortener_url(string $url): bool
{
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        return false;
    }

    $host = strtolower(preg_replace('/^www\./i', '', $host));
    foreach (shortener_domains() as $short) {
        if ($host === $short || str_ends_with($host, '.' . $short)) {
            return true;
        }
    }
    return false;
}

/**
 * Parse a comma/newline-separated admin blocklist setting into lowercase entries.
 *
 * @return string[]
 */
function parse_blocklist_entries(string $raw): array
{
    $parts = preg_split('/[\r\n,]+/', $raw) ?: [];
    $clean = [];
    foreach ($parts as $p) {
        $v = mb_strtolower(trim($p), 'UTF-8');
        if ($v !== '') {
            $clean[] = $v;
        }
    }
    return array_values(array_unique($clean));
}

/**
 * Check if a URL targets an admin-blocked domain.
 */
function is_blocked_domain_url(string $url): bool
{
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        return false;
    }
    $host = strtolower(preg_replace('/^www\./i', '', $host));
    $blocked = parse_blocklist_entries(setting('blocked_domains'));
    foreach ($blocked as $dom) {
        $dom = preg_replace('#^https?://#i', '', $dom) ?? $dom;
        $dom = preg_replace('/^www\./i', '', trim($dom, "/ \t")) ?? '';
        if ($dom !== '' && ($host === $dom || str_ends_with($host, '.' . $dom))) {
            return true;
        }
    }
    return false;
}

/**
 * Return the first blocked word matched in user-submitted text, or null if clean.
 */
function find_blocked_word(string $text): ?string
{
    $text = trim($text);
    if ($text === '') {
        return null;
    }
    $words = parse_blocklist_entries(setting('blocked_words'));
    foreach ($words as $word) {
        $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($word, '/') . '(?![\p{L}\p{N}])/iu';
        if (preg_match($pattern, $text) === 1) {
            return $word;
        }
    }
    return null;
}

/**
 * Check if a user qualifies for auto-approval based on approved deal history.
 */
function is_trusted_deal_poster(int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }
    $thresholdRaw = trim(setting('trusted_auto_approve_threshold', '5'));
    $threshold = is_numeric($thresholdRaw) ? (int) $thresholdRaw : 5;
    if ($threshold <= 0) {
        return false;
    }

    global $pdo;
    try {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM deals WHERE user_id = ? AND status IN ('approved', 'expired')"
        );
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn() >= $threshold;
    } catch (Throwable $e) {
        error_log('Trusted poster check failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Determine whether a regular user can still edit or delete their own deal
 * (while pending OR within 30 minutes of creation).
 */
function user_can_modify_deal(array $deal, ?array $user): bool
{
    if (!$user || (int) ($deal['user_id'] ?? 0) !== (int) ($user['id'] ?? 0)) {
        return false;
    }
    $status = (string) ($deal['status'] ?? '');
    if ($status === 'pending') {
        return true;
    }
    if ($status === 'approved' && !empty($deal['created_at'])) {
        $createdTs = strtotime((string) $deal['created_at']);
        if ($createdTs !== false && (time() - $createdTs) <= 1800) {
            return true;
        }
    }
    return false;
}

/**
 * Validate that a URL uses http or https and targets a public host (blocks SSRF/private/localhost URLs).
 */
function is_http_url(string $url): bool
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        return false;
    }

    $scheme = strtolower((string) ($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return false;
    }

    $rawHost = strtolower(trim((string) ($parts['host'] ?? ''), " \t\n\r[]"));
    if ($rawHost === '' || $rawHost === 'localhost') {
        return false;
    }

    foreach (['.localhost', '.local', '.internal', '.lan', '.home', '.arpa'] as $blockedSuffix) {
        if (str_ends_with($rawHost, $blockedSuffix)) {
            return false;
        }
    }

    if (filter_var($rawHost, FILTER_VALIDATE_IP) !== false) {
        return filter_var(
            $rawHost,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    return str_contains($rawHost, '.');
}

/**
 * Strip affiliate/tracking params and normalize Amazon product URLs.
 */
function clean_deal_url(string $url): string
{
    $url = trim($url);
    $parts = parse_url($url);
    if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
        return $url;
    }

    $host = strtolower($parts['host']);
    $path = $parts['path'] ?? '';

    // Normalize Amazon product links containing /dp/<ASIN> or /gp/product/<ASIN>
    if (preg_match('/(^|\.)amazon\.(in|com)$/i', $host)) {
        if (preg_match('~/(?:dp|gp/product)/([A-Z0-9]{10})(?:[/?#]|$)~i', $path, $matches)) {
            return 'https://www.amazon.in/dp/' . strtoupper($matches[1]);
        }
    }

    $stripExact = ['tag', 'affid', 'affextparam1', 'affextparam2', 'ref', 'ascsubtag'];
    $cleanQuery = '';

    if (!empty($parts['query'])) {
        parse_str($parts['query'], $params);
        $filtered = [];
        foreach ($params as $key => $val) {
            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, $stripExact, true) || str_starts_with($lowerKey, 'utm_')) {
                continue;
            }
            $filtered[$key] = $val;
        }
        if (!empty($filtered)) {
            $cleanQuery = '?' . http_build_query($filtered);
        }
    }

    $scheme = strtolower($parts['scheme']);
    $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';

    return $scheme . '://' . $parts['host'] . $port . $path . $cleanQuery;
}

/**
 * Load all stores from DB (cached per request, pass $resetCache = true after creating a store).
 *
 * @return array<int, array<string, mixed>>
 */
function get_stores(bool $resetCache = false): array
{
    static $stores = null;

    if ($resetCache) {
        $stores = null;
    }

    if ($stores === null) {
        global $pdo;
        $stores = [];
        try {
            try {
                $stmt = $pdo->query(
                    'SELECT id, name, slug, logo, domain, country, affiliate_type, affiliate_value
                     FROM stores
                     ORDER BY id ASC'
                );
                $stores = $stmt->fetchAll();
            } catch (Throwable $colErr) {
                $stmt = $pdo->query(
                    "SELECT id, name, slug, logo, domain, 'IN' AS country, affiliate_type, affiliate_value
                     FROM stores
                     ORDER BY id ASC"
                );
                $stores = $stmt->fetchAll();
            }
            usort($stores, static function (array $a, array $b): int {
                $ca = strtoupper((string) ($a['country'] ?? 'IN')) === 'US' ? 'US' : 'IN';
                $cb = strtoupper((string) ($b['country'] ?? 'IN')) === 'US' ? 'US' : 'IN';
                $ra = ($ca === 'US' && function_exists('us_match_top_brand_rank'))
                    ? (us_match_top_brand_rank((string) ($a['slug'] ?? ''), (string) ($a['domain'] ?? ''), (string) ($a['name'] ?? '')) ?? 9999)
                    : (match_top_brand_rank((string) ($a['slug'] ?? ''), (string) ($a['domain'] ?? ''), (string) ($a['name'] ?? '')) ?? 9999);
                $rb = ($cb === 'US' && function_exists('us_match_top_brand_rank'))
                    ? (us_match_top_brand_rank((string) ($b['slug'] ?? ''), (string) ($b['domain'] ?? ''), (string) ($b['name'] ?? '')) ?? 9999)
                    : (match_top_brand_rank((string) ($b['slug'] ?? ''), (string) ($b['domain'] ?? ''), (string) ($b['name'] ?? '')) ?? 9999);
                if ($ra !== $rb) {
                    return $ra <=> $rb;
                }
                return strcasecmp((string) ($a['name'] ?? ''), (string) ($b['name'] ?? ''));
            });
        } catch (Throwable $e) {
            error_log('Failed loading stores: ' . $e->getMessage());
        }
    }

    return $stores;
}

/**
 * Extract accurate product deal price and explicit MRP from title + description,
 * strictly ignoring word fragments (e.g. "Offers 512 GB"), discounts, cashback, EMIs, and minimum-order thresholds.
 *
 * @return array{price: ?float, mrp: ?float}
 */
function extract_deal_price_and_mrp(string $title, string $description = ''): array
{
    $sections = [
        ['text' => $title, 'is_title' => true],
        ['text' => $description, 'is_title' => false],
    ];

    $dealCandidates = [];
    $mrpCandidates = [];

    foreach ($sections as $sec) {
        $txt = $sec['text'];
        if (trim($txt) === '') {
            continue;
        }
        // Match ₹, standalone Rs/Rs./INR (with lookbehind so "Offers 512" never matches "rs"), or "@" followed by number
        $pattern = '/(?:₹|(?<!\p{L})(?:rs\.?|inr)(?!\p{L})|(?<!\S)@)\s*([0-9][0-9,]*(?:\.[0-9]{1,2})?)/iu';
        if (!preg_match_all($pattern, $txt, $matches, PREG_OFFSET_CAPTURE)) {
            continue;
        }

        foreach ($matches[1] as $idx => $numMatch) {
            $num = round((float) str_replace(',', '', $numMatch[0]), 2);
            if ($num <= 0 || $num >= 10000000) {
                continue;
            }

            $matchStart = (int) $matches[0][$idx][1];
            $numEnd = (int) $numMatch[1] + strlen($numMatch[0]);
            $before = mb_strtolower(substr($txt, max(0, $matchStart - 55), min($matchStart, 55)), 'UTF-8');
            $after  = mb_strtolower(substr($txt, $numEnd, 32), 'UTF-8');

            // Skip storage/hardware/time/percentage quantities right after number
            if (preg_match('/^\s*(?:gb|tb|mb|mp|mah|kg|gm|g|ml|l|pcs|pack|month|months|mo|yr|year|years|day|days|hr|hrs|hour|hours|sec|mins|%|\+|\/\s*mo(?:nth)?)\b/i', $after)) {
                continue;
            }

            // Explicit MRP / Original price context
            $isMrp = (
                preg_match('/(?:mrp|original(?:\s+price)?|regular(?:\s+price)?|list(?:\s+price)?|retail(?:\s+price)?|was|usually)\s*[:=\-]?\s*\(?\s*$/i', $before) === 1
                || (preg_match('/^\s*(?:\)|mrp\b)/i', $after) === 1 && preg_match('/\bmrp\b/i', $before) === 1)
            );
            if ($isMrp) {
                $mrpCandidates[] = $num;
                continue;
            }

            // Discount / Cashback / Bank savings / EMI / Minimum order threshold context (NOT product price)
            $isDiscountOrThreshold = (
                preg_match('/(?:discount(?:s)?(?:\s+(?:of|up\s+to))?|save(?:s|ing|ings)?(?:\s+up\s+to)?|extra|bonus|cashback|bank\s+(?:offer|discount|savings)|instant\s+(?:discount|savings|off)(?:\s+of)?|up\s+to|max(?:imum)?|emi(?:\s+as\s+low\s+as)?|min(?:imum)?\s*(?:order|purchase|spend|cart)?|orders?\s+(?:above|over)|spend|above|worth(?:\s+up\s+to)?|off\s+on\s+orders?)\s*(?:of|is|:|-)?\s*$/i', $before) === 1
                || preg_match('/^\s*(?:off\b|discount\b|cashback\b|instant\b|savings?\b|extra\b|\/month\b|per\s+month\b)/i', $after) === 1
            );
            if ($isDiscountOrThreshold) {
                continue;
            }

            // Prefer explicit price cues ("priced at", "starting at", "from", "just", "only", "deal price", "base price")
            $hasStrongPriceCue = (
                preg_match('/(?:priced?\s+at(?:\s+just|\s+only)?|starting\s+(?:at|from)|starts?\s+(?:at|from)|from|for\s+(?:just|only|merely)|just|only|base\s+price(?:\s+is)?|deal\s+price|offer\s+price|yours\s+for)\s*(?:an?\s+incredible\s+)?[:=\-]?\s*$/i', $before) === 1
            );

            $score = ($sec['is_title'] ? 20 : 10) + ($hasStrongPriceCue ? 15 : 0);
            $dealCandidates[] = ['price' => $num, 'score' => $score];
        }
    }

    if (empty($dealCandidates)) {
        return ['price' => null, 'mrp' => null];
    }

    // Pick highest-scoring product deal price candidate (keeps original appearance order on tie)
    usort($dealCandidates, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
    $price = $dealCandidates[0]['price'];

    $mrp = null;
    if (!empty($mrpCandidates)) {
        $higherMrp = array_filter($mrpCandidates, static fn (float $m): bool => $m > $price);
        if (!empty($higherMrp)) {
            $mrp = max($higherMrp);
        }
    }

    return ['price' => $price, 'mrp' => $mrp];
}

/**
 * Automatically classify an imported/fetched deal into 'hot', 'trending', or 'new'
 * along with its initial heat score for Hottest Deals Today.
 *
 * @return array{feed_section: string, initial_heat: int}
 */
/**
 * Human-readable display label for a feed_section key.
 */
function feed_section_label(string $section): string
{
    return match (strtolower(trim($section))) {
        'hot'      => 'Top Brand',
        'trending' => 'Trending',
        default    => 'New',
    };
}

/**
 * Master Top 100 Indian Brands catalog in priority rank order (1-100).
 * Ranks 1-12 = Major Multi-Category Marketplaces (Tier 2).
 * Ranks 13-100 = Featured Category Leader Brands (Tier 1).
 *
 * @return array<int, array{rank: int, name: string, slug: string, domain: string, group: string, slugs: string[], domains: string[], regex: string}>
 */
function top_brands_catalog(): array
{
    static $catalog = null;
    if ($catalog !== null) {
        return $catalog;
    }

    $defs = [
        // 1. Major Multi-Category E-Commerce & Marketplaces (1-12)
        [1, 'Amazon India', 'amazon', 'amazon.in', 'Marketplaces', ['amazon', 'amazon-in'], ['amazon.in', 'amazon.com', 'amzn.in', 'amzn.to'], '\b(?:amazon(?:\s+india)?|amzn)\b'],
        [2, 'Flipkart', 'flipkart', 'flipkart.com', 'Marketplaces', ['flipkart'], ['flipkart.com', 'fkrt.it', 'fkrt.cc'], '\b(?:flipkart|fkrt)\b'],
        [3, 'Myntra', 'myntra', 'myntra.com', 'Marketplaces', ['myntra'], ['myntra.com', 'myntr.it'], '\b(?:myntra|myntr)\b'],
        [4, 'Ajio', 'ajio', 'ajio.com', 'Marketplaces', ['ajio', 'ajio-gram'], ['ajio.com', 'ajiio.in'], '\b(?:ajio|ajiio)\b'],
        [5, 'Tata CLiQ', 'tata-cliq', 'tatacliq.com', 'Marketplaces', ['tata-cliq', 'tatacliq', 'tata-cliq-palette', 'tata-cliq-luxury'], ['tatacliq.com'], '\btata\s*cliq\b'],
        [6, 'Tata Neu', 'tata-neu', 'tataneu.com', 'Marketplaces', ['tata-neu', 'tataneu'], ['tataneu.com'], '\btata\s*neu\b'],
        [7, 'Meesho', 'meesho', 'meesho.com', 'Marketplaces', ['meesho'], ['meesho.com'], '\bmeesho\b'],
        [8, 'Snapdeal', 'snapdeal', 'snapdeal.com', 'Marketplaces', ['snapdeal'], ['snapdeal.com'], '\bsnapdeal\b'],
        [9, 'ShopClues', 'shopclues', 'shopclues.com', 'Marketplaces', ['shopclues'], ['shopclues.com'], '\bshopclues\b'],
        [10, 'Jiomart', 'jiomart', 'jiomart.com', 'Marketplaces', ['jiomart', 'jio-mart'], ['jiomart.com'], '\bjio\s*mart\b'],
        [11, 'Nykaa Fashion', 'nykaa-fashion', 'nykaafashion.com', 'Marketplaces', ['nykaa-fashion', 'nykaafashion'], ['nykaafashion.com'], '\bnykaa\s*fashion\b'],
        [12, 'FirstCry', 'firstcry', 'firstcry.com', 'Marketplaces', ['firstcry'], ['firstcry.com'], '\bfirst\s*cry\b'],

        // 2. Electronics, Mobiles & Audio Wearables (13-30)
        [13, 'Samsung India', 'samsung', 'samsung.com', 'Electronics & Mobiles', ['samsung', 'samsung-india'], ['samsung.com'], '\b(?:samsung|galaxy)\b'],
        [14, 'Realme India', 'realme', 'realme.com', 'Electronics & Mobiles', ['realme', 'realme-india'], ['realme.com', 'buy.realme.com'], '\brealme\b'],
        [15, 'Oppo India', 'oppo-india', 'oppo.com', 'Electronics & Mobiles', ['oppo-india', 'oppo'], ['oppo.com'], '\boppo\b'],
        [16, 'Vivo India', 'vivo', 'vivo.com', 'Electronics & Mobiles', ['vivo', 'vivo-india'], ['vivo.com', 'shop.vivo.com'], '\bvivo\b'],
        [17, 'Xiaomi / Mi India', 'xiaomi', 'mi.com', 'Electronics & Mobiles', ['xiaomi', 'mi', 'xiaomi-india', 'mi-india'], ['mi.com', 'xiaomi.com'], '\b(?:xiaomi|redmi|mi\s+(?:india|tv|pad|band|buds))\b'],
        [18, 'OnePlus India', 'oneplus', 'oneplus.in', 'Electronics & Mobiles', ['oneplus', 'oneplus-india'], ['oneplus.in', 'oneplus.com'], '\boneplus\b'],
        [19, 'boAt Lifestyle', 'boat', 'boat-lifestyle.com', 'Electronics & Mobiles', ['boat', 'boat-lifestyle'], ['boat-lifestyle.com'], '\bboat\b'],
        [20, 'Noise', 'gonoise', 'gonoise.com', 'Electronics & Mobiles', ['gonoise', 'noise'], ['gonoise.com'], '\b(?:gonoise|noise)\b'],
        [21, 'Boult Audio', 'boult-audio', 'boultaudio.com', 'Electronics & Mobiles', ['boult-audio', 'boult', 'boultaudio'], ['boultaudio.com'], '\bboult(?:\s+audio)?\b'],
        [22, 'Fire-Boltt', 'fire-boltt', 'fireboltt.com', 'Electronics & Mobiles', ['fire-boltt', 'fireboltt'], ['fireboltt.com'], '\bfire[\s\-]*boltt\b'],
        [23, 'JBL India', 'jbl', 'jbl.com', 'Electronics & Mobiles', ['jbl', 'jbl-india'], ['jbl.com', 'in.jbl.com'], '\bjbl\b'],
        [24, 'Portronics', 'portronics', 'portronics.com', 'Electronics & Mobiles', ['portronics'], ['portronics.com'], '\bportronics\b'],
        [25, 'Ambrane', 'ambrane', 'ambraneindia.com', 'Electronics & Mobiles', ['ambrane', 'ambrane-india'], ['ambraneindia.com'], '\bambrane\b'],
        [26, 'Lenovo India', 'lenovo', 'lenovo.com', 'Electronics & Mobiles', ['lenovo', 'lenovo-india'], ['lenovo.com'], '\blenovo\b'],
        [27, 'HP India', 'hp', 'hp.com', 'Electronics & Mobiles', ['hp', 'hp-india'], ['hp.com'], '\b(?:hp\s+india|hp\.com|hp\s+(?:laptop|pavilion|victus|omen|printer))\b'],
        [28, 'Acer India', 'acer', 'acer.com', 'Electronics & Mobiles', ['acer', 'acer-india'], ['acer.com', 'store.acer.com'], '\bacer\b'],
        [29, 'Dell India', 'dell', 'dell.com', 'Electronics & Mobiles', ['dell', 'dell-india'], ['dell.com'], '\bdell\b'],
        [30, 'Croma', 'croma', 'croma.com', 'Electronics & Mobiles', ['croma'], ['croma.com'], '\bcroma\b'],

        // 3. Home Appliances, Kitchen & Furniture (31-44)
        [31, 'LG India', 'lg', 'lg.com', 'Home & Appliances', ['lg', 'lg-india'], ['lg.com'], '\b(?:lg\s+india|lg\.com|lg\s+(?:oled|tv|ac|washing|fridge|refrigerator))\b'],
        [32, 'Reliance Digital', 'reliance-digital', 'reliancedigital.in', 'Home & Appliances', ['reliance-digital', 'reliancedigital'], ['reliancedigital.in'], '\breliance\s*digital\b'],
        [33, 'Vijay Sales', 'vijay-sales', 'vijaysales.com', 'Home & Appliances', ['vijay-sales', 'vijaysales'], ['vijaysales.com'], '\bvijay\s*sales\b'],
        [34, 'Pepperfry', 'pepperfry', 'pepperfry.com', 'Home & Appliances', ['pepperfry'], ['pepperfry.com'], '\bpepperfry\b'],
        [35, 'Urban Ladder', 'urban-ladder', 'urbanladder.com', 'Home & Appliances', ['urban-ladder', 'urbanladder'], ['urbanladder.com'], '\burban\s*ladder\b'],
        [36, 'Wakefit', 'wakefit', 'wakefit.co', 'Home & Appliances', ['wakefit'], ['wakefit.co'], '\bwakefit\b'],
        [37, 'SleepyCat', 'sleepycat', 'sleepycat.in', 'Home & Appliances', ['sleepycat'], ['sleepycat.in'], '\bsleepy\s*cat\b'],
        [38, 'Milton', 'milton', 'milton.in', 'Home & Appliances', ['milton'], ['milton.in'], '\bmilton\b'],
        [39, 'Prestige', 'prestige', 'ttkprestige.com', 'Home & Appliances', ['prestige', 'ttk-prestige'], ['ttkprestige.com', 'shop.ttkprestige.com'], '\b(?:ttk\s*)?prestige\b'],
        [40, 'Wonderchef', 'wonderchef', 'wonderchef.com', 'Home & Appliances', ['wonderchef'], ['wonderchef.com'], '\bwonderchef\b'],
        [41, 'Philips India', 'philips', 'philips.co.in', 'Home & Appliances', ['philips', 'philips-india', 'philips-domestic-appliances'], ['philips.co.in', 'philips.com'], '\bphilips\b'],
        [42, 'Agaro', 'agaro', 'agarolifestyle.com', 'Home & Appliances', ['agaro', 'agaro-lifestyle'], ['agarolifestyle.com'], '\bagaro\b'],
        [43, 'Dyson India', 'dyson', 'dyson.in', 'Home & Appliances', ['dyson', 'dyson-india'], ['dyson.in'], '\bdyson\b'],
        [44, 'Home Centre', 'home-centre', 'homecentre.in', 'Home & Appliances', ['home-centre', 'homecentre'], ['homecentre.in'], '\bhome\s*centre\b'],

        // 4. Beauty, Skincare & Personal Care (45-62)
        [45, 'Nykaa', 'nykaa', 'nykaa.com', 'Beauty & Personal Care', ['nykaa', 'nykaa-beauty', 'nykaa-cosmetics'], ['nykaa.com'], '\bnykaa\b'],
        [46, 'Mamaearth', 'mamaearth', 'mamaearth.in', 'Beauty & Personal Care', ['mamaearth'], ['mamaearth.in'], '\bmamaearth\b'],
        [47, 'Plum Goodness', 'plum-goodness', 'plumgoodness.com', 'Beauty & Personal Care', ['plum-goodness', 'plum'], ['plumgoodness.com'], '\bplum\s*goodness\b'],
        [48, 'Minimalist', 'minimalist', 'beminimalist.co', 'Beauty & Personal Care', ['minimalist', 'beminimalist'], ['beminimalist.co'], '\b(?:be\s*)?minimalist\b'],
        [49, 'The Derma Co', 'the-derma-co', 'thedermaco.com', 'Beauty & Personal Care', ['the-derma-co', 'derma-co', 'thedermaco'], ['thedermaco.com'], '\b(?:the\s*)?derma\s*co\b'],
        [50, 'Dot & Key', 'dot-and-key', 'dotandkey.com', 'Beauty & Personal Care', ['dot-and-key', 'dot-key', 'dotandkey'], ['dotandkey.com'], '\bdot\s*(?:&|and)\s*key\b'],
        [51, 'Aqualogica', 'aqualogica', 'aqualogica.in', 'Beauty & Personal Care', ['aqualogica'], ['aqualogica.in'], '\baqualogica\b'],
        [52, 'WOW Skin Science', 'wow-skin-science', 'buywow.in', 'Beauty & Personal Care', ['wow-skin-science', 'wow', 'buywow'], ['buywow.in'], '\b(?:wow\s*skin|buywow)\b'],
        [53, 'mCaffeine', 'mcaffeine', 'mcaffeine.com', 'Beauty & Personal Care', ['mcaffeine'], ['mcaffeine.com'], '\bmcaffeine\b'],
        [54, 'Pilgrim', 'pilgrim', 'discoverpilgrim.com', 'Beauty & Personal Care', ['pilgrim', 'discoverpilgrim'], ['discoverpilgrim.com'], '\bpilgrim\b'],
        [55, 'Foxtale', 'foxtale', 'foxtale.in', 'Beauty & Personal Care', ['foxtale'], ['foxtale.in'], '\bfoxtale\b'],
        [56, 'Suganda', 'suganda', 'suganda.co', 'Beauty & Personal Care', ['suganda'], ['suganda.co'], '\bsuganda\b'],
        [57, 'Beardo', 'beardo', 'beardo.in', 'Beauty & Personal Care', ['beardo'], ['beardo.in'], '\bbeardo\b'],
        [58, 'Bombay Shaving Company', 'bombay-shaving-company', 'bombayshavingcompany.com', 'Beauty & Personal Care', ['bombay-shaving-company', 'bombayshavingcompany'], ['bombayshavingcompany.com'], '\bbombay\s*shaving\b'],
        [59, 'The Man Company', 'the-man-company', 'themancompany.com', 'Beauty & Personal Care', ['the-man-company', 'themancompany'], ['themancompany.com'], '\bthe\s*man\s*company\b'],
        [60, 'Ustaraa', 'ustraa', 'ustraa.com', 'Beauty & Personal Care', ['ustraa', 'ustaraa'], ['ustraa.com'], '\bustar?aa\b'],
        [61, 'Purplle', 'purplle', 'purplle.com', 'Beauty & Personal Care', ['purplle'], ['purplle.com'], '\bpurplle\b'],
        [62, 'Sugar Cosmetics', 'sugar-cosmetics', 'sugarcosmetics.com', 'Beauty & Personal Care', ['sugar-cosmetics', 'sugarcosmetics'], ['sugarcosmetics.com'], '\bsugar\s*cosmetics\b'],

        // 5. Fashion, Footwear & Eyewear (63-78)
        [63, 'Puma India', 'puma', 'in.puma.com', 'Fashion & Footwear', ['puma', 'puma-india', 'puma-singapore'], ['in.puma.com', 'puma.com'], '\bpuma\b'],
        [64, 'Adidas India', 'adidas', 'adidas.co.in', 'Fashion & Footwear', ['adidas', 'adidas-india'], ['adidas.co.in', 'adidas.com'], '\badidas\b'],
        [65, 'Nike India', 'nike', 'nike.com', 'Fashion & Footwear', ['nike', 'nike-india'], ['nike.com'], '\bnike\b'],
        [66, 'Campus Shoes', 'campus-shoes', 'campusshoes.com', 'Fashion & Footwear', ['campus-shoes', 'campus'], ['campusshoes.com'], '\bcampus(?:\s+shoes)?\b'],
        [67, 'Bata India', 'bata', 'bata.com', 'Fashion & Footwear', ['bata', 'bata-india'], ['bata.com', 'bata.in'], '\bbata\b'],
        [68, 'Red Tape', 'red-tape', 'redtape.com', 'Fashion & Footwear', ['red-tape', 'redtape'], ['redtape.com'], '\bred\s*tape\b'],
        [69, 'Woodland', 'woodland', 'woodlandworldwide.com', 'Fashion & Footwear', ['woodland'], ['woodlandworldwide.com'], '\bwoodland\b'],
        [70, "Levi's India", 'levis', 'levi.in', 'Fashion & Footwear', ['levis', 'levis-india'], ['levi.in', 'levi.com'], "\blevi'?s?\b"],
        [71, 'Pantaloons', 'pantaloons', 'pantaloons.com', 'Fashion & Footwear', ['pantaloons'], ['pantaloons.com'], '\bpantaloons\b'],
        [72, 'Marks & Spencer India', 'marks-and-spencer', 'marksandspencer.in', 'Fashion & Footwear', ['marks-and-spencer', 'marksandspencer'], ['marksandspencer.in'], '\bmarks\s*(?:&|and)\s*spencer\b'],
        [73, 'Westside', 'westside', 'westside.com', 'Fashion & Footwear', ['westside'], ['westside.com'], '\bwestside\b'],
        [74, 'Bewakoof', 'bewakoof', 'bewakoof.com', 'Fashion & Footwear', ['bewakoof'], ['bewakoof.com'], '\bbewakoof\b'],
        [75, 'Snitch', 'snitch', 'snitch.co.in', 'Fashion & Footwear', ['snitch'], ['snitch.co.in'], '\bsnitch\b'],
        [76, 'The Souled Store', 'the-souled-store', 'thesouledstore.com', 'Fashion & Footwear', ['the-souled-store', 'souled-store', 'thesouledstore'], ['thesouledstore.com'], '\bsouled\s*store\b'],
        [77, 'Lenskart', 'lenskart', 'lenskart.com', 'Fashion & Footwear', ['lenskart'], ['lenskart.com'], '\blenskart\b'],
        [78, 'Zivame', 'zivame', 'zivame.com', 'Fashion & Footwear', ['zivame'], ['zivame.com'], '\bzivame\b'],

        // 6. Food, Grocery & Quick Commerce (79-86)
        [79, 'Swiggy', 'swiggy', 'swiggy.com', 'Food & Quick Commerce', ['swiggy'], ['swiggy.com'], '\bswiggy\b'],
        [80, 'Zomato', 'zomato', 'zomato.com', 'Food & Quick Commerce', ['zomato'], ['zomato.com'], '\bzomato\b'],
        [81, 'Dominos India', 'dominos', 'dominos.co.in', 'Food & Quick Commerce', ['dominos', 'dominos-india'], ['dominos.co.in'], "\bdomino'?s\b"],
        [82, 'Pizza Hut', 'pizza-hut', 'pizzahut.co.in', 'Food & Quick Commerce', ['pizza-hut', 'pizzahut'], ['pizzahut.co.in'], '\bpizza\s*hut\b'],
        [83, 'KFC India', 'kfc', 'online.kfc.co.in', 'Food & Quick Commerce', ['kfc', 'kfc-india'], ['online.kfc.co.in', 'kfc.co.in'], '\bkfc\b'],
        [84, 'BigBasket', 'bigbasket', 'bigbasket.com', 'Food & Quick Commerce', ['bigbasket', 'big-basket'], ['bigbasket.com'], '\bbig\s*basket\b'],
        [85, 'Blinkit', 'blinkit', 'blinkit.com', 'Food & Quick Commerce', ['blinkit'], ['blinkit.com'], '\bblinkit\b'],
        [86, 'Zepto', 'zepto', 'zeptonow.com', 'Food & Quick Commerce', ['zepto'], ['zeptonow.com', 'zepto.com'], '\bzepto\b'],

        // 7. Health, Pharmacy & Fitness (87-93)
        [87, 'Tata 1mg', 'tata-1mg', '1mg.com', 'Health & Fitness', ['tata-1mg', '1mg'], ['1mg.com'], '\b(?:tata\s*)?1mg\b'],
        [88, 'PharmEasy', 'pharmeasy', 'pharmeasy.in', 'Health & Fitness', ['pharmeasy'], ['pharmeasy.in'], '\bpharmeasy\b'],
        [89, 'Apollo 24|7', 'apollo-247', 'apollo247.com', 'Health & Fitness', ['apollo-247', 'apollo247', 'apollo-24-7'], ['apollo247.com'], '\bapollo\s*24[\|\s\/]*7\b'],
        [90, 'Netmeds', 'netmeds', 'netmeds.com', 'Health & Fitness', ['netmeds'], ['netmeds.com'], '\bnetmeds\b'],
        [91, 'HealthKart', 'healthkart', 'healthkart.com', 'Health & Fitness', ['healthkart'], ['healthkart.com'], '\bhealthkart\b'],
        [92, 'MuscleBlaze', 'muscleblaze', 'muscleblaze.com', 'Health & Fitness', ['muscleblaze'], ['muscleblaze.com'], '\bmuscle\s*blaze\b'],
        [93, 'Kapiva', 'kapiva', 'kapiva.in', 'Health & Fitness', ['kapiva'], ['kapiva.in'], '\bkapiva\b'],

        // 8. Travel, Hosting & Digital Services (94-100)
        [94, 'MakeMyTrip', 'makemytrip', 'makemytrip.com', 'Travel & Digital', ['makemytrip', 'mmt'], ['makemytrip.com'], '\b(?:make\s*my\s*trip|mmt)\b'],
        [95, 'Goibibo', 'goibibo', 'goibibo.com', 'Travel & Digital', ['goibibo'], ['goibibo.com'], '\bgoibibo\b'],
        [96, 'Cleartrip', 'cleartrip', 'cleartrip.com', 'Travel & Digital', ['cleartrip'], ['cleartrip.com'], '\bcleartrip\b'],
        [97, 'Agoda', 'agoda', 'agoda.com', 'Travel & Digital', ['agoda'], ['agoda.com'], '\bagoda\b'],
        [98, 'Booking.com', 'booking', 'booking.com', 'Travel & Digital', ['booking', 'booking-com'], ['booking.com'], '\bbooking\.com\b'],
        [99, 'Hostinger', 'hostinger', 'hostinger.in', 'Travel & Digital', ['hostinger'], ['hostinger.in', 'hostinger.com'], '\bhostinger\b'],
        [100, 'BigRock', 'bigrock', 'bigrock.in', 'Travel & Digital', ['bigrock'], ['bigrock.in', 'bigrock.com'], '\bbigrock\b'],
    ];

    $catalog = [];
    foreach ($defs as [$rank, $name, $slug, $domain, $group, $slugs, $domains, $regex]) {
        $catalog[] = [
            'rank'    => $rank,
            'name'    => $name,
            'slug'    => $slug,
            'domain'  => $domain,
            'group'   => $group,
            'slugs'   => $slugs,
            'domains' => $domains,
            'regex'   => $regex,
        ];
    }

    return $catalog;
}

/**
 * Return the Top Brand rank (1-100) for a store by slug/domain/name, or null if not in Top 100.
 */
function match_top_brand_rank(string $slug, string $domain = '', string $name = ''): ?int
{
    $slugLow = strtolower(trim($slug));
    $domLow = strtolower(preg_replace('/^www\./i', '', trim($domain)) ?? '');
    $nameLow = strtolower(trim($name));

    foreach (top_brands_catalog() as $b) {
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
        foreach (top_brands_catalog() as $b) {
            if (preg_match('/' . $b['regex'] . '/iu', $nameLow) === 1) {
                return $b['rank'];
            }
        }
    }

    return null;
}

/**
 * Shared MariaDB/MySQL-compatible CASE expression ranking the Top 100 Indian Brands.
 * Tier 2: Top 12 Marketplaces (Ranks 1-12)
 * Tier 1: Remaining Top 88 Category Leaders (Ranks 13-100)
 * Tier 0: All other merchants
 */
function deal_brand_tier_sql(string $storeAlias = 's'): string
{
    $t2Slugs = [];
    $t2Domains = [];
    $t1Slugs = [];
    $t1Domains = [];

    foreach (top_brands_catalog() as $b) {
        $qSlugs = array_map(static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'", $b['slugs']);
        $qDoms = array_map(static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'", $b['domains']);
        if ($b['rank'] <= 12) {
            array_push($t2Slugs, ...$qSlugs);
            array_push($t2Domains, ...$qDoms);
        } else {
            array_push($t1Slugs, ...$qSlugs);
            array_push($t1Domains, ...$qDoms);
        }
    }

    $t2SlugList = implode(', ', array_unique($t2Slugs));
    $t2DomList = implode(', ', array_unique($t2Domains));
    $t1SlugList = implode(', ', array_unique($t1Slugs));
    $t1DomList = implode(', ', array_unique($t1Domains));

    return "CASE
        WHEN LOWER(COALESCE({$storeAlias}.slug, '')) IN ({$t2SlugList})
          OR LOWER(COALESCE({$storeAlias}.domain, '')) IN ({$t2DomList})
        THEN 2
        WHEN LOWER(COALESCE({$storeAlias}.slug, '')) IN ({$t1SlugList})
          OR LOWER(COALESCE({$storeAlias}.domain, '')) IN ({$t1DomList})
        THEN 1
        ELSE 0
    END";
}

/**
 * Shared SQL CASE expression returning exact 1..100 priority rank for Top 100 Brands (9999 for others).
 */
function top_brand_rank_sql(string $storeAlias = 's'): string
{
    $whens = [];
    foreach (top_brands_catalog() as $b) {
        $qSlugs = implode(', ', array_map(static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'", $b['slugs']));
        $qDoms = implode(', ', array_map(static fn (string $v): string => "'" . str_replace("'", "''", $v) . "'", $b['domains']));
        $whens[] = "WHEN LOWER(COALESCE({$storeAlias}.slug, '')) IN ({$qSlugs}) OR LOWER(COALESCE({$storeAlias}.domain, '')) IN ({$qDoms}) THEN {$b['rank']}";
    }

    return "CASE\n        " . implode("\n        ", $whens) . "\n        ELSE 9999\n    END";
}

/**
 * Traffic & Top-Brand priority tier from store/deal/URL text against the Top 100 Brands catalog.
 * Tier 2: Top 12 Multi-Category Marketplaces.
 * Tier 1: Remaining Top 88 Brands (Ranks 13-100).
 * Tier 0: All other merchants.
 */
function deal_brand_priority_tier(string $haystack): int
{
    $hay = mb_strtolower(trim($haystack), 'UTF-8');
    if ($hay === '') {
        return 0;
    }

    foreach (top_brands_catalog() as $b) {
        if (preg_match('/' . $b['regex'] . '/iu', $hay) === 1) {
            return $b['rank'] <= 12 ? 2 : 1;
        }
    }

    return 0;
}

/**
 * Boost heat on clicked/viewed deals so high-traffic deals rise automatically in the Trending tab.
 * Top Brand ('hot') deals preserve their 'hot' section so they stay visible in Top Brand while also
 * appearing dynamically in Trending sorted by clicks and views.
 */
function maybe_promote_deal_to_trending(PDO $pdo, int $dealId): void
{
    if ($dealId <= 0) {
        return;
    }
    try {
        $pdo->prepare(
            "UPDATE deals
             SET feed_section = CASE
                    WHEN feed_section = 'hot' THEN 'hot'
                    WHEN (clicks >= 1 OR views >= 3) THEN 'trending'
                    ELSE feed_section
                 END,
                 heat = GREATEST(heat, LEAST(98, 25 + (clicks * 5) + FLOOR(views / 3)))
             WHERE id = ?
               AND status = 'approved'
               AND (clicks >= 1 OR views >= 3)"
        )->execute([$dealId]);
    } catch (Throwable $e) {
        error_log('Auto-promote trending failed: ' . $e->getMessage());
    }
}

/**
 * Automatically route a newly imported deal into 'hot' (Top Brand) or 'new' (Other Brands):
 * - 'hot' ("Top Brand"): Strictly the Top 100 Indian Brands catalog.
 * - 'new' ("New"): All other brands' deals (later auto-promoted to 'trending' when clicks/traffic arrive).
 *
 * @return array{feed_section: string, initial_heat: int}
 */
function classify_deal_feed_section(
    string $title,
    string $description = '',
    ?float $price = null,
    ?float $mrp = null,
    ?string $couponCode = null,
    string $storeHint = '',
    string $categoryHint = ''
): array {
    $hay = mb_strtolower($storeHint . ' ' . $title . ' ' . $description, 'UTF-8');
    $brandTier = deal_brand_priority_tier($hay);

    $maxPct = 0;
    if ($price !== null && $mrp !== null && $mrp > $price && $mrp > 0) {
        $maxPct = (int) round((($mrp - $price) / $mrp) * 100);
    }
    if (preg_match_all('/(\d{1,2})\s*%\s*(?:off|discount|saving|savings)?/iu', $hay, $pm)) {
        foreach ($pm[1] as $rawPct) {
            $p = (int) $rawPct;
            if ($p > $maxPct && $p <= 99) {
                $maxPct = $p;
            }
        }
    }

    // 1. TOP BRAND ('hot' tab): Strictly the Top 100 Indian Brands
    if ($brandTier === 2) {
        $heat = $maxPct >= 50
            ? max(78, min(95, (int) round($maxPct * 0.96)))
            : ($maxPct >= 25 ? max(70, min(80, 58 + (int) round($maxPct * 0.45))) : 68);
        return ['feed_section' => 'hot', 'initial_heat' => $heat];
    }

    if ($brandTier === 1) {
        $heat = $maxPct >= 40
            ? max(58, min(67, (int) round($maxPct * 0.85)))
            : ($maxPct >= 20 ? max(52, min(60, 44 + (int) round($maxPct * 0.4))) : 50);
        return ['feed_section' => 'hot', 'initial_heat' => $heat];
    }

    // 2. NEW ('new' tab): All other brands (promoted to 'trending' once clicks/views arrive)
    $heat = $maxPct >= 30 ? max(12, min(30, (int) round($maxPct * 0.4))) : 4;
    return ['feed_section' => 'new', 'initial_heat' => $heat];
}

/**
 * Match a product URL host against known store domains, preferring stores for $preferredCountry when domains collide.
 */
function detect_store_id(string $url, ?array $stores = null, ?string $preferredCountry = null): ?int
{
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        return null;
    }

    $host = strtolower(preg_replace('/^www\./i', '', $host));
    $stores = $stores ?? get_stores();
    $pref = $preferredCountry !== null ? strtoupper(trim($preferredCountry)) : null;

    if ($pref !== null && in_array($pref, ['IN', 'US'], true)) {
        usort($stores, static function (array $a, array $b) use ($pref): int {
            $aMatch = (strtoupper((string) ($a['country'] ?? 'IN')) === $pref) ? 0 : 1;
            $bMatch = (strtoupper((string) ($b['country'] ?? 'IN')) === $pref) ? 0 : 1;
            return $aMatch <=> $bMatch;
        });
    }

    foreach ($stores as $store) {
        $domain = strtolower(preg_replace('/^www\./i', '', trim((string) ($store['domain'] ?? ''))));
        if ($domain === '') {
            continue;
        }
        if ($host === $domain || str_ends_with($host, '.' . $domain)) {
            return (int) $store['id'];
        }
    }

    return null;
}

/**
 * Build the outbound affiliate URL from DB URL and store affiliate type.
 */
function make_affiliate_url(string $url, ?string $affiliateType, ?string $affiliateValue = null): string
{
    if (!is_http_url($url)) {
        return '';
    }

    if ($affiliateType === 'tag') {
        $parts = parse_url($url);
        if ($parts === false || empty($parts['host']) || empty($parts['scheme'])) {
            return $url;
        }

        $hostLow = strtolower((string) $parts['host']);
        $isAmazonCom = ($hostLow === 'amazon.com' || str_ends_with($hostLow, '.amazon.com'));
        $amazonTag = $isAmazonCom
            ? (trim(setting('amazon_us_tag')) ?: trim((string) $affiliateValue))
            : trim(setting('amazon_tag'));

        $params = [];
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $params);
        }
        unset($params['tag']);
        if ($amazonTag !== '') {
            $params['tag'] = $amazonTag;
        }

        $queryStr = !empty($params) ? '?' . http_build_query($params) : '';
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        $path = $parts['path'] ?? '';
        $fragment = isset($parts['fragment']) && $parts['fragment'] !== '' ? '#' . $parts['fragment'] : '';

        return strtolower($parts['scheme']) . '://' . $parts['host'] . $port . $path . $queryStr . $fragment;
    }

    return $url;
}

/**
 * Check if a URL already uses a partner/aggregator affiliate link (EarnKaro, etc.)
 * whose query/tracking parameters must be preserved untouched.
 */
function is_partner_affiliate_url(string $url): bool
{
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        return false;
    }

    $host = strtolower(preg_replace('/^www\./i', '', $host));
    foreach (['ekaro.in', 'earnkaro.com', 'fktr.in', 'fkrt.cc', 'bitli.in', 'myntr.it', 'ajiio.in', 'extp.in', 'wishlink.com', 'spoo.me', 'linksredirect.com', 'clnk.in', 'tidd.ly'] as $dom) {
        if ($host === $dom || str_ends_with($host, '.' . $dom)) {
            return true;
        }
    }
    return false;
}

/**
 * Convert and persist a deal's URL with the store's affiliate parameters (Amazon tag or Cuelinks API v3).
 */
function convert_deal_affiliate_url(int $dealId): ?string
{
    if ($dealId <= 0) {
        return null;
    }

    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT d.url, d.country, s.affiliate_type, s.affiliate_value
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         WHERE d.id = ?
         LIMIT 1'
    );
    $stmt->execute([$dealId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $currentUrl = (string) ($row['url'] ?? '');
    if (!is_http_url($currentUrl)) {
        return null;
    }

    if (is_partner_affiliate_url($currentUrl)) {
        return $currentUrl;
    }

    $affType = (string) ($row['affiliate_type'] ?? '');
    $dealCountry = strtoupper(trim((string) ($row['country'] ?? 'IN')));
    $cleaned = clean_deal_url($currentUrl);
    $converted = '';

    $amazonTagConfigured = trim(setting('amazon_tag')) !== '';
    $shouldTryCuelinks = (
        $dealCountry !== 'US'
        && (
            $affType === 'cuelinks'
            || ($affType === '' && setting('cuelinks_auto_convert', '1') === '1')
            || ($affType === 'tag' && !$amazonTagConfigured && setting('cuelinks_auto_convert', '1') === '1')
        )
    );

    if ($shouldTryCuelinks && function_exists('cuelinks_convert_url') && cuelinks_get_api_key() !== '') {
        $cueRes = cuelinks_convert_url($cleaned);
        if (!empty($cueRes['ok']) && is_http_url((string) ($cueRes['tracking_url'] ?? ''))) {
            $converted = (string) $cueRes['tracking_url'];
        }
    }

    if ($converted === '') {
        $converted = make_affiliate_url(
            $cleaned,
            $row['affiliate_type'] ?? null,
            $row['affiliate_value'] ?? null
        );
    }

    if (is_http_url($converted) && $converted !== $currentUrl) {
        $pdo->prepare('UPDATE deals SET url = ? WHERE id = ?')->execute([$converted, $dealId]);
    }

    return $converted !== '' ? $converted : $currentUrl;
}

/**
 * Build clean region-aware deal detail URL: /deal/<slug> (IN) or /us/deal/<slug> (US).
 */
function deal_url(string $slug, ?string $country = null): string
{
    return geo_region_url('deal/' . rawurlencode($slug), $country);
}

/**
 * Build clean region-aware category URL: /category/<slug> or /us/category/<slug>.
 */
function category_url(string $slug, ?string $country = null): string
{
    return geo_region_url('category/' . rawurlencode($slug), $country);
}

/**
 * Build clean region-aware store URL: /store/<slug> or /us/store/<slug>.
 */
function store_url(string $slug, ?string $country = null): string
{
    return geo_region_url('store/' . rawurlencode($slug), $country);
}

/**
 * Render admin-configured AdSense / display ad unit safely inside a non-intrusive wrapper.
 * Outputs nothing when settings.ads_code is empty.
 */
function render_ad_slot(string $slotClass = ''): string
{
    $adsCode = trim(setting('ads_code'));
    if ($adsCode === '') {
        return '';
    }

    return '<div class="ad-slot-card card p-3 text-center ' . e($slotClass) . '">'
        . '<div class="text-uppercase text-muted-custom mb-2" style="font-size: 0.7rem; letter-spacing: 0.06em;">Advertisement</div>'
        . '<div class="ad-slot-inner">' . $adsCode . '</div>'
        . '</div>';
}

/**
 * Compute discount percentage from price and MRP.
 */
function discount_percent($price, $mrp): int
{
    if ($price === null || $mrp === null || $price === '' || $mrp === '') {
        return 0;
    }
    $p = (float) $price;
    $m = (float) $mrp;
    if ($m <= 0 || $m <= $p) {
        return 0;
    }
    return (int) round(($m - $p) / $m * 100);
}

/**
 * Format rupee value cleanly without unnecessary .00 decimals.
 */
function format_rupees($amount): string
{
    if ($amount === null || $amount === '') {
        return '';
    }
    $num = (float) $amount;
    if (abs($num - round($num)) < 0.005) {
        return number_format($num, 0, '.', ',');
    }
    return number_format($num, 2, '.', ',');
}

/**
 * Human-readable relative time in English.
 */
function time_ago(string $datetime): string
{
    $ts = strtotime($datetime);
    if ($ts === false) {
        return '';
    }

    $diff = max(0, time() - $ts);
    if ($diff < 60) {
        return 'just now';
    }
    if ($diff < 3600) {
        $m = (int) floor($diff / 60);
        return $m . ($m === 1 ? ' minute ago' : ' minutes ago');
    }
    if ($diff < 86400) {
        $h = (int) floor($diff / 3600);
        return $h . ($h === 1 ? ' hour ago' : ' hours ago');
    }
    if ($diff < 2592000) {
        $d = (int) floor($diff / 86400);
        return $d . ($d === 1 ? ' day ago' : ' days ago');
    }
    if ($diff < 31536000) {
        $mo = (int) floor($diff / 2592000);
        return $mo . ($mo === 1 ? ' month ago' : ' months ago');
    }
    $y = (int) floor($diff / 31536000);
    return $y . ($y === 1 ? ' year ago' : ' years ago');
}

/**
 * Check if a deal is expired either by status or expires_at timestamp.
 */
function is_deal_expired(array $deal): bool
{
    if (($deal['status'] ?? '') === 'expired') {
        return true;
    }
    if (!empty($deal['expires_at'])) {
        $expTs = strtotime((string) $deal['expires_at']);
        if ($expTs !== false && $expTs < time()) {
            return true;
        }
    }
    return false;
}

/**
 * Permanently delete expired deals (and their local image files) to keep DB storage & queries lean.
 * Deletes both status='expired' and overdue approved/pending deals (expires_at <= NOW()).
 */
function purge_expired_deals(PDO $pdo, int $batchLimit = 200): int
{
    $limit = max(1, min(2000, $batchLimit));
    $rows = $pdo->query(
        "SELECT id, image
         FROM deals
         WHERE status = 'expired'
            OR (expires_at IS NOT NULL AND expires_at <= NOW())
         ORDER BY id ASC
         LIMIT " . $limit
    )->fetchAll();

    if (empty($rows)) {
        return 0;
    }

    $ids = [];
    $imagePaths = [];
    foreach ($rows as $row) {
        $did = (int) ($row['id'] ?? 0);
        if ($did <= 0) {
            continue;
        }
        $ids[] = $did;
        $img = trim((string) ($row['image'] ?? ''));
        if ($img !== '') {
            $imagePaths[$img] = true;
        }
    }

    if (empty($ids)) {
        return 0;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    try {
        $imgStmt = $pdo->prepare("SELECT image_path FROM deal_images WHERE deal_id IN ($placeholders)");
        $imgStmt->execute($ids);
        foreach ($imgStmt->fetchAll(PDO::FETCH_COLUMN) as $extraPath) {
            $extraPath = trim((string) $extraPath);
            if ($extraPath !== '') {
                $imagePaths[$extraPath] = true;
            }
        }
    } catch (Throwable $e) {
        error_log('Purge deal_images lookup skipped: ' . $e->getMessage());
    }

    $delStmt = $pdo->prepare("DELETE FROM deals WHERE id IN ($placeholders)");
    $delStmt->execute($ids);
    $deletedCount = $delStmt->rowCount();

    foreach (array_keys($imagePaths) as $relPath) {
        delete_deal_image_file($relPath);
    }

    return $deletedCount;
}

/**
 * Mark overdue approved/pending deals (expires_at <= NOW()) as status='expired'
 * WITHOUT deleting them, preserving URLs at HTTP 200 with "Expired" SEO handling.
 */
function mark_overdue_deals_expired(PDO $pdo, int $batchLimit = 200): int
{
    $limit = max(1, min(2000, $batchLimit));
    $stmt = $pdo->prepare(
        "UPDATE deals
         SET status = 'expired'
         WHERE status IN ('approved', 'pending')
           AND expires_at IS NOT NULL
           AND expires_at <= NOW()
         LIMIT {$limit}"
    );
    $stmt->execute();
    return $stmt->rowCount();
}

/**
 * Automatically transition overdue deals to status='expired' (never deleting them to avoid 404s).
 * Throttled once per 60 seconds per session to keep read pages fast.
 */
function auto_expire_overdue_deals(): void
{
    $now = time();
    $lastRun = (int) ($_SESSION['last_auto_expire_ts'] ?? 0);
    if (($now - $lastRun) < 60) {
        return;
    }
    $_SESSION['last_auto_expire_ts'] = $now;

    global $pdo;
    try {
        mark_overdue_deals_expired($pdo, 200);
    } catch (Throwable $e) {
        error_log('Auto-expire overdue deals failed: ' . $e->getMessage());
    }
}

/**
 * Validate, resize (max 800px wide via GD when available), and save an uploaded deal image.
 *
 * @return array{path: ?string, error: ?string}
 */
function handle_image_upload(array $file): array
{
    $errCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($errCode === UPLOAD_ERR_NO_FILE) {
        return ['path' => null, 'error' => null];
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        return ['path' => null, 'error' => 'Image upload failed. Please try again.'];
    }

    $tmpPath = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);

    if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
        return ['path' => null, 'error' => 'Invalid image upload.'];
    }
    if ($size <= 0 || $size > 2 * 1024 * 1024) {
        return ['path' => null, 'error' => 'Image must be smaller than 2 MB.'];
    }

    $imgInfo = @getimagesize($tmpPath);
    if ($imgInfo === false) {
        return ['path' => null, 'error' => 'Please upload a valid image file (JPG, PNG, or WEBP).'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string) finfo_file($finfo, $tmpPath) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($mimeToExt[$mime])) {
        return ['path' => null, 'error' => 'Only JPG, PNG, or WEBP images are allowed.'];
    }
    $useWebp = function_exists('imagecreatetruecolor') && function_exists('imagewebp');
    $ext = $useWebp ? 'webp' : $mimeToExt[$mime];

    $subDir = 'uploads/deals/' . date('Y/m');
    $absDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $subDir);
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
        error_log('Failed creating upload dir: ' . $absDir);
        return ['path' => null, 'error' => 'Server error while saving image.'];
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $relPath = $subDir . '/' . $filename;
    $absPath = $absDir . DIRECTORY_SEPARATOR . $filename;

    // Resize & re-encode to WebP (or source format fallback) to strip metadata & payloads
    if (function_exists('imagecreatetruecolor')) {
        $srcImg = match ($mime) {
            'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($tmpPath) : false,
            'image/png'  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($tmpPath) : false,
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            default      => false,
        };

        if ($srcImg === false) {
            return ['path' => null, 'error' => 'Please upload a valid image file.'];
        }

        if (function_exists('imagepalettetotruecolor') && !imageistruecolor($srcImg)) {
            @imagepalettetotruecolor($srcImg);
        }

        $origW = imagesx($srcImg);
        $origH = imagesy($srcImg);
        $maxW = 800;

        if ($origW > $maxW && $origH > 0) {
            $newW = $maxW;
            $newH = max(1, (int) round($origH * ($maxW / $origW)));
            $dstImg = imagecreatetruecolor($newW, $newH);

            if ($mime === 'image/png' || $mime === 'image/webp' || $useWebp) {
                imagealphablending($dstImg, false);
                imagesavealpha($dstImg, true);
                $transparent = imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
                imagefilledrectangle($dstImg, 0, 0, $newW, $newH, $transparent);
            }

            imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
            imagedestroy($srcImg);
            $outImg = $dstImg;
        } else {
            $outImg = $srcImg;
            if ($mime === 'image/png' || $mime === 'image/webp' || $useWebp) {
                imagealphablending($outImg, false);
                imagesavealpha($outImg, true);
            }
        }

        if ($useWebp) {
            $saved = @imagewebp($outImg, $absPath, 85);
        } else {
            $saved = match ($mime) {
                'image/jpeg' => imagejpeg($outImg, $absPath, 85),
                'image/png'  => imagepng($outImg, $absPath, 6),
                default      => false,
            };
        }
        imagedestroy($outImg);

        if (!$saved) {
            return ['path' => null, 'error' => 'Could not save the image.'];
        }
        return ['path' => $relPath, 'error' => null];
    }

    // Fallback when GD extension is not loaded in php.ini (already verified by getimagesize + finfo)
    if (!move_uploaded_file($tmpPath, $absPath)) {
        return ['path' => null, 'error' => 'Failed to move uploaded image.'];
    }

    return ['path' => $relPath, 'error' => null];
}

/**
 * Validate and upload multiple deal images from $_FILES['images'] (or single $_FILES['image']).
 *
 * @return array{paths: string[], error: ?string}
 */
function handle_multi_image_upload(array $filesInput, int $maxFiles = 6): array
{
    $normalized = [];
    if (isset($filesInput['name']) && is_array($filesInput['name'])) {
        $count = count($filesInput['name']);
        for ($i = 0; $i < $count; $i++) {
            $err = (int) ($filesInput['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $normalized[] = [
                'name'     => $filesInput['name'][$i] ?? '',
                'type'     => $filesInput['type'][$i] ?? '',
                'tmp_name' => $filesInput['tmp_name'][$i] ?? '',
                'error'    => $err,
                'size'     => (int) ($filesInput['size'][$i] ?? 0),
            ];
        }
    } elseif (isset($filesInput['error']) && (int) $filesInput['error'] !== UPLOAD_ERR_NO_FILE) {
        $normalized[] = $filesInput;
    }

    if (empty($normalized)) {
        return ['paths' => [], 'error' => null];
    }

    if (count($normalized) > $maxFiles) {
        return ['paths' => [], 'error' => 'You can upload up to ' . $maxFiles . ' images per deal.'];
    }

    $savedPaths = [];
    foreach ($normalized as $singleFile) {
        $res = handle_image_upload($singleFile);
        if ($res['error'] !== null) {
            foreach ($savedPaths as $p) {
                delete_deal_image_file($p);
            }
            return ['paths' => [], 'error' => $res['error']];
        }
        if (!empty($res['path'])) {
            $savedPaths[] = (string) $res['path'];
        }
    }

    return ['paths' => $savedPaths, 'error' => null];
}

/**
 * Delete a stored deal image file safely from disk.
 */
function delete_deal_image_file(?string $relPath): void
{
    $relPath = trim((string) $relPath);
    if ($relPath === '' || !str_starts_with($relPath, 'uploads/deals/')) {
        return;
    }
    $abs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
    if (is_file($abs)) {
        @unlink($abs);
    }
}

/**
 * Validate raw image bytes (JPG, PNG, WEBP <= 5MB) and save safely under uploads/deals/Y/m/.
 */
function save_downloaded_deal_image_bytes(string $rawBytes): ?string
{
    $len = strlen($rawBytes);
    if ($len <= 0 || $len > 5 * 1024 * 1024) {
        return null;
    }

    $info = @getimagesizefromstring($rawBytes);
    if ($info === false || empty($info['mime'])) {
        return null;
    }

    $mimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    $mime = strtolower((string) $info['mime']);
    if (!isset($mimeToExt[$mime])) {
        return null;
    }

    $subDir = 'uploads/deals/' . date('Y/m');
    $absDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $subDir);
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true) && !is_dir($absDir)) {
        error_log('Failed creating upload dir for Telegram image: ' . $absDir);
        return null;
    }

    $ext = $mimeToExt[$mime];
    $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    $relPath = $subDir . '/' . $filename;
    $absPath = $absDir . DIRECTORY_SEPARATOR . $filename;

    if (file_put_contents($absPath, $rawBytes) === false) {
        return null;
    }

    return $relPath;
}

/**
 * Verify that a deal image URL is either a remote HTTP(S) URL or an existing local file under uploads/ or assets/.
 */
function deal_image_exists(?string $imagePath): bool
{
    $raw = trim((string) $imagePath);
    if ($raw === '') {
        return false;
    }
    if (preg_match('#^https?://#i', $raw) === 1) {
        return true;
    }
    $pathOnly = strtok($raw, '?#');
    $rel = ltrim(str_replace('\\', '/', (string) $pathOnly), '/');
    if (str_starts_with($rel, 'uploads/') || str_starts_with($rel, 'assets/')) {
        $abs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        return is_file($abs);
    }
    return true;
}

/**
 * Resolve verified brand/store logo path for a deal or store row using cached get_stores().
 */
function deal_store_logo(array $row): string
{
    $direct = trim((string) ($row['store_logo'] ?? ($row['logo'] ?? '')));
    if ($direct !== '' && deal_image_exists($direct)) {
        return $direct;
    }

    $storeId = (int) ($row['store_id'] ?? 0);
    $storeSlug = strtolower(trim((string) ($row['store_slug'] ?? ($row['slug'] ?? ''))));
    foreach (get_stores() as $st) {
        if (($storeId > 0 && (int) ($st['id'] ?? 0) === $storeId) || ($storeSlug !== '' && strtolower((string) ($st['slug'] ?? '')) === $storeSlug)) {
            $logo = trim((string) ($st['logo'] ?? ''));
            if ($logo !== '' && deal_image_exists($logo)) {
                return $logo;
            }
            break;
        }
    }

    return '';
}

/**
 * Fetch ordered gallery images for a deal, falling back to deals.image or verified store logo.
 *
 * @return array<int, array{id: int, image_path: string, sort_order: int}>
 */
function get_deal_images(int $dealId, ?string $fallbackImage = null, ?string $storeLogoFallback = null): array
{
    global $pdo;
    $rows = [];
    if ($dealId > 0) {
        try {
            $stmt = $pdo->prepare(
                'SELECT id, image_path, sort_order
                 FROM deal_images
                 WHERE deal_id = ?
                 ORDER BY sort_order ASC, id ASC'
            );
            $stmt->execute([$dealId]);
            $rows = $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('Failed loading deal_images: ' . $e->getMessage());
        }
    }

    $validRows = [];
    foreach ($rows as $r) {
        $imgPath = (string) ($r['image_path'] ?? '');
        if (deal_image_exists($imgPath)) {
            $validRows[] = [
                'id'         => (int) $r['id'],
                'image_path' => $imgPath,
                'sort_order' => (int) $r['sort_order'],
            ];
        }
    }
    if (!empty($validRows)) {
        return $validRows;
    }

    $cleanFallback = trim((string) $fallbackImage);
    if ($cleanFallback !== '' && deal_image_exists($cleanFallback)) {
        return [[
            'id'         => 0,
            'image_path' => $cleanFallback,
            'sort_order' => 0,
        ]];
    }

    $cleanStoreLogo = trim((string) $storeLogoFallback);
    if ($cleanStoreLogo !== '' && deal_image_exists($cleanStoreLogo)) {
        return [[
            'id'         => 0,
            'image_path' => $cleanStoreLogo,
            'sort_order' => 0,
        ]];
    }

    return [];
}

/**
 * Append uploaded image paths to deal_images and keep deals.image synced to the first image.
 *
 * @param string[] $paths
 */
function add_deal_images(int $dealId, array $paths): void
{
    if ($dealId <= 0 || empty($paths)) {
        return;
    }

    global $pdo;
    $maxSortStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), -1) FROM deal_images WHERE deal_id = ?');
    $maxSortStmt->execute([$dealId]);
    $nextOrder = ((int) $maxSortStmt->fetchColumn()) + 1;

    // Preserve any legacy deals.image as sort_order 0 before appending new ones
    $dealImgStmt = $pdo->prepare('SELECT image FROM deals WHERE id = ? LIMIT 1');
    $dealImgStmt->execute([$dealId]);
    $existingMain = trim((string) ($dealImgStmt->fetchColumn() ?: ''));

    if ($nextOrder === 0 && $existingMain !== '') {
        $pdo->prepare('INSERT INTO deal_images (deal_id, image_path, sort_order) VALUES (?, ?, 0)')
            ->execute([$dealId, $existingMain]);
        $nextOrder = 1;
    }

    $ins = $pdo->prepare('INSERT INTO deal_images (deal_id, image_path, sort_order) VALUES (?, ?, ?)');
    foreach ($paths as $path) {
        $p = trim((string) $path);
        if ($p === '') {
            continue;
        }
        $ins->execute([$dealId, $p, $nextOrder]);
        $nextOrder++;
    }

    sync_deal_cover_image($dealId);
}

/**
 * Sync deals.image with the first ordered image in deal_images.
 */
function sync_deal_cover_image(int $dealId): void
{
    if ($dealId <= 0) {
        return;
    }

    global $pdo;
    $firstStmt = $pdo->prepare(
        'SELECT image_path FROM deal_images WHERE deal_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1'
    );
    $firstStmt->execute([$dealId]);
    $first = $firstStmt->fetchColumn();

    $pdo->prepare('UPDATE deals SET image = ? WHERE id = ?')
        ->execute([$first !== false ? (string) $first : null, $dealId]);
}

/**
 * Determine "Get Deal" href and click-tracking attributes based on store affiliate_type.
 *
 * @return array{href: string, track_url: string}
 */
function deal_action_link(array $deal): array
{
    $dealId = (int) ($deal['id'] ?? 0);
    $affType = (string) ($deal['affiliate_type'] ?? '');

    if ($affType === 'tag') {
        return [
            'href'      => url('go.php?id=' . $dealId),
            'track_url' => '',
        ];
    }

    $origUrl = (string) ($deal['url'] ?? '');
    return [
        'href'      => is_http_url($origUrl) ? $origUrl : url(''),
        'track_url' => url('go.php?id=' . $dealId . '&count=1'),
    ];
}

/**
 * Fetch the current user's vote values (+1 / -1) for a list of deal IDs in one query.
 *
 * @param int[] $dealIds
 * @return array<int, int> Map of deal_id => value
 */
function fetch_user_votes(array $dealIds, ?int $userId): array
{
    if (!$userId || empty($dealIds)) {
        return [];
    }

    global $pdo;
    $ids = array_values(array_unique(array_filter(array_map('intval', $dealIds), static fn (int $id): bool => $id > 0)));
    if (empty($ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT deal_id, value FROM votes WHERE user_id = ? AND deal_id IN ({$placeholders})"
    );
    $stmt->execute(array_merge([$userId], $ids));

    $map = [];
    while ($row = $stmt->fetch()) {
        $map[(int) $row['deal_id']] = (int) $row['value'];
    }
    return $map;
}

/**
 * Fetch the current user's bookmarked deal IDs in one query.
 *
 * @param int[] $dealIds
 * @return array<int, bool> Map of deal_id => true
 */
function fetch_user_bookmarks(array $dealIds, ?int $userId): array
{
    if (!$userId || empty($dealIds)) {
        return [];
    }

    global $pdo;
    $ids = array_values(array_unique(array_filter(array_map('intval', $dealIds), static fn (int $id): bool => $id > 0)));
    if (empty($ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    try {
        $stmt = $pdo->prepare(
            "SELECT deal_id FROM bookmarks WHERE user_id = ? AND deal_id IN ({$placeholders})"
        );
        $stmt->execute(array_merge([$userId], $ids));
        $map = [];
        while ($row = $stmt->fetch()) {
            $map[(int) $row['deal_id']] = true;
        }
        return $map;
    } catch (Throwable $e) {
        error_log('Bookmarks lookup failed: ' . $e->getMessage());
        return [];
    }
}

/**
 * Format heat score text and CSS class.
 *
 * @return array{text: string, class: string}
 */
function heat_presentation(int $heat): array
{
    if ($heat > 0) {
        return ['text' => $heat . '° 🔥', 'class' => 'heat-hot'];
    }
    if ($heat < 0) {
        return ['text' => $heat . '° ❄️', 'class' => 'heat-cold'];
    }
    return ['text' => '0°', 'class' => 'heat-neutral'];
}

/**
 * Render the Hot (+1) / Cold (-1) voting widget with live heat display.
 */
function render_vote_widget(int $dealId, int $heat, int $userVote = 0): string
{
    $pres = heat_presentation($heat);
    ob_start();
    ?>
    <div class="vote-widget" data-deal-id="<?= $dealId ?>">
        <button type="button"
                class="btn vote-btn vote-up <?= $userVote === 1 ? 'active' : '' ?>"
                data-vote="1"
                data-deal-id="<?= $dealId ?>"
                aria-label="Hot vote (+1)"
                title="Hot (+1)">
            &uarr;
        </button>
        <span class="vote-heat <?= e($pres['class']) ?>" data-heat-display="<?= $dealId ?>">
            <?= e($pres['text']) ?>
        </span>
        <button type="button"
                class="btn vote-btn vote-down <?= $userVote === -1 ? 'active' : '' ?>"
                data-vote="-1"
                data-deal-id="<?= $dealId ?>"
                aria-label="Cold vote (-1)"
                title="Cold (-1)">
            &darr;
        </button>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Render a single deal card for feed listings (reference-inspired compact horizontal card).
 * Pass $isPriority = true on above-the-fold cards (first 2) for fetchpriority="high" LCP boost.
 */
function deal_card(array $deal, int $userVote = 0, bool $isBookmarked = false, bool $isPriority = false): string
{
    $dealId = (int) ($deal['id'] ?? 0);
    $heat = (int) ($deal['heat'] ?? 0);
    $commentCount = (int) ($deal['comment_count'] ?? 0);
    $expired = is_deal_expired($deal);
    $dealCountry = geo_normalize_country($deal['country'] ?? 'IN');
    $dealCurrency = strtoupper(trim((string) ($deal['currency'] ?? geo_currency_for_country($dealCountry))));
    $isUsDeal = ($dealCountry === 'US');
    $detailHref = deal_url((string) $deal['slug'], $dealCountry);
    $action = deal_action_link($deal);
    $pct = discount_percent($deal['price'] ?? null, $deal['mrp'] ?? null);
    $hasPrice = ($deal['price'] !== null && $deal['price'] !== '');
    $hasMrp = ($deal['mrp'] !== null && $deal['mrp'] !== '' && (float) $deal['mrp'] > (float) ($deal['price'] ?? 0));
    $hasPriceDrop = ($hasPrice && !empty($deal['previous_price']) && (float) $deal['previous_price'] > (float) $deal['price']);
    $catName = (string) ($deal['category_name'] ?? 'Deal');
    $catSlug = (string) ($deal['category_slug'] ?? '');
    $storeName = (string) ($deal['store_name'] ?? '');
    $storeSlug = (string) ($deal['store_slug'] ?? '');
    $userName = (string) ($deal['user_name'] ?? 'Member');
    $userInitial = strtoupper(mb_substr($userName, 0, 1, 'UTF-8') ?: 'M');
    $coupon = trim((string) ($deal['coupon_code'] ?? ''));
    $imgAlt = (string) $deal['title'] . ($isUsDeal ? ' US deal' : ' price in India') . ($storeName !== '' ? (' at ' . $storeName) : '');
    $imgPerfAttr = $isPriority ? 'fetchpriority="high"' : 'loading="lazy"';
    $storeLogoRel = deal_store_logo($deal);
    $hasDealOwnImg = (!empty($deal['image']) && deal_image_exists((string) $deal['image']));
    $thumbImgRel = $hasDealOwnImg ? (string) $deal['image'] : $storeLogoRel;

    ob_start();
    ?>
    <article class="deal-card deal-card-clickable <?= $expired ? 'deal-card-expired' : '' ?>" data-deal-id="<?= $dealId ?>" data-deal-href="<?= e($detailHref) ?>">
        <div class="deal-card-grid">
            <!-- Thumbnail (122x122 desktop / 78x78 mobile) -->
            <a href="<?= e($detailHref) ?>" class="deal-thumb-wrap flex-shrink-0 text-decoration-none">
                <?php if ($thumbImgRel !== ''): ?>
                    <img src="<?= e(url($thumbImgRel)) ?>"
                         alt="<?= e($imgAlt) ?>"
                         width="122"
                         height="122"
                         class="deal-thumb-img<?= $hasDealOwnImg ? '' : ' p-2 bg-white' ?>"
                         <?= $imgPerfAttr ?>
                         decoding="async">
                <?php else: ?>
                    <div class="deal-thumb-placeholder">
                        <span class="deal-thumb-cat"><?= e(mb_substr($catName, 0, 2, 'UTF-8')) ?></span>
                        <span class="small text-muted-custom"><?= e($catName) ?></span>
                    </div>
                <?php endif; ?>
            </a>

            <!-- Main Content -->
            <div class="deal-card-body min-w-0">
                <!-- Top Micro Row: Time + Category on left, Heat Meter on right -->
                <div class="deal-card-top">
                    <div class="d-flex flex-wrap align-items-center gap-2 deal-meta-row text-muted-custom">
                        <span><?= e(time_ago((string) $deal['created_at'])) ?></span>
                        <?php if ($catSlug !== ''): ?>
                            <a href="<?= e(category_url($catSlug, $dealCountry)) ?>" class="deal-cat-badge text-decoration-none">
                                <?= e($catName) ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($expired): ?>
                            <span class="badge text-bg-secondary">Expired</span>
                        <?php endif; ?>
                    </div>
                    <div class="flex-shrink-0">
                        <?= render_vote_widget($dealId, $heat, $userVote) ?>
                    </div>
                </div>

                <!-- Deal Title -->
                <h2 class="deal-card-title">
                    <a href="<?= e($detailHref) ?>" class="text-decoration-none text-dark">
                        <?= e((string) $deal['title']) ?>
                    </a>
                </h2>

                <!-- Price + MRP/Reg. + % Off + Store -->
                <div class="deal-price-row tabular-nums">
                    <?php if ($hasPrice): ?>
                        <?php if ((float) $deal['price'] <= 0): ?>
                            <span class="deal-price text-success">FREE</span>
                        <?php else: ?>
                            <span class="deal-price"><?= e(format_deal_price($deal['price'], $dealCurrency, false)) ?></span>
                        <?php endif; ?>
                    <?php endif; ?>

                    <?php if ($hasMrp): ?>
                        <span class="deal-mrp"><?= $isUsDeal ? 'Reg. ' : '' ?><?= e(format_deal_price($deal['mrp'], $dealCurrency, false)) ?></span>
                    <?php endif; ?>

                    <?php if ($pct > 0): ?>
                        <span class="deal-discount-text"><?= $isUsDeal ? ('Save ' . $pct . '%') : ($pct . '% Off') ?></span>
                    <?php endif; ?>

                    <?php if ($hasPriceDrop): ?>
                        <span class="badge rounded-pill text-bg-success-subtle text-success border border-success-subtle"
                              title="Previously <?= e(format_deal_price($deal['previous_price'], $dealCurrency, false)) ?>">
                            &darr; Price Dropped
                        </span>
                    <?php endif; ?>

                    <?php if ($storeName !== ''): ?>
                        <span class="text-muted-custom">&middot;</span>
                        <?php if ($storeSlug !== ''): ?>
                            <a href="<?= e(store_url($storeSlug, $dealCountry)) ?>" class="small fw-semibold text-muted-custom text-decoration-none d-inline-flex align-items-center gap-1">
                                <?php if ($storeLogoRel !== ''): ?>
                                    <img src="<?= e(url($storeLogoRel)) ?>" alt="" width="16" height="16" class="rounded-1 object-fit-contain" loading="lazy">
                                <?php endif; ?>
                                <span><?= e($storeName) ?></span>
                            </a>
                        <?php else: ?>
                            <span class="small fw-semibold text-muted-custom d-inline-flex align-items-center gap-1">
                                <?php if ($storeLogoRel !== ''): ?>
                                    <img src="<?= e(url($storeLogoRel)) ?>" alt="" width="16" height="16" class="rounded-1 object-fit-contain" loading="lazy">
                                <?php endif; ?>
                                <span><?= e($storeName) ?></span>
                            </span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Bottom Row: Author on left, Coupon + Comments + CTA on right -->
                <div class="deal-card-bottom">
                    <a href="<?= e(url('profile.php?id=' . (int) ($deal['user_id'] ?? 0))) ?>" class="deal-author-pill text-decoration-none">
                        <span class="avatar-circle"><?= e($userInitial) ?></span>
                        <span><?= e($userName) ?></span>
                    </a>

                    <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
                        <?php if ($coupon !== ''): ?>
                            <span class="coupon-chip" title="Coupon code">
                                <?= e($coupon) ?>
                            </span>
                        <?php endif; ?>

                        <button type="button"
                                class="btn btn-light border btn-sm bookmark-btn deal-micro-btn <?= $isBookmarked ? 'active' : '' ?>"
                                data-bookmark-deal="<?= $dealId ?>"
                                aria-label="Bookmark deal"
                                title="<?= $isBookmarked ? 'Remove bookmark' : 'Save bookmark' ?>">
                            <svg width="14" height="14" fill="<?= $isBookmarked ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                            </svg>
                        </button>

                        <a href="<?= e($detailHref . '#comments') ?>"
                           class="btn btn-light border btn-sm deal-micro-btn d-inline-flex align-items-center gap-1 text-muted-custom"
                           title="Comments">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
                            </svg>
                            <span class="tabular-nums"><?= $commentCount ?></span>
                        </a>

                        <?php if ($expired): ?>
                            <button type="button" class="btn btn-secondary deal-cta-btn" disabled aria-disabled="true">
                                Expired
                            </button>
                        <?php else: ?>
                            <a href="<?= e($action['href']) ?>"
                               <?php if ($action['track_url'] !== ''): ?>data-track-url="<?= e($action['track_url']) ?>"<?php endif; ?>
                               target="_blank"
                               rel="nofollow sponsored noopener"
                               class="btn btn-primary-custom deal-cta-btn">
                                Get Deal &rarr;
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </article>
    <?php
    return (string) ob_get_clean();
}
