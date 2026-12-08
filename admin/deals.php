<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('deals');

$validStatuses = ['all', 'pending', 'approved', 'rejected', 'expired'];
$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, $validStatuses, true)) {
    $statusFilter = 'all';
}
$validSections = ['all', 'hot', 'new', 'trending'];
$sectionFilter = (string) ($_GET['section'] ?? 'all');
if (!in_array($sectionFilter, $validSections, true)) {
    $sectionFilter = 'all';
}
$validCountries = ['all', 'IN', 'US'];
$countryFilter = strtoupper(trim((string) ($_GET['country'] ?? 'all')));
if (!in_array($countryFilter, ['ALL', 'IN', 'US'], true)) {
    $countryFilter = 'all';
} else {
    $countryFilter = ($countryFilter === 'ALL') ? 'all' : $countryFilter;
}
$searchQ = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

// Handle moderation POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('admin/deals.php?status=' . urlencode($statusFilter));
    }

    $dealId = (int) ($_POST['deal_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    $rejectReason = trim((string) ($_POST['reject_reason'] ?? ''));
    $returnTo = (string) ($_POST['return_to'] ?? '');

    if ($dealId > 0) {
        if ($action === 'approve') {
            $pdo->prepare("UPDATE deals SET status = 'approved', reject_reason = NULL WHERE id = ?")
                ->execute([$dealId]);
            $convertedUrl = convert_deal_affiliate_url($dealId);
            award_deal_approval_points($dealId);
            $tg = send_deal_to_telegram($dealId, 'approved');
            if (function_exists('seo_indexnow_ping_deals')) {
                seo_indexnow_ping_deals($pdo, [$dealId]);
            }
            $msg = $convertedUrl ? 'Deal approved and published with affiliate URL.' : 'Deal approved.';
            if (!empty($tg['ok']) && empty($tg['skipped'])) {
                $msg .= ' Auto-posted to Telegram.';
            } elseif (empty($tg['ok']) && empty($tg['skipped']) && !empty($tg['error'])) {
                $msg .= ' (Telegram failed: ' . $tg['error'] . ')';
            }
            flash_set('success', $msg);
            log_admin_action('approve_deal', 'deal', $dealId, 'Approved deal #' . $dealId);
        } elseif ($action === 'send_telegram') {
            $tg = send_deal_to_telegram($dealId, 'manual');
            if (!empty($tg['ok']) && empty($tg['skipped'])) {
                flash_set('success', 'Deal sent to Telegram channel.');
                log_admin_action('telegram_post_deal', 'deal', $dealId, 'Manual Telegram push for deal #' . $dealId);
            } else {
                flash_set('error', 'Telegram send failed: ' . ($tg['error'] ?? 'Configure Bot Token & Channel ID in Settings.'));
            }
        } elseif ($action === 'reject') {
            $reasonVal = $rejectReason !== '' ? mb_substr($rejectReason, 0, 255, 'UTF-8') : null;
            $pdo->prepare("UPDATE deals SET status = 'rejected', reject_reason = ? WHERE id = ?")
                ->execute([$reasonVal, $dealId]);
            log_admin_action('reject_deal', 'deal', $dealId, $reasonVal ?? 'Rejected without reason');
            flash_set('success', 'Deal rejected.');
        } elseif ($action === 'expire') {
            $pdo->prepare("UPDATE deals SET status = 'expired' WHERE id = ?")
                ->execute([$dealId]);
            log_admin_action('expire_deal', 'deal', $dealId, 'Marked deal #' . $dealId . ' expired');
            flash_set('success', 'Deal marked as expired.');
        } elseif ($action === 'update_section') {
            $newSec = (string) ($_POST['feed_section'] ?? 'new');
            if (in_array($newSec, ['hot', 'new', 'trending'], true)) {
                $pdo->prepare('UPDATE deals SET feed_section = ? WHERE id = ?')->execute([$newSec, $dealId]);
                log_admin_action('move_deal_tab', 'deal', $dealId, 'Moved to tab: ' . $newSec);
                flash_set('success', 'Deal moved to "' . ucfirst($newSec) . '" tab.');
            }
        } elseif ($action === 'delete') {
            $imgStmt = $pdo->prepare('SELECT image FROM deals WHERE id = ? LIMIT 1');
            $imgStmt->execute([$dealId]);
            $imgPath = (string) ($imgStmt->fetchColumn() ?: '');

            $galStmt = $pdo->prepare('SELECT image_path FROM deal_images WHERE deal_id = ?');
            $galStmt->execute([$dealId]);
            $galPaths = $galStmt->fetchAll(PDO::FETCH_COLUMN);

            $pdo->prepare('DELETE FROM deals WHERE id = ?')->execute([$dealId]);

            delete_deal_image_file($imgPath);
            foreach ($galPaths as $gp) {
                delete_deal_image_file((string) $gp);
            }
            log_admin_action('delete_deal', 'deal', $dealId, 'Deleted deal #' . $dealId);
            flash_set('success', 'Deal deleted.');
        }
    }

    if ($returnTo === 'index.php') {
        redirect('admin/index.php');
    }

    $backQuery = ['status' => $statusFilter];
    if ($sectionFilter !== 'all') {
        $backQuery['section'] = $sectionFilter;
    }
    if ($countryFilter !== 'all') {
        $backQuery['country'] = $countryFilter;
    }
    if ($searchQ !== '') {
        $backQuery['q'] = $searchQ;
    }
    if ($page > 1) {
        $backQuery['page'] = $page;
    }
    redirect('admin/deals.php?' . http_build_query($backQuery));
}

// Status counts for tabs
$counts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0, 'expired' => 0];
$countRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM deals GROUP BY status')->fetchAll();
foreach ($countRows as $cr) {
    $st = (string) $cr['status'];
    $cnt = (int) $cr['cnt'];
    if (isset($counts[$st])) {
        $counts[$st] = $cnt;
    }
    $counts['all'] += $cnt;
}

