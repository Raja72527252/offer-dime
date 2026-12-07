<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$csrfToken = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!csrf_check(is_string($csrfToken) ? $csrfToken : '')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Security token expired. Please refresh the page and try again.']);
    exit;
}

$action = trim((string) ($_POST['action'] ?? ''));
$rawNext = (string) ($_POST['next'] ?? '');
$safeNext = is_safe_local_next($rawNext) ? $rawNext : '';
$redirectTo = $safeNext !== '' ? url(ltrim($safeNext, '/')) : url('');

$isLocalEnv = defined('APP_ENV') && APP_ENV === 'local';
$loginIpLimit = $isLocalEnv ? 40 : 12;
$regIpLimit   = $isLocalEnv ? 30 : 5;

/**
 * Ensure email_otps.purpose enum supports 'login' alongside 'register' and 'forgot_password'.
 */
function auth_ensure_email_otps_login_purpose(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM email_otps LIKE 'purpose'")->fetch(PDO::FETCH_ASSOC);
        $colType = strtolower((string) ($col['Type'] ?? ''));
        if ($colType !== '' && str_contains($colType, 'enum(') && !str_contains($colType, "'login'")) {
            $pdo->exec("ALTER TABLE email_otps MODIFY COLUMN purpose ENUM('register','forgot_password','login') NOT NULL");
        }
    } catch (Throwable $e) {
        error_log('email_otps purpose schema upgrade note: ' . $e->getMessage());
    }
}

