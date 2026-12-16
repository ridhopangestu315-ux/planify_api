# Rancangan OTP Reset Password Planify

Status: rancangan saja. Draft SQL belum dijalankan dan endpoint OTP masih nonaktif.

## Dua tabel

### `password_reset_otps`

- `id`: ID challenge.
- `user_id`: pemilik akun; terkait ke `users` dengan FK cascade.
- `otp_nonce`: nilai acak non-secret untuk mengikat HMAC ke challenge ini.
- `otp_hmac`: HMAC-SHA256 OTP; OTP asli tidak disimpan.
- `otp_expires_at`: batas waktu OTP, 5 menit.
- `attempts`, `locked_at`: menghentikan tebakan setelah 5 percobaan.
- `verification_token_hash`, `verification_expires_at`: hash token reset sementara dan expiry terpisah, 10 menit.
- `verified_at`, `consumed_at`, `invalidated_at`: menandai challenge diverifikasi, sudah dipakai, atau diganti OTP baru.
- `created_at`: waktu challenge dibuat.

### `api_rate_limits`

- `limit_type`: `ip_hour` atau `account_15m`.
- `subject_hmac`: HMAC IP atau email ternormalisasi; nilai IP/email asli tidak disimpan.
- `window_started_at`, `request_count`: window dan jumlah request pada window tersebut.
- `last_request_at`: waktu request akun terakhir untuk cooldown 60 detik.
- `updated_at`: membantu pembersihan baris lama.
- Primary key gabungan (`limit_type`, `subject_hmac`) memastikan hanya ada satu penghitung per identitas dan jenis batas.

Aplikasi memakai dua rahasia environment yang terpisah: satu untuk HMAC OTP, satu untuk HMAC identitas rate limit. Gunakan `hash_hmac('sha256', ...)`; bandingkan hash dengan `hash_equals()`. OTP enam digit dibuat dengan `random_int(0, 999999)` lalu dipad menjadi enam karakter. Token verifikasi dibuat acak, dikirim hanya setelah OTP valid, dan yang tersimpan di tabel adalah SHA-256 hash-nya.

## Alur request OTP

1. Normalisasi email (trim dan lowercase), ambil IP dari koneksi langsung, lalu hitung HMAC keduanya.
2. Mulai transaksi. Buat penghitung jika belum ada, lalu kunci dua baris dengan `SELECT ... FOR UPDATE` dalam urutan tetap: IP kemudian akun.
3. Periksa batas IP 10 per jam, akun 3 per 15 menit, dan cooldown akun 60 detik. Window memakai waktu UTC.
4. Jika diizinkan dan akun ada, batalkan challenge lama lalu buat OTP/HMAC baru dengan expiry 5 menit. Jika akun tidak ada, jangan buat challenge.
5. Simpan kenaikan counter dan perubahan challenge dalam transaksi, lalu commit.
6. Kirim email setelah commit agar transaksi tidak menahan lock saat menunggu SMTP. Untuk email terdaftar maupun tidak, kirim status dan respons JSON generik yang sama. Request email tak terdaftar tetap memakai counter akun HMAC dan IP.

Jangan percaya `X-Forwarded-For` dari sembarang klien. Gunakan IP koneksi langsung, kecuali request datang dari proxy yang secara eksplisit dipercaya dan dikonfigurasi.

## Alur verifikasi OTP

1. Cari challenge terbaru yang aktif dan kunci barisnya dengan `SELECT ... FOR UPDATE`.
2. Tolak jika kedaluwarsa, dibatalkan, terkunci, sudah diverifikasi, atau sudah dipakai.
3. Jika salah, tambah `attempts`; pada percobaan kelima isi `locked_at`.
4. Jika benar, simpan `verified_at`, hash token verifikasi, dan waktu expiry 10 menit dalam transaksi. Kembalikan token mentah sekali kepada pemohon; jangan log atau menyimpannya.

## Alur reset password

1. Hash token yang dikirim klien, cari challenge aktif dan kunci barisnya.
2. Pastikan sudah diverifikasi, belum kedaluwarsa, dan belum dikonsumsi.
3. Dalam satu transaksi: update `users.password_hash` dengan `password_hash()`, isi `consumed_at`, lalu hapus seluruh `api_tokens` untuk `user_id` itu.
4. Commit bersama. Jika salah satu langkah gagal, rollback sehingga password, challenge, dan sesi tetap konsisten. Token verifikasi yang telah dikonsumsi tidak dapat dipakai lagi.

## Cara menjaga batas saat request bersamaan

- Primary key penghitung membuat dua request untuk identitas yang sama bertemu pada baris yang sama.
- Gunakan transaksi dan kunci baris penghitung IP lalu akun. Periksa dan naikkan counter sebelum commit. Dengan begitu request bersamaan tidak bisa sama-sama memakai slot terakhir.
- Verifikasi dan reset mengunci baris challenge yang sama. Hanya request pertama yang dapat mengubah status challenge; request berikutnya melihat status terbaru dan ditolak.
- Resend menginvalidasi challenge lama di transaksi yang sama dengan membuat challenge baru.
- Bila transaksi database gagal, rollback seluruh perubahan transaksi tersebut. Jangan mengirim email sebelum transaksi penerbitan OTP berhasil commit.

## Contoh hasil batas

- IP sudah mencapai 10 request dalam window jam berjalan: request berikutnya ditolak.
- Akun sudah mencapai 3 request dalam window 15 menit: request berikutnya ditolak.
- Resend kurang dari 60 detik sejak request akun terakhir: ditolak, walaupun window 15 menit baru berganti.
- Dua request OTP bersamaan: lock counter membuatnya diproses bergiliran; batas tidak terlewati.
- Dua verifikasi OTP bersamaan: hanya satu yang dapat menandai challenge berhasil.
- OTP lama setelah resend: ditolak karena challenge lama memiliki `invalidated_at`.
- Token verifikasi dipakai dua kali: reset pertama mengisi `consumed_at`; penggunaan berikutnya ditolak.
- Email tak terdaftar: counter tetap bertambah dan respons sama; tidak ada OTP/email.
- Database gagal di tengah transaksi: perubahan dibatalkan. Jika SMTP gagal setelah commit, tandai challenge baru dibatalkan pada transaksi singkat dan tetap pertahankan counter agar resend tetap dibatasi.

Rate limit memakai fixed window UTC. Baris lama dapat dibersihkan berkala setelah window berakhir; challenge kedaluwarsa dapat dibersihkan setelah masa retensi, misalnya 24 jam. Pembersihan harus terbatas dan tidak menghapus baris yang masih aktif.

Draft menggunakan InnoDB, indeks, ENUM, composite primary key, dan FK yang sesuai dengan MySQL Laragon. Tidak ada tabel ketiga, perubahan endpoint, atau perubahan database pada tahap rancangan ini.
