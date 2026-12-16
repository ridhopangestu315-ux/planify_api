<?php
declare(strict_types=1); require_once __DIR__.'/../api/bootstrap.php'; require_once __DIR__.'/../middleware/auth.php';
if(($_SERVER['REQUEST_METHOD']??'')!=='GET')error_response(405,'method_not_allowed','Gunakan GET.');success_response(['user'=>authenticated_user()]);
