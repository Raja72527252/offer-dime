<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('dashboard');

// Dashboard summary metrics
$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM deals WHERE status = 'pending'")->fetchColumn();
$approvedTodayCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM deals WHERE status = 'approved' AND created_at >= CURDATE() AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)"
)->fetchColumn();
$todayNewDealsCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM deals WHERE created_at >= CURDATE() AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)"
)->fetchColumn();
$totalUsersCount = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$totalClicksCount = (int) $pdo->query("SELECT COALESCE(SUM(clicks), 0) FROM deals")->fetchColumn();
$todayClicksCount = (int) $pdo->query("SELECT COUNT(*) FROM clicks WHERE created_at >= CURDATE() AND created_at < DATE_ADD(CURDATE(), INTERVAL 1 DAY)")->fetchColumn();

// Latest pending deals for quick moderation
$pendingDeals = $pdo->query(
    "SELECT d.id, d.title, d.slug, d.url, d.price, d.mrp, d.feed_section, d.created_at,
            s.name AS store_name, c.name AS category_name, u.name AS user_name
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     JOIN categories c ON c.id = d.category_id
     JOIN users u ON u.id = d.user_id
     WHERE d.status = 'pending'
     ORDER BY d.created_at DESC
     LIMIT 10"
)->fetchAll();

// Top clicked deals with affiliate URL status
$topClickedDeals = $pdo->query(
    "SELECT d.id, d.title, d.slug, d.url, d.clicks, d.views, d.status,
            s.name AS store_name, s.affiliate_type
     FROM deals d
     LEFT JOIN stores s ON s.id = d.store_id
     WHERE d.status IN ('approved', 'expired')
     ORDER BY d.clicks DESC, d.created_at DESC
     LIMIT 10"
)->fetchAll();

$adminPageTitle = 'Dashboard';
require_once __DIR__ . '/_header.php';
?>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card admin-kpi-card p-3 h-100" style="border-top-color: #F59E0B;">
            <div class="small text-muted-custom fw-semibold mb-1">Pending Deals</div>
            <div class="fs-2 fw-bold text-warning tabular-nums" data-realtime-pending-count><?= number_format($pendingCount) ?></div>
            <a href="<?= e(url('admin/deals.php?status=pending')) ?>" class="small text-decoration-none mt-2 d-inline-block">
                Review queue &rarr;
            </a>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card admin-kpi-card p-3 h-100" style="border-top-color: #10B981;">
            <div class="small text-muted-custom fw-semibold mb-1">Approved Today</div>
            <div class="fs-2 fw-bold text-success tabular-nums" data-realtime-approved-today><?= number_format($approvedTodayCount) ?></div>
            <div class="small text-muted-custom mt-2">
                New deals submitted today: <?= number_format($todayNewDealsCount) ?>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card admin-kpi-card p-3 h-100" style="border-top-color: #0284C7;">
            <div class="small text-muted-custom fw-semibold mb-1">Total Users</div>
            <div class="fs-2 fw-bold tabular-nums"><?= number_format($totalUsersCount) ?></div>
            <a href="<?= e(url('admin/users.php')) ?>" class="small text-decoration-none mt-2 d-inline-block">
                Manage users &rarr;
            </a>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card admin-kpi-card p-3 h-100" style="border-top-color: var(--primary);">
            <div class="small text-muted-custom fw-semibold mb-1 d-flex align-items-center justify-content-between">
                <span>Total Clicks</span>
                <span class="badge rounded-pill text-bg-success-subtle text-success border border-success-subtle">
                    <span class="realtime-dot"></span>Live
                </span>
            </div>
            <div class="fs-2 fw-bold tabular-nums" style="color: var(--primary);" data-realtime-total-clicks><?= number_format($totalClicksCount) ?></div>
            <div class="d-flex align-items-center justify-content-between mt-2 small">
                <span class="text-muted-custom">Today: <strong class="text-success tabular-nums" data-realtime-today-clicks><?= number_format($todayClicksCount) ?></strong></span>
                <a href="<?= e(url('admin/deals.php')) ?>" class="text-decoration-none">All deals &rarr;</a>
            </div>
        </div>
    </div>
</div>

