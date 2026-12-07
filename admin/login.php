<?php
require_once __DIR__ . '/../includes/bootstrap.php';

send_no_cache_headers();

$existing = current_admin_user();
if ($existing && is_admin_user($existing)) {
    redirect('admin/index.php');
}

$error = '';
$loginIpLimit = (defined('APP_ENV') && APP_ENV === 'local') ? 40 : 12;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = 'Invalid security token. Please refresh the page and try again.';
    } elseif (is_action_rate_limited('login_fail', 0, $loginIpLimit, 900)) {
        $error = 'Too many failed login attempts from your network. Please wait 15 minutes.';
    } else {
        $email    = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
        $password = (string) ($_POST['password'] ?? '');

        if ($email === '' || $password === '') {
            $error = 'Please enter email and password.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT id, password_hash, role, status, failed_logins, locked_until
                 FROM users
                 WHERE email = ?
                 LIMIT 1'
            );
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && $user['locked_until'] !== null && strtotime($user['locked_until']) > time()) {
                $error = 'Too many failed attempts. Please try again after 15 minutes.';
            } elseif ($user && $user['status'] === 'banned') {
                $error = 'This account has been suspended.';
            } elseif (!$user || !password_verify($password, (string) $user['password_hash'])) {
                record_action_rate_hit('login_fail', 900);
                if ($user) {
                    $lockExpired = ($user['locked_until'] !== null && strtotime($user['locked_until']) <= time());
                    $failedCount = $lockExpired ? 1 : ((int) $user['failed_logins'] + 1);
                    if ($failedCount >= 5) {
                        $pdo->prepare(
                            'UPDATE users SET failed_logins = ?, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?'
                        )->execute([$failedCount, (int) $user['id']]);
                    } else {
                        $pdo->prepare(
                            'UPDATE users SET failed_logins = ?, locked_until = NULL WHERE id = ?'
                        )->execute([$failedCount, (int) $user['id']]);
                    }
                }
                $error = 'Invalid admin email or password.';
            } elseif (!in_array((string) $user['role'], ['admin', 'moderator'], true)) {
                $error = 'Access denied. Only authorized admin or staff accounts can sign in here.';
            } else {
                $pdo->prepare(
                    'UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?'
                )->execute([(int) $user['id']]);

                admin_login_user((int) $user['id']);
                flash_set('success', 'Welcome to OfferDime Admin.');
                redirect('admin/index.php');
            }
        }
    }
}

$siteName = setting('site_name', 'OfferDime');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin Login - <?= e($siteName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
    <link href="<?= e(asset_url('assets/vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
    <link href="<?= e(asset_url('assets/css/style.css')) ?>" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0C2947 0%, #071A2E 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .admin-auth-card {
            width: 100%;
            max-width: 420px;
            background: #FFFFFF;
            border-radius: 14px;
            padding: 32px 28px;
            box-shadow: 0 20px 45px rgba(0, 0, 0, 0.35);
            border-top: 4px solid var(--primary);
        }
    </style>
</head>
<body>

<div class="admin-auth-card">
    <div class="text-center mb-4">
        <img src="<?= e(url('assets/img/logo.png')) ?>" alt="<?= e($siteName) ?>" class="site-logo-img mx-auto mb-2">
        <div class="badge text-bg-dark text-uppercase px-3 py-1 mb-2" style="letter-spacing: 0.06em;">
            Admin Portal
        </div>
        <h1 class="h5 fw-bold mb-1" style="color: var(--navy);">Staff &amp; Admin Sign In</h1>
        <p class="small text-muted-custom mb-0">Authorized administrators and moderators only</p>
    </div>

    <?php if ($error !== ''): ?>
        <div class="alert alert-danger py-2 small" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('admin/login.php')) ?>" novalidate>
        <?= csrf_field() ?>

        <div class="mb-3">
            <label for="adminEmail" class="form-label small fw-semibold">Admin Email</label>
            <input type="email" id="adminEmail" name="email" class="form-control"
                   value="<?= e((string) ($_POST['email'] ?? '')) ?>"
                   placeholder="admin@offerdime.com" required autofocus>
        </div>

        <div class="mb-4">
            <label for="adminPass" class="form-label small fw-semibold">Password</label>
            <input type="password" id="adminPass" name="password" class="form-control"
                   placeholder="Enter password" required>
        </div>

        <button type="submit" class="btn btn-primary-custom w-100 py-2">
            Sign In to Admin Panel
        </button>
    </form>

    <div class="text-center mt-3">
        <a href="<?= e(url('')) ?>" class="small text-muted-custom text-decoration-none">&larr; Back to <?= e($siteName) ?></a>
    </div>
</div>

</body>
</html>
