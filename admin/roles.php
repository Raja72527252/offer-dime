<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin('roles');

$actor = current_admin_user();
$actorId = (int) $actor['id'];
$actorIsSuperAdmin = (($actor['role'] ?? '') === 'admin');
$permCatalog = admin_permission_catalog();
$allPermKeys = array_keys($permCatalog);
$errors = [];

$sanitizePerms = static function ($rawList, string $role) use ($allPermKeys, $actorIsSuperAdmin): ?string {
    if ($role === 'admin') {
        return null; // Full super-admin access
    }
    $picked = is_array($rawList) ? array_map('strval', $rawList) : [];
    $valid = array_values(array_intersect($allPermKeys, $picked));
    if (!$actorIsSuperAdmin) {
        $valid = array_values(array_diff($valid, ['roles']));
    }
    if (!in_array('dashboard', $valid, true)) {
        array_unshift($valid, 'dashboard');
    }
    return json_encode($valid, JSON_UNESCAPED_SLASHES);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', 'Invalid security token.');
        redirect('admin/roles.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create_staff') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
        $password = (string) ($_POST['password'] ?? '');
        $role = (string) ($_POST['role'] ?? 'moderator');

        if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
            $errors['create_name'] = 'Name must be between 2 and 80 characters.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 190) {
            $errors['create_email'] = 'Please enter a valid email address.';
        } else {
            $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $dup->execute([$email]);
            if ($dup->fetch()) {
                $errors['create_email'] = 'This email is already registered.';
            }
        }
        if (mb_strlen($password, 'UTF-8') < 8 || !preg_match('/\d/', $password)) {
            $errors['create_password'] = 'Password must be at least 8 characters and contain a number.';
        }
        if (!in_array($role, ['moderator', 'admin'], true)) {
            $role = 'moderator';
        }
        if ($role === 'admin' && !$actorIsSuperAdmin) {
            $errors['create_role'] = 'Only a Super Admin can create another Admin account.';
        }

        if (empty($errors)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $permsJson = $sanitizePerms($_POST['permissions'] ?? [], $role);

            $ins = $pdo->prepare(
                "INSERT INTO users (name, email, password_hash, role, admin_permissions, status)
                 VALUES (?, ?, ?, ?, ?, 'active')"
            );
            $ins->execute([$name, $email, $hash, $role, $permsJson]);

            log_admin_action('create_staff', 'user', (int) $pdo->lastInsertId(), 'Created ' . $role . ' (' . $email . ')');
            flash_set('success', ucfirst($role) . ' account created for ' . $email . '.');
            redirect('admin/roles.php');
        }
    } elseif ($action === 'assign_existing') {
        $lookupEmail = mb_strtolower(trim((string) ($_POST['existing_email'] ?? '')), 'UTF-8');
        $role = (string) ($_POST['role'] ?? 'moderator');
        if (!in_array($role, ['moderator', 'admin'], true)) {
            $role = 'moderator';
        }
        if ($role === 'admin' && !$actorIsSuperAdmin) {
            flash_set('error', 'Only a Super Admin can assign the Admin role.');
            redirect('admin/roles.php');
        }

        $st = $pdo->prepare('SELECT id, role FROM users WHERE email = ? LIMIT 1');
        $st->execute([$lookupEmail]);
        $target = $st->fetch();
        if (!$target) {
            flash_set('error', 'No user found with email: ' . $lookupEmail);
            redirect('admin/roles.php');
        }
        if ((int) $target['id'] === $actorId) {
            flash_set('error', 'You cannot modify your own role.');
            redirect('admin/roles.php');
        }
        if (!$actorIsSuperAdmin && $target['role'] === 'admin') {
            flash_set('error', 'Only a Super Admin can modify an Admin account.');
            redirect('admin/roles.php');
        }

        $permsJson = $sanitizePerms($_POST['permissions'] ?? [], $role);
        $pdo->prepare('UPDATE users SET role = ?, admin_permissions = ? WHERE id = ?')
            ->execute([$role, $permsJson, (int) $target['id']]);

        log_admin_action('assign_role', 'user', (int) $target['id'], 'Assigned role=' . $role . ' to ' . $lookupEmail);
        flash_set('success', 'Role permissions assigned to ' . $lookupEmail . '.');
        redirect('admin/roles.php');
    } elseif ($action === 'update_staff') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $role = (string) ($_POST['role'] ?? 'moderator');

        $st = $pdo->prepare('SELECT id, role FROM users WHERE id = ? LIMIT 1');
        $st->execute([$targetId]);
        $target = $st->fetch();

        if (!$target || $targetId === $actorId) {
            flash_set('error', 'Cannot modify this staff account.');
            redirect('admin/roles.php');
        }
        if (!in_array($role, ['user', 'moderator', 'admin'], true)) {
            flash_set('error', 'Invalid role.');
            redirect('admin/roles.php');
        }
        if (!$actorIsSuperAdmin && ($target['role'] === 'admin' || $role === 'admin')) {
            flash_set('error', 'Only a Super Admin can manage Admin role assignments.');
            redirect('admin/roles.php');
        }

        $permsJson = ($role === 'user') ? null : $sanitizePerms($_POST['permissions'] ?? [], $role);
        $pdo->prepare('UPDATE users SET role = ?, admin_permissions = ? WHERE id = ?')
            ->execute([$role, $permsJson, $targetId]);

        log_admin_action('update_staff_role', 'user', $targetId, 'Updated role to ' . $role);
        flash_set('success', $role === 'user' ? 'User moved back to regular website Users.' : 'Staff role & permissions updated.');
        redirect('admin/roles.php');
    } elseif ($action === 'toggle_status') {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $st = $pdo->prepare('SELECT id, role, status FROM users WHERE id = ? LIMIT 1');
        $st->execute([$targetId]);
        $target = $st->fetch();

        if (!$target || $targetId === $actorId) {
            flash_set('error', 'Cannot change your own status.');
            redirect('admin/roles.php');
        }
        if (!$actorIsSuperAdmin && $target['role'] === 'admin') {
            flash_set('error', 'Only a Super Admin can suspend another Admin.');
            redirect('admin/roles.php');
        }

        $newStatus = ($target['status'] === 'active') ? 'banned' : 'active';
        $pdo->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$newStatus, $targetId]);
        log_admin_action('toggle_staff_status', 'user', $targetId, 'Set staff status=' . $newStatus);
        flash_set('success', $newStatus === 'banned' ? 'Staff account suspended.' : 'Staff account reactivated.');
        redirect('admin/roles.php');
    }
}

