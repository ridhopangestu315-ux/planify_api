-- DRAFT SAJA. Tinjau dan setujui sebelum dijalankan.
-- Rahasia HMAC dibaca aplikasi dari environment; jangan simpan di database.

CREATE TABLE `password_reset_otps` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  -- Nonce acak mengikat hash OTP ke satu challenge.
  `otp_nonce` char(32) COLLATE utf8mb4_unicode_ci NOT NULL,
  `otp_hmac` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `otp_expires_at` datetime NOT NULL,
  `attempts` tinyint unsigned NOT NULL DEFAULT 0,
  `locked_at` datetime DEFAULT NULL,
  `verification_token_hash` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `verification_expires_at` datetime DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `consumed_at` datetime DEFAULT NULL,
  `invalidated_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_password_reset_verification_hash` (`verification_token_hash`),
  KEY `idx_password_reset_user_active` (`user_id`,`consumed_at`,`invalidated_at`,`otp_expires_at`),
  KEY `idx_password_reset_otp_expiry` (`otp_expires_at`),
  CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `api_rate_limits` (
  -- Satu baris per identitas dan jenis batas: IP per jam atau akun per 15 menit.
  `limit_type` enum('ip_hour','account_15m') COLLATE utf8mb4_unicode_ci NOT NULL,
  -- HMAC IP atau HMAC email; nilai asli tidak disimpan.
  `subject_hmac` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `window_started_at` datetime NOT NULL,
  `request_count` smallint unsigned NOT NULL DEFAULT 0,
  -- Dipakai untuk cooldown resend akun 60 detik.
  `last_request_at` datetime NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`limit_type`,`subject_hmac`),
  KEY `idx_api_rate_limits_cleanup` (`updated_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