if ($action === 'login_send_otp') {
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 190) {
        echo json_encode(['success' => false, 'message' => 'Please enter a valid Gmail / email address.']);
        exit;
    }

    if (is_action_rate_limited('otp_send', 0, $isLocalEnv ? 25 : 8, 3600)) {
        echo json_encode(['success' => false, 'message' => 'Too many OTP requests. Please wait a while before trying again.']);
        exit;
    }

    $uStmt = $pdo->prepare('SELECT id, status FROM users WHERE email = ? LIMIT 1');
    $uStmt->execute([$email]);
    $existingUser = $uStmt->fetch();
    if ($existingUser && ($existingUser['status'] ?? '') === 'banned') {
        echo json_encode(['success' => false, 'message' => 'Your account has been suspended.']);
        exit;
    }

    auth_ensure_email_otps_login_purpose($pdo);

    $coolStmt = $pdo->prepare(
        "SELECT id FROM email_otps
         WHERE email = ? AND purpose = 'login' AND used_at IS NULL
           AND created_at >= DATE_SUB(NOW(), INTERVAL 45 SECOND)
         LIMIT 1"
    );
    $coolStmt->execute([$email]);
    if ($coolStmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Please wait 45 seconds before requesting another OTP.']);
        exit;
    }

    $pdo->prepare(
        "UPDATE email_otps SET used_at = NOW()
         WHERE email = ? AND purpose = 'login' AND used_at IS NULL"
    )->execute([$email]);

    $otp = (string) random_int(100000, 999999);
    $pdo->prepare(
        "INSERT INTO email_otps (email, purpose, otp_hash, expires_at)
         VALUES (?, 'login', ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
    )->execute([$email, password_hash($otp, PASSWORD_DEFAULT)]);
    record_action_rate_hit('otp_send', 3600);

    if (smtp_is_configured()) {
        $mailRes = send_otp_email($email, $otp, 'login');
        if (empty($mailRes['ok'])) {
            echo json_encode(['success' => false, 'message' => 'Could not send OTP email: ' . ($mailRes['error'] ?? 'SMTP error')]);
            exit;
        }
        echo json_encode([
            'success' => true,
            'message' => 'A 6-digit login OTP has been sent to ' . $email . '. Please check your Inbox / Spam folder.',
        ]);
        exit;
    }

    error_log("[OfferDime Local OTP] Login OTP for {$email}: {$otp}");
    if ($isLocalEnv) {
        echo json_encode([
            'success' => true,
            'message' => 'Gmail SMTP is not configured in local DB. Local test Login OTP: ' . $otp,
            'dev_otp' => $otp,
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Gmail SMTP is not configured in Admin Settings yet.']);
    exit;
}

if ($action === 'login_verify_otp') {
    if (is_action_rate_limited('login_fail', 0, $loginIpLimit, 900)) {
        echo json_encode(['success' => false, 'message' => 'Too many login attempts from your network. Please wait 15 minutes.']);
        exit;
    }

    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
    $otp   = preg_replace('/\s+/', '', trim((string) ($_POST['otp'] ?? '')));

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Please enter your email address.']);
        exit;
    }
    if (!preg_match('/^\d{6}$/', $otp)) {
        echo json_encode(['success' => false, 'message' => 'Please enter the valid 6-digit OTP sent to your Gmail.']);
        exit;
    }

    auth_ensure_email_otps_login_purpose($pdo);

    $otpStmt = $pdo->prepare(
        "SELECT id, otp_hash, attempts, expires_at
         FROM email_otps
         WHERE email = ? AND purpose = 'login' AND used_at IS NULL
         ORDER BY id DESC
         LIMIT 1"
    );
    $otpStmt->execute([$email]);
    $otpRow = $otpStmt->fetch();

    if (!$otpRow) {
        echo json_encode(['success' => false, 'message' => 'No active login OTP found. Please request a new OTP.']);
        exit;
    }
    if (strtotime((string) $otpRow['expires_at']) < time()) {
        $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([(int) $otpRow['id']]);
        echo json_encode(['success' => false, 'message' => 'This OTP has expired. Please request a new OTP.']);
        exit;
    }
    if ((int) $otpRow['attempts'] >= 5) {
        $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([(int) $otpRow['id']]);
        echo json_encode(['success' => false, 'message' => 'Too many incorrect OTP attempts. Please request a new OTP.']);
        exit;
    }

    if (!password_verify($otp, (string) $otpRow['otp_hash'])) {
        record_action_rate_hit('login_fail', 900);
        $newAttempts = (int) $otpRow['attempts'] + 1;
        $pdo->prepare('UPDATE email_otps SET attempts = ? WHERE id = ?')->execute([$newAttempts, (int) $otpRow['id']]);
        $remaining = max(0, 5 - $newAttempts);
        echo json_encode([
            'success' => false,
            'message' => $remaining > 0
                ? "Incorrect OTP. {$remaining} attempt(s) remaining."
                : 'Incorrect OTP. Maximum attempts reached; please request a new OTP.',
        ]);
        exit;
    }

    $uStmt = $pdo->prepare('SELECT id, name, status FROM users WHERE email = ? LIMIT 1');
    $uStmt->execute([$email]);
    $user = $uStmt->fetch();

    if ($user) {
        if ($user['status'] === 'banned') {
            echo json_encode(['success' => false, 'message' => 'Your account has been suspended.']);
            exit;
        }
        $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([(int) $otpRow['id']]);
        $pdo->prepare(
            'UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?'
        )->execute([(int) $user['id']]);

        login_user((int) $user['id']);
        flash_set('success', 'Welcome back, ' . (string) $user['name'] . '!');
        echo json_encode([
            'success'     => true,
            'message'     => 'Welcome back!',
            'redirect_to' => $redirectTo,
            'csrf_token'  => csrf_token(),
        ]);
        exit;
    }

    // First-time passwordless Gmail OTP login: auto-create verified website user cleanly
    $localPart = trim((string) (strstr($email, '@', true) ?: 'OfferDime Member'));
    $derivedName = trim(preg_replace('/[._\-+]+/', ' ', $localPart) ?? $localPart);
    $derivedName = ucwords(mb_substr($derivedName, 0, 80, 'UTF-8'));
    if (mb_strlen($derivedName, 'UTF-8') < 2) {
        $derivedName = 'OfferDime User';
    }

    try {
        $randomPasswordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        $pdo->prepare(
            "INSERT INTO users (name, email, password_hash, role, status, last_login_at)
             VALUES (?, ?, ?, 'user', 'active', NOW())"
        )->execute([$derivedName, $email, $randomPasswordHash]);

        $newUserId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([(int) $otpRow['id']]);
        award_points(
            $newUserId,
            50,
            'Welcome bonus for creating a new account',
            'signup_bonus',
            $newUserId,
            true
        );
        login_user($newUserId);
        flash_set('success', 'Welcome to OfferDime! Your account is verified and you received 50 bonus Dimes.');
        echo json_encode([
            'success'     => true,
            'message'     => 'Verified! You received +50 welcome points.',
            'redirect_to' => $redirectTo,
            'csrf_token'  => csrf_token(),
        ]);
    } catch (PDOException $e) {
        error_log('Gmail OTP login registration failed: ' . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'Could not complete Gmail OTP sign-in. Please try again.']);
    }
    exit;
}

if ($action === 'login') {
    if (is_action_rate_limited('login_fail', 0, $loginIpLimit, 900)) {
        echo json_encode(['success' => false, 'message' => 'Too many failed login attempts from your network. Please wait 15 minutes.']);
        exit;
    }

    $email    = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        echo json_encode(['success' => false, 'message' => 'Please enter both email and password.']);
        exit;
    }

    $stmt = $pdo->prepare(
        'SELECT id, name, password_hash, status, failed_logins, locked_until
         FROM users
         WHERE email = ?
         LIMIT 1'
    );
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && $user['locked_until'] !== null && strtotime($user['locked_until']) > time()) {
        echo json_encode(['success' => false, 'message' => 'Too many failed attempts. Please try again after 15 minutes.']);
        exit;
    }
    if ($user && $user['status'] === 'banned') {
        echo json_encode(['success' => false, 'message' => 'Your account has been suspended.']);
        exit;
    }
    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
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
        echo json_encode(['success' => false, 'message' => 'Invalid email or password.']);
        exit;
    }

    $pdo->prepare(
        'UPDATE users SET failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?'
    )->execute([(int) $user['id']]);

    login_user((int) $user['id']);
    flash_set('success', 'Welcome back, ' . (string) $user['name'] . '!');
    echo json_encode([
        'success'     => true,
        'message'     => 'Welcome back!',
        'redirect_to' => $redirectTo,
        'csrf_token'  => csrf_token(),
    ]);
    exit;
}

