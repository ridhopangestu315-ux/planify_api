<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';

$user = authenticated_user();
$pdo = database_connection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$id = isset($_GET['resource_id']) ? (int) $_GET['resource_id'] : null;
$columns = 'id,judul,deskripsi,tanggal,waktu,kategori,prioritas,status,created_at,updated_at';

if ($method === 'GET') {
    if ($id !== null) {
        $stmt = $pdo->prepare("SELECT $columns FROM kegiatan WHERE id=:id AND user_id=:user_id");
        $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
        $row = $stmt->fetch();
        if (!$row) error_response(404, 'not_found', 'Kegiatan tidak ditemukan.');
        success_response(['kegiatan' => $row]);
    }
    $stmt = $pdo->prepare("SELECT $columns FROM kegiatan WHERE user_id=:user_id ORDER BY tanggal,waktu,id");
    $stmt->execute(['user_id' => $user['id']]);
    success_response(['kegiatan' => $stmt->fetchAll()]);
}

if (!in_array($method, ['POST', 'PUT', 'DELETE'], true)) error_response(405, 'method_not_allowed', 'Metode tidak didukung.');
if ($method === 'DELETE') {
    if ($id === null) error_response(400, 'id_required', 'ID kegiatan diperlukan.');
    $stmt = $pdo->prepare('DELETE FROM kegiatan WHERE id=:id AND user_id=:user_id');
    $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
    if ($stmt->rowCount() === 0) error_response(404, 'not_found', 'Kegiatan tidak ditemukan.');
    success_response(['message' => 'Kegiatan dihapus.']);
}

$input = request_json();
$allowed = ['judul', 'deskripsi', 'tanggal', 'waktu', 'kategori', 'prioritas', 'status'];
foreach (array_keys($input) as $key) if (!in_array($key, $allowed, true)) error_response(422, 'validation_error', 'Field tidak didukung.', [$key => 'Field ini tidak dapat diubah.']);
$values = [];
if (array_key_exists('judul', $input)) {
    if (!is_string($input['judul']) || trim($input['judul']) === '' || mb_strlen(trim($input['judul'])) > 150) error_response(422, 'validation_error', 'Periksa input.', ['judul' => 'Judul wajib diisi dan maksimal 150 karakter.']);
    $values['judul'] = trim($input['judul']);
}
if (array_key_exists('tanggal', $input)) {
    $date = is_string($input['tanggal']) ? DateTimeImmutable::createFromFormat('!Y-m-d', $input['tanggal']) : false;
    if (!$date || $date->format('Y-m-d') !== $input['tanggal']) error_response(422, 'validation_error', 'Periksa input.', ['tanggal' => 'Gunakan format YYYY-MM-DD.']);
    $values['tanggal'] = $input['tanggal'];
}
foreach (['deskripsi' => 100000, 'kategori' => 50] as $field => $limit) {
    if (array_key_exists($field, $input)) {
        $value = $input[$field];
        if ($value !== null && (!is_string($value) || mb_strlen($value) > $limit)) error_response(422, 'validation_error', 'Periksa input.', [$field => "Nilai maksimal $limit karakter."]);
        $values[$field] = $value;
    }
}
if (array_key_exists('waktu', $input)) {
    $time = $input['waktu'];
    if ($time !== null && (!is_string($time) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $time))) error_response(422, 'validation_error', 'Periksa input.', ['waktu' => 'Gunakan format HH:MM.']);
    $values['waktu'] = $time;
}
foreach (['prioritas' => ['Rendah', 'Sedang', 'Tinggi'], 'status' => ['Pending', 'Selesai']] as $field => $choices) {
    if (array_key_exists($field, $input)) {
        if (!in_array($input[$field], $choices, true)) error_response(422, 'validation_error', 'Periksa input.', [$field => 'Pilihan tidak valid.']);
        $values[$field] = $input[$field];
    }
}
if ($method === 'POST') {
    if (!isset($values['judul']) || !isset($values['tanggal'])) error_response(422, 'validation_error', 'Periksa input.', ['judul' => 'Judul dan tanggal wajib diisi.']);
    $values += ['deskripsi' => null, 'waktu' => null, 'kategori' => null, 'prioritas' => 'Sedang', 'status' => 'Pending'];
    $stmt = $pdo->prepare('INSERT INTO kegiatan(user_id,judul,deskripsi,tanggal,waktu,kategori,prioritas,status) VALUES(:user_id,:judul,:deskripsi,:tanggal,:waktu,:kategori,:prioritas,:status)');
    $stmt->execute(['user_id' => $user['id']] + $values);
    $id = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare("SELECT $columns FROM kegiatan WHERE id=:id AND user_id=:user_id");
    $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
    success_response(['kegiatan' => $stmt->fetch()], 201);
}
if ($id === null || !$values) error_response(422, 'validation_error', 'Tidak ada perubahan yang dikirim.');
$sets = [];
$params = ['id' => $id, 'user_id' => $user['id']];
foreach ($values as $field => $value) { $sets[] = "$field=:$field"; $params[$field] = $value; }
$stmt = $pdo->prepare('UPDATE kegiatan SET '.implode(',', $sets).' WHERE id=:id AND user_id=:user_id');
$stmt->execute($params);
$stmt = $pdo->prepare("SELECT $columns FROM kegiatan WHERE id=:id AND user_id=:user_id");
$stmt->execute(['id' => $id, 'user_id' => $user['id']]);
$row = $stmt->fetch();
if (!$row) error_response(404, 'not_found', 'Kegiatan tidak ditemukan.');
success_response(['kegiatan' => $row]);
