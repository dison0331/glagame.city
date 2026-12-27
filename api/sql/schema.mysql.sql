-- 雾港·纸月 — 用户表（MySQL 5.7+ / 8.0，宝塔面板可直接导入）
-- 说明：后端首次访问也会自动建表；此文件用于手动建库或上线前审计。
-- 表前缀默认 gc_，与 api/config.php 的 db.table_prefix 保持一致。

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `gc_users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `uuid` CHAR(36) NOT NULL COMMENT '用户 UUID，可作为登录账号',
  `username` VARCHAR(32) NOT NULL COMMENT '用户名（唯一、不区分大小写，可作为登录账号）',
  `email` VARCHAR(100) NULL COMMENT '邮箱（唯一、不区分大小写，可作为登录账号）',
  `password_hash` VARCHAR(255) NULL COMMENT 'password_hash 生成；OIDC 专用账号可为空',
  `display_name` VARCHAR(50) NOT NULL COMMENT '显示名称 / 昵称（允许重复）',
  `description` TEXT NULL COMMENT '个人描述',
  `role` VARCHAR(20) NOT NULL DEFAULT 'user' COMMENT 'user | super_admin',
  `status` VARCHAR(20) NOT NULL DEFAULT 'active' COMMENT 'active | disabled',
  `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `two_factor_method` VARCHAR(16) NOT NULL DEFAULT 'none' COMMENT 'none | totp | email',
  `totp_secret` VARCHAR(64) NULL COMMENT 'TOTP Base32 密钥',
  `totp_last_step` BIGINT NULL COMMENT '最近一次通过的 TOTP 时间步（防重放）',
  `last_login_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_gc_users_uuid` (`uuid`),
  UNIQUE KEY `uniq_gc_users_username` (`username`),
  UNIQUE KEY `uniq_gc_users_email` (`email`),
  KEY `idx_gc_users_role` (`role`),
  KEY `idx_gc_users_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 外部身份关联表（预留：OpenID Connect / halo-plugin-oidc-server）
-- 说明：第三方身份以 (provider, issuer, subject) 唯一标识，不按用户名或邮箱识别身份。
CREATE TABLE IF NOT EXISTS `gc_user_identities` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `provider` VARCHAR(32) NOT NULL COMMENT '例如 oidc',
  `issuer` VARCHAR(255) NOT NULL COMMENT 'OIDC issuer，例如 https://halo.example.com/oidc',
  `subject` VARCHAR(255) NOT NULL COMMENT 'OIDC sub',
  `email` VARCHAR(100) NULL COMMENT '授权时返回的邮箱（仅记录）',
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_gc_user_identities_subject` (`provider`, `issuer`, `subject`),
  KEY `idx_gc_user_identities_user` (`user_id`),
  CONSTRAINT `fk_gc_user_identities_user` FOREIGN KEY (`user_id`) REFERENCES `gc_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 邮箱验证码（注册 / 登录二次验证）
CREATE TABLE IF NOT EXISTS `gc_email_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `email` VARCHAR(100) NOT NULL,
  `purpose` VARCHAR(32) NOT NULL COMMENT 'register | login_2fa',
  `code_hash` VARCHAR(255) NOT NULL COMMENT 'password_hash 后的验证码',
  `ip` VARCHAR(45) NOT NULL,
  `attempts` INT NOT NULL DEFAULT 0,
  `expires_at` DATETIME NOT NULL,
  `used_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_gc_email_codes_email` (`email`, `purpose`),
  KEY `idx_gc_email_codes_ip` (`ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 登录设备（设备 Cookie 存 sha256；通过 2FA 的设备信任标记）
CREATE TABLE IF NOT EXISTS `gc_login_devices` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `device_hash` CHAR(64) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `user_agent` VARCHAR(255) NULL,
  `ip` VARCHAR(45) NULL,
  `two_factor_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL,
  `last_seen_at` DATETIME NOT NULL,
  `last_login_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_gc_login_devices_hash` (`user_id`, `device_hash`),
  KEY `idx_gc_login_devices_user` (`user_id`),
  CONSTRAINT `fk_gc_login_devices_user` FOREIGN KEY (`user_id`) REFERENCES `gc_users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 用户登录会话（可撤销）
CREATE TABLE IF NOT EXISTS `gc_user_sessions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `device_id` BIGINT UNSIGNED NULL,
  `session_hash` CHAR(64) NOT NULL,
  `ip` VARCHAR(45) NULL,
  `user_agent` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL,
  `last_seen_at` DATETIME NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `revoked_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_gc_user_sessions_hash` (`session_hash`),
  KEY `idx_gc_user_sessions_user` (`user_id`),
  KEY `idx_gc_user_sessions_device` (`device_id`),
  CONSTRAINT `fk_gc_user_sessions_user` FOREIGN KEY (`user_id`) REFERENCES `gc_users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_gc_user_sessions_device` FOREIGN KEY (`device_id`) REFERENCES `gc_login_devices` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- IP 黑名单 / 临时黑名单
CREATE TABLE IF NOT EXISTS `gc_ip_blocks` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip` VARCHAR(45) NOT NULL,
  `type` VARCHAR(16) NOT NULL COMMENT 'blacklist | temp',
  `reason` VARCHAR(255) NULL,
  `expires_at` DATETIME NULL,
  `created_by` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_gc_ip_blocks_ip` (`ip`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 风控事件日志
CREATE TABLE IF NOT EXISTS `gc_risk_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip` VARCHAR(45) NULL,
  `event` VARCHAR(64) NOT NULL,
  `detail` TEXT NULL,
  `user_id` BIGINT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_gc_risk_logs_ip` (`ip`, `created_at`),
  KEY `idx_gc_risk_logs_event` (`event`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