if ($action === 'register_send_otp' || $action === 'register') {
    if (is_register_rate_limited(client_ip(), $regIpLimit)) {
        echo json_encode(['success' => false, 'message' => 'Too many signups from this IP in the last hour. Please try again later.']);
        exit;
    }

    $name            = trim((string) ($_POST['name'] ?? ''));
    $email           = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
    $password        = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $termsAccepted   = (($_POST['terms'] ?? '') === '1');

    if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
        echo json_encode(['success' => false, 'field' => 'name', 'message' => 'Name must be between 2 and 80 characters.']);
        exit;
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email, 'UTF-8') > 190) {
        echo json_encode(['success' => false, 'field' => 'email', 'message' => 'Please enter a valid email address.']);
        exit;
    }
    if (mb_strlen($password, 'UTF-8') < 8 || !preg_match('/\d/', $password)) {
        echo json_encode(['success' => false, 'field' => 'password', 'message' => 'Password must be at least 8 characters and include a number.']);
        exit;
    }
    if ($confirmPassword === '' || $confirmPassword !== $password) {
        echo json_encode(['success' => false, 'field' => 'confirm_password', 'message' => 'Passwords do not match.']);
        exit;
    }
    if (!$termsAccepted) {
        echo json_encode(['success' => false, 'field' => 'terms', 'message' => 'You must agree to the Terms and Privacy Policy.']);
        exit;
    }

    $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $dup->execute([$email]);
    if ($dup->fetch()) {
        echo json_encode(['success' => false, 'field' => 'email', 'message' => 'This email is already registered. Please log in instead.']);
        exit;
    }

    if ($action === 'register_send_otp') {
        if (is_action_rate_limited('otp_send', 0, $isLocalEnv ? 25 : 6, 3600)) {
            echo json_encode(['success' => false, 'message' => 'Too many OTP requests. Please wait a while before trying again.']);
            exit;
        }
        $coolStmt = $pdo->prepare(
            "SELECT id FROM email_otps
             WHERE email = ? AND purpose = 'register' AND used_at IS NULL
               AND created_at >= DATE_SUB(NOW(), INTERVAL 45 SECOND)
             LIMIT 1"
        );
        $coolStmt->execute([$email]);
        if ($coolStmt->fetch()) {
            echo json_encode(['success' => false, 'message' => 'Please wait 45 seconds before requesting another OTP.']);
            exit;
        }

        $pdo->prepare(
            "UPDATE email_otps SET used_at = NOW()
             WHERE email = ? AND purpose = 'register' AND used_at IS NULL"
        )->execute([$email]);

        $otp = (string) random_int(100000, 999999);
        $pdo->prepare(
            "INSERT INTO email_otps (email, purpose, otp_hash, expires_at)
             VALUES (?, 'register', ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
        )->execute([$email, password_hash($otp, PASSWORD_DEFAULT)]);
        record_action_rate_hit('otp_send', 3600);

        if (smtp_is_configured()) {
            $mailRes = send_otp_email($email, $otp, 'register');
            if (empty($mailRes['ok'])) {
                echo json_encode(['success' => false, 'message' => 'Could not send OTP email: ' . ($mailRes['error'] ?? 'SMTP error')]);
                exit;
            }
            echo json_encode([
                'success' => true,
                'message' => 'A 6-digit verification OTP has been sent to ' . $email . '. Please enter it to complete signup.',
            ]);
            exit;
        }

        error_log("[OfferDime Local OTP] Signup Verification OTP for {$email}: {$otp}");
        if ($isLocalEnv) {
            echo json_encode([
                'success' => true,
                'message' => 'Gmail SMTP is not configured yet in Admin Settings. Local verification OTP: ' . $otp,
                'dev_otp' => $otp,
            ]);
            exit;
        }

        echo json_encode(['success' => false, 'message' => 'Email delivery is not configured on the server yet. Please contact Admin.']);
        exit;
    }

    $verifiedOtpId = null;
    if (setting('email_verify_on_register', '0') === '1') {
        $regOtp = preg_replace('/\s+/', '', trim((string) ($_POST['otp'] ?? '')));
        if (!preg_match('/^\d{6}$/', $regOtp)) {
            echo json_encode(['success' => false, 'field' => 'otp', 'message' => 'Please enter the 6-digit verification OTP sent to your email.']);
            exit;
        }
        $otpStmt = $pdo->prepare(
            "SELECT id, otp_hash, attempts, expires_at
             FROM email_otps
             WHERE email = ? AND purpose = 'register' AND used_at IS NULL
             ORDER BY id DESC
             LIMIT 1"
        );
        $otpStmt->execute([$email]);
        $otpRow = $otpStmt->fetch();
        if (!$otpRow) {
            echo json_encode(['success' => false, 'field' => 'otp', 'message' => 'No active verification OTP found. Please request a new OTP.']);
            exit;
        }
        if (strtotime((string) $otpRow['expires_at']) < time()) {
            $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([(int) $otpRow['id']]);
            echo json_encode(['success' => false, 'field' => 'otp', 'message' => 'This OTP has expired. Please request a new OTP.']);
            exit;
        }
        if ((int) $otpRow['attempts'] >= 5) {
            $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([(int) $otpRow['id']]);
            echo json_encode(['success' => false, 'field' => 'otp', 'message' => 'Too many incorrect OTP attempts. Please request a new OTP.']);
            exit;
        }
        if (!password_verify($regOtp, (string) $otpRow['otp_hash'])) {
            $newAttempts = (int) $otpRow['attempts'] + 1;
            $pdo->prepare('UPDATE email_otps SET attempts = ? WHERE id = ?')->execute([$newAttempts, (int) $otpRow['id']]);
            $remaining = max(0, 5 - $newAttempts);
            echo json_encode([
                'success' => false,
                'field'   => 'otp',
                'message' => $remaining > 0
                    ? "Incorrect verification OTP. {$remaining} attempt(s) remaining."
                    : 'Incorrect OTP. Maximum attempts reached; please request a new OTP.',
            ]);
            exit;
        }
        $verifiedOtpId = (int) $otpRow['id'];
    }

    try {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare(
            "INSERT INTO users (name, email, password_hash, role, status, last_login_at)
             VALUES (?, ?, ?, 'user', 'active', NOW())"
        )->execute([$name, $email, $passwordHash]);

        $newUserId = (int) $pdo->lastInsertId();
        if ($verifiedOtpId !== null) {
            $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([$verifiedOtpId]);
        }
        record_register_attempt(client_ip());
        award_points(
            $newUserId,
            50,
            'Welcome bonus for creating a new account',
            'signup_bonus',
            $newUserId,
            true
        );
        login_user($newUserId);

        flash_set('success', 'Welcome! Your account has been created and you received 50 bonus points.');
        echo json_encode([
            'success'     => true,
            'message'     => 'Account created! You received +50 welcome points.',
            'redirect_to' => $redirectTo,
            'csrf_token'  => csrf_token(),
        ]);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            echo json_encode(['success' => false, 'field' => 'email', 'message' => 'This email is already registered.']);
        } else {
            error_log('Modal register error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Could not create your account. Please try again.']);
        }
    }
    exit;
}

