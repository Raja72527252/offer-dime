<?php
/**
 * Telegram Bot API helper for automatically sharing deals to a Telegram Channel.
 */

/**
 * Send a raw HTML message (and optional local photo via CURLFile) to Telegram.
 *
 * @return array{ok: bool, error: string}
 */
function telegram_send_raw(string $botToken, string $chatId, string $htmlMessage, ?string $localImageAbsPath = null, ?array $replyMarkup = null): array
{
    $botToken = trim($botToken);
    $chatId   = trim($chatId);

    if ($botToken === '' || $chatId === '') {
        return ['ok' => false, 'error' => 'Telegram Bot Token or Channel ID is not configured.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension is not enabled.'];
    }

    $hasLocalImage = ($localImageAbsPath !== null && is_file($localImageAbsPath) && class_exists('CURLFile'));
    $endpoint = $hasLocalImage ? 'sendPhoto' : 'sendMessage';
    $apiUrl = 'https://api.telegram.org/bot' . rawurlencode($botToken) . '/' . $endpoint;

    $postData = [
        'chat_id'    => $chatId,
        'parse_mode' => 'HTML',
    ];

    if ($hasLocalImage) {
        // Telegram photo caption limit is 1024 chars
        $postData['caption'] = mb_substr($htmlMessage, 0, 1000, 'UTF-8');
        $postData['photo']   = new CURLFile($localImageAbsPath);
    } else {
        $postData['text'] = $htmlMessage;
        $postData['disable_web_page_preview'] = 'false';
    }

    if (!empty($replyMarkup)) {
        $postData['reply_markup'] = json_encode($replyMarkup, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    $ch = curl_init($apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 4);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    if (defined('CURL_IPRESOLVE_V4')) {
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    }

    $resp = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($resp === false) {
        error_log('Telegram cURL error: ' . $curlErr);
        return ['ok' => false, 'error' => 'Connection error: ' . $curlErr];
    }

    $decoded = json_decode((string) $resp, true);
    if ($httpCode >= 200 && $httpCode < 300 && !empty($decoded['ok'])) {
        return ['ok' => true, 'error' => ''];
    }

    $desc = is_array($decoded) && !empty($decoded['description'])
        ? (string) $decoded['description']
        : ('HTTP ' . $httpCode);
    error_log('Telegram API error: ' . $desc);
    return ['ok' => false, 'error' => $desc];
}

/**
 * Build clean Hashtags for Telegram posts so t.me/s/<channel> indexes well on Google Search.
 */
function telegram_build_deal_hashtags(string $storeName, string $catName): string
{
    $tags = ['#OfferDime'];
    $toTag = static function (string $label): string {
        $words = preg_split('/[^a-zA-Z0-9]+/', $label) ?: [];
        $joined = implode('', array_map(static fn (string $w): string => ucfirst(strtolower($w)), array_filter($words)));
        return $joined !== '' ? ('#' . mb_substr($joined, 0, 28, 'UTF-8')) : '';
    };

    $stTag = $toTag($storeName);
    if ($stTag !== '' && !in_array($stTag, $tags, true)) {
        $tags[] = $stTag;
    }
    $catTag = $toTag($catName);
    if ($catTag !== '' && !in_array($catTag, $tags, true)) {
        $tags[] = $catTag;
    }
    $tags[] = '#LootDeals';
    $tags[] = '#IndiaDeals';

    return implode(' ', array_slice(array_unique($tags), 0, 5));
}

/**
 * Build formatted Telegram HTML caption + 2 Inline Keyboard Buttons for a deal row.
 * - Inline buttons:
 *     🛒 Grab Deal Now -> go.php?id=<id> (records click + redirects to store affiliate URL)
 *     🌐 More Deals    -> homepage URL
 * - Clean anchor + hashtags for t.me/s/<channel> Google indexing (no long raw affiliate URLs).
 *
 * @return array{message: string, reply_markup: ?array<string, mixed>, grab_url: string, more_url: string, deal_url: string}
 */
function telegram_build_deal_payload(array $deal, string $context = 'approved', string $siteName = 'OfferDime'): array
{
    $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $dealId = (int) ($deal['id'] ?? 0);
    $section = (string) ($deal['feed_section'] ?? 'new');

    $badgeHeader = match ($context) {
        'pending' => '&#9203; <b>NEW DEAL SUBMITTED FOR REVIEW</b>',
        default   => match ($section) {
            'hot'      => '&#128293; <b>TOP BRAND DEAL ON ' . $esc(strtoupper($siteName)) . '</b>',
            'trending' => '&#9889; <b>TRENDING DEAL ON ' . $esc(strtoupper($siteName)) . '</b>',
            default    => '&#10024; <b>NEW DEAL ON ' . $esc(strtoupper($siteName)) . '</b>',
        },
    };

    $lines = [];
    $lines[] = $badgeHeader;
    $lines[] = '';
    $lines[] = '<b>' . $esc((string) ($deal['title'] ?? '')) . '</b>';

    $hasPrice = ($deal['price'] !== null && $deal['price'] !== '');
    if ($hasPrice) {
        $priceText = ((float) $deal['price'] <= 0) ? 'FREE' : ('₹' . format_rupees($deal['price']));
        $priceLine = '💰 <b>Deal Price:</b> ' . $esc($priceText);

        $hasMrp = ($deal['mrp'] !== null && $deal['mrp'] !== '' && (float) $deal['mrp'] > (float) $deal['price']);
        if ($hasMrp) {
            $priceLine .= ' <s>₹' . $esc(format_rupees($deal['mrp'])) . '</s>';
            $pct = discount_percent($deal['price'], $deal['mrp']);
            if ($pct > 0) {
                $priceLine .= ' <b>(' . $pct . '% OFF)</b>';
            }
        }
        $lines[] = $priceLine;
    }

    $storeName = trim((string) ($deal['store_name'] ?? ''));
    $catName   = trim((string) ($deal['category_name'] ?? ''));
    if ($storeName !== '' || $catName !== '') {
        $meta = trim(($storeName !== '' ? $storeName : '') . ($storeName !== '' && $catName !== '' ? ' · ' : '') . $catName);
        $lines[] = '🏷️ <b>Store:</b> ' . $esc($meta);
    }

    $coupon = trim((string) ($deal['coupon_code'] ?? ''));
    if ($coupon !== '') {
        $lines[] = '&#127903; <b>Coupon:</b> <code>' . $esc($coupon) . '</code>';
    }

    $dealPageUrl = normalize_production_domain_url(deal_url((string) ($deal['slug'] ?? '')), '');
    $grabDealUrl = production_url('go.php?id=' . $dealId);
    $moreDealsUrl = production_url('');

    $lines[] = '';
    if ($context === 'pending') {
        $lines[] = '&#128100; <b>Posted by:</b> ' . $esc((string) ($deal['user_name'] ?? 'Member'));
    } else {
        $lines[] = '&#128279; <a href="' . $esc($dealPageUrl) . '">View Deal Details on ' . $esc($siteName) . '</a>';
        $lines[] = $esc(telegram_build_deal_hashtags($storeName, $catName));
    }

    $message = implode("\n", $lines);

    // Inline keyboard buttons always target https://www.offerdime.com (never localhost/local IP)
    $replyMarkup = null;
    $reviewUrl = production_url('admin/deal-edit.php?id=' . $dealId);
    $checkHost = strtolower((string) parse_url($grabDealUrl, PHP_URL_HOST));
    if ($checkHost !== '' && !is_local_or_ip_host($checkHost)) {
        if ($context === 'pending') {
            $replyMarkup = [
                'inline_keyboard' => [[
                    ['text' => '📝 Review Deal', 'url' => $reviewUrl],
                ]],
            ];
        } else {
            $replyMarkup = [
                'inline_keyboard' => [[
                    ['text' => '🛒 Grab Deal Now', 'url' => $grabDealUrl],
                    ['text' => '🌐 More Deals', 'url' => $moreDealsUrl],
                ]],
            ];
        }
    }

    return [
        'message'      => $message,
        'reply_markup' => $replyMarkup,
        'grab_url'     => $grabDealUrl,
        'more_url'     => $moreDealsUrl,
        'deal_url'     => $dealPageUrl,
    ];
}

/**
 * Format a deal from DB and push it to the configured Telegram Channel.
 * $context: 'approved' | 'pending' | 'manual'
 *
 * @return array{ok: bool, error: string, skipped?: bool}
 */
function send_deal_to_telegram(int $dealId, string $context = 'approved'): array
{
    $token   = trim(setting('telegram_bot_token'));
    $channel = trim(setting('telegram_channel_id'));
    $mode    = trim(setting('telegram_auto_mode', 'approved'));

    if ($token === '' || $channel === '') {
        return ['ok' => false, 'error' => 'Telegram not configured.', 'skipped' => true];
    }

    if ($context !== 'manual') {
        if ($mode === 'off') {
            return ['ok' => false, 'error' => 'Auto-post disabled.', 'skipped' => true];
        }
        if ($context === 'pending' && !in_array($mode, ['pending', 'both'], true)) {
            return ['ok' => false, 'error' => 'Pending trigger disabled.', 'skipped' => true];
        }
        if ($context === 'approved' && !in_array($mode, ['approved', 'both'], true)) {
            return ['ok' => false, 'error' => 'Approved trigger disabled.', 'skipped' => true];
        }
    }

    global $pdo;
    $stmt = $pdo->prepare(
        'SELECT d.*, s.name AS store_name, s.affiliate_type, s.affiliate_value,
                c.name AS category_name, u.name AS user_name
         FROM deals d
         LEFT JOIN stores s ON s.id = d.store_id
         JOIN categories c ON c.id = d.category_id
         JOIN users u ON u.id = d.user_id
         WHERE d.id = ?
         LIMIT 1'
    );
    $stmt->execute([$dealId]);
    $deal = $stmt->fetch();

    if (!$deal) {
        return ['ok' => false, 'error' => 'Deal not found.'];
    }

    // Strict India-only isolation: US deals never auto-post or push to the India Telegram channel
    if (strtoupper(trim((string) ($deal['country'] ?? 'IN'))) !== 'IN') {
        return ['ok' => false, 'error' => 'Telegram channel posts are restricted to India (IN) deals.', 'skipped' => true];
    }

    $siteName = setting('site_name', 'OfferDime');
    $payload = telegram_build_deal_payload($deal, $context, $siteName);

    $localImageAbs = null;
    if (!empty($deal['image'])) {
        $candidate = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $deal['image']);
        if (is_file($candidate)) {
            $localImageAbs = $candidate;
        }
    }

    return telegram_send_raw($token, $channel, $payload['message'], $localImageAbs, $payload['reply_markup']);
}

/**
 * Execute a Telegram Bot API method via cURL POST.
 *
 * @return array{ok: bool, result?: mixed, error: string}
 */
function telegram_api_call(string $botToken, string $method, array $params = [], int $timeout = 10): array
{
    $botToken = trim($botToken);
    if ($botToken === '') {
        return ['ok' => false, 'error' => 'Telegram Bot Token is empty.'];
    }
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'PHP cURL extension is not enabled.'];
    }

    $url = 'https://api.telegram.org/bot' . rawurlencode($botToken) . '/' . $method;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($params, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => $timeout,
    ];
    if (defined('CURL_IPRESOLVE_V4')) {
        $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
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
    if ($httpCode >= 200 && $httpCode < 300 && is_array($decoded) && !empty($decoded['ok'])) {
        return ['ok' => true, 'result' => $decoded['result'] ?? null, 'error' => ''];
    }

    $desc = is_array($decoded) && !empty($decoded['description'])
        ? (string) $decoded['description']
        : ('HTTP ' . $httpCode);
    return ['ok' => false, 'error' => $desc];
}