$staffUsers = $pdo->query(
    "SELECT id, name, email, role, admin_permissions, status, last_login_at, created_at
     FROM users
     WHERE role IN ('admin', 'moderator')
     ORDER BY FIELD(role, 'admin', 'moderator'), created_at ASC"
)->fetchAll();

$regularUsersSample = $pdo->query(
    "SELECT id, name, email FROM users WHERE role = 'user' ORDER BY created_at DESC LIMIT 50"
)->fetchAll();

$adminPageTitle = 'Roles & Staff Access';
require_once __DIR__ . '/_header.php';
?>

<div class="row g-4 mb-4">
    <!-- Create New Admin / Staff Account (Admin Panel Exclusive) -->
    <div class="col-lg-6">
        <div class="card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-1">Create Admin / Staff Account</h2>
            <p class="small text-muted-custom mb-3">
                Admin and role-based staff accounts can only be created here inside the Admin Panel.
            </p>

            <form method="post" action="<?= e(url('admin/roles.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_staff">

                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label for="stfName" class="form-label small fw-semibold">Full Name</label>
                        <input type="text" id="stfName" name="name"
                               class="form-control <?= !empty($errors['create_name']) ? 'is-invalid' : '' ?>"
                               value="<?= e(old('name')) ?>" maxlength="80" placeholder="e.g. Support Moderator">
                        <?php if (!empty($errors['create_name'])): ?><div class="field-error"><?= e($errors['create_name']) ?></div><?php endif; ?>
                    </div>
                    <div class="col-sm-6">
                        <label for="stfEmail" class="form-label small fw-semibold">Email</label>
                        <input type="email" id="stfEmail" name="email"
                               class="form-control <?= !empty($errors['create_email']) ? 'is-invalid' : '' ?>"
                               value="<?= e(old('email')) ?>" maxlength="190" placeholder="staff@offerdime.com">
                        <?php if (!empty($errors['create_email'])): ?><div class="field-error"><?= e($errors['create_email']) ?></div><?php endif; ?>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label for="stfPass" class="form-label small fw-semibold">Password (min 8 + number)</label>
                        <input type="password" id="stfPass" name="password"
                               class="form-control <?= !empty($errors['create_password']) ? 'is-invalid' : '' ?>"
                               placeholder="Strong password">
                        <?php if (!empty($errors['create_password'])): ?><div class="field-error"><?= e($errors['create_password']) ?></div><?php endif; ?>
                    </div>
                    <div class="col-sm-6">
                        <label for="stfRole" class="form-label small fw-semibold">Role Type</label>
                        <select id="stfRole" name="role" class="form-select <?= !empty($errors['create_role']) ? 'is-invalid' : '' ?>">
                            <option value="moderator" <?= old('role', 'moderator') === 'moderator' ? 'selected' : '' ?>>Moderator (Custom Permissions)</option>
                            <?php if ($actorIsSuperAdmin): ?>
                                <option value="admin" <?= old('role') === 'admin' ? 'selected' : '' ?>>Super Admin (Full Access)</option>
                            <?php endif; ?>
                        </select>
                        <?php if (!empty($errors['create_role'])): ?><div class="field-error"><?= e($errors['create_role']) ?></div><?php endif; ?>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="form-label small fw-semibold mb-2">Role Permissions (for Moderator / Staff)</div>
                    <div class="row g-2">
                        <?php foreach ($permCatalog as $pKey => $pInfo): ?>
                            <?php if (!$actorIsSuperAdmin && $pKey === 'roles') continue; ?>
                            <?php $defaultOn = in_array($pKey, ['dashboard', 'deals', 'reports'], true); ?>
                            <div class="col-sm-6">
                                <label class="form-check small d-flex align-items-start gap-2 mb-0" style="cursor: pointer;">
                                    <input class="form-check-input mt-1" type="checkbox"
                                           name="permissions[]"
                                           value="<?= e($pKey) ?>"
                                           <?= $defaultOn ? 'checked' : '' ?>
                                           <?= $pKey === 'dashboard' ? 'onclick="return false;"' : '' ?>>
                                    <span>
                                        <strong><?= e($pInfo['label']) ?></strong>
                                    </span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary-custom btn-sm px-4">Create Staff / Admin</button>
            </form>
        </div>
    </div>

    <!-- Grant Role-Based Access to Existing Website User -->
    <div class="col-lg-6">
        <div class="card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-1">Grant Role Access to Website User</h2>
            <p class="small text-muted-custom mb-3">
                Promote an existing registered user to Moderator or Admin with specific module permissions.
            </p>

            <form method="post" action="<?= e(url('admin/roles.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="assign_existing">

                <div class="mb-3">
                    <label for="exEmail" class="form-label small fw-semibold">User Email</label>
                    <input type="email" id="exEmail" name="existing_email" list="websiteUserEmails"
                           class="form-control" placeholder="Type or choose registered user email..." required>
                    <datalist id="websiteUserEmails">
                        <?php foreach ($regularUsersSample as $ru): ?>
                            <option value="<?= e((string) $ru['email']) ?>"><?= e((string) $ru['name']) ?></option>
                        <?php endforeach; ?>
                    </datalist>
                </div>

                <div class="mb-3">
                    <label for="exRole" class="form-label small fw-semibold">Assign Role</label>
                    <select id="exRole" name="role" class="form-select">
                        <option value="moderator">Moderator (Custom Permissions)</option>
                        <?php if ($actorIsSuperAdmin): ?>
                            <option value="admin">Super Admin (Full Access)</option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <div class="form-label small fw-semibold mb-2">Role Permissions (for Moderator / Staff)</div>
                    <div class="row g-2">
                        <?php foreach ($permCatalog as $pKey => $pInfo): ?>
                            <?php if (!$actorIsSuperAdmin && $pKey === 'roles') continue; ?>
                            <?php $defaultOn = in_array($pKey, ['dashboard', 'deals', 'reports'], true); ?>
                            <div class="col-sm-6">
                                <label class="form-check small d-flex align-items-start gap-2 mb-0" style="cursor: pointer;">
                                    <input class="form-check-input mt-1" type="checkbox"
                                           name="permissions[]"
                                           value="<?= e($pKey) ?>"
                                           <?= $defaultOn ? 'checked' : '' ?>
                                           <?= $pKey === 'dashboard' ? 'onclick="return false;"' : '' ?>>
                                    <span><strong><?= e($pInfo['label']) ?></strong></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-outline-primary-custom btn-sm px-4">Assign Role Access</button>
            </form>
        </div>
    </div>
