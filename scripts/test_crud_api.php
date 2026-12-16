<?php
declare(strict_types=1);

/** Integration smoke test for the local Planify CRUD API. Credentials and tokens are never printed. */
$baseUrl = 'http://127.0.0.1/planify_api';
$created = ['catatan' => null, 'kegiatan' => null, 'jadwal' => null];
$tokenA = null;

function api_call(string $method, string $path, ?array $payload = null, ?string $token = null): array
{
    global $baseUrl;
    $headers = "Accept: application/json\r\nContent-Type: application/json\r\n";
    if ($token !== null) $headers .= "Authorization: Bearer $token\r\n";
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => $headers,
        'content' => $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR),
        'ignore_errors' => true,
        'timeout' => 5,
    ]]);
    $body = @file_get_contents($baseUrl . $path, false, $context);
    $statusLine = $http_response_header[0] ?? '';
    if ($body === false || !preg_match('/\s(\d{3})\s/', $statusLine, $match)) {
        throw new RuntimeException('No HTTP response from local API.');
    }
    return [(int) $match[1], json_decode($body, true, 512, JSON_THROW_ON_ERROR)];
}

function expect_status(array $response, int $expected, string $case): void
{
    if ($response[0] !== $expected) throw new RuntimeException("$case expected HTTP $expected, received {$response[0]}.");
}

try {
    $emailA = 'crud-' . bin2hex(random_bytes(8)) . '@example.com';
    $passwordA = 'Test-' . bin2hex(random_bytes(12));
    [$status, $body] = api_call('POST', '/api/auth/register', [
        'nama' => 'Planify CRUD Test A',
        'email' => $emailA,
        'password' => $passwordA,
    ]);
    expect_status([$status, $body], 201, 'register A');
    $tokenA = $body['data']['token'] ?? null;
    if (!is_string($tokenA) || $tokenA === '') throw new RuntimeException('register A token missing.');

    $emailB = 'crud-' . bin2hex(random_bytes(8)) . '@example.com';
    [$status, $body] = api_call('POST', '/api/auth/register', [
        'nama' => 'Planify CRUD Test B',
        'email' => $emailB,
        'password' => 'Test-' . bin2hex(random_bytes(12)),
    ]);
    expect_status([$status, $body], 201, 'register B');
    $tokenB = $body['data']['token'] ?? null;
    if (!is_string($tokenB) || $tokenB === '') throw new RuntimeException('register B token missing.');

    expect_status(api_call('GET', '/api/catatan'), 401, 'unauthenticated notes');
    [$status, $body] = api_call('POST', '/api/catatan', [
        'judul' => 'CRUD test note',
        'isi' => 'Temporary integration content',
        'kategori' => 'Tugas',
        'warna' => '#3B82F6',
        'penting' => true,
    ], $tokenA);
    expect_status([$status, $body], 201, 'create note');
    $created['catatan'] = $body['data']['catatan']['id'] ?? null;
    $noteId = (int) $created['catatan'];
    [$status, $body] = api_call('GET', '/api/catatan', null, $tokenA);
    expect_status([$status, $body], 200, 'list notes');
    if (!in_array($noteId, array_map(static fn(array $row): int => (int) $row['id'], $body['data']['catatan'] ?? []), true)) throw new RuntimeException('created note missing from owner list.');
    [$status, $body] = api_call('PUT', "/api/catatan/$noteId", ['judul' => 'CRUD updated note'], $tokenA);
    expect_status([$status, $body], 200, 'update note');
    if (($body['data']['catatan']['judul'] ?? '') !== 'CRUD updated note') throw new RuntimeException('note update value mismatch.');
    expect_status(api_call('GET', "/api/catatan/$noteId", null, $tokenB), 404, 'cross-user note read');
    expect_status(api_call('DELETE', "/api/catatan/$noteId", null, $tokenA), 200, 'delete note');
    $created['catatan'] = null;

    $today = date('Y-m-d');
    [$status, $body] = api_call('POST', '/api/kegiatan', [
        'judul' => 'CRUD test activity', 'deskripsi' => 'Temporary integration content',
        'tanggal' => $today, 'waktu' => '10:15', 'kategori' => 'Tugas',
        'prioritas' => 'Sedang', 'status' => 'Pending',
    ], $tokenA);
    expect_status([$status, $body], 201, 'create activity');
    $created['kegiatan'] = (int) ($body['data']['kegiatan']['id'] ?? 0);
    $activityId = $created['kegiatan'];
    [$status, $body] = api_call('PUT', "/api/kegiatan/$activityId", ['status' => 'Selesai'], $tokenA);
    expect_status([$status, $body], 200, 'update activity status');
    if (($body['data']['kegiatan']['status'] ?? '') !== 'Selesai') throw new RuntimeException('activity status mismatch.');
    expect_status(api_call('GET', "/api/kegiatan/$activityId", null, $tokenB), 404, 'cross-user activity read');
    expect_status(api_call('DELETE', "/api/kegiatan/$activityId", null, $tokenA), 200, 'delete activity');
    $created['kegiatan'] = null;

    [$status, $body] = api_call('POST', '/api/jadwal', [
        'nama_jadwal' => 'CRUD test schedule', 'hari' => 'Rabu',
        'jam_mulai' => '10:15', 'jam_selesai' => '11:00',
        'pengingat_aktif' => true, 'pengingat_menit' => 10,
    ], $tokenA);
    expect_status([$status, $body], 201, 'create schedule');
    $created['jadwal'] = (int) ($body['data']['jadwal']['id'] ?? 0);
    $scheduleId = $created['jadwal'];
    [$status, $body] = api_call('PUT', "/api/jadwal/$scheduleId", ['jam_mulai' => '10:30'], $tokenA);
    expect_status([$status, $body], 200, 'update schedule');
    if (!str_starts_with((string) ($body['data']['jadwal']['jam_mulai'] ?? ''), '10:30')) throw new RuntimeException('schedule time mismatch.');
    expect_status(api_call('GET', "/api/jadwal/$scheduleId", null, $tokenB), 404, 'cross-user schedule read');
    expect_status(api_call('DELETE', "/api/jadwal/$scheduleId", null, $tokenA), 200, 'delete schedule');
    $created['jadwal'] = null;

    echo "PASS: 2 test registrations; unauthenticated access rejected; catatan, kegiatan, and jadwal CRUD; cross-user reads rejected.\n";
} catch (Throwable $error) {
    echo 'FAIL: ' . $error->getMessage() . PHP_EOL;
    exit(1);
} finally {
    if (is_string($tokenA)) {
        foreach ($created as $resource => $id) {
            if (is_int($id) && $id > 0) {
                try { api_call('DELETE', "/api/$resource/$id", null, $tokenA); } catch (Throwable) {}
            }
        }
    }
}
