<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';

$user = authenticated_user();
$pdo = database_connection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$id = isset($_GET['resource_id']) ? (int) $_GET['resource_id'] : null;
$columns = 'id,nama_jadwal,hari,jam_mulai,jam_selesai,pengingat_aktif,pengingat_menit,created_at,updated_at';
$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

if ($method === 'GET') {
    if ($id !== null) {
        $stmt = $pdo->prepare("SELECT $columns FROM jadwal WHERE id=:id AND user_id=:user_id");
        $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
        $row = $stmt->fetch();
        if (!$row) error_response(404, 'not_found', 'Jadwal tidak ditemukan.');
        success_response(['jadwal' => $row]);
    }
    $day = $_GET['hari'] ?? null;
    if ($day !== null && !in_array($day, $days, true)) error_response(422, 'validation_error', 'Hari tidak valid.');
    $sql = "SELECT $columns FROM jadwal WHERE user_id=:user_id";
    $params = ['user_id' => $user['id']];
    if ($day !== null) { $sql .= ' AND hari=:hari'; $params['hari'] = $day; }
    $sql .= ' ORDER BY FIELD(hari,\'Senin\',\'Selasa\',\'Rabu\',\'Kamis\',\'Jumat\',\'Sabtu\',\'Minggu\'),jam_mulai,id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    success_response(['jadwal' => $stmt->fetchAll()]);
}

if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) error_response(405, 'method_not_allowed', 'Metode tidak didukung.');
if ($method === 'DELETE') {
    if ($id === null) error_response(400, 'id_required', 'ID jadwal diperlukan.');
    $stmt = $pdo->prepare('DELETE FROM jadwal WHERE id=:id AND user_id=:user_id');
    $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
    if ($stmt->rowCount() === 0) error_response(404, 'not_found', 'Jadwal tidak ditemukan.');
    success_response(['message' => 'Jadwal dihapus.']);
}

$input = request_json();
$allowed = ['nama_jadwal', 'hari', 'jam_mulai', 'jam_selesai', 'pengingat_aktif', 'pengingat_menit'];
foreach (array_keys($input) as $key) if (!in_array($key, $allowed, true)) error_response(422, 'validation_error', 'Field tidak didukung.', [$key => 'Field ini tidak dapat diubah.']);
$values = [];
if (array_key_exists('nama_jadwal', $input)) {
    if (!is_string($input['nama_jadwal']) || trim($input['nama_jadwal']) === '' || mb_strlen(trim($input['nama_jadwal'])) > 150) error_response(422, 'validation_error', 'Periksa input.', ['nama_jadwal' => 'Nama wajib dan maksimal 150 karakter.']);
    $values['nama_jadwal'] = trim($input['nama_jadwal']);
}
if (array_key_exists('hari', $input)) {
    if (!is_string($input['hari']) || !in_array($input['hari'], $days, true)) error_response(422, 'validation_error', 'Periksa input.', ['hari' => 'Hari tidak valid.']);
    $values['hari'] = $input['hari'];
}
foreach (['jam_mulai', 'jam_selesai'] as $field) {
    if (array_key_exists($field, $input)) {
        $time = $input[$field];
        if ($field === 'jam_mulai' && $time === null) error_response(422, 'validation_error', 'Periksa input.', [$field => 'Jam mulai wajib diisi.']);
        if ($time !== null && (!is_string($time) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $time))) error_response(422, 'validation_error', 'Periksa input.', [$field => 'Gunakan format HH:MM.']);
        $values[$field] = $time;
    }
}
if (array_key_exists('pengingat_aktif', $input)) {
    if (!in_array($input['pengingat_aktif'], [true, false, 0, 1, '0', '1'], true)) error_response(422, 'validation_error', 'Periksa input.', ['pengingat_aktif' => 'Nilai harus boolean.']);
    $values['pengingat_aktif'] = (int) filter_var($input['pengingat_aktif'], FILTER_VALIDATE_BOOLEAN);
}
if (array_key_exists('pengingat_menit', $input)) {
    $minutes = filter_var($input['pengingat_menit'], FILTER_VALIDATE_INT);
    if ($minutes === false || $minutes < 0 || $minutes > 1440) error_response(422, 'validation_error', 'Periksa input.', ['pengingat_menit' => 'Gunakan nilai 0 sampai 1440 menit.']);
    $values['pengingat_menit'] = $minutes;
}
if ($method === 'POST') {
    foreach (['nama_jadwal', 'hari', 'jam_mulai'] as $required) if (!isset($values[$required])) error_response(422, 'validation_error', 'Periksa input.', [$required => 'Field wajib diisi.']);
    $values += ['jam_selesai' => null, 'pengingat_aktif' => 0, 'pengingat_menit' => 10];
    $stmt = $pdo->prepare('INSERT INTO jadwal(user_id,nama_jadwal,hari,jam_mulai,jam_selesai,pengingat_aktif,pengingat_menit) VALUES(:user_id,:nama_jadwal,:hari,:jam_mulai,:jam_selesai,:pengingat_aktif,:pengingat_menit)');
    $stmt->execute(['user_id' => $user['id']] + $values);
    $id = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare("SELECT $columns FROM jadwal WHERE id=:id AND user_id=:user_id");
    $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
    success_response(['jadwal' => $stmt->fetch()], 201);
}
if ($id === null || !$values) error_response(422, 'validation_error', 'Tidak ada perubahan yang dikirim.');
$sets = [];
$params = ['id' => $id, 'user_id' => $user['id']];
foreach ($values as $field => $value) { $sets[] = "$field=:$field"; $params[$field] = $value; }
$stmt = $pdo->prepare('UPDATE jadwal SET '.implode(',', $sets).' WHERE id=:id AND user_id=:user_id');
$stmt->execute($params);
$stmt = $pdo->prepare("SELECT $columns FROM jadwal WHERE id=:id AND user_id=:user_id");
$stmt->execute(['id' => $id, 'user_id' => $user['id']]);
$row = $stmt->fetch();
if (!$row) error_response(404, 'not_found', 'Jadwal tidak ditemukan.');
success_response(['jadwal' => $row]);