/**
 * Register a live HTTPS webhook with Telegram Bot API.
 *
 * @return array{ok: bool, error: string, result?: mixed}
 */
function telegram_set_webhook(string $botToken, string $webhookUrl, string $secretToken): array
{
    $webhookUrl = trim($webhookUrl);
    if (!preg_match('#^https://#i', $webhookUrl)) {
        return ['ok' => false, 'error' => 'Telegram requires a public HTTPS URL (https://...) for Webhooks. Use "Fetch New Posts Now" on localhost HTTP, or enter an HTTPS tunnel/domain URL.'];
    }

    return telegram_api_call($botToken, 'setWebhook', [
        'url'             => $webhookUrl,
        'secret_token'    => trim($secretToken),
        'allowed_updates' => ['channel_post', 'edited_channel_post', 'message'],
        'max_connections' => 20,
    ]);
}

/**
 * Remove the active Telegram webhook.
 *
 * @return array{ok: bool, error: string}
 */
function telegram_delete_webhook(string $botToken): array
{
    $res = telegram_api_call($botToken, 'deleteWebhook', ['drop_pending_updates' => false]);
    return ['ok' => $res['ok'], 'error' => $res['error']];
}

/**
 * Query live webhook status from Telegram Bot API.
 *
 * @return array{ok: bool, result?: array<string, mixed>, error: string}
 */