<!-- Quick Pending Moderation Table -->
<div class="card p-3 p-md-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h6 fw-bold mb-0">Latest Pending Deals</h2>
        <a href="<?= e(url('admin/deals.php?status=pending')) ?>" class="btn btn-outline-primary-custom btn-sm">
            View All Pending (<?= $pendingCount ?>)
        </a>
    </div>

    <?php if (empty($pendingDeals)): ?>
        <p class="text-muted-custom mb-0">There are no pending deals right now.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>Deal</th>
                        <th>Store / Category</th>
                        <th>Price</th>
                        <th>User</th>
                        <th>Posted</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pendingDeals as $d): ?>
                        <tr>
                            <td style="min-width: 240px;">
                                <a href="<?= e(deal_url((string) $d['slug'])) ?>" target="_blank" class="fw-semibold text-dark text-decoration-none d-block">
                                    <?= e((string) $d['title']) ?>
                                </a>
                                <?php if (is_http_url((string) $d['url'])): ?>
                                    <a href="<?= e((string) $d['url']) ?>" target="_blank" rel="noopener noreferrer" class="small text-muted-custom text-truncate d-inline-block" style="max-width: 260px;">
                                        <?= e((string) $d['url']) ?>
                                    </a>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <div><?= e((string) ($d['store_name'] ?? '—')) ?></div>
                                <div class="text-muted-custom">
                                    <?= e((string) $d['category_name']) ?>
                                    &middot; <span class="badge text-bg-light border text-dark"><?= e(feed_section_label((string) ($d['feed_section'] ?? 'new'))) ?></span>
                                </div>
                            </td>
                            <td class="small text-nowrap">
                                <?php if ($d['price'] !== null && $d['price'] !== ''): ?>
                                    <strong>&#8377;<?= e(format_rupees($d['price'])) ?></strong>
                                <?php else: ?>
                                    <span class="text-success fw-semibold">Free</span>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= e((string) $d['user_name']) ?></td>
                            <td class="small text-muted-custom text-nowrap"><?= e(time_ago((string) $d['created_at'])) ?></td>
                            <td class="text-end text-nowrap">
                                <div class="dropdown admin-action-dropdown d-inline-block">
                                    <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                            data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                        Actions
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li>
                                            <form method="post" action="<?= e(url('admin/deals.php?status=pending')) ?>" class="m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="deal_id" value="<?= (int) $d['id'] ?>">
                                                <input type="hidden" name="action" value="approve">
                                                <input type="hidden" name="return_to" value="index.php">
                                                <button type="submit" class="dropdown-item text-success fw-semibold">Approve Deal</button>
                                            </form>
                                        </li>
                                        <li>
                                            <a href="<?= e(url('admin/deal-edit.php?id=' . (int) $d['id'])) ?>" class="dropdown-item">
                                                Edit Deal
                                            </a>
                                        </li>
                                        <li><hr class="dropdown-divider my-1"></li>
                                        <li>
                                            <form method="post" action="<?= e(url('admin/deals.php?status=pending')) ?>" class="m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="deal_id" value="<?= (int) $d['id'] ?>">
                                                <input type="hidden" name="action" value="reject">
                                                <input type="hidden" name="return_to" value="index.php">
                                                <button type="submit" class="dropdown-item text-danger">Reject Deal</button>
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
    <?php endif; ?>
</div>

<!-- Top Clicked Deals & Affiliate URL Status (Realtime) -->
<div class="card p-3 p-md-4 mt-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h6 fw-bold mb-0">Live URL Clicks Breakdown</h2>
        <span class="badge rounded-pill text-bg-light border text-dark">
            <span class="realtime-dot"></span> Auto-updates every 3s
        </span>
    </div>

    <?php if (empty($topClickedDeals)): ?>
        <p class="text-muted-custom mb-0">No published deals yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>Deal &amp; Affiliate URL</th>
                        <th>Store</th>
                        <th class="text-end">URL Clicks</th>
                        <th class="text-end">Views</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($topClickedDeals as $td): ?>
                        <?php $hasTag = ((string) ($td['affiliate_type'] ?? '') === 'tag' && str_contains((string) $td['url'], 'tag=')); ?>
                        <tr>
                            <td style="min-width: 260px;">
                                <a href="<?= e(deal_url((string) $td['slug'])) ?>" target="_blank" class="fw-semibold text-dark text-decoration-none d-block">
                                    <?= e((string) $td['title']) ?>
                                </a>
                                <div class="small text-muted-custom text-truncate" style="max-width: 360px;" title="<?= e((string) $td['url']) ?>">
                                    <?= e((string) $td['url']) ?>
                                </div>
                                <?php if ($hasTag): ?>
                                    <span class="badge text-bg-success mt-1">Affiliate Tag Active</span>
                                <?php endif; ?>
                            </td>
                            <td class="small"><?= e((string) ($td['store_name'] ?? '—')) ?></td>
                            <td class="text-end fw-bold tabular-nums" style="color: var(--primary);" data-deal-clicks="<?= (int) $td['id'] ?>">
                                <?= number_format((int) $td['clicks']) ?>
                            </td>
                            <td class="text-end small text-muted-custom tabular-nums" data-deal-views="<?= (int) $td['id'] ?>">
                                <?= number_format((int) $td['views']) ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="dropdown admin-action-dropdown d-inline-block">
                                    <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                            data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                        Actions
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li>
                                            <a href="<?= e(url('admin/deal-edit.php?id=' . (int) $td['id'])) ?>" class="dropdown-item">Edit Deal</a>
                                        </li>
                                        <li>
                                            <a href="<?= e(deal_url((string) $td['slug'])) ?>" target="_blank" class="dropdown-item">View Live Page</a>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
