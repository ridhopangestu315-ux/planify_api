<?php
declare(strict_types=1);

require_once __DIR__ . '/mail.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;

/** Mengirim email HTML beserta alternatif teks biasa. */
function send_planify_email(string $recipient, string $subject, string $htmlBody, string $textBody): bool
{
    if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
        return false;
    }

    $config = mail_config();
    if ($config['host'] === '' || $config['username'] === '' || $config['password'] === ''
        || $config['from_email'] === '' || $config['from_name'] === '' || $config['port'] !== 587
        || filter_var($config['from_email'], FILTER_VALIDATE_EMAIL) === false) {
        error_log('Planify email send failed: SMTP configuration unavailable.');
        return false;
    }

    $mailer = new PHPMailer(true);
    try {
        $mailer->isSMTP();
        $mailer->Host = $config['host'];
        $mailer->SMTPAuth = true;
        $mailer->Username = $config['username'];
        $mailer->Password = $config['password'];
        $mailer->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mailer->Port = 587;
        $mailer->Timeout = 10;
        $mailer->SMTPDebug = 0;
        $mailer->CharSet = PHPMailer::CHARSET_UTF8;
        $mailer->setFrom($config['from_email'], $config['from_name']);
        $mailer->addAddress($recipient);
        $mailer->isHTML(true);
        $mailer->Subject = $subject;
        $mailer->Body = $htmlBody;
        $mailer->AltBody = $textBody;

        return $mailer->send();
    } catch (Throwable) {
        // Jangan mencatat pesan exception karena dapat berisi detail SMTP atau data pesan.
        error_log('Planify email send failed.');
        return false;
    }
}