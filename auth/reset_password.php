<?php
declare(strict_types=1);
require_once __DIR__ . '/otp_common.php';

require_post();
$input = request_json();
$token = is_string($input['verification_token'] ?? null) ? trim($input['verification_token']) : '';
$password = is_string($input['password'] ?? null) ? $input['password'] : '';
$confirmPassword = is_string($input['confirm_password'] ?? null) ? $input['confirm_password'] : '';
if ($token === '') error_response(422, 'validation_error', 'Token verifikasi diperlukan.');
$passwordError = validate_password_input($password, true);
if ($passwordError !== null) error_response(422, 'validation_error', $passwordError, ['password' => $passwordError]);
if ($password !== $confirmPassword) {
    error_response(422, 'validation_error', 'Konfirmasi password tidak cocok.', ['confirm_password' => 'Password tidak sama.']);
}

$pdo = database_connection();
$pdo->beginTransaction();
try {
    $query = $pdo->prepare(
        'SELECT id,user_id,verification_expires_at,consumed_at,invalidated_at
         FROM password_reset_otps WHERE verification_token_hash=:hash LIMIT 1 FOR UPDATE'
    );
    $query->execute(['hash' => hash('sha256', $token)]);
    $challenge = $query->fetch();
    if (!$challenge || $challenge['consumed_at'] !== null || $challenge['invalidated_at'] !== null
        || $challenge['verification_expires_at'] === null
        || strtotime((string)$challenge['verification_expires_at'] . ' UTC') <= time()) {
        $pdo->rollBack();
        error_response(422, 'reset_token_invalid', 'Token reset tidak valid atau sudah kedaluwarsa.');
    }

    $update = $pdo->prepare('UPDATE users SET password_hash=:password WHERE id=:id');
    $update->execute(['password' => password_hash($password, PASSWORD_DEFAULT), 'id' => $challenge['user_id']]);
    $pdo->prepare('UPDATE password_reset_otps SET consumed_at=UTC_TIMESTAMP() WHERE id=:id')
        ->execute(['id' => $challenge['id']]);
    $pdo->prepare('DELETE FROM api_tokens WHERE user_id=:id')->execute(['id' => $challenge['user_id']]);
    $pdo->commit();
    success_response(['message' => 'Password berhasil diperbarui.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
