<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('redemptions');

$statusFilter = (string) ($_GET['status'] ?? 'pending');
if (!in_array($statusFilter, ['pending', 'fulfilled', 'rejected', 'all'], true)) {
    $statusFilter = 'pending';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('admin/redemptions.php?status=' . urlencode($statusFilter));
    }

    $redId = (int) ($_POST['redemption_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');
    $note = trim((string) ($_POST['admin_note'] ?? ''));

    if ($redId > 0 && in_array($action, ['fulfill', 'reject'], true)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare('SELECT * FROM gift_redemptions WHERE id = ? FOR UPDATE');
            $stmt->execute([$redId]);
            $red = $stmt->fetch();

            if ($red && $red['status'] === 'pending') {
                if ($action === 'fulfill') {
                    $pdo->prepare("UPDATE gift_redemptions SET status = 'fulfilled', admin_note = ? WHERE id = ?")
                        ->execute([$note !== '' ? mb_substr($note, 0, 255, 'UTF-8') : 'Voucher issued', $redId]);
                    log_admin_action('fulfill_redemption', 'redemption', $redId, 'Fulfilled gift redemption #' . $redId . ' (' . $red['reward_title'] . ')');
                    flash_set('success', 'Redemption marked as fulfilled.');
                } elseif ($action === 'reject') {
                    $pdo->prepare("UPDATE gift_redemptions SET status = 'rejected', admin_note = ? WHERE id = ?")
                        ->execute([$note !== '' ? mb_substr($note, 0, 255, 'UTF-8') : 'Rejected & refunded', $redId]);
                    award_points(
                        (int) $red['user_id'],
                        (int) $red['points_spent'],
                        'Refunded rejected redemption: ' . (string) $red['reward_title'],
                        'admin_adjust',
                        $redId
                    );
                    log_admin_action('reject_redemption', 'redemption', $redId, 'Rejected & refunded ' . (int) $red['points_spent'] . ' pts for #' . $redId);
                    flash_set('success', 'Redemption rejected and points refunded to the user.');
                }
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Redemption update error: ' . $e->getMessage());
            flash_set('error', 'Could not update redemption.');
        }
    }

    redirect('admin/redemptions.php?status=' . urlencode($statusFilter));
}

$whereSql = '';
$params = [];
if ($statusFilter !== 'all') {
    $whereSql = 'WHERE r.status = ?';
    $params[] = $statusFilter;
}

$listStmt = $pdo->prepare(
    "SELECT r.*, u.name AS user_name, u.email AS user_email
     FROM gift_redemptions r
     JOIN users u ON u.id = r.user_id
     {$whereSql}
     ORDER BY FIELD(r.status, 'pending', 'fulfilled', 'rejected'), r.created_at DESC
     LIMIT 100"
);
$listStmt->execute($params);
$redemptions = $listStmt->fetchAll();

$adminPageTitle = 'Gift Redemptions';
require_once __DIR__ . '/_header.php';
?>

<div class="card p-3 mb-3">
    <ul class="nav nav-pills feed-tabs gap-1">
        <?php foreach (['pending', 'fulfilled', 'rejected', 'all'] as $st): ?>
            <li class="nav-item">
                <a class="nav-link <?= $statusFilter === $st ? 'active' : '' ?>"
                   href="<?= e(url('admin/redemptions.php?status=' . $st)) ?>">
                    <?= e(ucfirst($st)) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</div>

