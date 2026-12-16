<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../config/email_sender.php';

$recipient = trim((string) readline('Alamat email tujuan untuk tes: '));
if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Alamat email tidak valid.\n");
    exit(2);
}

$html = '<p>Pengujian pengiriman email Planify berhasil.</p>';
$text = 'Pengujian pengiriman email Planify berhasil.';
if (send_planify_email($recipient, 'Tes SMTP Planify', $html, $text)) {
    fwrite(STDOUT, "Email tes terkirim.\n");
    exit(0);
}

fwrite(STDERR, "Email tes gagal dikirim. Periksa konfigurasi lokal dan log server tanpa membagikan rahasia.\n");
exit(1);