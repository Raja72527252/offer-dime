<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('users');

$actor = current_admin_user();
$actorId = (int) $actor['id'];

$searchQ = trim((string) ($_GET['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('admin/users.php');
    }

    $targetId = (int) ($_POST['user_id'] ?? 0);
    $action = (string) ($_POST['action'] ?? '');

    if ($targetId <= 0) {
        flash_set('error', 'Invalid user.');
        redirect('admin/users.php');
    }

    $targetStmt = $pdo->prepare("SELECT id, role, status FROM users WHERE id = ? AND role = 'user' LIMIT 1");
    $targetStmt->execute([$targetId]);
    $targetUser = $targetStmt->fetch();

    if (!$targetUser) {
        flash_set('error', 'Website user not found (staff roles are managed in Roles & Staff).');
        redirect('admin/users.php');
    }

    if ($action === 'adjust_points') {
        $delta = (int) ($_POST['delta'] ?? 0);
        $reason = trim((string) ($_POST['reason'] ?? 'Admin points adjustment'));
        if ($delta === 0) {
            flash_set('error', 'Points adjustment cannot be zero.');
        } else {
            award_points($targetId, $delta, $reason !== '' ? $reason : 'Admin points adjustment', 'admin_adjust');
            log_admin_action('adjust_user_points', 'user', $targetId, 'Delta: ' . $delta . ' (' . $reason . ')');
            flash_set('success', 'User points updated.');
        }
    } elseif ($action === 'toggle_status') {
        $newStatus = ($targetUser['status'] === 'active') ? 'banned' : 'active';
        $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $targetId]);
        log_admin_action('toggle_user_status', 'user', $targetId, 'Status changed to ' . $newStatus);
        flash_set('success', $newStatus === 'banned' ? 'User has been banned.' : 'User has been reactivated.');
    }

    $redir = 'admin/users.php' . ($searchQ !== '' ? ('?q=' . urlencode($searchQ)) : '');
    redirect($redir);
}

$where = ["u.role = 'user'"];
$params = [];
if ($searchQ !== '') {
    $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
    $like = '%' . $searchQ . '%';
    $params[] = $like;
    $params[] = $like;
}
$whereSql = 'WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT u.id, u.name, u.email, u.role, u.avatar, u.karma, u.points, u.status, u.last_login_at, u.created_at,
            (SELECT COUNT(*) FROM deals d WHERE d.user_id = u.id) AS deal_count,
            (SELECT COUNT(*) FROM deals d WHERE d.user_id = u.id AND d.status IN ('approved', 'expired')) AS published_count,
            (SELECT COUNT(*) FROM deals d WHERE d.user_id = u.id AND d.status IN ('approved', 'expired') AND d.heat > 0) AS hot_count,
            (SELECT COUNT(*) FROM comments cm WHERE cm.user_id = u.id AND cm.status = 'visible') AS comment_count,
            (SELECT COUNT(*) FROM user_follows uf WHERE uf.following_id = u.id) AS follower_count,
            (SELECT COUNT(*) FROM bookmarks b WHERE b.user_id = u.id) AS bookmark_count,
            (SELECT COUNT(*) FROM deal_alerts a WHERE a.user_id = u.id) AS alert_count
     FROM users u
     {$whereSql}
     ORDER BY u.created_at DESC
     LIMIT 100"
);
$stmt->execute($params);
$users = $stmt->fetchAll();

$adminPageTitle = 'Website Users';
require_once __DIR__ . '/_header.php';
?>

<div class="card p-3 mb-3">
    <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-2">
        <div class="small text-muted-custom">
            Showing registered website users (<code>role = user</code>): <strong><?= count($users) ?></strong>
            <?php if (has_admin_permission('roles')): ?>
                &middot; <a href="<?= e(url('admin/roles.php')) ?>" class="fw-semibold text-decoration-none">Manage Admin &amp; Role Access &rarr;</a>
            <?php endif; ?>
        </div>
        <form method="get" action="<?= e(url('admin/users.php')) ?>" class="d-flex gap-2" style="max-width: 300px;">
            <input type="search" name="q" class="form-control form-control-sm" placeholder="Search name or email..." value="<?= e($searchQ) ?>">
            <button type="submit" class="btn btn-outline-secondary btn-sm">Search</button>
        </form>
    </div>