// Build filtered list query
$where = [];
$params = [];
if ($statusFilter !== 'all') {
    $where[] = 'd.status = ?';
    $params[] = $statusFilter;
}
if ($sectionFilter !== 'all') {
    $where[] = 'd.feed_section = ?';
    $params[] = $sectionFilter;
}
if ($countryFilter !== 'all') {
    $where[] = 'd.country = ?';
    $params[] = $countryFilter;
}
if ($searchQ !== '') {
    $where[] = '(d.title LIKE ? OR u.name LIKE ?)';
    $like = '%' . $searchQ . '%';
    $params[] = $like;
    $params[] = $like;
}
$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$totalStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM deals d
     JOIN users u ON u.id = d.user_id
     {$whereSql}"
);
$totalStmt->execute($params);
$totalRows = (int) $totalStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
$offset = ($page - 1) * $perPage;

$orderBy = $statusFilter === 'all'
    ? "FIELD(d.status, 'pending', 'approved', 'expired', 'rejected'), d.created_at DESC"
    : 'd.created_at DESC';

$listStmt = $pdo->prepare(
    "SELECT d.id, d.title, d.slug, d.url, d.price, d.mrp, d.status, d.feed_section, d.country, d.currency, d.reject_reason,
            d.views, d.clicks, d.created_at, d.expires_at,
            s.name AS store_name, s.affiliate_type, s.affiliate_value,
            c.name AS category_name, u.name AS user_name
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     JOIN users u ON u.id = d.user_id
     {$whereSql}
     ORDER BY {$orderBy}
     LIMIT {$perPage} OFFSET {$offset}"
);
$listStmt->execute($params);
$deals = $listStmt->fetchAll();

$totalClicksAllDeals = (int) $pdo->query('SELECT COALESCE(SUM(clicks), 0) FROM deals')->fetchColumn();
$todayClicksAllDeals = (int) $pdo->query('SELECT COUNT(*) FROM clicks WHERE DATE(created_at) = CURDATE()')->fetchColumn();

$buildUrl = static function (array $overrides = []) use ($statusFilter, $sectionFilter, $countryFilter, $searchQ): string {
    $query = ['status' => $overrides['status'] ?? $statusFilter];
    $sec = $overrides['section'] ?? $sectionFilter;
    if ($sec !== 'all') {
        $query['section'] = $sec;
    }
    $cntry = $overrides['country'] ?? $countryFilter;
    if ($cntry !== 'all') {
        $query['country'] = $cntry;
    }
    $q = $overrides['q'] ?? $searchQ;
    if ($q !== '') {
        $query['q'] = $q;
    }
    if (!empty($overrides['page']) && (int) $overrides['page'] > 1) {
        $query['page'] = (int) $overrides['page'];
    }
    return url('admin/deals.php?' . http_build_query($query));
};

