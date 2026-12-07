<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('users');

$actor = current_admin_user();
$actorId = (int) $actor['id'];
$actorIsAdmin = (($actor['role'] ?? '') === 'admin');

$targetId = (int) ($_GET['id'] ?? $_POST['user_id'] ?? 0);
if ($targetId <= 0) {
    flash_set('error', 'Invalid user ID.');
    redirect('admin/users.php');
}

$uStmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([$targetId]);
$targetUser = $uStmt->fetch();

if (!$targetUser) {
    flash_set('error', 'User not found.');
    redirect('admin/users.php');
}

$isSelf = ($targetId === $actorId);
$canEditAccount = (!$isSelf && ($actorIsAdmin || $targetUser['role'] !== 'admin'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('admin/user-manage.php?id=' . $targetId);
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'update_profile') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $bio  = trim((string) ($_POST['bio'] ?? ''));
        $status = (string) ($_POST['status'] ?? $targetUser['status']);
        $resetAvatar = (($_POST['reset_avatar'] ?? '') === '1');

        if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
            flash_set('error', 'Name must be between 2 and 80 characters.');
        } elseif (mb_strlen($bio, 'UTF-8') > 280) {
            flash_set('error', 'Bio cannot exceed 280 characters.');
        } else {
            $newAvatar = $targetUser['avatar'] ?? null;
            if ($resetAvatar && !empty($newAvatar)) {
                delete_deal_image_file((string) $newAvatar);
                $newAvatar = null;
            }
            if (!$canEditAccount) {
                $pdo->prepare('UPDATE users SET name = ?, bio = ?, avatar = ? WHERE id = ?')
                    ->execute([$name, $bio !== '' ? $bio : null, $newAvatar, $targetId]);
                log_admin_action('update_user_profile', 'user', $targetId, 'Updated details for user #' . $targetId);
                flash_set('success', 'User details updated.');
            } else {
                if (!in_array($status, ['active', 'banned'], true)) {
                    $status = (string) $targetUser['status'];
                }
                $pdo->prepare('UPDATE users SET name = ?, bio = ?, avatar = ?, status = ? WHERE id = ?')
                    ->execute([$name, $bio !== '' ? $bio : null, $newAvatar, $status, $targetId]);
                log_admin_action('update_user_profile', 'user', $targetId, 'Updated profile/status=' . $status . ' for user #' . $targetId);
                flash_set('success', 'User profile updated.');
            }
        }
    } elseif ($action === 'adjust_points') {
        $delta = (int) ($_POST['delta'] ?? 0);
        $reason = trim((string) ($_POST['reason'] ?? 'Admin dimes adjustment'));
        if ($delta === 0) {
            flash_set('error', 'Dimes adjustment cannot be 0.');
        } else {
            award_points($targetId, $delta, $reason !== '' ? $reason : 'Admin dimes adjustment', 'admin_adjust');
            log_admin_action('adjust_user_points', 'user', $targetId, 'Delta: ' . $delta . ' (' . $reason . ')');
            flash_set('success', 'User Dimes updated.');
        }
    } elseif ($action === 'adjust_karma') {
        $karmaDelta = (int) ($_POST['karma_delta'] ?? 0);
        if ($karmaDelta === 0) {
            flash_set('error', 'Karma adjustment cannot be 0.');
        } else {
            $pdo->prepare('UPDATE users SET karma = GREATEST(0, karma + ?) WHERE id = ?')
                ->execute([$karmaDelta, $targetId]);
            log_admin_action('adjust_user_karma', 'user', $targetId, 'Karma delta: ' . $karmaDelta);
            flash_set('success', 'User Karma updated.');
        }
    } elseif ($action === 'comment_status') {
        $cmId = (int) ($_POST['comment_id'] ?? 0);
        $newCmStatus = (string) ($_POST['new_status'] ?? '');
        if ($cmId > 0 && in_array($newCmStatus, ['visible', 'hidden'], true)) {
            $pdo->prepare('UPDATE comments SET status = ? WHERE id = ? AND user_id = ?')
                ->execute([$newCmStatus, $cmId, $targetId]);
            log_admin_action('comment_status', 'comment', $cmId, 'Set status=' . $newCmStatus . ' for user #' . $targetId);
            flash_set('success', 'Comment visibility updated.');
        }
    } elseif ($action === 'delete_comment') {
        $cmId = (int) ($_POST['comment_id'] ?? 0);
        if ($cmId > 0) {
            $pdo->prepare('DELETE FROM comments WHERE id = ? AND user_id = ?')->execute([$cmId, $targetId]);
            log_admin_action('delete_comment', 'comment', $cmId, 'Deleted comment #' . $cmId . ' of user #' . $targetId);
            flash_set('success', 'Comment deleted.');
        }
    } elseif ($action === 'delete_bookmark') {
        $bmId = (int) ($_POST['bookmark_id'] ?? 0);
        $pdo->prepare('DELETE FROM bookmarks WHERE id = ? AND user_id = ?')->execute([$bmId, $targetId]);
        flash_set('success', 'Bookmark removed.');
    } elseif ($action === 'delete_alert') {
        $alId = (int) ($_POST['alert_id'] ?? 0);
        $pdo->prepare('DELETE FROM deal_alerts WHERE id = ? AND user_id = ?')->execute([$alId, $targetId]);
        flash_set('success', 'Deal alert removed.');
    } elseif ($action === 'deal_status') {
        $dealId = (int) ($_POST['deal_id'] ?? 0);
        $newStatus = (string) ($_POST['new_status'] ?? '');
        if ($dealId > 0 && in_array($newStatus, ['pending', 'approved', 'rejected', 'expired'], true)) {
            $pdo->prepare('UPDATE deals SET status = ? WHERE id = ? AND user_id = ?')
                ->execute([$newStatus, $dealId, $targetId]);
            if ($newStatus === 'approved') {
                convert_deal_affiliate_url($dealId);
                award_deal_approval_points($dealId);
                send_deal_to_telegram($dealId, 'approved');
            }
            flash_set('success', 'Deal status updated to ' . $newStatus . '.');
        }
    }

    redirect('admin/user-manage.php?id=' . $targetId);
}

