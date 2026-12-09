<?php
/**
 * Router script for PHP built-in development server:
 *   php -S 127.0.0.1:8000 router.php
 * Mirrors Apache .htaccess security blocks and clean URL rewrites.
 */

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uriPath = is_string($uriPath) ? rawurldecode($uriPath) : '/';

// 1. Block direct access to internal folders and sensitive extensions
if (
    preg_match('#^/(config|includes|storage|logs|cron)(/|$)#i', $uriPath)
    || preg_match('#^/uploads/.*\.(php|phtml|php3|php4|php5|php8|phar)$#i', $uriPath)
    || preg_match('#\.(htaccess|sql|env|log|ini|jsonl)$#i', $uriPath)
) {
    http_response_code(403);
    echo '403 Forbidden';
    return true;
}

// 2. Serve existing static files directly (CSS, JS, images, robots.txt, etc.)
$fullPath = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, $uriPath);
if ($uriPath !== '/' && is_file($fullPath)) {
    return false;
}

// 3. Clean URL rewrites
if ($uriPath === '/sitemap.xml') {
    require __DIR__ . '/sitemap.php';
    return true;
}
if ($uriPath === '/sitemap-stores.xml') {
    $_GET['type'] = 'stores';
    require __DIR__ . '/sitemap.php';
    return true;
}
if ($uriPath === '/sitemap-categories.xml') {
    $_GET['type'] = 'categories';
    require __DIR__ . '/sitemap.php';
    return true;
}
if ($uriPath === '/sitemap-deals.xml') {
    $_GET['type'] = 'deals';
    require __DIR__ . '/sitemap.php';
    return true;
}
if ($uriPath === '/sitemap-us.xml') {
    $_GET['type'] = 'us';
    require __DIR__ . '/sitemap.php';
    return true;
}
if ($uriPath === '/feed.xml') {
    require __DIR__ . '/feed.php';
    return true;
}
if (preg_match('#^/us/feed\.xml$#i', $uriPath)) {
    $_GET['geo'] = 'US';
    require __DIR__ . '/feed.php';
    return true;
}
if (preg_match('#^/indexnow-([a-f0-9]{32})\.txt$#i', $uriPath, $m)) {
    $_GET['indexnow'] = $m[1];
    require __DIR__ . '/feed.php';
    return true;
}
if ($uriPath === '/.well-known/mcp/server-card.json') {
    $_GET['card'] = '1';
    require __DIR__ . '/mcp.php';
    return true;
}
if ($uriPath === '/mcp' || $uriPath === '/mcp/') {
    require __DIR__ . '/mcp.php';
    return true;
}

if (preg_match('#^/us/?$#i', $uriPath)) {
    $_GET['geo'] = 'US';
    require __DIR__ . '/index.php';
    return true;
}
if (preg_match('#^/us/deals/([a-zA-Z0-9_-]+)/?$#i', $uriPath, $m)) {
    $_GET['geo'] = 'US';
    $_GET['slug'] = $m[1];
    require __DIR__ . '/deals.php';
    return true;
}
if (preg_match('#^/us/sale/([a-zA-Z0-9_-]+)/?$#i', $uriPath, $m)) {
    $_GET['geo'] = 'US';
    $_GET['sale'] = $m[1];
    require __DIR__ . '/deals.php';
    return true;
}
if (preg_match('#^/us/search/?$#i', $uriPath)) {
    $_GET['geo'] = 'US';
    require __DIR__ . '/search.php';
    return true;
}
if (preg_match('#^/us/deal/([a-zA-Z0-9_-]+)/?$#i', $uriPath, $m)) {
    $_GET['geo'] = 'US';
    $_GET['slug'] = $m[1];
    require __DIR__ . '/deal.php';
    return true;
}
if (preg_match('#^/us/category/?$#i', $uriPath)) {
    $_GET['geo'] = 'US';
    require __DIR__ . '/category.php';
    return true;
}
if (preg_match('#^/us/category/([a-zA-Z0-9_-]+)/?$#i', $uriPath, $m)) {
    $_GET['geo'] = 'US';
    $_GET['slug'] = $m[1];
    require __DIR__ . '/category.php';
    return true;
}
if (preg_match('#^/us/store/?$#i', $uriPath)) {
    $_GET['geo'] = 'US';
    require __DIR__ . '/store.php';
    return true;
}
if (preg_match('#^/us/store/([a-zA-Z0-9_-]+)/?$#i', $uriPath, $m)) {
    $_GET['geo'] = 'US';
    $_GET['slug'] = $m[1];
    require __DIR__ . '/store.php';
    return true;
}

if (preg_match('#^/deals/([a-zA-Z0-9_-]+)/?$#', $uriPath, $m)) {
    $_GET['slug'] = $m[1];
    require __DIR__ . '/deals.php';
    return true;
}

if (preg_match('#^/sale/([a-zA-Z0-9_-]+)/?$#', $uriPath, $m)) {
    $_GET['sale'] = $m[1];
    require __DIR__ . '/deals.php';
    return true;
}

if ($uriPath === '/search' || $uriPath === '/search/') {
    require __DIR__ . '/search.php';
    return true;
}

if (preg_match('#^/deal/([a-zA-Z0-9_-]+)/?$#', $uriPath, $m)) {
    $_GET['slug'] = $m[1];
    require __DIR__ . '/deal.php';
    return true;
}

if ($uriPath === '/category' || $uriPath === '/category/') {
    require __DIR__ . '/category.php';
    return true;
}

if (preg_match('#^/category/([a-zA-Z0-9_-]+)/?$#', $uriPath, $m)) {
    $_GET['slug'] = $m[1];
    require __DIR__ . '/category.php';
    return true;
}

if ($uriPath === '/store' || $uriPath === '/store/') {
    require __DIR__ . '/store.php';
    return true;
}

if (preg_match('#^/store/([a-zA-Z0-9_-]+)/?$#', $uriPath, $m)) {
    $_GET['slug'] = $m[1];
    require __DIR__ . '/store.php';
    return true;
}

if ($uriPath === '/login.php' || $uriPath === '/register.php' || $uriPath === '/forgot-password.php') {
    $mode = match ($uriPath) {
        '/register.php'        => 'register',
        '/forgot-password.php' => 'forgot',
        default                => 'login',
    };
    header('Location: /?auth=' . $mode);
    return true;
}

if ($uriPath === '/' || $uriPath === '') {
    require __DIR__ . '/index.php';
    return true;
}

if ($uriPath === '/admin' || $uriPath === '/admin/') {
    require __DIR__ . '/admin/index.php';
    return true;
}

// 404 fallback: return lightweight 404 immediately for missing static assets
if (preg_match('/\.(?:jpe?g|png|gif|webp|avif|svg|ico|css|js|map|woff2?|ttf|eot)$/i', $uriPath) === 1) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: public, max-age=300');
    echo '404 Not Found';
    return true;
}

require __DIR__ . '/404.php';
return true;