$adminPageTitle = 'Deals Moderation';
require_once __DIR__ . '/_header.php';
?>

<!-- Realtime Click Stats Bar -->
<div class="card p-3 mb-3 d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
    <div class="d-flex flex-wrap align-items-center gap-4">
        <div>
            <span class="small text-muted-custom me-1">Total URL Clicks:</span>
            <strong class="fs-5 tabular-nums" style="color: var(--primary);" data-realtime-total-clicks><?= number_format($totalClicksAllDeals) ?></strong>
        </div>
        <div>
            <span class="small text-muted-custom me-1">Clicks Today:</span>
            <strong class="fs-5 text-success tabular-nums" data-realtime-today-clicks><?= number_format($todayClicksAllDeals) ?></strong>
        </div>
    </div>
    <span class="badge rounded-pill text-bg-success-subtle border border-success-subtle text-success px-3 py-2">
        <span class="realtime-dot"></span> Live Click Tracking
    </span>
</div>

<!-- Status Filter Tabs + Search -->
<div class="card p-3 mb-3">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3">
        <ul class="nav nav-pills feed-tabs gap-1 flex-wrap">
            <?php foreach ($validStatuses as $st): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $statusFilter === $st ? 'active' : '' ?>"
                       href="<?= e($buildUrl(['status' => $st, 'page' => 1])) ?>">
                        <?= e(ucfirst($st)) ?> (<?= $counts[$st] ?>)
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <form method="get" action="<?= e(url('admin/deals.php')) ?>" class="d-flex flex-wrap gap-2" style="max-width: 480px;">
            <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
            <select name="country" class="form-select form-select-sm" style="width: auto;">
                <option value="all" <?= $countryFilter === 'all' ? 'selected' : '' ?>>All Regions</option>
                <option value="IN" <?= $countryFilter === 'IN' ? 'selected' : '' ?>>🇮🇳 IN</option>
                <option value="US" <?= $countryFilter === 'US' ? 'selected' : '' ?>>🇺🇸 US</option>
            </select>
            <select name="section" class="form-select form-select-sm" style="width: auto;">
                <option value="all" <?= $sectionFilter === 'all' ? 'selected' : '' ?>>All Tabs</option>
                <option value="hot" <?= $sectionFilter === 'hot' ? 'selected' : '' ?>>Top Brand</option>
                <option value="new" <?= $sectionFilter === 'new' ? 'selected' : '' ?>>New</option>
                <option value="trending" <?= $sectionFilter === 'trending' ? 'selected' : '' ?>>Trending</option>
            </select>
            <input type="search" name="q" class="form-control form-control-sm" placeholder="Search title or user..." value="<?= e($searchQ) ?>">
            <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
        </form>
    </div>
</div>

