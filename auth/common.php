<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../api/response.php';
function public_user(array $r): array { return ['id'=>(int)$r['id'],'nama'=>$r['nama'],'email'=>$r['email'],'status_pengguna'=>$r['status_pengguna'],'foto_profil'=>$r['foto_profil']]; }
function issue_token(PDO $pdo, int $uid): array { $token=bin2hex(random_bytes(32));$hours=max(1,min(2160,(int)(getenv('APP_TOKEN_TTL_HOURS')?:168)));$exp=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->modify("+{$hours} hours");$s=$pdo->prepare('INSERT INTO api_tokens(user_id,token_hash,expires_at) VALUES(:u,:h,:e)');$s->execute(['u'=>$uid,'h'=>hash('sha256',$token),'e'=>$exp->format('Y-m-d H:i:s')]);return ['token'=>$token,'token_type'=>'Bearer','expires_at'=>$exp->format(DateTimeInterface::ATOM)]; }
function validate_password_input(string $password, bool $registration): ?string { $length=strlen($password);if($length===0||$length>72)return 'Password harus memiliki panjang 1 sampai 72 byte.';if($registration&&$length<8)return 'Password minimal 8 byte.';return null; }
function validate_profile_photo(mixed $value): bool { if($value===null)return true;if(!is_string($value)||strlen($value)>2048)return false;$parts=parse_url($value);return is_array($parts)&&strtolower($parts['scheme']??'')==='https'&&isset($parts['host'])&&filter_var($value,FILTER_VALIDATE_URL)!==false; }
