<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_login();
$user = current_user();
$userId = (int) $user['id'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $errors['form'] = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'profile') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $bio  = trim((string) ($_POST['bio'] ?? ''));
            $removeAvatar = (($_POST['remove_avatar'] ?? '') === '1');
            $len  = mb_strlen($name, 'UTF-8');

            if ($len < 2 || $len > 80) {
                $errors['name'] = 'Name must be between 2 and 80 characters.';
            }
            if (mb_strlen($bio, 'UTF-8') > 280) {
                $errors['bio'] = 'Bio cannot exceed 280 characters.';
            }

            $avatarPath = $user['avatar'] ?? null;
            if (empty($errors) && $removeAvatar && !empty($avatarPath)) {
                delete_deal_image_file((string) $avatarPath);
                $oldAbs = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $avatarPath);
                if (str_starts_with((string) $avatarPath, 'uploads/avatars/') && is_file($oldAbs)) {
                    @unlink($oldAbs);
                }
                $avatarPath = null;
            }

            if (empty($errors) && isset($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $up = handle_image_upload($_FILES['avatar']);
                if ($up['error'] !== null) {
                    $errors['avatar'] = $up['error'];
                } elseif (!empty($up['path'])) {
                    if (!empty($avatarPath) && str_starts_with((string) $avatarPath, 'uploads/')) {
                        $oldAbs = __DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $avatarPath);
                        if (is_file($oldAbs)) {
                            @unlink($oldAbs);
                        }
                    }
                    $avatarPath = $up['path'];
                }
            }

            if (empty($errors)) {
                $pdo->prepare('UPDATE users SET name = ?, bio = ?, avatar = ? WHERE id = ?')
                    ->execute([$name, $bio !== '' ? $bio : null, $avatarPath, $userId]);
                flash_set('success', 'Profile details updated.');
                redirect('account-settings.php');
            }
        } elseif ($action === 'password') {
            $currPass = (string) ($_POST['current_password'] ?? '');
            $newPass  = (string) ($_POST['new_password'] ?? '');
            $confPass = (string) ($_POST['confirm_password'] ?? '');

            $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $hash = (string) ($stmt->fetchColumn() ?: '');

            if ($currPass === '' || !password_verify($currPass, $hash)) {
                $errors['current_password'] = 'Current password is incorrect.';
            }
            if (mb_strlen($newPass, 'UTF-8') < 8 || !preg_match('/\d/', $newPass)) {
                $errors['new_password'] = 'New password must be at least 8 characters and include a number.';
            }
            if ($confPass === '' || $confPass !== $newPass) {
                $errors['confirm_password'] = 'New passwords do not match.';
            }

            if (empty($errors)) {
                $newHash = password_hash($newPass, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $userId]);
                session_regenerate_id(true);
                flash_set('success', 'Password changed successfully.');
                redirect('account-settings.php');
            }
        }
    }
}

$pageTitle = 'Account Settings';
require_once __DIR__ . '/includes/header.php';
?>