// Fetch all data belonging to this user
$dealsStmt = $pdo->prepare(
    'SELECT id, title, slug, price, status, heat, views, clicks, created_at
     FROM deals WHERE user_id = ? ORDER BY created_at DESC LIMIT 30'
);
$dealsStmt->execute([$targetId]);
$userDeals = $dealsStmt->fetchAll();

$ptsStmt = $pdo->prepare(
    'SELECT * FROM point_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 25'
);
$ptsStmt->execute([$targetId]);
$userPointsLog = $ptsStmt->fetchAll();

$bmStmt = $pdo->prepare(
    'SELECT b.id AS bookmark_id, b.created_at AS saved_at, d.id AS deal_id, d.title, d.slug, d.price
     FROM bookmarks b
     JOIN deals d ON d.id = b.deal_id
     WHERE b.user_id = ?
     ORDER BY b.created_at DESC'
);
$bmStmt->execute([$targetId]);
$userBookmarks = $bmStmt->fetchAll();

$alStmt = $pdo->prepare(
    'SELECT a.*, c.name AS category_name
     FROM deal_alerts a
     LEFT JOIN categories c ON c.id = a.category_id
     WHERE a.user_id = ?
     ORDER BY a.created_at DESC'
);
$alStmt->execute([$targetId]);
$userAlerts = $alStmt->fetchAll();

$redStmt = $pdo->prepare(
    'SELECT * FROM gift_redemptions WHERE user_id = ? ORDER BY created_at DESC'
);
$redStmt->execute([$targetId]);
$userRedemptions = $redStmt->fetchAll();

