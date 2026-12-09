<?php
/**
 * SEP-1649 MCP Server Card (/.well-known/mcp/server-card.json)
 * and read-only Streamable HTTP / JSON-RPC 2.0 MCP Server (/mcp).
 */
require_once __DIR__ . '/includes/bootstrap.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$isCard = (($_GET['card'] ?? '') === '1')
    || str_contains((string) ($_SERVER['REQUEST_URI'] ?? ''), '.well-known/mcp/server-card.json');

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Mcp-Session-Id, MCP-Protocol-Version');
header('X-Robots-Tag: noindex, follow', true);

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$siteName = setting('site_name', 'OfferDime');
$mcpEndpoint = url('mcp');
$serverTools = [
    [
        'name'        => 'search_deals',
        'description' => 'Search live verified deals, discounts, and coupon codes on OfferDime by keyword, region (IN or US), or price ceiling.',
        'inputSchema' => [
            'type'       => 'object',
            'properties' => [
                'query'     => ['type' => 'string', 'description' => 'Search keywords (product, brand, or coupon topic)'],
                'country'   => ['type' => 'string', 'enum' => ['IN', 'US'], 'description' => 'Market region: IN (INR) or US (USD)'],
                'max_price' => ['type' => 'number', 'description' => 'Optional maximum deal price filter'],
                'limit'     => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25, 'description' => 'Max results (default 10)'],
            ],
        ],
    ],
    [
        'name'        => 'get_trending_deals',
        'description' => 'Fetch top trending and hottest live deals in India (INR) or United States (USD).',
        'inputSchema' => [
            'type'       => 'object',
            'properties' => [
                'country' => ['type' => 'string', 'enum' => ['IN', 'US'], 'description' => 'Market region (IN or US)'],
                'limit'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
            ],
        ],
    ],
    [
        'name'        => 'list_stores',
        'description' => 'List active online shopping brands and stores with active deal counts on OfferDime.',
        'inputSchema' => [
            'type'       => 'object',
            'properties' => [
                'country' => ['type' => 'string', 'enum' => ['IN', 'US'], 'description' => 'Market region (IN or US)'],
                'limit'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            ],
        ],
    ],
];

$serverCard = [
    '$schema'          => 'https://static.modelcontextprotocol.io/schemas/mcp-server-card/v1.json',
    'name'             => 'offerdime',
    'version'          => '1.0.0',
    'description'      => "Read-only deals, coupons, price-drops, and brand directory MCP server for {$siteName} (India INR & US USD).",
    'serverInfo'       => [
        'name'    => $siteName . ' Deals MCP',
        'title'   => $siteName . ' Verified Deals & Coupons MCP Server',
        'version' => '1.0.0',
    ],
    'protocolVersion'  => '2025-03-26',
    'transport'        => [
        'type'     => 'streamable-http',
        'endpoint' => $mcpEndpoint,
    ],
    'endpoints'        => [
        'streamableHttp' => $mcpEndpoint,
    ],
    'documentationUrl' => url('llms.txt'),
    'authentication'   => [
        'required' => false,
        'schemes'  => [],
    ],
    'capabilities'     => [
        'tools'     => ['listChanged' => false],
        'resources' => ['subscribe' => false, 'listChanged' => false],
    ],
    'tools'            => $serverTools,
];