<div class="card p-3">
    <?php if (empty($redemptions)): ?>
        <p class="text-muted-custom mb-0 p-2">No redemption requests found.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>User</th>
                        <th>Reward</th>
                        <th>Points</th>
                        <th>Status</th>
                        <th>Note</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($redemptions as $rd): ?>
                        <?php
                        $st = (string) $rd['status'];
                        $badge = match ($st) {
                            'fulfilled' => 'text-bg-success',
                            'rejected'  => 'text-bg-danger',
                            default     => 'text-bg-warning text-dark',
                        };
                        ?>
                        <tr>
                            <td>
                                <a href="<?= e(url('admin/user-manage.php?id=' . (int) $rd['user_id'])) ?>" class="fw-semibold text-dark text-decoration-none">
                                    <?= e((string) $rd['user_name']) ?>
                                </a>
                                <div class="small text-muted-custom"><?= e((string) $rd['user_email']) ?></div>
                            </td>
                            <td class="small fw-semibold"><?= e((string) $rd['reward_title']) ?></td>
                            <td class="small tabular-nums"><?= number_format((int) $rd['points_spent']) ?> pts</td>
                            <td><span class="badge <?= e($badge) ?>"><?= e(ucfirst($st)) ?></span></td>
                            <td class="small text-muted-custom"><?= e((string) ($rd['admin_note'] ?? '—')) ?></td>
                            <td class="text-end text-nowrap">
                                <?php if ($st === 'pending'): ?>
                                    <div class="dropdown admin-action-dropdown d-inline-block">
                                        <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                                data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                            Actions
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            <li>
                                                <button type="button"
                                                        class="dropdown-item text-success fw-semibold"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#redeemProcessModal"
                                                        data-red-id="<?= (int) $rd['id'] ?>"
                                                        data-red-action="fulfill"
                                                        data-red-label="<?= e((string) $rd['reward_title']) ?> for <?= e((string) $rd['user_name']) ?>">
                                                    Fulfill &amp; Send Note
                                                </button>
                                            </li>
                                            <li><hr class="dropdown-divider my-1"></li>
                                            <li>
                                                <button type="button"
                                                        class="dropdown-item text-danger"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#redeemProcessModal"
                                                        data-red-id="<?= (int) $rd['id'] ?>"
                                                        data-red-action="reject"
                                                        data-red-label="<?= e((string) $rd['reward_title']) ?> for <?= e((string) $rd['user_name']) ?>">
                                                    Reject &amp; Refund Points
                                                </button>
                                            </li>
                                        </ul>
                                    </div>
                                <?php else: ?>
                                    <span class="small text-muted-custom"><?= e(date('d M Y', strtotime((string) $rd['created_at']))) ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Fulfill / Reject Redemption Modal -->
<div class="modal fade" id="redeemProcessModal" tabindex="-1" aria-labelledby="redeemModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="<?= e(url('admin/redemptions.php?status=' . urlencode($statusFilter))) ?>" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="redemption_id" id="redeemModalId" value="">
            <input type="hidden" name="action" id="redeemModalAction" value="fulfill">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="redeemModalTitle">Process Redemption</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted-custom mb-2" id="redeemModalSub"></p>
                <label for="redeemModalNote" class="form-label small fw-semibold">Voucher Code / Admin Note</label>
                <input type="text" id="redeemModalNote" name="admin_note" class="form-control" maxlength="255" placeholder="e.g. AMZN-XXXX-YYYY or reason">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light border btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary-custom btn-sm" id="redeemModalSubmitBtn">Confirm</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const rm = document.getElementById('redeemProcessModal');
    if (rm) {
        rm.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            const act = btn.getAttribute('data-red-action') || 'fulfill';
            document.getElementById('redeemModalId').value = btn.getAttribute('data-red-id') || '';
            document.getElementById('redeemModalAction').value = act;
            document.getElementById('redeemModalSub').textContent = btn.getAttribute('data-red-label') || '';
            document.getElementById('redeemModalNote').value = '';
            const titleEl = document.getElementById('redeemModalTitle');
            const submitEl = document.getElementById('redeemModalSubmitBtn');
            if (act === 'reject') {
                titleEl.textContent = 'Reject & Refund Points';
                submitEl.textContent = 'Reject & Refund';
                submitEl.className = 'btn btn-danger btn-sm';
            } else {
                titleEl.textContent = 'Fulfill Gift Redemption';
                submitEl.textContent = 'Mark Fulfilled';
                submitEl.className = 'btn btn-success btn-sm';
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/_footer.php'; ?>