$cmStmt = $pdo->prepare(
    'SELECT cm.id, cm.body, cm.status, cm.created_at, d.title AS deal_title, d.slug AS deal_slug
     FROM comments cm
     JOIN deals d ON d.id = cm.deal_id
     WHERE cm.user_id = ?
     ORDER BY cm.created_at DESC
     LIMIT 25'
);
$cmStmt->execute([$targetId]);
$userComments = $cmStmt->fetchAll();

$pubStmt = $pdo->prepare("SELECT COUNT(*) FROM deals WHERE user_id = ? AND status IN ('approved', 'expired')");
$pubStmt->execute([$targetId]);
$publishedCount = (int) $pubStmt->fetchColumn();

$hotStmt = $pdo->prepare("SELECT COUNT(*) FROM deals WHERE user_id = ? AND status IN ('approved', 'expired') AND heat > 0");
$hotStmt->execute([$targetId]);
$hotCount = (int) $hotStmt->fetchColumn();

$flrStmt = $pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE following_id = ?');
$flrStmt->execute([$targetId]);
$followersCount = (int) $flrStmt->fetchColumn();

$flgStmt = $pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE follower_id = ?');
$flgStmt->execute([$targetId]);
$followingCount = (int) $flgStmt->fetchColumn();

$userKarmaVal = (int) ($targetUser['karma'] ?? 20);
$userRankInfo = user_rank_info($userKarmaVal);

$adminPageTitle = 'Manage User: ' . (string) $targetUser['name'];
require_once __DIR__ . '/_header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div class="d-flex align-items-center gap-3">
        <?php if (!empty($targetUser['avatar'])): ?>
            <img src="<?= e(url((string) $targetUser['avatar'])) ?>" alt=""
                 class="rounded-circle border" style="width: 48px; height: 48px; object-fit: cover;">
        <?php else: ?>
            <span class="avatar-circle" style="width: 48px; height: 48px; font-size: 1.1rem;">
                <?= e(strtoupper(mb_substr((string) $targetUser['name'], 0, 1, 'UTF-8') ?: 'U')) ?>
            </span>
        <?php endif; ?>
        <div>
            <div class="fw-bold"><?= e((string) $targetUser['name']) ?></div>
            <div class="small text-muted-custom"><?= e((string) $targetUser['email']) ?></div>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('profile.php?id=' . $targetId)) ?>" target="_blank" class="btn btn-outline-primary-custom btn-sm">
            View Profile Page
        </a>
        <a href="<?= e(url('admin/users.php')) ?>" class="btn btn-outline-secondary btn-sm">&larr; Back to Users</a>
    </div>
</div>