if ($isCard) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=3600');
    echo json_encode($serverCard, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

if ($method !== 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($serverCard, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
$rawBody = file_get_contents('php://input');
$req = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;

if (!is_array($req) || empty($req['method'])) {
    http_response_code(400);
    echo json_encode([
        'jsonrpc' => '2.0',
        'id'      => $req['id'] ?? null,
        'error'   => ['code' => -32600, 'message' => 'Invalid JSON-RPC 2.0 request'],
    ]);
    exit;
}

$rpcId = $req['id'] ?? null;
$rpcMethod = (string) $req['method'];
$rpcParams = is_array($req['params'] ?? null) ? $req['params'] : [];

$replyResult = static function ($result) use ($rpcId): void {
    echo json_encode([
        'jsonrpc' => '2.0',
        'id'      => $rpcId,
        'result'  => $result,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

if ($rpcMethod === 'notifications/initialized') {
    http_response_code(202);
    exit;
}
if ($rpcMethod === 'ping') {
    $replyResult((object) []);
}
if ($rpcMethod === 'initialize') {
    $replyResult([
        'protocolVersion' => '2025-03-26',
        'capabilities'    => $serverCard['capabilities'],
        'serverInfo'      => $serverCard['serverInfo'],
        'instructions'    => "Use search_deals, get_trending_deals, and list_stores to query live verified offers on {$siteName}.",
    ]);
}
if ($rpcMethod === 'tools/list') {
    $replyResult(['tools' => $serverTools]);
}
if ($rpcMethod === 'resources/list') {
    $replyResult([
        'resources' => [
            ['uri' => 'offerdime://llms.txt', 'name' => 'Site AI Guide', 'mimeType' => 'text/plain'],
            ['uri' => 'offerdime://deals/in', 'name' => 'India Deals Feed (Markdown)', 'mimeType' => 'text/markdown'],
            ['uri' => 'offerdime://deals/us', 'name' => 'US Deals Feed (Markdown)', 'mimeType' => 'text/markdown'],
        ],
    ]);
}
if ($rpcMethod === 'resources/read') {
    $uri = trim((string) ($rpcParams['uri'] ?? ''));
    if ($uri === 'offerdime://llms.txt') {
        $txt = @file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . 'llms.txt') ?: '';
        $replyResult(['contents' => [['uri' => $uri, 'mimeType' => 'text/plain', 'text' => $txt]]]);
    }
    if ($uri === 'offerdime://deals/in' || $uri === 'offerdime://deals/us') {
        $reg = str_ends_with($uri, '/us') ? 'US' : 'IN';
        $st = $pdo->prepare(
            "SELECT d.*, s.name AS store_name FROM deals d LEFT JOIN stores s ON s.id = d.store_id
             WHERE d.status = 'approved' AND d.country = ? AND (d.expires_at IS NULL OR d.expires_at > NOW())
             ORDER BY d.heat DESC, d.created_at DESC LIMIT 20"
        );
        $st->execute([$reg]);
        $md = seo_markdown_deals_section($st->fetchAll());
        $replyResult(['contents' => [['uri' => $uri, 'mimeType' => 'text/markdown', 'text' => $md]]]);
    }
    echo json_encode(['jsonrpc' => '2.0', 'id' => $rpcId, 'error' => ['code' => -32602, 'message' => 'Unknown resource URI']]);
    exit;
}

if ($rpcMethod === 'tools/call') {
    $toolName = (string) ($rpcParams['name'] ?? '');
    $args = is_array($rpcParams['arguments'] ?? null) ? $rpcParams['arguments'] : [];

    if ($toolName === 'search_deals' || $toolName === 'get_trending_deals') {
        $country = geo_normalize_country($args['country'] ?? 'IN');
        $limit = max(1, min(25, (int) ($args['limit'] ?? 10)));
        $where = ["d.status = 'approved'", 'd.country = ?', '(d.expires_at IS NULL OR d.expires_at > NOW())'];
        $bind = [$country];

        if ($toolName === 'search_deals') {
            $q = trim((string) ($args['query'] ?? ''));
            if ($q !== '') {
                $where[] = '(d.title LIKE ? OR d.description LIKE ? OR s.name LIKE ?)';
                $like = '%' . $q . '%';
                $bind[] = $like;
                $bind[] = $like;
                $bind[] = $like;
            }
            if (isset($args['max_price']) && is_numeric($args['max_price']) && (float) $args['max_price'] > 0) {
                $where[] = 'd.price IS NOT NULL AND d.price > 0 AND d.price <= ?';
                $bind[] = (float) $args['max_price'];
            }
        }

        $sql = 'SELECT d.id, d.title, d.slug, d.price, d.mrp, d.currency, d.country, d.coupon_code, d.heat, d.expires_at,
                       s.name AS store_name, c.name AS category_name
                FROM deals d
                LEFT JOIN stores s ON s.id = d.store_id
                JOIN categories c ON c.id = d.category_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY d.heat DESC, d.created_at DESC
                LIMIT ' . $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($bind);
        $rows = $stmt->fetchAll();

        $formatted = array_map(static function (array $r): array {
            $c = geo_normalize_country($r['country'] ?? 'IN');
            return [
                'title'       => (string) $r['title'],
                'url'         => deal_url((string) $r['slug'], $c),
                'store'       => (string) ($r['store_name'] ?? ''),
                'category'    => (string) ($r['category_name'] ?? ''),
                'price'       => $r['price'] !== null ? (float) $r['price'] : null,
                'mrp'         => $r['mrp'] !== null ? (float) $r['mrp'] : null,
                'currency'    => (string) ($r['currency'] ?? geo_currency_for_country($c)),
                'coupon_code' => $r['coupon_code'] ?: null,
                'heat'        => (int) $r['heat'],
            ];
        }, $rows);

        $replyResult([
            'content' => [
                [
                    'type' => 'text',
                    'text' => json_encode(['country' => $country, 'count' => count($formatted), 'deals' => $formatted], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                ],
            ],
        ]);
    }

    if ($toolName === 'list_stores') {
        $country = geo_normalize_country($args['country'] ?? 'IN');
        $limit = max(1, min(50, (int) ($args['limit'] ?? 20)));
        $stmt = $pdo->prepare(
            "SELECT s.name, s.slug, s.domain, COUNT(d.id) AS active_deals
             FROM stores s
             LEFT JOIN deals d ON d.store_id = s.id AND d.country = ? AND d.status = 'approved'
             WHERE " . ($country === 'US' ? "s.country = 'US'" : "(s.country IS NULL OR s.country != 'US')") . "
             GROUP BY s.id, s.name, s.slug, s.domain
             ORDER BY active_deals DESC, s.name ASC
             LIMIT " . $limit
        );
        $stmt->execute([$country]);
        $storesOut = array_map(static fn (array $s): array => [
            'name'         => (string) $s['name'],
            'url'          => store_url((string) $s['slug'], $country),
            'domain'       => (string) $s['domain'],
            'active_deals' => (int) $s['active_deals'],
        ], $stmt->fetchAll());

        $replyResult([
            'content' => [
                [
                    'type' => 'text',
                    'text' => json_encode(['country' => $country, 'count' => count($storesOut), 'stores' => $storesOut], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                ],
            ],
        ]);
    }

    echo json_encode(['jsonrpc' => '2.0', 'id' => $rpcId, 'error' => ['code' => -32601, 'message' => 'Unknown tool: ' . $toolName]]);
    exit;
}

echo json_encode(['jsonrpc' => '2.0', 'id' => $rpcId, 'error' => ['code' => -32601, 'message' => 'Method not found: ' . $rpcMethod]]);
