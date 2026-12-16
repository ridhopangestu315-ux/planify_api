<?php
declare(strict_types=1);
require_once __DIR__ . '/environment.php';
function mail_config(): array
{
    return ['host'=>getenv('SMTP_HOST') ?: 'smtp-relay.brevo.com','port'=>(int)(getenv('SMTP_PORT') ?: 587),'username'=>getenv('SMTP_USERNAME') ?: '','password'=>getenv('SMTP_PASSWORD') ?: '','from_email'=>getenv('SMTP_FROM_EMAIL') ?: '','from_name'=>getenv('SMTP_FROM_NAME') ?: 'Planify'];
}