function telegram_get_webhook_info(string $botToken): array
{
    $res = telegram_api_call($botToken, 'getWebhookInfo', []);
    if (!empty($res['ok']) && is_array($res['result'] ?? null)) {
        return ['ok' => true, 'result' => $res['result'], 'error' => ''];
    }
    return ['ok' => false, 'error' => $res['error'] ?? 'Could not read webhook info.'];
}

/**
 * Check whether an incoming Telegram chat matches the configured source channel filter.
 *
 * @param array<string, mixed> $chat
 */
function telegram_chat_matches_setting(array $chat, string $configuredChannel): bool
{
    $configuredChannel = trim($configuredChannel);
    if ($configuredChannel === '') {
        return true;
    }

    $chatId = (string) ($chat['id'] ?? '');
    $chatUser = strtolower(trim((string) ($chat['username'] ?? '')));
    $targetLower = strtolower(ltrim($configuredChannel, '@'));

    if ($chatId !== '' && $chatId === $configuredChannel) {
        return true;
    }
    if ($chatUser !== '' && $chatUser === $targetLower) {
        return true;
    }
    return false;
}

/**
 * Follow shortlink redirects safely (max 4 hops) purely to detect final merchant domain.
 */
function telegram_resolve_redirect_url(string $url): string
{
    if (!is_http_url($url) || !function_exists('curl_init')) {
        return $url;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_NOBODY         => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 4,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; OfferDimeBot/1.0)',
    ]);
    @curl_exec($ch);
    $effective = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    return is_http_url($effective) ? $effective : $url;
}

