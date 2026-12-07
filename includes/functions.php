<?php
/**
 * Common helper functions used across all pages.
 */

/**
 * Escape output for safe HTML rendering (prevents XSS).
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Return the path portion of BASE_URL (e.g. '/dealsite' or '').
 */
function base_path(): string
{
    $path = parse_url(BASE_URL, PHP_URL_PATH);
    if (!is_string($path) || $path === '/') {
        return '';
    }
    return rtrim($path, '/');
}

/**
 * Build a full URL for an internal route or asset.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return BASE_URL . '/';
    }
    return BASE_URL . '/' . $clean;
}

/**
 * Build a canonical live domain URL (always https://www.offerdime.com).
 */
function production_url(string $path = ''): string
{
    $base = defined('PRODUCTION_URL') ? rtrim((string) PRODUCTION_URL, '/') : 'https://www.offerdime.com';
    $clean = ltrim($path, '/');
    if ($clean === '') {
        return $base . '/';
    }
    return $base . '/' . $clean;
}

/**
 * Check whether a URL host is localhost, loopback, local/private IP, or raw IP address.
 */
function is_local_or_ip_host(string $host): bool
{
    $h = strtolower(trim($host, "[] \t\n\r\0\x0B"));
    if ($h === '') {
        return true;
    }
    if ($h === 'localhost' || str_ends_with($h, '.localhost') || str_ends_with($h, '.local')) {
        return true;
    }
    return filter_var($h, FILTER_VALIDATE_IP) !== false;
}

/**
 * Force any localhost, local/raw IP, or non-www domain URL onto https://www.offerdime.com.
 */
function normalize_production_domain_url(?string $rawUrl, string $defaultPath = ''): string
{
    $raw = trim((string) $rawUrl);
    if ($raw === '') {
        return production_url($defaultPath);
    }
    if (!preg_match('#^https?://#i', $raw)) {
        if ($raw[0] === '/' || !str_contains($raw, '.')) {
            return production_url($raw);
        }
        $raw = 'https://' . $raw;
    }
    $parts = parse_url($raw);
    if (!is_array($parts)) {
        return production_url($defaultPath);
    }
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (is_local_or_ip_host($host) || preg_match('/^(?:www\.)?offerdime\.com$/i', $host) === 1) {
        $path = (string) ($parts['path'] ?? '');
        $bp = function_exists('base_path') ? base_path() : '';
        if ($bp !== '' && stripos($path, $bp) === 0) {
            $path = substr($path, strlen($bp)) ?: '';
        }
        $path = (string) preg_replace('#^/deal-in(?=/|$)#i', '', $path);
        $path = ltrim($path, '/');
        if ($path === '' && $defaultPath !== '') {
            $path = ltrim($defaultPath, '/');
        }
        $rebuilt = production_url($path);
        if (!empty($parts['query'])) {
            $rebuilt .= '?' . $parts['query'];
        }
        return $rebuilt;
    }
    return $raw;
}

/**
 * Build a cache-busted URL for static CSS/JS assets using file modification time.
 */
function asset_url(string $path): string
{
    $clean = ltrim($path, '/');
    $abs = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
    $ver = is_file($abs) ? (string) filemtime($abs) : '1';
    return url($clean) . '?v=' . $ver;
}

/**
 * Extract the clean Google Search Console verification token from either a raw token
 * or a full <meta name="google-site-verification" content="..."> tag.
 */
function extract_google_verification_token(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $raw, $m)) {
        $raw = trim((string) $m[1]);
    }
    $clean = preg_replace('/[^a-zA-Z0-9_\-.]/', '', $raw) ?? '';
    return mb_substr($clean, 0, 128, 'UTF-8');
}

/**
 * Render Google Search Console verification meta tag for public website <head>.
 */
function render_google_search_console_meta(): string
{
    $token = extract_google_verification_token(setting('google_search_console'));
    if ($token === '') {
        return '';
    }
    return '<meta name="google-site-verification" content="' . e($token) . '">';
}

/**
 * Render sanitized custom site verification <meta> tags (e.g. Cuelinks website verification) in <head>.
 */
