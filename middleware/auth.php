<?php
declare(strict_types=1);
require_once __DIR__.'/../config/database.php'; require_once __DIR__.'/../api/response.php';
function authenticated_user(): array { $h=$_SERVER['HTTP_AUTHORIZATION']??''; if(!preg_match('/^Bearer\s+([A-Za-z0-9._~-]+)$/i',trim($h),$m)) error_response(401,'unauthorized','Bearer token diperlukan.'); $s=database_connection()->prepare('SELECT u.id,u.nama,u.email,u.status_pengguna,u.foto_profil FROM api_tokens t JOIN users u ON u.id=t.user_id WHERE t.token_hash=:hash AND t.expires_at>UTC_TIMESTAMP() LIMIT 1'); $s->execute(['hash'=>hash('sha256',$m[1])]); $u=$s->fetch(); if(!$u)error_response(401,'unauthorized','Token tidak valid atau kedaluwarsa.'); return $u; }