<!-- Profile Summary Strip -->
<div class="row g-2 mb-4">
    <div class="col-6 col-md-2">
        <div class="card p-3 h-100">
            <div class="small text-muted-custom">Rank</div>
            <div class="fw-bold small mt-1" style="color: var(--primary);"><?= e($userRankInfo['name']) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card p-3 h-100">
            <div class="small text-muted-custom">Karma</div>
            <div class="fs-5 fw-bold tabular-nums"><?= number_format($userKarmaVal) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card p-3 h-100">
            <div class="small text-muted-custom">Dimes</div>
            <div class="fs-5 fw-bold tabular-nums" style="color: var(--primary-dark);"><?= number_format((int) $targetUser['points']) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card p-3 h-100">
            <div class="small text-muted-custom">Deals Published</div>
            <div class="fs-5 fw-bold tabular-nums"><?= number_format($publishedCount) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card p-3 h-100">
            <div class="small text-muted-custom">Hot Deals</div>
            <div class="fs-5 fw-bold tabular-nums">&#128293; <?= number_format($hotCount) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-2">
        <div class="card p-3 h-100">
            <div class="small text-muted-custom">Followers / Following</div>
            <div class="fw-bold tabular-nums mt-1"><?= $followersCount ?> / <?= $followingCount ?></div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <!-- Account Details Card -->
    <div class="col-lg-6">
        <div class="card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-3">Account &amp; Profile Details</h2>
            <form method="post" action="<?= e(url('admin/user-manage.php?id=' . $targetId)) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">
                <input type="hidden" name="user_id" value="<?= $targetId ?>">

                <div class="mb-3">
                    <label for="umName" class="form-label small fw-semibold">Name</label>
                    <input type="text" id="umName" name="name" class="form-control"
                           value="<?= e((string) $targetUser['name']) ?>" maxlength="80" required>
                </div>

                <div class="mb-3">
                    <label for="umBio" class="form-label small fw-semibold">Bio</label>
                    <textarea id="umBio" name="bio" rows="2" maxlength="280" class="form-control"
                              placeholder="Optional bio..."><?= e((string) ($targetUser['bio'] ?? '')) ?></textarea>
                </div>

                <?php if (!empty($targetUser['avatar'])): ?>
                    <div class="mb-3">
                        <label class="form-check small text-danger">
                            <input class="form-check-input" type="checkbox" name="reset_avatar" value="1">
                            <span>Remove user&rsquo;s uploaded profile picture</span>
                        </label>
                    </div>
                <?php endif; ?>

                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <div class="form-label small fw-semibold">Role</div>
                        <div class="pt-1">
                            <span class="badge text-bg-light border text-uppercase"><?= e((string) $targetUser['role']) ?></span>
                            <?php if (has_admin_permission('roles')): ?>
                                <a href="<?= e(url('admin/roles.php')) ?>" class="small ms-2 text-decoration-none">Change in Roles</a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-6">
                        <label for="umStatus" class="form-label small fw-semibold">Status</label>
                        <select id="umStatus" name="status" class="form-select" <?= !$canEditAccount ? 'disabled' : '' ?>>
                            <option value="active" <?= ($targetUser['status'] === 'active') ? 'selected' : '' ?>>Active</option>
                            <option value="banned" <?= ($targetUser['status'] === 'banned') ? 'selected' : '' ?>>Banned</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary-custom btn-sm px-4">Save Account</button>
            </form>
        </div>
    </div>

    <!-- Dimes & Karma Adjustment Card -->
    <div class="col-lg-6">
        <div class="card p-3 p-md-4 h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h2 class="h6 fw-bold mb-0">Manage Dimes &amp; Karma</h2>
                <span class="small fw-bold tabular-nums" style="color: var(--primary-dark);">
                    <?= number_format((int) $targetUser['points']) ?> Dimes &middot; <?= number_format($userKarmaVal) ?> Karma
                </span>
            </div>

            <form method="post" action="<?= e(url('admin/user-manage.php?id=' . $targetId)) ?>" class="pb-3 mb-3 border-bottom">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="adjust_points">
                <input type="hidden" name="user_id" value="<?= $targetId ?>">

                <div class="row g-2 mb-2">
                    <div class="col-sm-4">
                        <label for="umDelta" class="form-label small fw-semibold">Dimes (+/-)</label>
                        <input type="number" id="umDelta" name="delta" class="form-control form-control-sm"
                               placeholder="+50 / -20" required>
                    </div>
                    <div class="col-sm-8">
                        <label for="umReason" class="form-label small fw-semibold">Reason (Logs)</label>
                        <input type="text" id="umReason" name="reason" class="form-control form-control-sm"
                               maxlength="190" placeholder="e.g. Bonus for top deals" required>
                    </div>
                </div>

                <button type="submit" class="btn btn-outline-primary-custom btn-sm px-3">Update Dimes</button>
            </form>

            <form method="post" action="<?= e(url('admin/user-manage.php?id=' . $targetId)) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="adjust_karma">
                <input type="hidden" name="user_id" value="<?= $targetId ?>">
                <label for="umKarmaDelta" class="form-label small fw-semibold">Adjust Karma (+/-) for Rank</label>
                <div class="input-group input-group-sm">
                    <input type="number" id="umKarmaDelta" name="karma_delta" class="form-control"
                           placeholder="e.g. +100 or -25" required>
                    <button type="submit" class="btn btn-outline-secondary">Update Karma</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- User Deals -->