</div>

<div class="card p-3">
    <?php if (empty($users)): ?>
        <p class="text-muted-custom mb-0 p-2">No website users found.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table admin-table align-middle mb-0">
                <thead class="table-light small">
                    <tr>
                        <th>User</th>
                        <th>Rank / Karma</th>
                        <th>Status</th>
                        <th>Dimes (Points)</th>
                        <th class="text-end">Community Stats</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $u): ?>
                        <?php $rank = user_rank_info((int) ($u['karma'] ?? 20)); ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($u['avatar'])): ?>
                                        <img src="<?= e(url((string) $u['avatar'])) ?>" alt=""
                                             class="rounded-circle border flex-shrink-0" style="width: 36px; height: 36px; object-fit: cover;">
                                    <?php else: ?>
                                        <span class="avatar-circle flex-shrink-0" style="width: 36px; height: 36px;">
                                            <?= e(strtoupper(mb_substr((string) $u['name'], 0, 1, 'UTF-8') ?: 'U')) ?>
                                        </span>
                                    <?php endif; ?>
                                    <div>
                                        <div class="fw-semibold"><?= e((string) $u['name']) ?></div>
                                        <div class="small text-muted-custom"><?= e((string) $u['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="small">
                                <span class="badge text-bg-light border text-dark mb-1"><?= e($rank['name']) ?></span>
                                <div class="text-muted-custom tabular-nums"><?= number_format((int) ($u['karma'] ?? 20)) ?> Karma</div>
                            </td>
                            <td>
                                <?php if ($u['status'] === 'active'): ?>
                                    <span class="badge text-bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge text-bg-danger">Banned</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <div class="fw-bold tabular-nums mb-1" style="color: var(--primary-dark);">
                                    <?= number_format((int) $u['points']) ?> Dimes
                                </div>
                                <form method="post" action="<?= e(url('admin/users.php' . ($searchQ !== '' ? ('?q=' . urlencode($searchQ)) : ''))) ?>" class="d-inline-flex gap-1 align-items-center">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="adjust_points">
                                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                    <input type="hidden" name="reason" value="Admin quick dimes adjustment">
                                    <input type="number" name="delta" class="form-control form-control-sm" style="width: 72px;" placeholder="+/-" required>
                                    <button type="submit" class="btn btn-outline-secondary btn-sm">Add</button>
                                </form>
                            </td>
                            <td class="text-end small text-muted-custom text-nowrap tabular-nums">
                                <div><?= (int) $u['published_count'] ?> published &middot; &#128293; <?= (int) $u['hot_count'] ?> hot</div>
                                <div><?= (int) $u['comment_count'] ?> comments &middot; <?= (int) $u['follower_count'] ?> followers</div>
                            </td>
                            <td class="text-end text-nowrap">
                                <div class="dropdown admin-action-dropdown d-inline-block">
                                    <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                            data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                        Actions
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li>
                                            <a href="<?= e(url('admin/user-manage.php?id=' . (int) $u['id'])) ?>" class="dropdown-item fw-semibold">
                                                Manage User
                                            </a>
                                        </li>
                                        <li>
                                            <a href="<?= e(url('profile.php?id=' . (int) $u['id'])) ?>" target="_blank" class="dropdown-item">
                                                View Public Profile
                                            </a>
                                        </li>
                                        <li><hr class="dropdown-divider my-1"></li>
                                        <li>
                                            <form method="post" action="<?= e(url('admin/users.php' . ($searchQ !== '' ? ('?q=' . urlencode($searchQ)) : ''))) ?>" class="m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                                <?php if ($u['status'] === 'active'): ?>
                                                    <button type="submit" class="dropdown-item text-danger">Ban User</button>
                                                <?php else: ?>
                                                    <button type="submit" class="dropdown-item text-success">Unban User</button>
                                                <?php endif; ?>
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

<?php require_once __DIR__ . '/_footer.php'; ?>