<!-- Deals Queue Table -->
<div class="card p-3">
    <?php if (empty($deals)): ?>
        <p class="text-muted-custom mb-0 p-2">No deals found for this filter.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>ID / Deal</th>
                        <th>Status</th>
                        <th>Store / Category</th>
                        <th>Price</th>
                        <th>User / Stats</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($deals as $d): ?>
                        <?php
                        $st = (string) $d['status'];
                        $dCountry = geo_normalize_country($d['country'] ?? 'IN');
                        $dCurrency = strtoupper(trim((string) ($d['currency'] ?? geo_currency_for_country($dCountry))));
                        $affType = (string) ($d['affiliate_type'] ?? '');
                        $affVal = $d['affiliate_value'] ?? null;
                        $rawDealUrl = (string) $d['url'];
                        $convertedPreview = ($affType === 'tag' && is_http_url($rawDealUrl))
                            ? make_affiliate_url(clean_deal_url($rawDealUrl), $affType, is_string($affVal) ? $affVal : null)
                            : $rawDealUrl;
                        $hasTagInStoredUrl = ($affType === 'tag' && str_contains($rawDealUrl, 'tag='));
                        $badgeClass = match ($st) {
                            'pending'  => 'text-bg-warning text-dark',
                            'approved' => 'text-bg-success',
                            'rejected' => 'text-bg-danger',
                            default    => 'text-bg-secondary',
                        };
                        ?>
                        <tr>
                            <td style="min-width: 260px;">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge <?= $dCountry === 'US' ? 'text-bg-primary' : 'text-bg-light border text-dark' ?>" style="font-size: 0.68rem;">
                                        <?= e($dCountry) ?>
                                    </span>
                                    <span class="small text-muted-custom">#<?= (int) $d['id'] ?></span>
                                    <a href="<?= e(deal_url((string) $d['slug'], $dCountry)) ?>" target="_blank" class="fw-semibold text-dark text-decoration-none">
                                        <?= e((string) $d['title']) ?>
                                    </a>
                                </div>
                                <?php if (is_http_url($rawDealUrl)): ?>
                                    <div class="mt-1">
                                        <a href="<?= e($rawDealUrl) ?>" target="_blank" rel="noopener noreferrer"
                                           class="small text-muted-custom text-truncate d-inline-block align-middle" style="max-width: 290px;"
                                           title="<?= e($rawDealUrl) ?>">
                                            <?= e($rawDealUrl) ?>
                                        </a>
                                        <?php if ($hasTagInStoredUrl): ?>
                                            <span class="badge text-bg-success ms-1">Affiliate Tag Active</span>
                                        <?php elseif ($affType === 'tag' && $convertedPreview !== $rawDealUrl): ?>
                                            <div class="small mt-1" style="color: var(--primary-dark);">
                                                <span class="badge text-bg-warning text-dark me-1">Converts on Approve</span>
                                                <span class="text-truncate d-inline-block align-middle" style="max-width: 240px;" title="<?= e($convertedPreview) ?>">
                                                    <?= e($convertedPreview) ?>
                                                </span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if ($st === 'rejected' && !empty($d['reject_reason'])): ?>
                                    <div class="small text-danger mt-1">Reason: <?= e((string) $d['reject_reason']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge <?= e($badgeClass) ?> mb-1"><?= e(ucfirst($st)) ?></span>
                                <form method="post" action="<?= e($buildUrl(['page' => $page])) ?>" class="d-inline-flex align-items-center mt-1">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="deal_id" value="<?= (int) $d['id'] ?>">
                                    <input type="hidden" name="action" value="update_section">
                                    <?php $dSec = (string) ($d['feed_section'] ?? 'new'); ?>
                                    <select name="feed_section" class="form-select form-select-sm"
                                            style="width: auto; font-size: 0.75rem; padding: 2px 24px 2px 8px;"
                                            onchange="this.form.submit()" aria-label="Change feed section">
                                        <option value="hot" <?= $dSec === 'hot' ? 'selected' : '' ?>>Top Brand</option>
                                        <option value="new" <?= $dSec === 'new' ? 'selected' : '' ?>>New</option>
                                        <option value="trending" <?= $dSec === 'trending' ? 'selected' : '' ?>>Trending</option>
                                    </select>
                                </form>
                            </td>
                            <td class="small">
                                <div><?= e((string) ($d['store_name'] ?? '—')) ?></div>
                                <div class="text-muted-custom"><?= e((string) $d['category_name']) ?></div>
                            </td>
                            <td class="small text-nowrap">
                                <?php if ($d['price'] !== null && $d['price'] !== ''): ?>
                                    <strong><?= e(format_deal_price($d['price'], $dCurrency, false)) ?></strong>
                                <?php else: ?>
                                    <span class="text-success fw-semibold">Free</span>
                                <?php endif; ?>
                                <?php if ($d['mrp'] !== null && $d['mrp'] !== ''): ?>
                                    <div class="text-muted-custom text-decoration-line-through"><?= e(format_deal_price($d['mrp'], $dCurrency, false)) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <div><?= e((string) $d['user_name']) ?></div>
                                <div class="mt-1 d-flex flex-wrap align-items-center gap-2">
                                    <span class="badge rounded-pill text-bg-light border text-dark tabular-nums">
                                        <strong style="color: var(--primary);" data-deal-clicks="<?= (int) $d['id'] ?>"><?= number_format((int) $d['clicks']) ?></strong> clicks
                                    </span>
                                    <span class="text-muted-custom tabular-nums">
                                        <span data-deal-views="<?= (int) $d['id'] ?>"><?= number_format((int) $d['views']) ?></span> views
                                    </span>
                                </div>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="dropdown admin-action-dropdown d-inline-block">
                                    <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                            data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                        Actions
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <?php if ($st !== 'approved'): ?>
                                            <li>
                                                <form method="post" action="<?= e($buildUrl(['page' => $page])) ?>" class="m-0">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="deal_id" value="<?= (int) $d['id'] ?>">
                                                    <input type="hidden" name="action" value="approve">
                                                    <button type="submit" class="dropdown-item text-success fw-semibold">Approve Deal</button>
                                                </form>
                                            </li>
                                        <?php elseif ($dCountry === 'IN'): ?>
                                            <li>
                                                <form method="post" action="<?= e($buildUrl(['page' => $page])) ?>" class="m-0">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="deal_id" value="<?= (int) $d['id'] ?>">
                                                    <input type="hidden" name="action" value="send_telegram">
                                                    <button type="submit" class="dropdown-item fw-semibold" style="color: #0284C7;">Send to Telegram</button>
                                                </form>
                                            </li>
                                        <?php endif; ?>

                                        <li>
                                            <a href="<?= e(url('admin/deal-edit.php?id=' . (int) $d['id'])) ?>" class="dropdown-item">
                                                Edit Deal
                                            </a>
                                        </li>
                                        <li>
                                            <a href="<?= e(deal_url((string) $d['slug'], $dCountry)) ?>" target="_blank" class="dropdown-item">
                                                View Live Page
                                            </a>
                                        </li>

                                        <?php if ($st !== 'rejected'): ?>
                                            <li>
                                                <button type="button"
                                                        class="dropdown-item text-warning"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#rejectModal"
                                                        data-deal-id="<?= (int) $d['id'] ?>"
                                                        data-deal-title="<?= e((string) $d['title']) ?>">
                                                    Reject Deal
                                                </button>
                                            </li>
                                        <?php endif; ?>

                                        <?php if ($st !== 'expired'): ?>
                                            <li>
                                                <form method="post" action="<?= e($buildUrl(['page' => $page])) ?>" class="m-0">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="deal_id" value="<?= (int) $d['id'] ?>">
                                                    <input type="hidden" name="action" value="expire">
                                                    <button type="submit" class="dropdown-item">Mark Expired</button>
                                                </form>
                                            </li>
                                        <?php endif; ?>

                                        <li><hr class="dropdown-divider my-1"></li>
                                        <li>
                                            <form method="post" action="<?= e($buildUrl(['page' => $page])) ?>" class="m-0"
                                                  onsubmit="return confirm('Are you sure you want to delete this deal?');">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="deal_id" value="<?= (int) $d['id'] ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <button type="submit" class="dropdown-item text-danger">Delete Deal</button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="d-flex align-items-center justify-content-between pt-3 mt-3 border-top" aria-label="Deals pagination">
                <?php if ($page > 1): ?>
                    <a href="<?= e($buildUrl(['page' => $page - 1])) ?>" class="btn btn-outline-secondary btn-sm">&larr; Previous</a>
                <?php else: ?>
                    <span class="btn btn-outline-secondary btn-sm disabled">&larr; Previous</span>
                <?php endif; ?>

                <span class="small text-muted-custom">Page <?= $page ?> of <?= $totalPages ?></span>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= e($buildUrl(['page' => $page + 1])) ?>" class="btn btn-outline-secondary btn-sm">Next &rarr;</a>
                <?php else: ?>
                    <span class="btn btn-outline-secondary btn-sm disabled">Next &rarr;</span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Reject Deal Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" action="<?= e($buildUrl(['page' => $page])) ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reject">
            <input type="hidden" name="deal_id" id="rejectDealId" value="">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="rejectModalLabel">Reject Deal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted-custom mb-2" id="rejectDealTitle"></p>
                <label for="rejectReasonInput" class="form-label small fw-semibold">Reject Reason (optional)</label>
                <input type="text"
                       id="rejectReasonInput"
                       name="reject_reason"
                       class="form-control"
                       maxlength="255"
                       placeholder="e.g. Duplicate deal / Wrong price / Expired">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger btn-sm">Reject Deal</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const rejectModal = document.getElementById('rejectModal');
    if (rejectModal) {
        rejectModal.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('rejectDealId').value = btn.getAttribute('data-deal-id') || '';
            document.getElementById('rejectDealTitle').textContent = btn.getAttribute('data-deal-title') || '';
            document.getElementById('rejectReasonInput').value = '';
        });
    }
});
</script>

<?php require_once __DIR__ . '/_footer.php'; ?>