/**
 * Parse raw Telegram post text, entities, and inline buttons into structured deal fields.
 *
 * @param array<int, array<string, mixed>> $entities
 * @param array<string, mixed> $replyMarkup
 * @return array{title: string, url: string, price: ?float, mrp: ?float, coupon_code: ?string, description: string}
 */
function telegram_ingest_parse_message(string $text, array $entities = [], array $replyMarkup = []): array
{
    $urls = [];
    foreach ($entities as $ent) {
        if (($ent['type'] ?? '') === 'text_link' && !empty($ent['url']) && is_http_url((string) $ent['url'])) {
            $urls[] = (string) $ent['url'];
        }
    }
    if (!empty($replyMarkup['inline_keyboard']) && is_array($replyMarkup['inline_keyboard'])) {
        foreach ($replyMarkup['inline_keyboard'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            foreach ($row as $btn) {
                if (!empty($btn['url']) && is_http_url((string) $btn['url'])) {
                    $urls[] = (string) $btn['url'];
                }
            }
        }
    }
    if (preg_match_all('#https?://[^\s<>"\'\)]+#i', $text, $urlMatches)) {
        foreach ($urlMatches[0] as $u) {
            $u = rtrim($u, ".,;:!?");
            if (is_http_url($u)) {
                $urls[] = $u;
            }
        }
    }
    $urls = array_values(array_unique($urls));

    // Prefer merchant / EarnKaro links over Telegram self-promo channel links
    $dealUrl = '';
    foreach ($urls as $candidate) {
        $h = strtolower((string) parse_url($candidate, PHP_URL_HOST));
        if ($h !== '' && !in_array($h, ['t.me', 'telegram.me', 'telegram.dog'], true)) {
            $dealUrl = $candidate;
            break;
        }
    }
    if ($dealUrl === '' && !empty($urls)) {
        $dealUrl = $urls[0];
    }

    // Extract coupon code if mentioned
    $couponCode = null;
    if (preg_match('/\b(?:coupon|promo|code|use\s+code)\s*[:=\-]?\s*([A-Z0-9]{3,20})\b/i', $text, $cm)) {
        $couponCode = strtoupper(trim($cm[1]));
    }

    // Extract INR price and MRP cleanly using shared context-aware parser
    $pmRes = function_exists('extract_deal_price_and_mrp')
        ? extract_deal_price_and_mrp($text)
        : ['price' => null, 'mrp' => null];
    $price = $pmRes['price'];
    $mrp   = $pmRes['mrp'];

    // Build clean title & description lines without raw links
    $cleanText = preg_replace('#https?://[^\s<>"\'\)]+#i', '', $text) ?? $text;
    $rawLines = preg_split('/\r?\n/', $cleanText) ?: [];
    $meaningful = [];
    foreach ($rawLines as $line) {
        $trimmed = trim(preg_replace('/\s+/u', ' ', $line) ?? '');
        if ($trimmed === '') {
            continue;
        }
        // Skip lines that are purely symbols/emojis or channel footer markers
        if (preg_match('/^(join|follow|share|channel|loot\s*alerts?)\b/i', $trimmed)) {
            continue;
        }
        $meaningful[] = $trimmed;
    }

    $title = '';
    foreach ($meaningful as $ln) {
        $noTags = trim(preg_replace('/^[\p{So}\p{Cs}\*\-\•\>\s]+/u', '', $ln) ?? $ln);
        if (mb_strlen($noTags, 'UTF-8') >= 10) {
            $title = $noTags;
            break;
        }
    }
    if ($title === '' && !empty($meaningful)) {
        $title = implode(' - ', array_slice($meaningful, 0, 2));
    }
    $title = trim(mb_substr($title, 0, 195, 'UTF-8'));
    if (mb_strlen($title, 'UTF-8') < 10) {
        $title = trim($title !== '' ? ($title . ' - Telegram Deal') : 'Special Deal Offer');
    }

    $description = trim(mb_substr(implode("\n", $meaningful), 0, 3000, 'UTF-8'));

    return [
        'title'       => $title,
        'url'         => $dealUrl,
        'price'       => $price,
        'mrp'         => $mrp,
        'coupon_code' => $couponCode,
        'description' => $description,
    ];
}

/**
 * Download the highest-resolution photo from a Telegram message into uploads/deals/.
 *
 * @param array<int, array<string, mixed>> $photos
 */
function telegram_download_photo(string $botToken, array $photos): ?string
{
    $botToken = trim($botToken);
    if ($botToken === '' || empty($photos)) {
        return null;
    }

    $best = end($photos);
    $fileId = trim((string) ($best['file_id'] ?? ''));
    if ($fileId === '') {
        return null;
    }

    $fileRes = telegram_api_call($botToken, 'getFile', ['file_id' => $fileId], 8);
    if (empty($fileRes['ok']) || empty($fileRes['result']['file_path'])) {
        return null;
    }

    $filePath = ltrim((string) $fileRes['result']['file_path'], '/');
    $downloadUrl = 'https://api.telegram.org/file/bot' . rawurlencode($botToken) . '/' . $filePath;

    $ch = curl_init($downloadUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 2,
    ]);
    $rawBytes = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!is_string($rawBytes) || $httpCode < 200 || $httpCode >= 300) {
        return null;
    }

    return save_downloaded_deal_image_bytes($rawBytes);
}