function render_custom_verification_meta_tags(): string
{
    $raw = trim(setting('cuelinks_verification_meta'));
    if ($raw === '') {
        return '';
    }

    if (!preg_match_all('/<meta\b([^>]+)\/?>/i', $raw, $tagMatches)) {
        return '';
    }

    $allowedAttrs = ['name', 'property', 'http-equiv', 'content', 'charset'];
    $safeTags = [];
    foreach ($tagMatches[1] as $attrStr) {
        $attrs = [];
        if (preg_match_all('/([a-z-]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $attrStr, $am, PREG_SET_ORDER)) {
            foreach ($am as $pair) {
                $k = strtolower(trim($pair[1]));
                $v = trim($pair[2] !== '' ? $pair[2] : ($pair[3] ?? ''));
                if (in_array($k, $allowedAttrs, true) && $v !== '') {
                    $attrs[$k] = $v;
                }
            }
        }
        if (!empty($attrs) && (isset($attrs['content']) || isset($attrs['charset']))) {
            $pieces = [];
            foreach ($attrs as $ak => $av) {
                $pieces[] = $ak . '="' . e($av) . '"';
            }
            $safeTags[] = '<meta ' . implode(' ', $pieces) . '>';
        }
    }

    return implode("\n    ", $safeTags);
}

/**
 * Render Google Analytics (GA4 / gtag.js) tracking script for public website <head>.
 * Supports either a Measurement ID (G-XXXXXXXXXX) or a full Google <script> snippet.
 */
function render_google_analytics_head(): string
{
    $raw = trim(setting('google_analytics_id'));
    if ($raw === '') {
        return '';
    }

    if (preg_match('/^(?:G|GT|AW)-[A-Z0-9]{4,32}$|^UA-\d{4,12}-\d{1,4}$/i', $raw)) {
        $gaId = strtoupper($raw);
        $jsId = json_encode($gaId, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
        return '<script async src="https://www.googletagmanager.com/gtag/js?id=' . e($gaId) . '"></script>' . "\n"
            . "    <script>\n"
            . "      window.dataLayer = window.dataLayer || [];\n"
            . "      function gtag(){dataLayer.push(arguments);}\n"
            . "      gtag('js', new Date());\n"
            . "      gtag('config', " . $jsId . ");\n"
            . "    </script>";
    }

    if (stripos($raw, '<script') !== false) {
        return $raw;
    }

    return '';
}

/**
 * Redirect to an internal path and stop script execution.
 */
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Store a flash message in the session for the next request.
 * $type: 'success' | 'error' | 'warning' | 'info'
 */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Fetch and clear all pending flash messages.
 *
 * @return array<int, array{type: string, message: string}>
 */
function flash_get(): array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return [];
    }
    $messages = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $messages;
}

/**
 * Return previously submitted POST value for a form field (raw; escape with e() in HTML).
 */
function old(string $field, string $default = ''): string
{
    if (isset($_POST[$field]) && is_string($_POST[$field])) {
        return $_POST[$field];
    }
    return $default;
}

/**
 * Convert text into a clean URL slug.
 */
function slugify(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = preg_replace('/[^\p{L}\p{N}]+/u', '-', $text) ?? '';
    $text = trim($text, '-');
    return $text !== '' ? $text : 'item';
}

/**
 * Read a site setting from the `settings` table (cached per request).
 */
function setting(string $key, string $default = '', bool $resetCache = false): string
{
    static $cache = null;

    if ($resetCache) {
        $cache = null;
        if ($key === '') {
            return $default;
        }
    }

    if ($cache === null) {
        global $pdo;
        $cache = [];
        try {
            $stmt = $pdo->query('SELECT `key`, `value` FROM settings');
            while ($row = $stmt->fetch()) {
                $cache[$row['key']] = (string) ($row['value'] ?? '');
            }
        } catch (Throwable $e) {
            error_log('Failed loading settings: ' . $e->getMessage());
        }
    }

    return ($cache[$key] ?? '') !== '' ? $cache[$key] : $default;
}

/**
 * Clear the per-request settings cache after updating rows in DB.
 */
function setting_reset_cache(): void
{
    setting('', '', true);
}

