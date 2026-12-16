<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/bootstrap.php';
require_once __DIR__ . '/common.php';

function otp_secret(string $name): string
{
    $value = getenv($name);
    if (!is_string($value) || strlen($value) < 32) {
        error_response(503, 'otp_not_configured', 'Pemulihan password belum dikonfigurasi.');
    }
    return $value;
}

function otp_local_response_enabled(): bool
{
    return (getenv('APP_ENV') ?: 'production') === 'local'
        && filter_var(getenv('APP_LOCAL_OTP_RESPONSE') ?: 'false', FILTER_VALIDATE_BOOLEAN);
}

function otp_hash(string $nonce, string $otp): string
{
    return hash_hmac('sha256', $nonce . ':' . $otp, otp_secret('APP_OTP_HMAC_KEY'));
}

function rate_subject(string $value): string
{
    return hash_hmac('sha256', strtolower(trim($value)), otp_secret('APP_RATE_LIMIT_HMAC_KEY'));
}

function increment_rate_limit(PDO $pdo, string $type, string $subject, int $windowSeconds): int
{
    $hash = rate_subject($subject);
    $pdo->prepare(
        'INSERT INTO api_rate_limits(limit_type,subject_hmac,window_started_at,request_count,last_request_at)
         VALUES(:type,:subject,UTC_TIMESTAMP(),1,UTC_TIMESTAMP())
         ON DUPLICATE KEY UPDATE
         request_count=IF(window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ' . $windowSeconds . ' SECOND),1,request_count+1),
         window_started_at=IF(window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ' . $windowSeconds . ' SECOND),UTC_TIMESTAMP(),window_started_at),
         last_request_at=UTC_TIMESTAMP()'
    )->execute(['type' => $type, 'subject' => $hash]);
    $q = $pdo->prepare('SELECT request_count FROM api_rate_limits WHERE limit_type=:type AND subject_hmac=:subject');
    $q->execute(['type' => $type, 'subject' => $hash]);
    return (int)$q->fetchColumn();
}

function require_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        error_response(405, 'method_not_allowed', 'Gunakan POST.');
    }
}

function valid_email_input(array $input): string
{
    $email = strtolower(trim(is_string($input['email'] ?? null) ? $input['email'] : ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        error_response(422, 'validation_error', 'Email tidak valid.', ['email' => 'Masukkan email yang valid.']);
    }
    return $email;
}
