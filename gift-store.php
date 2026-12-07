<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();
$user = current_user();
$userId = (int) $user['id'];
$rewards = gift_catalog();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('gift-store.php');
    }

    $rewardKey = (string) ($_POST['reward_key'] ?? '');
    if (!isset($rewards[$rewardKey])) {
        flash_set('error', 'Invalid reward selected.');
        redirect('gift-store.php');
    }

    $reward = $rewards[$rewardKey];
    $cost = (int) $reward['points'];
    $minRedeemPoints = 500;

    if ($cost < $minRedeemPoints) {
        flash_set('error', 'Minimum redemption is ' . $minRedeemPoints . ' points (Rs. 100 coupon).');
        redirect('gift-store.php');
    }

    try {
        $pdo->beginTransaction();

        // Lock user row to prevent double-spend race conditions
        $balStmt = $pdo->prepare('SELECT points FROM users WHERE id = ? FOR UPDATE');
        $balStmt->execute([$userId]);
        $currentPts = (int) $balStmt->fetchColumn();

        if ($currentPts < $minRedeemPoints || $currentPts < $cost) {
            $pdo->rollBack();
            flash_set('error', 'You need at least ' . max($minRedeemPoints, $cost) . ' points to redeem this reward.');
            redirect('gift-store.php');
        }

        $pdo->prepare('INSERT INTO gift_redemptions (user_id, reward_title, points_spent, status) VALUES (?, ?, ?, ?)')
            ->execute([$userId, $reward['title'], $cost, 'pending']);
        $redemptionId = (int) $pdo->lastInsertId();

        award_points($userId, -$cost, 'Redeemed: ' . $reward['title'], 'gift_redeem', $redemptionId);

        $pdo->commit();
        flash_set('success', 'Redemption request submitted! Admin will process your voucher soon.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Gift redeem error: ' . $e->getMessage());
        flash_set('error', 'Could not complete redemption. Please try again.');
    }

    redirect('gift-store.php');
}

// Reload fresh balance & user's redemption history
$balFresh = $pdo->prepare('SELECT points FROM users WHERE id = ? LIMIT 1');
$balFresh->execute([$userId]);
$points = (int) $balFresh->fetchColumn();

$redStmt = $pdo->prepare(
    'SELECT * FROM gift_redemptions WHERE user_id = ? ORDER BY created_at DESC LIMIT 20'
);
$redStmt->execute([$userId]);
$redemptions = $redStmt->fetchAll();

$pageTitle = 'Gift Store';
require_once __DIR__ . '/includes/header.php';
?>

<div class="mx-auto" style="max-width: 924px;">
    <div class="card p-4 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h1 class="h4 fw-bold mb-1">Gift Store</h1>
                <p class="small text-muted-custom mb-0">
                    Earn points automatically: <strong>+50 pts</strong> on new account signup, <strong>+10 pts</strong> when posting a deal, <strong>+2 pts</strong> per comment, and <strong>+1 pt</strong> per upvote. Minimum redeem: <strong>500 points = &#8377;100 coupon</strong>.
                </p>
            </div>
            <div class="px-3 py-2 rounded-3 border text-end" style="background-color: var(--primary-soft); border-color: var(--primary-border) !important;">
                <div class="small text-muted-custom">Your Balance</div>
                <div class="fs-4 fw-bold tabular-nums" style="color: var(--primary-dark);"><?= number_format($points) ?> Points</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <?php foreach ($rewards as $key => $rw): ?>
            <?php $canRedeem = ($points >= $rw['points']); ?>
            <div class="col-md-6">
                <div class="card p-4 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="badge text-bg-light border text-dark"><?= e($rw['store']) ?></span>
                            <span class="fw-bold small tabular-nums" style="color: var(--primary-dark);">
                                <?= number_format($rw['points']) ?> pts
                            </span>
                        </div>
                        <h2 class="h6 fw-bold mb-1"><?= e($rw['title']) ?></h2>
                        <p class="small text-muted-custom mb-3"><?= e($rw['desc']) ?></p>
                    </div>

                    <?php if ($canRedeem): ?>
                        <form method="post" action="<?= e(url('gift-store.php')) ?>"
                              onsubmit="return confirm('Redeem <?= e($rw['title']) ?> for <?= (int) $rw['points'] ?> points?');">
                            <?= csrf_field() ?>
                            <input type="hidden" name="reward_key" value="<?= e($key) ?>">
                            <button type="submit" class="btn btn-primary-custom btn-sm w-100">
                                Redeem Now
                            </button>
                        </form>
                    <?php else: ?>
                        <button type="button" class="btn btn-outline-secondary btn-sm w-100" disabled>
                            Need <?= number_format($rw['points'] - $points) ?> more points
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- My Redemptions History -->
    <div class="card p-4">
        <h2 class="h6 fw-bold mb-3">My Redemptions (<?= count($redemptions) ?>)</h2>
        <?php if (empty($redemptions)): ?>
            <p class="small text-muted-custom mb-0">You have not redeemed any rewards yet.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light small">
                        <tr>
                            <th>Reward</th>
                            <th>Points</th>
                            <th>Status</th>
                            <th>Admin Note</th>
                            <th>Date</th>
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
                                <td class="fw-semibold small"><?= e((string) $rd['reward_title']) ?></td>
                                <td class="small tabular-nums"><?= number_format((int) $rd['points_spent']) ?> pts</td>
                                <td><span class="badge <?= e($badge) ?>"><?= e(ucfirst($st)) ?></span></td>
                                <td class="small text-muted-custom"><?= e((string) ($rd['admin_note'] ?? '—')) ?></td>
                                <td class="small text-muted-custom text-nowrap"><?= e(date('d M Y', strtotime((string) $rd['created_at']))) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