/**
 * Fetch categories ordered by sort_order for navigation chips (cached per request).
 *
 * @return array<int, array<string, mixed>>
 */
function get_categories(bool $resetCache = false): array
{
    static $categories = null;

    if ($resetCache) {
        $categories = null;
    }

    if ($categories === null) {
        global $pdo;
        $categories = [];
        try {
            $stmt = $pdo->query('SELECT id, name, slug, icon, sort_order FROM categories ORDER BY sort_order ASC, id ASC');
            $categories = $stmt->fetchAll();
        } catch (Throwable $e) {
            error_log('Failed loading categories: ' . $e->getMessage());
        }
    }

    return $categories;
}

/**
 * Return the client IP address.
 */
function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/**
 * Shared hourly rate limiter for authenticated user actions ('deal_post' / 'comment_post').
 * Combines DB per-user count (PDO prepared query) with IP-hash file tracking across sessions.
 */
function is_action_rate_limited(string $action, int $userId, int $maxPerWindow, int $windowSeconds = 3600): bool
{
    global $pdo;

    $table = match ($action) {
        'deal_post'    => 'deals',
        'comment_post' => 'comments',
        default        => null,
    };

    if ($table !== null && $userId > 0) {
        try {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM {$table} WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? SECOND)"
            );
            $stmt->execute([$userId, $windowSeconds]);
            if ((int) $stmt->fetchColumn() >= $maxPerWindow) {
                return true;
            }
        } catch (Throwable $e) {
            error_log('Rate limit check failed (' . $action . '): ' . $e->getMessage());
        }
    }

    $ipHash = hash('sha256', client_ip() . APP_SECRET);
    $file = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR
        . 'offerdime_rl_' . preg_replace('/[^a-z0-9_]/i', '', $action) . '_' . $ipHash . '.json';
    $cutoff = time() - $windowSeconds;
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $recent = array_filter($decoded, static fn ($ts): bool => is_int($ts) && $ts > $cutoff);
            if (count($recent) >= $maxPerWindow) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Record an IP-hashed action timestamp for cross-session spam rate limiting.
 */
function record_action_rate_hit(string $action, int $windowSeconds = 3600): void
{
    $now = time();
    $cutoff = $now - $windowSeconds;
    $ipHash = hash('sha256', client_ip() . APP_SECRET);
    $file = rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR
        . 'offerdime_rl_' . preg_replace('/[^a-z0-9_]/i', '', $action) . '_' . $ipHash . '.json';

    $fp = @fopen($file, 'c+');
    if ($fp !== false) {
        if (flock($fp, LOCK_EX)) {
            $content = stream_get_contents($fp);
            $decoded = is_string($content) && $content !== '' ? json_decode($content, true) : [];
            if (!is_array($decoded)) {
                $decoded = [];
            }
            $decoded = array_values(array_filter(
                $decoded,
                static fn ($ts): bool => is_int($ts) && $ts > $cutoff
            ));
            $decoded[] = $now;
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($decoded));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }
}

/**
 * Path to the per-IP registration rate-limit file in the system temp directory.
 */
function register_rate_file(string $ip): string
{
    return rtrim(sys_get_temp_dir(), '\\/') . DIRECTORY_SEPARATOR
        . 'dealsite_reg_' . hash('sha256', $ip) . '.json';
}

/**
 * Check whether an IP has exceeded the registration limit (max 5 per hour).
 */
function is_register_rate_limited(string $ip, int $maxAttempts = 5, int $windowSeconds = 3600): bool
{
    $cutoff = time() - $windowSeconds;
    $attempts = [];

    // Check file-backed IP log (works across sessions)
    $file = register_rate_file($ip);
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $attempts = array_values(array_filter(
                $decoded,
                static fn ($ts): bool => is_int($ts) && $ts > $cutoff
            ));
        }
    }

    // Also include current session timestamps as fallback
    $sessionAttempts = $_SESSION['reg_attempts'] ?? [];
    if (is_array($sessionAttempts)) {
        $sessionRecent = array_values(array_filter(
            $sessionAttempts,
            static fn ($ts): bool => is_int($ts) && $ts > $cutoff
        ));
        if (count($sessionRecent) > count($attempts)) {
            $attempts = $sessionRecent;
        }
    }

    return count($attempts) >= $maxAttempts;
}