/**
 * Pick an active admin account ID as author for Telegram-ingested deals.
 */
function telegram_get_ingest_user_id(PDO $pdo): int
{
    $id = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
    if ($id > 0) {
        return $id;
    }
    return (int) $pdo->query("SELECT id FROM users WHERE status = 'active' ORDER BY id ASC LIMIT 1")->fetchColumn();
}

/**
 * Infer best category_id from deal text using keyword matching against DB categories.
 */
function telegram_match_category_id(PDO $pdo, string $haystack): int
{
    $cats = get_categories();
    if (empty($cats)) {
        return 1;
    }

    $lower = mb_strtolower($haystack, 'UTF-8');
    $keywordMap = [
        'mobiles'       => ['mobile', 'mobiles', 'smartphone', 'smartphones', 'iphone', 'oppo', 'vivo', 'samsung galaxy', 'pixel', 'redmi', 'oneplus', 'realme', 'iqoo', '5g phone', 'android phone'],
        'electronics'   => ['laptop', 'laptops', 'tv', 'television', 'earbuds', 'headphones', 'tablet', 'camera', 'speaker', 'ssd', 'mouse', 'keyboard', 'charger', 'powerbank', 'smartwatch', 'electronics', 'projector', 'printer'],
        'baby-kids'     => ['baby', 'kids', 'toddler', 'diaper', 'diapers', 'stroller', 'toy', 'toys', 'firstcry', 'newborn', 'infant', 'boys', 'girls', 'children'],
        'health-beauty' => ['serum', 'facewash', 'shampoo', 'perfume', 'perfumes', 'scent', 'sunscreen', 'cream', 'lipstick', 'makeup', 'cosmetic', 'trimmer', 'skincare', 'hair care', 'hair masks', 'beauty', 'grooming', 'supplement', 'supplements', 'vitamin', 'nutrition'],
        'fashion'       => ['shirt', 't-shirt', 'jeans', 'shoes', 'sneakers', 'kurta', 'saree', 'dress', 'jacket', 'bag', 'bags', 'watch', 'watches', 'sunglasses', 'hoodie', 'sweatshirt', 'sweatshirts', 'vest', 'vests', 'thermal', 'thermals', 'trousers', 'fashion', 'apparel', 'footwear', 'clothing'],
        'kitchen-home'  => ['kitchen', 'mixer', 'kettle', 'cooker', 'iron', 'vacuum', 'bedsheet', 'mattress', 'cushion', 'cushions', 'rugs', 'carpet', 'lamp', 'airfryer', 'water heater', 'microwave', 'appliance', 'appliances', 'cleaner', 'sofa', 'furniture', 'cookware', 'kadhai', 'home decor'],
        'grocery'       => ['coffee', 'tea', 'oil', 'almonds', 'protein', 'biscuit', 'snack', 'rice', 'grocery', 'food', 'chocolate', 'beverage', 'ghee', 'honey'],
        'sports'        => ['sports', 'fitness', 'gym', 'cricket', 'football', 'badminton', 'yoga', 'treadmill', 'dumbbell', 'cycling', 'running clothes', 'sportswear'],
        'gaming'        => ['gaming', 'playstation', 'ps5', 'xbox', 'nintendo', 'controller', 'mousepad', 'esports', 'rtx'],
        'software'      => ['software', 'vpn', 'antivirus', 'saas', 'ai tool', 'cloud', 'hosting', 'domain', 'subscription', 'license', 'course', 'courses', 'udemy', 'skillshare'],
        'travel'        => ['flight', 'flights', 'hotel', 'hotels', 'travel', 'booking', 'bus', 'redbus', 'indigo', 'airindia', 'makemytrip', 'yatra', 'esim', 'holiday', 'trip'],
        'books'         => ['book', 'books', 'novel', 'ebook', 'paperback', 'hardcover', 'audiobook', 'kindle'],
        'entertainment' => ['movie', 'movies', 'ticket', 'tickets', 'bookmyshow', 'ott', 'streaming', 'prime video', 'hotstar', 'spotify', 'concert'],
        'finance'       => ['credit card', 'bank', 'loan', 'demat', 'insurance', 'cashback card', 'upi', 'fd', 'mutual fund'],
        'services'      => ['service', 'services', 'salon', 'repair', 'cleaning', 'consultation'],
        'freebies'      => ['100% off', 'freebie', 'rs.0', '₹0'],
    ];

    foreach ($keywordMap as $slugHint => $words) {
        foreach ($cats as $c) {
            $cSlug = mb_strtolower((string) $c['slug'], 'UTF-8');
            $cName = mb_strtolower((string) $c['name'], 'UTF-8');
            if ($cSlug === $slugHint || str_contains($cSlug, $slugHint) || str_contains($cName, str_replace('-', ' ', $slugHint))) {
                foreach ($words as $w) {
                    if (preg_match('/\b' . preg_quote($w, '/') . '\b/iu', $lower) === 1) {
                        return (int) $c['id'];
                    }
                }
            }
        }
    }

    foreach ($cats as $c) {
        $cName = mb_strtolower((string) $c['name'], 'UTF-8');
        if ($cName !== '' && preg_match('/\b' . preg_quote($cName, '/') . '\b/iu', $lower) === 1) {
            return (int) $c['id'];
        }
    }

    foreach ($cats as $c) {
        if (strtolower((string) $c['slug']) === 'others') {
            return (int) $c['id'];
        }
    }

    return (int) $cats[0]['id'];
}

