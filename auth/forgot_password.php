<?php
declare(strict_types=1);

require_once __DIR__ . '/otp_common.php';
require_once __DIR__ . '/../config/email_sender.php';

require_post();
$input = request_json();
$email = valid_email_input($input);
$pdo = database_connection();
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$challengeId = null;
$otp = null;
$userId = null;

$pdo->beginTransaction();
try {
    $subject = rate_subject($email);
    $limit = $pdo->prepare(
        'SELECT last_request_at FROM api_rate_limits
         WHERE limit_type=\'account_15m\' AND subject_hmac=:subject FOR UPDATE'
    );
    $limit->execute(['subject' => $subject]);
    $last = $limit->fetchColumn();
    if ($last && strtotime((string)$last) > time() - 60) {
        $pdo->rollBack();
        error_response(429, 'rate_limited', 'Tunggu sebentar sebelum meminta kode baru.');
    }

    $ipCount = increment_rate_limit($pdo, 'ip_hour', $ip, 3600);
    $accountCount = increment_rate_limit($pdo, 'account_15m', $email, 900);
    if ($ipCount > 10 || $accountCount > 3) {
        $pdo->rollBack();
        error_response(429, 'rate_limited', 'Terlalu banyak permintaan. Coba lagi nanti.');
    }

    $userQuery = $pdo->prepare('SELECT id FROM users WHERE email=:email LIMIT 1');
    $userQuery->execute(['email' => $email]);
    $userId = $userQuery->fetchColumn();

    if ($userId) {
        $pdo->prepare(
            'UPDATE password_reset_otps
             SET invalidated_at=UTC_TIMESTAMP()
             WHERE user_id=:id AND consumed_at IS NULL AND invalidated_at IS NULL'
        )->execute(['id' => $userId]);

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $nonce = bin2hex(random_bytes(16));
        $insert = $pdo->prepare(
            'INSERT INTO password_reset_otps(user_id,otp_nonce,otp_hmac,otp_expires_at,attempts)
             VALUES(:user,:nonce,:hash,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 5 MINUTE),0)'
        );
        $insert->execute([
            'user' => $userId,
            'nonce' => $nonce,
            'hash' => otp_hash($nonce, $otp),
        ]);
        $challengeId = (int) $pdo->lastInsertId();
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

// Kirim email baik untuk akun terdaftar maupun tidak agar hasil HTTP tidak
// membocorkan keberadaan akun. Email untuk alamat yang tidak terdaftar tidak
// berisi OTP atau token.
if ($otp !== null) {
    $safeOtp = htmlspecialchars($otp, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $htmlBody = '<h1>Planify</h1>'
        . '<p>Gunakan kode berikut untuk memulihkan kata sandi:</p>'
        . '<p style="font-size:28px;font-weight:bold;letter-spacing:6px">' . $safeOtp . '</p>'
        . '<p>Kode berlaku selama 5 menit.</p>'
        . '<p>Jangan bagikan kode ini kepada siapa pun. Jika Anda tidak meminta pemulihan, abaikan email ini.</p>';
    $textBody = "Planify\n\n"
        . "Kode pemulihan kata sandi: {$otp}\n"
        . "Kode berlaku selama 5 menit. Jangan bagikan kode ini kepada siapa pun.\n"
        . "Jika Anda tidak meminta pemulihan, abaikan email ini.\n";
} else {
    $htmlBody = '<h1>Planify</h1>'
        . '<p>Ada permintaan pemulihan kata sandi untuk alamat email ini.</p>'
        . '<p>Jika alamat ini terhubung dengan akun Planify, instruksi pemulihan akan dikirimkan. '
        . 'Jika Anda tidak meminta pemulihan, abaikan email ini.</p>';
    $textBody = "Planify\n\n"
        . "Ada permintaan pemulihan kata sandi untuk alamat email ini.\n"
        . "Jika alamat ini terhubung dengan akun Planify, instruksi pemulihan akan dikirimkan.\n"
        . "Jika Anda tidak meminta pemulihan, abaikan email ini.\n";
}

$sent = send_planify_email(
    $email,
    'Kode pemulihan kata sandi Planify',
    $htmlBody,
    $textBody
);

if (!$sent) {
    if ($challengeId !== null) {
        try {
            $invalidate = $pdo->prepare(
                'UPDATE password_reset_otps
                 SET invalidated_at=UTC_TIMESTAMP()
                 WHERE id=:id AND consumed_at IS NULL AND invalidated_at IS NULL'
            );
            $invalidate->execute(['id' => $challengeId]);
        } catch (Throwable) {
            error_log('Planify could not invalidate an undelivered password reset challenge.');
        }
    }
    error_response(503, 'email_unavailable', 'Email pemulihan tidak dapat dikirim saat ini. Silakan coba lagi nanti.');
}

success_response(['message' => 'Jika alamat terdaftar, instruksi pemulihan akan dikirim.']);