<div class="card p-3 p-md-4 mb-4">
    <h2 class="h6 fw-bold mb-3">User's Deals (<?= count($userDeals) ?>)</h2>
    <?php if (empty($userDeals)): ?>
        <p class="small text-muted-custom mb-0">No deals submitted by this user.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>Deal</th>
                        <th>Status</th>
                        <th>Stats</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($userDeals as $ud): ?>
                        <tr>
                            <td class="small">
                                <a href="<?= e(deal_url((string) $ud['slug'])) ?>" target="_blank" class="fw-semibold text-dark text-decoration-none">
                                    <?= e((string) $ud['title']) ?>
                                </a>
                            </td>
                            <td>
                                <span class="badge text-bg-light border text-uppercase"><?= e((string) $ud['status']) ?></span>
                            </td>
                            <td class="small text-muted-custom tabular-nums">
                                <?= (int) $ud['heat'] ?>&deg; &middot; <?= (int) $ud['views'] ?> views &middot; <?= (int) $ud['clicks'] ?> clicks
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="dropdown admin-action-dropdown d-inline-block">
                                    <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                            data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                        Actions
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <?php if ($ud['status'] !== 'approved'): ?>
                                            <li>
                                                <form method="post" action="<?= e(url('admin/user-manage.php?id=' . $targetId)) ?>" class="m-0">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="deal_status">
                                                    <input type="hidden" name="deal_id" value="<?= (int) $ud['id'] ?>">
                                                    <input type="hidden" name="new_status" value="approved">
                                                    <button type="submit" class="dropdown-item text-success fw-semibold">Approve Deal</button>
                                                </form>
                                            </li>
                                        <?php endif; ?>
                                        <li>
                                            <a href="<?= e(url('admin/deal-edit.php?id=' . (int) $ud['id'])) ?>" class="dropdown-item">Edit Deal</a>
                                        </li>
                                        <li>
                                            <a href="<?= e(deal_url((string) $ud['slug'])) ?>" target="_blank" class="dropdown-item">View Deal</a>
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

<div class="row g-4 mb-4">
    <!-- User Bookmarks -->
    <div class="col-lg-6">
        <div class="card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-3">Saved Bookmarks (<?= count($userBookmarks) ?>)</h2>
            <?php if (empty($userBookmarks)): ?>
                <p class="small text-muted-custom mb-0">No bookmarks saved.</p>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($userBookmarks as $bm): ?>
                        <div class="list-group-item px-0 d-flex align-items-center justify-content-between gap-2">
                            <a href="<?= e(deal_url((string) $bm['slug'])) ?>" target="_blank" class="small fw-semibold text-dark text-decoration-none text-truncate">
                                <?= e((string) $bm['title']) ?>
                            </a>
                            <form method="post" action="<?= e(url('admin/user-manage.php?id=' . $targetId)) ?>" class="m-0 flex-shrink-0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_bookmark">
                                <input type="hidden" name="bookmark_id" value="<?= (int) $bm['bookmark_id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm">Remove</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- User Deal Alerts -->
    <div class="col-lg-6">
        <div class="card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-3">Deal Alerts (<?= count($userAlerts) ?>)</h2>
            <?php if (empty($userAlerts)): ?>
                <p class="small text-muted-custom mb-0">No deal alerts configured.</p>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($userAlerts as $al): ?>
                        <div class="list-group-item px-0 d-flex align-items-center justify-content-between gap-2">
                            <div class="small">
                                <strong><?= e((string) $al['keyword']) ?></strong>
                                <?php if (!empty($al['category_name'])): ?>
                                    <span class="text-muted-custom">&middot; <?= e((string) $al['category_name']) ?></span>
                                <?php endif; ?>
                                <?php if ($al['max_price'] !== null): ?>
                                    <span class="text-muted-custom">&middot; &le; &#8377;<?= e(format_rupees($al['max_price'])) ?></span>
                                <?php endif; ?>
                            </div>
                            <form method="post" action="<?= e(url('admin/user-manage.php?id=' . $targetId)) ?>" class="m-0 flex-shrink-0">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete_alert">
                                <input type="hidden" name="alert_id" value="<?= (int) $al['id'] ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm">Remove</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Points Ledger & Gift Redemptions -->