/**
 * Record a registration attempt for the given IP (keeps only last 1 hour).
 */
function record_register_attempt(string $ip, int $windowSeconds = 3600): void
{
    $now = time();
    $cutoff = $now - $windowSeconds;

    // Session fallback
    $sessionAttempts = $_SESSION['reg_attempts'] ?? [];
    if (!is_array($sessionAttempts)) {
        $sessionAttempts = [];
    }
    $sessionAttempts = array_values(array_filter(
        $sessionAttempts,
        static fn ($ts): bool => is_int($ts) && $ts > $cutoff
    ));
    $sessionAttempts[] = $now;
    $_SESSION['reg_attempts'] = $sessionAttempts;

    // File-backed per-IP tracking
    $file = register_rate_file($ip);
    $fp = @fopen($file, 'c+');
    if ($fp !== false) {
        if (flock($fp, LOCK_EX)) {
            $content = stream_get_contents($fp);
            $decoded = is_string($content) && $content !== '' ? json_decode($content, true) : [];
            if (!is_array($decoded)) {
                $decoded = [];
            }
            $decoded = array_values(array_filter(
                $decoded,
                static fn ($ts): bool => is_int($ts) && $ts > $cutoff
            ));
            $decoded[] = $now;

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($decoded));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }
}

/**
 * Adjust a user's points balance and record an audit entry in point_transactions.
 * When $oncePerRef is true, skips if (user_id, ref_type, ref_id) was already recorded.
 */
