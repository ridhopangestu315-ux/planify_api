<?php
declare(strict_types=1);
require_once __DIR__ . '/otp_common.php';

require_post();
$input = request_json();
$email = valid_email_input($input);
$pdo = database_connection();
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$pdo->beginTransaction();
try {
    $subject = rate_subject($email);
    $limit = $pdo->prepare('SELECT last_request_at FROM api_rate_limits WHERE limit_type=\'account_15m\' AND subject_hmac=:subject FOR UPDATE');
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
    $otp = null;
    if ($userId) {
        $pdo->prepare('UPDATE password_reset_otps SET invalidated_at=UTC_TIMESTAMP() WHERE user_id=:id AND consumed_at IS NULL AND invalidated_at IS NULL')
            ->execute(['id' => $userId]);
        $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $nonce = bin2hex(random_bytes(16));
        $insert = $pdo->prepare(
            'INSERT INTO password_reset_otps(user_id,otp_nonce,otp_hmac,otp_expires_at,attempts)
             VALUES(:user,:nonce,:hash,DATE_ADD(UTC_TIMESTAMP(), INTERVAL 5 MINUTE),0)'
        );
        $insert->execute(['user' => $userId, 'nonce' => $nonce, 'hash' => otp_hash($nonce, $otp)]);
    }
    $pdo->commit();

    $data = ['message' => 'Jika akun cocok, instruksi pemulihan akan tersedia.'];
    if ($otp !== null && otp_local_response_enabled()) {
        $data['development_otp'] = $otp;
    }
    success_response($data);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