/**
 * Process one incoming Telegram channel_post/message payload and insert into deals table.
 *
 * @param array<string, mixed> $post
 * @return array{ok: bool, action: string, deal_id?: int, reason?: string}
 */
function telegram_ingest_message_payload(PDO $pdo, array $post, string $botToken): array
{
    if (setting('telegram_ingest_enabled', '0') !== '1') {
        return ['ok' => false, 'action' => 'ignored', 'reason' => 'Inbound receiver is disabled.'];
    }

    $chat = is_array($post['chat'] ?? null) ? $post['chat'] : [];
    $fwdChat = is_array($post['forward_from_chat'] ?? null)
        ? $post['forward_from_chat']
        : (is_array($post['forward_origin']['chat'] ?? null) ? $post['forward_origin']['chat'] : []);
    $allowedSource = setting('telegram_ingest_channel_id', '');
    if (!telegram_chat_matches_setting($chat, $allowedSource) && (empty($fwdChat) || !telegram_chat_matches_setting($fwdChat, $allowedSource))) {
        return ['ok' => false, 'action' => 'ignored', 'reason' => 'Post from non-matching Telegram chat (' . ($chat['username'] ?? $chat['id'] ?? 'unknown') . ').'];
    }

    $rawText = trim((string) ($post['caption'] ?? $post['text'] ?? ''));
    if ($rawText === '') {
        return ['ok' => false, 'action' => 'skipped', 'reason' => 'Empty message text/caption.'];
    }

    // Ignore OfferDime's own outbound channel broadcasts to avoid self-echo loops
    $siteLower = mb_strtolower(trim(setting('site_name', 'OfferDime')), 'UTF-8');
    $rawLower = mb_strtolower($rawText, 'UTF-8');
    if (
        preg_match('/^(?:[^\w\n]*\s*)?(?:HOT|TRENDING|NEW|TOP\s+BRAND)\s+DEAL\s+ON\s+/iu', $rawText) === 1
        || ($siteLower !== '' && str_contains($rawLower, 'deal on ' . $siteLower))
        || (str_contains($rawLower, 'view deal:') && str_contains($rawLower, '/deal/'))
    ) {
        return ['ok' => false, 'action' => 'ignored', 'reason' => 'Ignored own outbound channel broadcast.'];
    }

    $entities = array_merge(
        is_array($post['caption_entities'] ?? null) ? $post['caption_entities'] : [],
        is_array($post['entities'] ?? null) ? $post['entities'] : []
    );
    $replyMarkup = is_array($post['reply_markup'] ?? null) ? $post['reply_markup'] : [];

    $parsed = telegram_ingest_parse_message($rawText, $entities, $replyMarkup);
    if ($parsed['url'] === '') {
        return ['ok' => false, 'action' => 'skipped', 'reason' => 'No deal URL found in post.'];
    }

    if (is_blocked_domain_url($parsed['url']) || find_blocked_word($parsed['title'] . ' ' . $parsed['description']) !== null) {
        return ['ok' => false, 'action' => 'skipped', 'reason' => 'Matched blocked word or domain rule.'];
    }

    $dealUrl = is_partner_affiliate_url($parsed['url']) ? $parsed['url'] : clean_deal_url($parsed['url']);

    // Deduplicate against recent deals by URL or exact title
    $dupStmt = $pdo->prepare(
        'SELECT id FROM deals
         WHERE (url = ? OR LOWER(TRIM(title)) = LOWER(TRIM(?)))
           AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         LIMIT 1'
    );
    $dupStmt->execute([$dealUrl, $parsed['title']]);
    if ($dupStmt->fetch()) {
        return ['ok' => false, 'action' => 'duplicate', 'reason' => 'Deal already imported recently.'];
    }

    // Resolve redirects for shortlinks (ekaro.in / fktr.in / ajiio.in / amzn.to) ONLY to identify store & product page
    $resolvedUrl = is_partner_affiliate_url($dealUrl) || is_shortener_url($dealUrl)
        ? telegram_resolve_redirect_url($dealUrl)
        : $dealUrl;
    $storeId = detect_store_id($resolvedUrl);
    if ($storeId === null && $resolvedUrl !== $dealUrl) {
        $storeId = detect_store_id($dealUrl);
    }
    // Fallback store matching by title/shortlink hint (e.g. ajiio.in -> Ajio, amzn.to -> Amazon, fktr.in -> Flipkart)
    if ($storeId === null) {
        $hintStr = strtolower($dealUrl . ' ' . $resolvedUrl . ' ' . $parsed['title']);
        $shortStoreHints = [
            'amazon'   => ['amzn.to', 'amzn.in', 'amazon'],
            'flipkart' => ['fktr.in', 'fkrt.it', 'fkrt.cc', 'flipkart'],
            'myntra'   => ['myntr.it', 'myntra'],
            'ajio'     => ['ajiio.in', 'ajio'],
        ];
        foreach ($shortStoreHints as $hintSlug => $tokens) {
            foreach ($tokens as $tok) {
                if (str_contains($hintStr, $tok)) {
                    foreach (get_stores() as $stRow) {
                        if (strtolower((string) $stRow['slug']) === $hintSlug) {
                            $storeId = (int) $stRow['id'];
                            break 3;
                        }
                    }
                }
            }
        }
    }

    $categoryId = telegram_match_category_id($pdo, $parsed['title'] . ' ' . $parsed['description']);
    $authorId   = telegram_get_ingest_user_id($pdo);
    if ($authorId <= 0) {
        return ['ok' => false, 'action' => 'error', 'reason' => 'No active user account available for ownership.'];
    }

    $ingestMode = setting('telegram_ingest_mode', 'pending');
    $status = ($ingestMode === 'approved') ? 'approved' : 'pending';

    $savedImagePath = null;
    if (!empty($post['photo']) && is_array($post['photo'])) {
        $savedImagePath = telegram_download_photo($botToken, $post['photo']);
    }
    if ($savedImagePath === null && is_http_url($resolvedUrl) && function_exists('cuelinks_extract_product_image_url')) {
        $scrapeHttp = 0;
        $prodImgUrl = cuelinks_extract_product_image_url($resolvedUrl, $parsed['title'], $scrapeHttp);
        if ($prodImgUrl !== null && function_exists('cuelinks_download_image')) {
            $savedImagePath = cuelinks_download_image($prodImgUrl, true, $resolvedUrl);
        }
    }
    if ($savedImagePath === null && $storeId !== null && $storeId > 0 && function_exists('cuelinks_clone_local_image_to_deal')) {
        $stLogoStmt = $pdo->prepare('SELECT logo FROM stores WHERE id = ? LIMIT 1');
        $stLogoStmt->execute([$storeId]);
        $stLogoRel = trim((string) $stLogoStmt->fetchColumn());
        if ($stLogoRel !== '') {
            $savedImagePath = cuelinks_clone_local_image_to_deal($stLogoRel);
        }
    }

    $tgCatName = '';
    foreach (get_categories() as $sc) {
        if ((int) $sc['id'] === $categoryId) {
            $tgCatName = (string) $sc['name'];
            break;
        }
    }
    $tgStoreName = '';
    if ($storeId !== null && $storeId > 0) {
        foreach (get_stores() as $stRow) {
            if ((int) $stRow['id'] === $storeId) {
                $tgStoreName = (string) $stRow['name'] . ' ' . (string) $stRow['slug'];
                break;
            }
        }
    }

    $cls = function_exists('classify_deal_feed_section')
        ? classify_deal_feed_section($parsed['title'], $parsed['description'], $parsed['price'], $parsed['mrp'], $parsed['coupon_code'], $tgStoreName, $tgCatName)
        : ['feed_section' => 'new', 'initial_heat' => 2];

    $tempSlug = 'tg-tmp-' . bin2hex(random_bytes(8));
    $ins = $pdo->prepare(
        'INSERT INTO deals
            (user_id, category_id, store_id, title, slug, url, price, mrp, coupon_code, image, description, status, feed_section, heat)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $authorId,
        $categoryId,
        $storeId,
        $parsed['title'],
        $tempSlug,
        $dealUrl,
        $parsed['price'],
        $parsed['mrp'],
        $parsed['coupon_code'],
        $savedImagePath,
        $parsed['description'] !== '' ? $parsed['description'] : null,
        $status,
        $cls['feed_section'],
        $cls['initial_heat'],
    ]);

    $dealId = (int) $pdo->lastInsertId();
    $finalSlug = mb_substr(slugify($parsed['title']), 0, 190, 'UTF-8') . '-' . $dealId;
    $pdo->prepare('UPDATE deals SET slug = ? WHERE id = ?')->execute([$finalSlug, $dealId]);

    if ($savedImagePath !== null) {
        add_deal_images($dealId, [$savedImagePath]);
    }

    // If auto-approved, only push back out to public Telegram channel when outbound != source channel (prevents loop)
    if ($status === 'approved') {
        $outboundChannel = setting('telegram_channel_id', '');
        if ($outboundChannel !== '' && !telegram_chat_matches_setting($chat, $outboundChannel)) {
            send_deal_to_telegram($dealId, 'approved');
        }
    }

    return ['ok' => true, 'action' => 'imported', 'deal_id' => $dealId];
}