<div class="mx-auto" style="max-width: 720px;">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h1 class="h4 fw-bold mb-0">Account Settings</h1>
        <a href="<?= e(url('profile.php')) ?>" class="btn btn-outline-secondary btn-sm">My Account</a>
    </div>

    <?php if (!empty($errors['form'])): ?>
        <div class="alert alert-danger py-2 small"><?= e($errors['form']) ?></div>
    <?php endif; ?>

    <!-- Profile Details -->
    <div class="card p-4 mb-4">
        <h2 class="h6 fw-bold mb-3">Profile Information</h2>
        <form method="post" action="<?= e(url('account-settings.php')) ?>" enctype="multipart/form-data" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="profile">

            <div class="mb-3">
                <label for="setAvatar" class="form-label small fw-semibold">Profile Picture (optional, max 2 MB)</label>
                <div class="d-flex align-items-center gap-3 mb-2">
                    <?php if (!empty($user['avatar'])): ?>
                        <img src="<?= e(url((string) $user['avatar'])) ?>" alt="Avatar"
                             class="rounded-circle border" style="width: 64px; height: 64px; object-fit: cover;">
                    <?php else: ?>
                        <span class="profile-avatar-circle" style="width: 64px; height: 64px; font-size: 1.4rem;">
                            <?= e(strtoupper(mb_substr((string) $user['name'], 0, 1, 'UTF-8') ?: 'U')) ?>
                        </span>
                    <?php endif; ?>
                    <div class="flex-grow-1">
                        <input type="file" id="setAvatar" name="avatar" accept="image/jpeg,image/png,image/webp"
                               class="form-control form-control-sm <?= !empty($errors['avatar']) ? 'is-invalid' : '' ?>">
                        <?php if (!empty($user['avatar'])): ?>
                            <label class="form-check form-check-inline small mt-1">
                                <input class="form-check-input" type="checkbox" name="remove_avatar" value="1">
                                <span class="text-danger">Remove current photo</span>
                            </label>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($errors['avatar'])): ?><div class="field-error"><?= e($errors['avatar']) ?></div><?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="setAccName" class="form-label small fw-semibold">Display Name</label>
                <input type="text" id="setAccName" name="name"
                       class="form-control <?= !empty($errors['name']) ? 'is-invalid' : '' ?>"
                       value="<?= e($_POST['name'] ?? (string) $user['name']) ?>" maxlength="80">
                <?php if (!empty($errors['name'])): ?><div class="field-error"><?= e($errors['name']) ?></div><?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="setBio" class="form-label small fw-semibold">Short Bio (optional)</label>
                <textarea id="setBio" name="bio" rows="2" maxlength="280"
                          class="form-control <?= !empty($errors['bio']) ? 'is-invalid' : '' ?>"
                          placeholder="Tell the community about the deals you hunt..."><?= e($_POST['bio'] ?? (string) ($user['bio'] ?? '')) ?></textarea>
                <?php if (!empty($errors['bio'])): ?><div class="field-error"><?= e($errors['bio']) ?></div><?php endif; ?>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold">Email Address</label>
                <input type="email" class="form-control" value="<?= e((string) $user['email']) ?>" disabled>
                <div class="form-text small">Email address cannot be changed.</div>
            </div>

            <button type="submit" class="btn btn-primary-custom btn-sm px-4">Save Changes</button>
        </form>
    </div>

    <!-- Change Password -->
    <div class="card p-4">
        <h2 class="h6 fw-bold mb-3">Change Password</h2>
        <form method="post" action="<?= e(url('account-settings.php')) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">

            <div class="mb-3">
                <label for="currPass" class="form-label small fw-semibold">Current Password</label>
                <input type="password" id="currPass" name="current_password"
                       class="form-control <?= !empty($errors['current_password']) ? 'is-invalid' : '' ?>"
                       autocomplete="current-password">
                <?php if (!empty($errors['current_password'])): ?><div class="field-error"><?= e($errors['current_password']) ?></div><?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="newPass" class="form-label small fw-semibold">New Password</label>
                <input type="password" id="newPass" name="new_password"
                       class="form-control <?= !empty($errors['new_password']) ? 'is-invalid' : '' ?>"
                       placeholder="At least 8 characters + 1 number"
                       autocomplete="new-password">
                <?php if (!empty($errors['new_password'])): ?><div class="field-error"><?= e($errors['new_password']) ?></div><?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="confPass" class="form-label small fw-semibold">Confirm New Password</label>
                <input type="password" id="confPass" name="confirm_password"
                       class="form-control <?= !empty($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                       autocomplete="new-password">
                <?php if (!empty($errors['confirm_password'])): ?><div class="field-error"><?= e($errors['confirm_password']) ?></div><?php endif; ?>
            </div>

            <button type="submit" class="btn btn-outline-primary-custom btn-sm px-4">Update Password</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
