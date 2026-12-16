<?php
declare(strict_types=1); require_once __DIR__.'/../api/bootstrap.php'; require_once __DIR__.'/../middleware/auth.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='POST')error_response(405,'method_not_allowed','Gunakan POST.');$u=authenticated_user();$h=$_SERVER['HTTP_AUTHORIZATION']??'';preg_match('/^Bearer\s+([A-Za-z0-9._~-]+)$/i',trim($h),$m);$s=database_connection()->prepare('DELETE FROM api_tokens WHERE user_id=:u AND token_hash=:h');$s->execute(['u'=>$u['id'],'h'=>hash('sha256',$m[1])]);json_response(200,['message'=>'Sesi telah diakhiri.']);
