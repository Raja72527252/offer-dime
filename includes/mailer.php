<?php
/**
 * Lightweight Core PHP SMTP Mailer for Gmail / transactional OTP emails.
 */

function smtp_is_configured(): bool
{
    return trim(setting('smtp_user')) !== '' && trim(setting('smtp_pass')) !== '';
}

/**
 * Read a complete SMTP response (supports multi-line responses like 250-...).
 *
 * @param resource $fp
 * @return array{code: int, text: string}
 */
function smtp_read_response($fp): array
{
    $text = '';
    $code = 0;
    while (!feof($fp)) {
        $line = fgets($fp, 2048);
        if ($line === false) {
            break;
        }
        $text .= $line;
        if (preg_match('/^(\d{3})([ -])/', $line, $m)) {
            $code = (int) $m[1];
            if ($m[2] === ' ') {
                break;
            }
        } else {
            break;
        }
    }
    return ['code' => $code, 'text' => trim($text)];
}

/**
 * Send an SMTP command and validate expected status code(s).
 *
 * @param resource $fp
 * @param int[] $expectedCodes
 * @return array{ok: bool, code: int, text: string}
 */
function smtp_command($fp, string $command, array $expectedCodes): array
{
    if ($command !== '') {
        fwrite($fp, $command . "\r\n");
    }
    $res = smtp_read_response($fp);
    return [
        'ok'   => in_array($res['code'], $expectedCodes, true),
        'code' => $res['code'],
        'text' => $res['text'],
    ];
}

/**
 * Send an HTML email over SMTP (STARTTLS on 587 or SSL on 465).
 *
 * @return array{ok: bool, error: string}
 */
function smtp_send_mail(
    string $toEmail,
    string $subject,
    string $htmlBody,
    ?array $overrideConfig = null
): array {
    $host     = trim((string) ($overrideConfig['host'] ?? setting('smtp_host', 'smtp.gmail.com')));
    $port     = (int) ($overrideConfig['port'] ?? setting('smtp_port', '587'));
    $user     = trim((string) ($overrideConfig['user'] ?? setting('smtp_user')));
    $pass     = trim((string) ($overrideConfig['pass'] ?? setting('smtp_pass')));
    $fromName = trim((string) ($overrideConfig['from_name'] ?? setting('smtp_from_name', setting('site_name', 'OfferDime'))));

    if ($host === '') {
        $host = 'smtp.gmail.com';
    }
    if ($port <= 0) {
        $port = 587;
    }
    if ($user === '' || $pass === '') {
        return ['ok' => false, 'error' => 'Gmail SMTP Username or App Password is not configured.'];
    }

    $remote = ($port === 465 ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
        ],
    ]);

    $fp = @stream_socket_client($remote, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        error_log("SMTP connect error ({$errno}): {$errstr}");
        return ['ok' => false, 'error' => 'Could not connect to SMTP server (' . $errstr . ').'];
    }
    stream_set_timeout($fp, 12);

    $closeWithErr = static function (string $msg) use ($fp): array {
        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
        error_log('SMTP error: ' . $msg);
        return ['ok' => false, 'error' => $msg];
    };

    $greet = smtp_read_response($fp);
    if ($greet['code'] !== 220) {
        return $closeWithErr('SMTP greeting failed: ' . $greet['text']);
    }

    $rawEhloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?: '';
    $ehloHost = ($rawEhloHost !== '' && !is_local_or_ip_host($rawEhloHost)) ? $rawEhloHost : 'www.offerdime.com';
    $r = smtp_command($fp, 'EHLO ' . $ehloHost, [250]);
    if (!$r['ok']) {
        return $closeWithErr('EHLO failed: ' . $r['text']);
    }

    if ($port !== 465) {
        $r = smtp_command($fp, 'STARTTLS', [220]);
        if (!$r['ok']) {
            return $closeWithErr('STARTTLS failed: ' . $r['text']);
        }
        $cryptoOk = @stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT);
        if ($cryptoOk !== true) {
            return $closeWithErr('TLS encryption handshake failed.');
        }
        $r = smtp_command($fp, 'EHLO ' . $ehloHost, [250]);
        if (!$r['ok']) {
            return $closeWithErr('Post-TLS EHLO failed: ' . $r['text']);
        }
    }

    $r = smtp_command($fp, 'AUTH LOGIN', [334]);
    if (!$r['ok']) {
        return $closeWithErr('SMTP AUTH LOGIN failed: ' . $r['text']);
    }
    $r = smtp_command($fp, base64_encode($user), [334]);
    if (!$r['ok']) {
        return $closeWithErr('SMTP username rejected: ' . $r['text']);
    }
    $r = smtp_command($fp, base64_encode($pass), [235]);
    if (!$r['ok']) {
        return $closeWithErr('Gmail App Password rejected: ' . $r['text']);
    }

    $r = smtp_command($fp, 'MAIL FROM:<' . $user . '>', [250]);
    if (!$r['ok']) {
        return $closeWithErr('MAIL FROM failed: ' . $r['text']);
    }
    $r = smtp_command($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251]);
    if (!$r['ok']) {
        return $closeWithErr('RCPT TO failed: ' . $r['text']);
    }
    $r = smtp_command($fp, 'DATA', [354]);
    if (!$r['ok']) {
        return $closeWithErr('DATA command failed: ' . $r['text']);
    }

    $safeFromName = str_replace(["\r", "\n"], '', $fromName);
    $encodedSubj  = '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $subject)) . '?=';
    $encodedFrom  = '=?UTF-8?B?' . base64_encode($safeFromName) . '?= <' . $user . '>';

    $headers = [
        'Date: ' . date('r'),
        'From: ' . $encodedFrom,
        'To: <' . $toEmail . '>',
        'Subject: ' . $encodedSubj,
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];

    $payload = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody)) . "\r\n.";
    $r = smtp_command($fp, $payload, [250]);
    if (!$r['ok']) {
        return $closeWithErr('Email send failed: ' . $r['text']);
    }

    @fwrite($fp, "QUIT\r\n");
    @fclose($fp);
    return ['ok' => true, 'error' => ''];
}