if ($action === 'forgot_send_otp') {
    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Please enter a valid Gmail / email address.']);
        exit;
    }

    if (is_action_rate_limited('otp_send', 0, $isLocalEnv ? 25 : 6, 3600)) {
        echo json_encode(['success' => false, 'message' => 'Too many OTP requests. Please wait a while before trying again.']);
        exit;
    }

    $uStmt = $pdo->prepare('SELECT id, name, status FROM users WHERE email = ? LIMIT 1');
    $uStmt->execute([$email]);
    $user = $uStmt->fetch();

    if (!$user) {
        echo json_encode(['success' => false, 'message' => 'No account found with this email address.']);
        exit;
    }
    if ($user['status'] === 'banned') {
        echo json_encode(['success' => false, 'message' => 'This account has been suspended.']);
        exit;
    }

    // 45-second per-email resend cooldown
    $coolStmt = $pdo->prepare(
        "SELECT id FROM email_otps
         WHERE email = ? AND purpose = 'forgot_password' AND used_at IS NULL
           AND created_at >= DATE_SUB(NOW(), INTERVAL 45 SECOND)
         LIMIT 1"
    );
    $coolStmt->execute([$email]);
    if ($coolStmt->fetch()) {
        echo json_encode(['success' => false, 'message' => 'Please wait 45 seconds before requesting another OTP.']);
        exit;
    }

    // Invalidate older unused OTPs for this email
    $pdo->prepare(
        "UPDATE email_otps SET used_at = NOW()
         WHERE email = ? AND purpose = 'forgot_password' AND used_at IS NULL"
    )->execute([$email]);

    $otp = (string) random_int(100000, 999999);
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);

    $pdo->prepare(
        "INSERT INTO email_otps (email, purpose, otp_hash, expires_at)
         VALUES (?, 'forgot_password', ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
    )->execute([$email, $otpHash]);
    record_action_rate_hit('otp_send', 3600);

    if (smtp_is_configured()) {
        $mailRes = send_otp_email($email, $otp, 'forgot_password');
        if (empty($mailRes['ok'])) {
            echo json_encode(['success' => false, 'message' => 'Could not send OTP email: ' . ($mailRes['error'] ?? 'SMTP error')]);
            exit;
        }
        echo json_encode([
            'success' => true,
            'message' => 'A 6-digit OTP has been sent to ' . $email . '. Please check your Inbox / Spam folder.',
        ]);
        exit;
    }

    error_log("[OfferDime Local OTP] Forgot Password OTP for {$email}: {$otp}");
    if ($isLocalEnv) {
        echo json_encode([
            'success' => true,
            'message' => 'Gmail SMTP is not configured yet in Admin Settings. Local test OTP: ' . $otp,
            'dev_otp' => $otp,
        ]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Email delivery is not configured on the server yet. Please contact Admin.']);
    exit;
}

if ($action === 'forgot_reset') {
    $email           = mb_strtolower(trim((string) ($_POST['email'] ?? '')), 'UTF-8');
    $otp             = preg_replace('/\s+/', '', trim((string) ($_POST['otp'] ?? '')));
    $newPassword     = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Please enter your email address.']);
        exit;
    }
    if (!preg_match('/^\d{6}$/', $otp)) {
        echo json_encode(['success' => false, 'message' => 'Please enter the valid 6-digit OTP sent to your email.']);
        exit;
    }
    if (mb_strlen($newPassword, 'UTF-8') < 8 || !preg_match('/\d/', $newPassword)) {
        echo json_encode(['success' => false, 'message' => 'New password must be at least 8 characters and include a number.']);
        exit;
    }
    if ($confirmPassword !== $newPassword) {
        echo json_encode(['success' => false, 'message' => 'Passwords do not match.']);
        exit;
    }

    $otpStmt = $pdo->prepare(
        "SELECT id, otp_hash, attempts, expires_at
         FROM email_otps
         WHERE email = ? AND purpose = 'forgot_password' AND used_at IS NULL
         ORDER BY id DESC
         LIMIT 1"
    );
    $otpStmt->execute([$email]);
    $otpRow = $otpStmt->fetch();

    if (!$otpRow) {
        echo json_encode(['success' => false, 'message' => 'No active OTP found. Please request a new OTP.']);
        exit;
    }
    if (strtotime((string) $otpRow['expires_at']) < time()) {
        $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([(int) $otpRow['id']]);
        echo json_encode(['success' => false, 'message' => 'This OTP has expired. Please request a new OTP.']);
        exit;
    }
    if ((int) $otpRow['attempts'] >= 5) {
        $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([(int) $otpRow['id']]);
        echo json_encode(['success' => false, 'message' => 'Too many incorrect OTP attempts. Please request a new OTP.']);
        exit;
    }

    if (!password_verify($otp, (string) $otpRow['otp_hash'])) {
        $newAttempts = (int) $otpRow['attempts'] + 1;
        $pdo->prepare('UPDATE email_otps SET attempts = ? WHERE id = ?')->execute([$newAttempts, (int) $otpRow['id']]);
        $remaining = max(0, 5 - $newAttempts);
        echo json_encode([
            'success' => false,
            'message' => $remaining > 0
                ? "Incorrect OTP. {$remaining} attempt(s) remaining."
                : 'Incorrect OTP. Maximum attempts reached; please request a new OTP.',
        ]);
        exit;
    }

    $uStmt = $pdo->prepare('SELECT id, name, status FROM users WHERE email = ? LIMIT 1');
    $uStmt->execute([$email]);
    $user = $uStmt->fetch();
    if (!$user || $user['status'] === 'banned') {
        echo json_encode(['success' => false, 'message' => 'Account unavailable or suspended.']);
        exit;
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $pdo->prepare(
        'UPDATE users SET password_hash = ?, failed_logins = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?'
    )->execute([$newHash, (int) $user['id']]);
    $pdo->prepare('UPDATE email_otps SET used_at = NOW() WHERE id = ?')->execute([(int) $otpRow['id']]);

    login_user((int) $user['id']);
    flash_set('success', 'Password updated! You are now logged in.');
    echo json_encode([
        'success'     => true,
        'message'     => 'Password reset successful! Logging you in...',
        'redirect_to' => $redirectTo,
        'csrf_token'  => csrf_token(),
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unsupported auth action.']);