/**
 * Manually pull new updates from Telegram getUpdates (useful on localhost HTTP when webhook cannot connect).
 *
 * @return array{ok: bool, imported: int, skipped: int, total: int, error: string}
 */
function telegram_sync_updates(PDO $pdo, string $botToken): array
{
    $lastOffset = (int) setting('telegram_last_update_id', '0');
    $params = [
        'timeout'         => 2,
        'limit'           => 30,
        'allowed_updates' => ['channel_post', 'edited_channel_post', 'message'],
    ];
    if ($lastOffset > 0) {
        $params['offset'] = $lastOffset + 1;
    }

    $res = telegram_api_call($botToken, 'getUpdates', $params, 12);
    if (empty($res['ok'])) {
        return ['ok' => false, 'imported' => 0, 'skipped' => 0, 'total' => 0, 'error' => $res['error'] ?? 'getUpdates failed'];
    }

    $updates = is_array($res['result'] ?? null) ? $res['result'] : [];
    $imported = 0;
    $skipped = 0;
    $reasons = [];
    $maxUpdateId = $lastOffset;

    foreach ($updates as $upd) {
        $uid = (int) ($upd['update_id'] ?? 0);
        if ($uid > $maxUpdateId) {
            $maxUpdateId = $uid;
        }
        $post = $upd['channel_post'] ?? $upd['message'] ?? $upd['edited_channel_post'] ?? null;
        if (!is_array($post)) {
            $skipped++;
            $reasons[] = 'Update #' . $uid . ' had no channel_post/message';
            continue;
        }
        $inRes = telegram_ingest_message_payload($pdo, $post, $botToken);
        if (!empty($inRes['ok']) && ($inRes['action'] ?? '') === 'imported') {
            $imported++;
        } else {
            $skipped++;
            if (!empty($inRes['reason'])) {
                $reasons[] = (string) $inRes['reason'];
            }
        }
    }

    if ($maxUpdateId > $lastOffset && setting('telegram_ingest_enabled', '0') === '1') {
        $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
            ->execute(['telegram_last_update_id', (string) $maxUpdateId]);
        if (function_exists('setting_reset_cache')) {
            setting_reset_cache();
        }
    }

    return [
        'ok'       => true,
        'imported' => $imported,
        'skipped'  => $skipped,
        'total'    => count($updates),
        'reasons'  => array_values(array_unique($reasons)),
        'error'    => '',
    ];
}