</div>

<!-- Current Admin & Staff Accounts -->
<div class="card p-3 p-md-4">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h2 class="h6 fw-bold mb-0">Admin &amp; Role-Based Staff (<?= count($staffUsers) ?>)</h2>
        <a href="<?= e(url('admin/users.php')) ?>" class="small text-decoration-none">View Website Users &rarr;</a>
    </div>

    <div class="table-responsive">
        <table class="table admin-table align-middle mb-0">
            <thead class="table-light small">
                <tr>
                    <th>Staff Member</th>
                    <th>Role</th>
                    <th>Allowed Modules</th>
                    <th>Status</th>
                    <th class="text-end">Manage Access</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($staffUsers as $su): ?>
                    <?php
                    $suId = (int) $su['id'];
                    $isSelf = ($suId === $actorId);
                    $canEditThis = (!$isSelf && ($actorIsSuperAdmin || $su['role'] !== 'admin'));
                    $suPerms = user_admin_permissions($su);
                    ?>
                    <tr>
                        <td>
                            <div class="fw-semibold">
                                <?= e((string) $su['name']) ?>
                                <?php if ($isSelf): ?>
                                    <span class="badge text-bg-info text-dark ms-1">You</span>
                                <?php endif; ?>
                            </div>
                            <div class="small text-muted-custom"><?= e((string) $su['email']) ?></div>
                        </td>
                        <td>
                            <?php if ($su['role'] === 'admin'): ?>
                                <span class="badge text-bg-dark text-uppercase">Super Admin</span>
                            <?php else: ?>
                                <span class="badge text-bg-primary text-uppercase">Moderator</span>
                            <?php endif; ?>
                        </td>
                        <td style="max-width: 340px;">
                            <?php if ($su['role'] === 'admin'): ?>
                                <span class="badge text-bg-success-subtle text-success border border-success-subtle">All Permissions</span>
                            <?php else: ?>
                                <div class="d-flex flex-wrap gap-1">
                                    <?php foreach ($suPerms as $pk): ?>
                                        <span class="badge text-bg-light border text-dark">
                                            <?= e($permCatalog[$pk]['label'] ?? $pk) ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($su['status'] === 'active'): ?>
                                <span class="badge text-bg-success">Active</span>
                            <?php else: ?>
                                <span class="badge text-bg-danger">Suspended</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ($canEditThis): ?>
                                <div class="dropdown admin-action-dropdown d-inline-block">
                                    <button type="button" class="btn btn-light border btn-sm dropdown-toggle"
                                            data-bs-toggle="dropdown" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                        Actions
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end">
                                        <li>
                                            <button type="button"
                                                    class="dropdown-item"
                                                    data-bs-toggle="collapse"
                                                    data-bs-target="#editStaff<?= $suId ?>">
                                                Edit Role / Permissions
                                            </button>
                                        </li>
                                        <li><hr class="dropdown-divider my-1"></li>
                                        <li>
                                            <form method="post" action="<?= e(url('admin/roles.php')) ?>" class="m-0">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="user_id" value="<?= $suId ?>">
                                                <button type="submit" class="dropdown-item text-<?= $su['status'] === 'active' ? 'danger' : 'success' ?>">
                                                    <?= $su['status'] === 'active' ? 'Suspend Account' : 'Activate Account' ?>
                                                </button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            <?php else: ?>
                                <span class="small text-muted-custom">Protected</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if ($canEditThis): ?>
                        <tr class="collapse bg-light-subtle" id="editStaff<?= $suId ?>">
                            <td colspan="5">
                                <form method="post" action="<?= e(url('admin/roles.php')) ?>" class="p-2">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_staff">
                                    <input type="hidden" name="user_id" value="<?= $suId ?>">

                                    <div class="row g-3 align-items-center">
                                        <div class="col-md-3">
                                            <label class="form-label small fw-semibold mb-1">Role</label>
                                            <select name="role" class="form-select form-select-sm">
                                                <option value="moderator" <?= $su['role'] === 'moderator' ? 'selected' : '' ?>>Moderator</option>
                                                <?php if ($actorIsSuperAdmin): ?>
                                                    <option value="admin" <?= $su['role'] === 'admin' ? 'selected' : '' ?>>Super Admin</option>
                                                <?php endif; ?>
                                                <option value="user">Demote to Website User</option>
                                            </select>
                                        </div>
                                        <div class="col-md-7">
                                            <div class="form-label small fw-semibold mb-1">Allowed Modules (for Moderator)</div>
                                            <div class="d-flex flex-wrap gap-3">
                                                <?php foreach ($permCatalog as $pKey => $pInfo): ?>
                                                    <?php if (!$actorIsSuperAdmin && $pKey === 'roles') continue; ?>
                                                    <label class="form-check form-check-inline small m-0">
                                                        <input class="form-check-input" type="checkbox"
                                                               name="permissions[]"
                                                               value="<?= e($pKey) ?>"
                                                               <?= in_array($pKey, $suPerms, true) ? 'checked' : '' ?>
                                                               <?= $pKey === 'dashboard' ? 'onclick="return false;"' : '' ?>>
                                                        <span><?= e($pInfo['label']) ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                        <div class="col-md-2 text-end">
                                            <button type="submit" class="btn btn-primary-custom btn-sm w-100">Save</button>
                                        </div>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
