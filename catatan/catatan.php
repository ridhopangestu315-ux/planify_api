<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/bootstrap.php';
require_once __DIR__ . '/../middleware/auth.php';

$user = authenticated_user();
$pdo = database_connection();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$id = isset($_GET['resource_id']) ? (int) $_GET['resource_id'] : null;
$columns = 'id,judul,isi,kategori,warna,penting,created_at,updated_at';

if ($method === 'GET') {
    if ($id !== null) {
        $stmt = $pdo->prepare("SELECT $columns FROM catatan WHERE id=:id AND user_id=:user_id");
        $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
        $row = $stmt->fetch();
        if (!$row) error_response(404, 'not_found', 'Catatan tidak ditemukan.');
        success_response(['catatan' => $row]);
    }
    $stmt = $pdo->prepare("SELECT $columns FROM catatan WHERE user_id=:user_id ORDER BY updated_at DESC,id DESC");
    $stmt->execute(['user_id' => $user['id']]);
    success_response(['catatan' => $stmt->fetchAll()]);
}

if ($method !== 'POST' && $method !== 'PUT' && $method !== 'DELETE') {
    error_response(405, 'method_not_allowed', 'Metode tidak didukung.');
}
if ($method === 'DELETE') {
    if ($id === null) error_response(400, 'id_required', 'ID catatan diperlukan.');
    $stmt = $pdo->prepare('DELETE FROM catatan WHERE id=:id AND user_id=:user_id');
    $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
    if ($stmt->rowCount() === 0) error_response(404, 'not_found', 'Catatan tidak ditemukan.');
    success_response(['message' => 'Catatan dihapus.']);
}

$input = request_json();
$allowed = ['judul', 'isi', 'kategori', 'warna', 'penting'];
foreach (array_keys($input) as $key) {
    if (!in_array($key, $allowed, true)) error_response(422, 'validation_error', 'Field tidak didukung.', [$key => 'Field ini tidak dapat diubah.']);
}
$values = [];
if (array_key_exists('judul', $input)) {
    if (!is_string($input['judul']) || trim($input['judul']) === '' || mb_strlen(trim($input['judul'])) > 150) error_response(422, 'validation_error', 'Periksa input.', ['judul' => 'Judul wajib diisi dan maksimal 150 karakter.']);
    $values['judul'] = trim($input['judul']);
}
foreach (['isi' => 100000, 'kategori' => 50, 'warna' => 20] as $field => $limit) {
    if (array_key_exists($field, $input)) {
        $value = $input[$field];
        if ($value !== null && (!is_string($value) || mb_strlen($value) > $limit)) error_response(422, 'validation_error', 'Periksa input.', [$field => "Nilai maksimal $limit karakter."]);
        $values[$field] = $value;
    }
}
if (array_key_exists('penting', $input)) {
    if (!in_array($input['penting'], [true, false, 0, 1, '0', '1'], true)) error_response(422, 'validation_error', 'Periksa input.', ['penting' => 'Nilai harus boolean.']);
    $values['penting'] = (int) filter_var($input['penting'], FILTER_VALIDATE_BOOLEAN);
}
if ($method === 'POST') {
    if (!isset($values['judul'])) error_response(422, 'validation_error', 'Periksa input.', ['judul' => 'Judul wajib diisi.']);
    $values += ['isi' => null, 'kategori' => null, 'warna' => null, 'penting' => 0];
    $stmt = $pdo->prepare('INSERT INTO catatan(user_id,judul,isi,kategori,warna,penting) VALUES(:user_id,:judul,:isi,:kategori,:warna,:penting)');
    $stmt->execute(['user_id' => $user['id']] + $values);
    $id = (int) $pdo->lastInsertId();
    $stmt = $pdo->prepare("SELECT $columns FROM catatan WHERE id=:id AND user_id=:user_id");
    $stmt->execute(['id' => $id, 'user_id' => $user['id']]);
    success_response(['catatan' => $stmt->fetch()], 201);
}
if ($id === null || !$values) error_response(422, 'validation_error', 'Tidak ada perubahan yang dikirim.');
$sets = [];
$params = ['id' => $id, 'user_id' => $user['id']];
foreach ($values as $field => $value) { $sets[] = "$field=:$field"; $params[$field] = $value; }
$stmt = $pdo->prepare('UPDATE catatan SET '.implode(',', $sets).' WHERE id=:id AND user_id=:user_id');
$stmt->execute($params);
$stmt = $pdo->prepare("SELECT $columns FROM catatan WHERE id=:id AND user_id=:user_id");
$stmt->execute(['id' => $id, 'user_id' => $user['id']]);
$row = $stmt->fetch();
if (!$row) error_response(404, 'not_found', 'Catatan tidak ditemukan.');
success_response(['catatan' => $row]);
