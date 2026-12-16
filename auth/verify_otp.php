<?php
declare(strict_types=1);
require_once __DIR__ . '/otp_common.php';

require_post();
$input = request_json();
$email = valid_email_input($input);
$otp = is_string($input['otp'] ?? null) ? trim($input['otp']) : '';
if (!preg_match('/^[0-9]{6}$/', $otp)) {
    error_response(422, 'validation_error', 'Kode OTP harus terdiri dari enam angka.');
}
$pdo = database_connection();
$pdo->beginTransaction();
try {
    $query = $pdo->prepare(
        'SELECT r.id,r.otp_nonce,r.otp_hmac,r.otp_expires_at,r.attempts,r.locked_at,r.verified_at,r.consumed_at,r.invalidated_at
         FROM password_reset_otps r JOIN users u ON u.id=r.user_id
         WHERE u.email=:email AND r.consumed_at IS NULL AND r.invalidated_at IS NULL
         ORDER BY r.id DESC LIMIT 1 FOR UPDATE'
    );
    $query->execute(['email' => $email]);
    $row = $query->fetch();
    if (!$row || $row['verified_at'] !== null || $row['locked_at'] !== null
        || strtotime((string)$row['otp_expires_at'] . ' UTC') <= time()) {
        $pdo->rollBack();
        error_response(422, 'otp_invalid', 'Kode tidak valid atau sudah kedaluwarsa.');
    }
    if ((int)$row['attempts'] >= 5) {
        $pdo->prepare('UPDATE password_reset_otps SET locked_at=UTC_TIMESTAMP() WHERE id=:id')->execute(['id' => $row['id']]);
        $pdo->commit();
        error_response(429, 'otp_attempts_exceeded', 'Batas percobaan kode telah tercapai.');
    }
    if (!hash_equals((string)$row['otp_hmac'], otp_hash((string)$row['otp_nonce'], $otp))) {
        $attempts = (int)$row['attempts'] + 1;
        $pdo->prepare('UPDATE password_reset_otps SET attempts=:attempts,locked_at=IF(:attempt_limit>=5,UTC_TIMESTAMP(),locked_at) WHERE id=:id')
            ->execute(['attempts' => $attempts, 'attempt_limit' => $attempts, 'id' => $row['id']]);
        $pdo->commit();
        error_response($attempts >= 5 ? 429 : 422, 'otp_invalid', 'Kode tidak valid atau sudah kedaluwarsa.');
    }

    $verificationToken = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $pdo->prepare(
        'UPDATE password_reset_otps SET verified_at=UTC_TIMESTAMP(),verification_token_hash=:hash,
         verification_expires_at=DATE_ADD(UTC_TIMESTAMP(), INTERVAL 10 MINUTE) WHERE id=:id'
    )->execute(['hash' => hash('sha256', $verificationToken), 'id' => $row['id']]);
    $pdo->commit();
    success_response(['verification_token' => $verificationToken, 'expires_in_seconds' => 600]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
