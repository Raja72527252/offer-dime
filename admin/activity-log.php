<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('logs');

$actionFilter = trim((string) ($_GET['action_type'] ?? ''));
$targetFilter = trim((string) ($_GET['target_type'] ?? ''));
$searchQ      = trim((string) ($_GET['q'] ?? ''));
$page         = max(1, (int) ($_GET['page'] ?? 1));
$perPage      = 30;

$where = [];
$params = [];
if ($actionFilter !== '') {
    $where[] = 'l.action = ?';
    $params[] = $actionFilter;
}
if ($targetFilter !== '') {
    $where[] = 'l.target_type = ?';
    $params[] = $targetFilter;
}
if ($searchQ !== '') {
    $where[] = '(l.details LIKE ? OR u.name LIKE ? OR u.email LIKE ?)';
    $like = '%' . $searchQ . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$countStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM admin_logs l LEFT JOIN users u ON u.id = l.admin_id {$whereSql}"
);
$countStmt->execute($params);
$totalRows = (int) $countStmt->fetchColumn();
$totalPages = max(1, (int) ceil($totalRows / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;

$listStmt = $pdo->prepare(
    "SELECT l.*, u.name AS admin_name, u.email AS admin_email, u.role AS admin_role
     FROM admin_logs l
     LEFT JOIN users u ON u.id = l.admin_id
     {$whereSql}
     ORDER BY l.created_at DESC, l.id DESC
     LIMIT {$perPage} OFFSET {$offset}"
);
$listStmt->execute($params);
$logs = $listStmt->fetchAll();

$targetTypes = $pdo->query('SELECT DISTINCT target_type FROM admin_logs ORDER BY target_type ASC')->fetchAll(PDO::FETCH_COLUMN);

$adminPageTitle = 'Admin Activity Log';
require_once __DIR__ . '/_header.php';
?>

<div class="card p-3 mb-3">
    <form method="get" action="<?= e(url('admin/activity-log.php')) ?>" class="row g-2 align-items-center">
        <div class="col-sm-4">
            <input type="search" name="q" class="form-control form-control-sm" placeholder="Search admin or details..." value="<?= e($searchQ) ?>">
        </div>
        <div class="col-sm-3">
            <select name="target_type" class="form-select form-select-sm">
                <option value="">All Targets</option>
                <?php foreach ($targetTypes as $tt): ?>
                    <option value="<?= e((string) $tt) ?>" <?= $targetFilter === (string) $tt ? 'selected' : '' ?>>
                        <?= e(ucfirst((string) $tt)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-3">
            <input type="text" name="action_type" class="form-control form-control-sm" placeholder="Action (e.g. approve_deal)" value="<?= e($actionFilter) ?>">
        </div>
        <div class="col-sm-2 d-flex gap-1">
            <button type="submit" class="btn btn-primary-custom btn-sm flex-fill">Filter</button>
            <?php if ($searchQ !== '' || $targetFilter !== '' || $actionFilter !== ''): ?>
                <a href="<?= e(url('admin/activity-log.php')) ?>" class="btn btn-outline-secondary btn-sm">Clear</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card p-3">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="small text-muted-custom">Showing <?= count($logs) ?> of <?= e((string) $totalRows) ?> audit entries</div>
    </div>

    <?php if (empty($logs)): ?>
        <p class="text-muted-custom mb-0 p-2">No admin actions recorded yet.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>When</th>
                        <th>Admin / Staff</th>
                        <th>Action</th>
                        <th>Target</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $row): ?>
                        <tr>
                            <td class="small text-muted-custom text-nowrap" title="<?= e((string) $row['created_at']) ?>">
                                <?= e(time_ago((string) $row['created_at'])) ?>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?= e((string) ($row['admin_name'] ?: ('Admin #' . (int) $row['admin_id']))) ?></div>
                                <?php if (!empty($row['admin_role'])): ?>
                                    <span class="badge text-bg-light border"><?= e(ucfirst((string) $row['admin_role'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge text-bg-secondary font-monospace"><?= e((string) $row['action']) ?></span>
                            </td>
                            <td class="small">
                                <?= e((string) $row['target_type']) ?><?= !empty($row['target_id']) ? ' #' . (int) $row['target_id'] : '' ?>
                            </td>
                            <td class="small text-muted-custom">
                                <?= e((string) ($row['details'] ?? '—')) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="mt-3" aria-label="Activity log pagination">
                <ul class="pagination pagination-sm mb-0 justify-content-end">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <?php
                        $qParams = array_filter([
                            'q'           => $searchQ,
                            'target_type' => $targetFilter,
                            'action_type' => $actionFilter,
                            'page'        => $p,
                        ], static fn ($v) => $v !== '');
                        ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="<?= e(url('admin/activity-log.php?' . http_build_query($qParams))) ?>">
                                <?= $p ?>
                            </a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
