<?php
declare(strict_types=1);
function json_response(int $status, array $body): never { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
function success_response(array $data, int $status = 200): never { json_response($status, ['data' => $data]); }
function error_response(int $status, string $code, string $message, array $fields = []): never { $e=['code'=>$code,'message'=>$message]; if($fields)$e['fields']=$fields; json_response($status,['error'=>$e]); }
function request_json(): array { $data=json_decode(file_get_contents('php://input') ?: '',true); if(!is_array($data)) error_response(400,'invalid_json','Body JSON tidak valid.'); return $data; }