/**
 * Send a styled 6-digit OTP email for password reset (or signup verification).
 *
 * @return array{ok: bool, error: string}
 */
function send_otp_email(string $toEmail, string $otp, string $purpose = 'forgot_password'): array
{
    $siteName = setting('site_name', 'OfferDime');
    $esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    if ($purpose === 'register') {
        $heading = 'Verify your email on ' . $siteName;
        $subject = '[' . $siteName . '] Verification OTP: ' . $otp;
    } elseif ($purpose === 'login') {
        $heading = 'Your Sign-In OTP for ' . $siteName;
        $subject = '[' . $siteName . '] Login OTP: ' . $otp;
    } else {
        $heading = 'Password Reset OTP for ' . $siteName;
        $subject = '[' . $siteName . '] Password Reset OTP: ' . $otp;
    }

    $html = '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:480px;margin:0 auto;padding:24px;border:1px solid #E2E8F0;border-radius:12px;background:#FFFFFF;">'
        . '<div style="font-size:20px;font-weight:800;color:#0C2947;margin-bottom:8px;">' . $esc($heading) . '</div>'
        . '<p style="color:#475569;font-size:14px;line-height:1.6;">Use the 6-digit verification code below. This OTP is valid for <strong>10 minutes</strong>:</p>'
        . '<div style="margin:20px 0;padding:16px;text-align:center;background:#FFF3EE;border:1px dashed #F95B2B;border-radius:10px;font-size:30px;font-weight:800;letter-spacing:8px;color:#F95B2B;">'
        . $esc($otp)
        . '</div>'
        . '<p style="color:#64748B;font-size:12px;line-height:1.5;">If you did not request this code, you can safely ignore this email.</p>'
        . '</div>';

    return smtp_send_mail($toEmail, $subject, $html);
}
