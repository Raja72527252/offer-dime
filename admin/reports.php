<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('reports');

$statusFilter = (string) ($_GET['status'] ?? 'open');
if (!in_array($statusFilter, ['open', 'closed', 'all'], true)) {
    $statusFilter = 'open';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('admin/reports.php?status=' . urlencode($statusFilter));
    }

    $reportId = (int) ($_POST['report_id'] ?? 0);
    $dealId   = (int) ($_POST['deal_id'] ?? 0);
    $action   = (string) ($_POST['action'] ?? '');

    if ($action === 'mark_expired' && $dealId > 0) {
        $pdo->prepare("UPDATE deals SET status = 'expired' WHERE id = ?")->execute([$dealId]);
        $pdo->prepare("UPDATE reports SET status = 'closed' WHERE deal_id = ? AND status = 'open'")->execute([$dealId]);
        log_admin_action('report_expire_deal', 'deal', $dealId, 'Expired deal #' . $dealId . ' from reports');
        flash_set('success', 'Deal marked as expired and open reports closed.');
    } elseif ($action === 'keep_approved' && $dealId > 0) {
        $pdo->prepare("UPDATE deals SET status = 'approved' WHERE id = ?")->execute([$dealId]);
        $pdo->prepare("UPDATE reports SET status = 'closed' WHERE deal_id = ? AND status = 'open'")->execute([$dealId]);
        award_deal_approval_points($dealId);
        log_admin_action('report_keep_deal', 'deal', $dealId, 'Kept deal #' . $dealId . ' approved and closed reports');
        flash_set('success', 'Deal kept approved and open reports closed.');
    } elseif ($action === 'dismiss' && $reportId > 0) {
        $pdo->prepare("UPDATE reports SET status = 'closed' WHERE id = ?")->execute([$reportId]);
        log_admin_action('dismiss_report', 'report', $reportId, 'Dismissed report #' . $reportId);
        flash_set('success', 'Report dismissed.');
    }

    redirect('admin/reports.php?status=' . urlencode($statusFilter));
}

$whereSql = '';
$params = [];
if ($statusFilter !== 'all') {
    $whereSql = 'WHERE r.status = ?';
    $params[] = $statusFilter;
}

$stmt = $pdo->prepare(
    "SELECT r.*, d.title AS deal_title, d.slug AS deal_slug, d.status AS deal_status,
            u.name AS reporter_name, u.email AS reporter_email
     FROM reports r
     JOIN deals d ON d.id = r.deal_id
     JOIN users u ON u.id = r.user_id
     {$whereSql}
     ORDER BY FIELD(r.status, 'open', 'closed'), r.created_at DESC
     LIMIT 100"
);
$stmt->execute($params);
$reports = $stmt->fetchAll();

$adminPageTitle = 'Deal Reports';
require_once __DIR__ . '/_header.php';
?>

<div class="card p-3 mb-3">
    <ul class="nav nav-pills feed-tabs gap-1">
        <li class="nav-item">
            <a class="nav-link <?= $statusFilter === 'open' ? 'active' : '' ?>" href="<?= e(url('admin/reports.php?status=open')) ?>">Open</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $statusFilter === 'closed' ? 'active' : '' ?>" href="<?= e(url('admin/reports.php?status=closed')) ?>">Closed</a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $statusFilter === 'all' ? 'active' : '' ?>" href="<?= e(url('admin/reports.php?status=all')) ?>">All</a>
        </li>
    </ul>
</div>

<div class="card p-3">
    <?php if (empty($reports)): ?>
        <p class="text-muted-custom mb-0 p-2">No reports found.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>Deal</th>
                        <th>Deal Status</th>
                        <th>Reason</th>
                        <th>Reported By</th>
                        <th>Report Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reports as $rep): ?>
                        <tr>
                            <td style="min-width: 220px;">
                                <a href="<?= e(deal_url((string) $rep['deal_slug'])) ?>" target="_blank" class="fw-semibold text-dark text-decoration-none">
                                    <?= e((string) $rep['deal_title']) ?>
                                </a>
                            </td>
                            <td>
                                <span class="badge text-bg-light border text-uppercase"><?= e((string) $rep['deal_status']) ?></span>
                            </td>
                            <td>
                                <span class="badge text-bg-warning text-dark"><?= e((string) $rep['reason']) ?></span>
                            </td>
                            <td class="small">
                                <div><?= e((string) $rep['reporter_name']) ?></div>
                                <div class="text-muted-custom"><?= e(time_ago((string) $rep['created_at'])) ?></div>
                            </td>
                            <td>
                                <?php if ($rep['status'] === 'open'): ?>
                                    <span class="badge text-bg-danger">Open</span>
                                <?php else: ?>
                                    <span class="badge text-bg-secondary">Closed</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($rep['status'] === 'open'): ?>
                                    <div class="dropdown admin-action-dropdown d-inline-block">
                                        <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                                data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li>
                                                <form method="post" action="<?= e(url('admin/reports.php?status=' . urlencode($statusFilter))) ?>" class="m-0">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="report_id" value="<?= (int) $rep['id'] ?>">
                                                    <input type="hidden" name="deal_id" value="<?= (int) $rep['deal_id'] ?>">
                                                    <input type="hidden" name="action" value="keep_approved">
                                                    <button type="submit" class="dropdown-item text-success fw-semibold">Keep Approved</button>
                                                </form>
                                            </li>
                                            <li>
                                                <form method="post" action="<?= e(url('admin/reports.php?status=' . urlencode($statusFilter))) ?>" class="m-0">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="report_id" value="<?= (int) $rep['id'] ?>">
                                                    <input type="hidden" name="deal_id" value="<?= (int) $rep['deal_id'] ?>">
                                                    <input type="hidden" name="action" value="mark_expired">
                                                    <button type="submit" class="dropdown-item text-danger">Mark Deal Expired</button>
                                                </form>
                                            </li>
                                            <li>
                                                <form method="post" action="<?= e(url('admin/reports.php?status=' . urlencode($statusFilter))) ?>" class="m-0">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="report_id" value="<?= (int) $rep['id'] ?>">
                                                    <input type="hidden" name="deal_id" value="<?= (int) $rep['deal_id'] ?>">
                                                    <input type="hidden" name="action" value="dismiss">
                                                    <button type="submit" class="dropdown-item text-muted-custom">Dismiss Report</button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                <?php else: ?>
                                    <span class="small text-muted-custom">Resolved</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