function award_points(
    int $userId,
    int $delta,
    string $reason,
    string $refType,
    ?int $refId = null,
    bool $oncePerRef = false
): bool {
    if ($userId <= 0 || $delta === 0) {
        return false;
    }

    global $pdo;
    try {
        if ($oncePerRef && $refId !== null) {
            $chk = $pdo->prepare(
                'SELECT id FROM point_transactions WHERE user_id = ? AND ref_type = ? AND ref_id = ? LIMIT 1'
            );
            $chk->execute([$userId, $refType, $refId]);
            if ($chk->fetchColumn()) {
                return false;
            }
        }

        $pdo->prepare('UPDATE users SET points = GREATEST(0, points + ?), karma = GREATEST(0, karma + ?) WHERE id = ?')
            ->execute([$delta, ($delta > 0 ? $delta : 0), $userId]);

        $pdo->prepare(
            'INSERT INTO point_transactions (user_id, delta, reason, ref_type, ref_id) VALUES (?, ?, ?, ?, ?)'
        )->execute([$userId, $delta, mb_substr($reason, 0, 190, 'UTF-8'), $refType, $refId]);

        return true;
    } catch (Throwable $e) {
        error_log('award_points failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Award +10 points once when a user's submitted deal is approved.
 */
function award_deal_approval_points(int $dealId): void
{
    if ($dealId <= 0) {
        return;
    }

    global $pdo;
    $stmt = $pdo->prepare('SELECT user_id, title FROM deals WHERE id = ? LIMIT 1');
    $stmt->execute([$dealId]);
    $row = $stmt->fetch();
    if (!$row) {
        return;
    }

    // Avoid double-awarding if +10 was already credited when the deal was posted
    $postedChk = $pdo->prepare(
        "SELECT id FROM point_transactions WHERE user_id = ? AND ref_type = 'deal_posted' AND ref_id = ? LIMIT 1"
    );
    $postedChk->execute([(int) $row['user_id'], $dealId]);
    if ($postedChk->fetchColumn()) {
        return;
    }

    award_points(
        (int) $row['user_id'],
        10,
        'Deal approved: ' . mb_substr((string) $row['title'], 0, 120, 'UTF-8'),
        'deal_approved',
        $dealId,
        true
    );
}

/**
 * Gift Store reward catalog keyed by reward slug (minimum redeem: 500 pts = Rs. 100 coupon).
 *
 * @return array<string, array{title: string, points: int, store: string, desc: string}>
 */
function gift_catalog(): array
{
    return [
        'amazon-100' => [
            'title'  => 'Amazon Pay Gift Coupon - Rs. 100',
            'points' => 500,
            'store'  => 'Amazon',
            'desc'   => 'Minimum redeem reward: Rs. 100 Amazon Pay voucher for 500 points',
        ],
        'flipkart-100' => [
            'title'  => 'Flipkart Gift Coupon - Rs. 100',
            'points' => 500,
            'store'  => 'Flipkart',
            'desc'   => 'Minimum redeem reward: Rs. 100 Flipkart gift coupon for 500 points',
        ],
        'flipkart-250' => [
            'title'  => 'Flipkart Gift Voucher - Rs. 250',
            'points' => 1200,
            'store'  => 'Flipkart',
            'desc'   => 'Digital gift card valid across Flipkart categories',
        ],
        'amazon-500' => [
            'title'  => 'Amazon Pay Gift Card - Rs. 500',
            'points' => 2300,
            'store'  => 'Amazon',
            'desc'   => 'High-value voucher for active community contributors',
        ],
        'myntra-500' => [
            'title'  => 'Myntra E-Gift Card - Rs. 500',
            'points' => 2300,
            'store'  => 'Myntra',
            'desc'   => 'Redeemable on fashion and lifestyle orders on Myntra',
        ],
    ];
}

/**
 * Community rank tiers based on user Karma.
 *
 * @return array<int, array{name: string, min_karma: int, color: string, desc: string}>
 */
function user_rank_tiers(): array
{
    return [
        ['name' => 'Deal Newbie',    'min_karma' => 0,    'color' => '#F95B2B', 'desc' => 'Getting started sharing and voting on deals'],
        ['name' => 'Deal Scout',     'min_karma' => 100,  'color' => '#0284C7', 'desc' => 'Active member spotting verified discounts'],
        ['name' => 'Bargain Hunter', 'min_karma' => 300,  'color' => '#059669', 'desc' => 'Trusted contributor with consistent hot deals'],
        ['name' => 'Hot Deal Pro',   'min_karma' => 700,  'color' => '#7C3AED', 'desc' => 'Top community curator driving big savings'],
        ['name' => 'Offer Legend',   'min_karma' => 1500, 'color' => '#D97706', 'desc' => 'Elite OfferDime deal hunter & community mentor'],
    ];
}

/**
 * Compute current rank, next rank, and progress percentage for a Karma value.
 *
 * @return array{name: string, color: string, min_karma: int, next_name: ?string, next_karma: ?int, progress_pct: int}
 */
function user_rank_info(int $karma): array
{
    $tiers = user_rank_tiers();
    $currentIdx = 0;
    foreach ($tiers as $i => $tier) {
        if ($karma >= $tier['min_karma']) {
            $currentIdx = $i;
        }
    }
    $curr = $tiers[$currentIdx];
    $next = $tiers[$currentIdx + 1] ?? null;
    $pct = 100;
    if ($next !== null) {
        $span = max(1, $next['min_karma'] - $curr['min_karma']);
        $pct = (int) max(8, min(100, round((($karma - $curr['min_karma']) / $span) * 100)));
    }

    return [
        'name'         => $curr['name'],
        'color'        => $curr['color'],
        'min_karma'    => $curr['min_karma'],
        'next_name'    => $next ? $next['name'] : null,
        'next_karma'   => $next ? $next['min_karma'] : null,
        'progress_pct' => $pct,
    ];
}

/**
 * Compute earned and available community badges for a user profile.
 *
 * @param array{deals_published: int, hot_deals: int, comments_count: int, karma: int, points: int} $stats
 * @return array<int, array{title: string, desc: string, icon: string, earned: bool}>
 */
function user_profile_badges(array $stats): array
{
    return [
        [
            'title'  => 'Verified Member',
            'desc'   => 'Joined the OfferDime community',
            'icon'   => '★',
            'earned' => true,
        ],
        [
            'title'  => 'First Deal Published',
            'desc'   => 'Had at least 1 deal approved',
            'icon'   => '🏷️',
            'earned' => ($stats['deals_published'] ?? 0) >= 1,
        ],
        [
            'title'  => 'Hot Deal Maker',
            'desc'   => 'Posted a deal reaching Hot status',
            'icon'   => '🔥',
            'earned' => ($stats['hot_deals'] ?? 0) >= 1,
        ],
        [
            'title'  => 'Community Voice',
            'desc'   => 'Posted 5 or more helpful comments',
            'icon'   => '💬',
            'earned' => ($stats['comments_count'] ?? 0) >= 5,
        ],
        [
            'title'  => 'Dime Collector',
            'desc'   => 'Earned 100 or more Dimes',
            'icon'   => '🪙',
            'earned' => ($stats['points'] ?? 0) >= 100,
        ],
        [
            'title'  => 'Top Deal Curator',
            'desc'   => 'Published 5+ approved community deals',
            'icon'   => '🏆',
            'earned' => ($stats['deals_published'] ?? 0) >= 5,
        ],
    ];
}

/**
 * Automatically and idempotently align older production MySQL/MariaDB schemas with current
 * multi-region IN/US, Google OAuth, and Gmail Login OTP columns (cached once via settings).
 */
function db_ensure_production_schema(PDO $pdo): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $checked = true;

    $targetVer = '20261207_v1';
    if (setting('db_schema_ver', '') === $targetVer) {
        return;
    }

    $getCols = static function (string $table) use ($pdo): array {
        $cols = [];
        try {
            $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
            while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $cols[strtolower((string) $r['Field'])] = $r;
            }
        } catch (Throwable $e) {
            error_log("Schema inspect failed for {$table}: " . $e->getMessage());
        }
        return $cols;
    };

    try {
        // 1. stores.country
        $storeCols = $getCols('stores');
        if (!empty($storeCols) && !isset($storeCols['country'])) {
            $after = isset($storeCols['domain']) ? ' AFTER `domain`' : '';
            $pdo->exec("ALTER TABLE `stores` ADD COLUMN `country` CHAR(2) NOT NULL DEFAULT 'IN'{$after}");
            try {
                $pdo->exec('ALTER TABLE `stores` ADD INDEX `idx_stores_country` (`country`)');
            } catch (Throwable $e) {
                // Ignore if index already exists
            }
        }

        // 2. deals multi-region & workflow columns
        $dealCols = $getCols('deals');
        if (!empty($dealCols)) {
            if (!isset($dealCols['previous_price'])) {
                $after = isset($dealCols['mrp']) ? ' AFTER `mrp`' : '';
                $pdo->exec("ALTER TABLE `deals` ADD COLUMN `previous_price` DECIMAL(10,2) NULL{$after}");
            }
            if (!isset($dealCols['feed_section'])) {
                $after = isset($dealCols['status']) ? ' AFTER `status`' : '';
                $pdo->exec("ALTER TABLE `deals` ADD COLUMN `feed_section` ENUM('hot','new','trending') NOT NULL DEFAULT 'new'{$after}");
            }
            if (!isset($dealCols['country'])) {
                $pdo->exec("ALTER TABLE `deals` ADD COLUMN `country` CHAR(2) NOT NULL DEFAULT 'IN' AFTER `feed_section`");
                try {
                    $pdo->exec('ALTER TABLE `deals` ADD INDEX `idx_deals_country_status` (`country`, `status`)');
                } catch (Throwable $e) {
                    // Ignore if index already exists
                }
            }
            if (!isset($dealCols['currency'])) {
                $pdo->exec("ALTER TABLE `deals` ADD COLUMN `currency` CHAR(3) NOT NULL DEFAULT 'INR' AFTER `country`");
            }
            if (!isset($dealCols['reject_reason'])) {
                $pdo->exec('ALTER TABLE `deals` ADD COLUMN `reject_reason` VARCHAR(255) NULL');
            }
            if (!isset($dealCols['heat'])) {
                $pdo->exec('ALTER TABLE `deals` ADD COLUMN `heat` INT NOT NULL DEFAULT 0');
            }
            if (!isset($dealCols['expires_at'])) {
                $pdo->exec('ALTER TABLE `deals` ADD COLUMN `expires_at` DATETIME NULL');
            }
        }

        // 3. users auth/admin columns
        $userCols = $getCols('users');
        if (!empty($userCols)) {
            if (!isset($userCols['google_id'])) {
                $after = isset($userCols['email']) ? ' AFTER `email`' : '';
                $pdo->exec("ALTER TABLE `users` ADD COLUMN `google_id` VARCHAR(64) NULL UNIQUE{$after}");
            }
            if (!isset($userCols['admin_permissions'])) {
                $after = isset($userCols['role']) ? ' AFTER `role`' : '';
                $pdo->exec("ALTER TABLE `users` ADD COLUMN `admin_permissions` TEXT NULL{$after}");
            }
            if (!isset($userCols['failed_logins'])) {
                $pdo->exec('ALTER TABLE `users` ADD COLUMN `failed_logins` TINYINT UNSIGNED NOT NULL DEFAULT 0');
            }
            if (!isset($userCols['locked_until'])) {
                $pdo->exec('ALTER TABLE `users` ADD COLUMN `locked_until` DATETIME NULL');
            }
            if (!isset($userCols['last_login_at'])) {
                $pdo->exec('ALTER TABLE `users` ADD COLUMN `last_login_at` DATETIME NULL');
            }
        }

        // 4. Auxiliary tables (idempotent CREATE IF NOT EXISTS)
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `email_otps` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `email` VARCHAR(190) NOT NULL,
                `purpose` ENUM('register','forgot_password','login') NOT NULL,
                `otp_hash` VARCHAR(255) NOT NULL,
                `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_email_purpose_created` (`email`, `purpose`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `deal_images` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `deal_id` INT UNSIGNED NOT NULL,
                `image_path` VARCHAR(255) NOT NULL,
                `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX (`deal_id`, `sort_order`),
                FOREIGN KEY (`deal_id`) REFERENCES `deals`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `deal_feedback` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `deal_id` INT UNSIGNED NOT NULL,
                `user_id` INT UNSIGNED NULL,
                `ip_hash` CHAR(64) NOT NULL,
                `status` ENUM('working','not_working') NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uniq_deal_feedback_ip` (`deal_id`, `ip_hash`),
                INDEX `idx_feedback_deal_status` (`deal_id`, `status`),
                FOREIGN KEY (`deal_id`) REFERENCES `deals`(`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // 5. Enum upgrades for login OTP & signup bonus points
        $otpCols = $getCols('email_otps');
        $otpPurposeType = strtolower((string) ($otpCols['purpose']['Type'] ?? ''));
        if ($otpPurposeType !== '' && str_contains($otpPurposeType, 'enum(') && !str_contains($otpPurposeType, "'login'")) {
            $pdo->exec("ALTER TABLE `email_otps` MODIFY COLUMN `purpose` ENUM('register','forgot_password','login') NOT NULL");
        }

        $ptCols = $getCols('point_transactions');
        $ptRefType = strtolower((string) ($ptCols['ref_type']['Type'] ?? ''));
        if ($ptRefType !== '' && str_contains($ptRefType, 'enum(') && !str_contains($ptRefType, "'signup_bonus'")) {
            $pdo->exec("ALTER TABLE `point_transactions` MODIFY COLUMN `ref_type` ENUM('deal_approved','vote_received','comment_posted','gift_redeem','admin_adjust','signup_bonus','deal_posted') NOT NULL");
        }

        // 6. Clean any blank country/currency values
        $pdo->exec("UPDATE `stores` SET `country` = 'IN' WHERE `country` IS NULL OR `country` = ''");
        $pdo->exec("UPDATE `deals` SET `country` = 'IN' WHERE `country` IS NULL OR `country` = ''");
        $pdo->exec("UPDATE `deals` SET `currency` = 'INR' WHERE `currency` IS NULL OR `currency` = ''");

        $pdo->prepare('INSERT INTO `settings` (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)')
            ->execute(['db_schema_ver', $targetVer]);
        setting_reset_cache();
        if (function_exists('get_stores')) {
            get_stores(true);
        }
    } catch (Throwable $e) {
        error_log('db_ensure_production_schema failed: ' . $e->getMessage());
    }
}