<div class="row g-4">
    <div class="col-lg-6">
        <div class="card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-3">Points History</h2>
            <?php if (empty($userPointsLog)): ?>
                <p class="small text-muted-custom mb-0">No points transactions yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th>Reason</th>
                                <th class="text-end">Delta</th>
                                <th class="text-end">When</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($userPointsLog as $pt): ?>
                                <?php $d = (int) $pt['delta']; ?>
                                <tr>
                                    <td class="small"><?= e((string) $pt['reason']) ?></td>
                                    <td class="text-end small fw-bold tabular-nums <?= $d >= 0 ? 'text-success' : 'text-danger' ?>">
                                        <?= $d >= 0 ? ('+' . $d) : $d ?>
                                    </td>
                                    <td class="text-end small text-muted-custom text-nowrap"><?= e(time_ago((string) $pt['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card p-3 p-md-4 h-100">
            <div class="d-flex align-items-center justify-content-between mb-3">
                <h2 class="h6 fw-bold mb-0">Gift Redemptions (<?= count($userRedemptions) ?>)</h2>
                <a href="<?= e(url('admin/redemptions.php')) ?>" class="small text-decoration-none">All Redemptions &rarr;</a>
            </div>
            <?php if (empty($userRedemptions)): ?>
                <p class="small text-muted-custom mb-0">No gift redemptions yet.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light small">
                            <tr>
                                <th>Reward</th>
                                <th>Points</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($userRedemptions as $rd): ?>
                                <tr>
                                    <td class="small"><?= e((string) $rd['reward_title']) ?></td>
                                    <td class="small tabular-nums"><?= number_format((int) $rd['points_spent']) ?></td>
                                    <td><span class="badge text-bg-light border text-uppercase"><?= e((string) $rd['status']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- User Comments -->
<div class="card p-3 p-md-4 mb-4">
    <h2 class="h6 fw-bold mb-3">User&rsquo;s Comments (<?= count($userComments) ?>)</h2>
    <?php if (empty($userComments)): ?>
        <p class="small text-muted-custom mb-0">No comments posted by this user.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>Deal &amp; Comment</th>
                        <th>Status</th>
                        <th>Posted</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($userComments as $cm): ?>
                        <tr>
                            <td class="small" style="min-width: 240px;">
                                <a href="<?= e(deal_url((string) $cm['deal_slug']) . '#comments') ?>" target="_blank" class="fw-semibold text-decoration-none d-block">
                                    <?= e((string) $cm['deal_title']) ?>
                                </a>
                                <div class="text-muted-custom"><?= e(mb_strimwidth((string) $cm['body'], 0, 140, '...', 'UTF-8')) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $cm['status'] === 'visible' ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= e(ucfirst((string) $cm['status'])) ?>
                                </span>
                            </td>
                            <td class="small text-muted-custom text-nowrap"><?= e(time_ago((string) $cm['created_at'])) ?></td>
                            <td class="text-end text-nowrap">
                                <form method="post" action="<?= e(url('admin/user-manage.php?id=' . $targetId)) ?>" class="d-inline">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="comment_status">
                                    <input type="hidden" name="comment_id" value="<?= (int) $cm['id'] ?>">
                                    <input type="hidden" name="new_status" value="<?= $cm['status'] === 'visible' ? 'hidden' : 'visible' ?>">
                                    <button type="submit" class="btn btn-outline-secondary btn-sm">
                                        <?= $cm['status'] === 'visible' ? 'Hide' : 'Show' ?>
                                    </button>
                                </form>
                                <form method="post" action="<?= e(url('admin/user-manage.php?id=' . $targetId)) ?>" class="d-inline"
                                      onsubmit="return confirm('Delete this comment?');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_comment">
                                    <input type="hidden" name="comment_id" value="<?= (int) $cm['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
