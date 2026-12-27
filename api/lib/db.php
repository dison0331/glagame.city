<?php
/**
 * SQL 数据层：PDO 连接 + 自动建表（MySQL / SQLite）
 * 兼容 PHP 7.4+
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

function gc_table(string $name): string
{
    $config = gc_config();
    $prefix = (string)($config['db']['table_prefix'] ?? 'gc_');
    // 表名仅由内部常量传入，这里再做一次白名单过滤
    if (!preg_match('/^[a-z_][a-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('Invalid table name');
    }
    return $prefix . $name;
}

/**
 * 获取 PDO 单例（首次调用时自动建表）
 */
function gc_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = gc_config()['db'];
    $driver = strtolower((string)($config['driver'] ?? 'sqlite'));

    if ($driver === 'sqlite') {
        $path = (string)($config['sqlite_path'] ?? (dirname(__DIR__) . '/storage/users.sqlite'));
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
    } elseif ($driver === 'mysql') {
        $m = $config['mysql'];
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            (string)$m['host'],
            (string)$m['port'],
            (string)$m['database'],
            (string)$m['charset']
        );
        $pdo = new PDO($dsn, (string)$m['username'], (string)$m['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    } else {
        gc_fail('不支持的数据库驱动：' . $driver, 500, 'db_driver_error');
    }

    gc_db_migrate($pdo, $driver, (string)($config['table_prefix'] ?? 'gc_'));
    return $pdo;
}

/**
 * 为已存在的表补齐新增列（幂等）
 */
function gc_db_ensure_column(PDO $pdo, string $driver, string $table, string $column, string $definition): void
{
    if ($driver === 'sqlite') {
        $stmt = $pdo->query("PRAGMA table_info({$table})");
        $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($cols as $col) {
            if ((string)($col['name'] ?? '') === $column) {
                return;
            }
        }
        $pdo->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
        return;
    }
    $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
    $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;
    if ($row) {
        return;
    }
    $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
}

/**
 * 建表（幂等）：MySQL 与 SQLite 各自的 DDL
 */
function gc_db_migrate(PDO $pdo, string $driver, string $prefix): void
{
    $users = $prefix . 'users';
    $identities = $prefix . 'user_identities';
    $emailCodes = $prefix . 'email_codes';
    $devices = $prefix . 'login_devices';
    $sessions = $prefix . 'user_sessions';
    $ipBlocks = $prefix . 'ip_blocks';
    $riskLogs = $prefix . 'risk_logs';

    if ($driver === 'sqlite') {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS {$users} (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                uuid TEXT NOT NULL UNIQUE,
                username TEXT NOT NULL UNIQUE,
                email TEXT UNIQUE,
                password_hash TEXT,
                display_name TEXT NOT NULL,
                description TEXT,
                role TEXT NOT NULL DEFAULT 'user',
                status TEXT NOT NULL DEFAULT 'active',
                email_verified INTEGER NOT NULL DEFAULT 0,
                two_factor_method TEXT NOT NULL DEFAULT 'none',
                totp_secret TEXT,
                totp_last_step INTEGER,
                last_login_at TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )"
        );
        gc_db_ensure_column($pdo, $driver, $users, 'two_factor_method', "TEXT NOT NULL DEFAULT 'none'");
        gc_db_ensure_column($pdo, $driver, $users, 'totp_secret', 'TEXT');
        gc_db_ensure_column($pdo, $driver, $users, 'totp_last_step', 'INTEGER');
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$users}_role ON {$users}(role)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$users}_status ON {$users}(status)");

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS {$identities} (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                provider TEXT NOT NULL,
                issuer TEXT NOT NULL,
                subject TEXT NOT NULL,
                email TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                UNIQUE(provider, issuer, subject),
                FOREIGN KEY(user_id) REFERENCES {$users}(id) ON DELETE CASCADE
            )"
        );
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$identities}_user ON {$identities}(user_id)");

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS {$emailCodes} (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                email TEXT NOT NULL,
                purpose TEXT NOT NULL,
                code_hash TEXT NOT NULL,
                ip TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                expires_at TEXT NOT NULL,
                used_at TEXT,
                created_at TEXT NOT NULL
            )"
        );
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$emailCodes}_email ON {$emailCodes}(email, purpose)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$emailCodes}_ip ON {$emailCodes}(ip, created_at)");

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS {$devices} (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                device_hash TEXT NOT NULL,
                name TEXT NOT NULL,
                user_agent TEXT,
                ip TEXT,
                two_factor_verified INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL,
                last_seen_at TEXT NOT NULL,
                last_login_at TEXT,
                UNIQUE(user_id, device_hash),
                FOREIGN KEY(user_id) REFERENCES {$users}(id) ON DELETE CASCADE
            )"
        );
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$devices}_user ON {$devices}(user_id)");

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS {$sessions} (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                device_id INTEGER,
                session_hash TEXT NOT NULL UNIQUE,
                ip TEXT,
                user_agent TEXT,
                created_at TEXT NOT NULL,
                last_seen_at TEXT NOT NULL,
                expires_at TEXT NOT NULL,
                revoked_at TEXT,
                FOREIGN KEY(user_id) REFERENCES {$users}(id) ON DELETE CASCADE,
                FOREIGN KEY(device_id) REFERENCES {$devices}(id) ON DELETE SET NULL
            )"
        );
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$sessions}_user ON {$sessions}(user_id)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$sessions}_device ON {$sessions}(device_id)");

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS {$ipBlocks} (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ip TEXT NOT NULL UNIQUE,
                type TEXT NOT NULL,
                reason TEXT,
                expires_at TEXT,
                created_by INTEGER,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )"
        );
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$ipBlocks}_ip ON {$ipBlocks}(ip)");

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS {$riskLogs} (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ip TEXT,
                event TEXT NOT NULL,
                detail TEXT,
                user_id INTEGER,
                created_at TEXT NOT NULL
            )"
        );
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$riskLogs}_ip ON {$riskLogs}(ip, created_at)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_{$riskLogs}_event ON {$riskLogs}(event, created_at)");
        return;
    }

    // MySQL
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `{$users}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `uuid` CHAR(36) NOT NULL,
            `username` VARCHAR(32) NOT NULL,
            `email` VARCHAR(100) NULL,
            `password_hash` VARCHAR(255) NULL,
            `display_name` VARCHAR(50) NOT NULL,
            `description` TEXT NULL,
            `role` VARCHAR(20) NOT NULL DEFAULT 'user',
            `status` VARCHAR(20) NOT NULL DEFAULT 'active',
            `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
            `two_factor_method` VARCHAR(16) NOT NULL DEFAULT 'none',
            `totp_secret` VARCHAR(64) NULL,
            `totp_last_step` BIGINT NULL,
            `last_login_at` DATETIME NULL,
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_{$users}_uuid` (`uuid`),
            UNIQUE KEY `uniq_{$users}_username` (`username`),
            UNIQUE KEY `uniq_{$users}_email` (`email`),
            KEY `idx_{$users}_role` (`role`),
            KEY `idx_{$users}_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    gc_db_ensure_column($pdo, $driver, $users, 'two_factor_method', "VARCHAR(16) NOT NULL DEFAULT 'none'");
    gc_db_ensure_column($pdo, $driver, $users, 'totp_secret', 'VARCHAR(64) NULL');
    gc_db_ensure_column($pdo, $driver, $users, 'totp_last_step', 'BIGINT NULL');

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `{$identities}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` BIGINT UNSIGNED NOT NULL,
            `provider` VARCHAR(32) NOT NULL,
            `issuer` VARCHAR(255) NOT NULL,
            `subject` VARCHAR(255) NOT NULL,
            `email` VARCHAR(100) NULL,
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_{$identities}_subject` (`provider`, `issuer`, `subject`),
            KEY `idx_{$identities}_user` (`user_id`),
            CONSTRAINT `fk_{$identities}_user` FOREIGN KEY (`user_id`) REFERENCES `{$users}` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `{$emailCodes}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `email` VARCHAR(100) NOT NULL,
            `purpose` VARCHAR(32) NOT NULL,
            `code_hash` VARCHAR(255) NOT NULL,
            `ip` VARCHAR(45) NOT NULL,
            `attempts` INT NOT NULL DEFAULT 0,
            `expires_at` DATETIME NOT NULL,
            `used_at` DATETIME NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_{$emailCodes}_email` (`email`, `purpose`),
            KEY `idx_{$emailCodes}_ip` (`ip`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `{$devices}` (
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
            UNIQUE KEY `uniq_{$devices}_hash` (`user_id`, `device_hash`),
            KEY `idx_{$devices}_user` (`user_id`),
            CONSTRAINT `fk_{$devices}_user` FOREIGN KEY (`user_id`) REFERENCES `{$users}` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `{$sessions}` (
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
            UNIQUE KEY `uniq_{$sessions}_hash` (`session_hash`),
            KEY `idx_{$sessions}_user` (`user_id`),
            KEY `idx_{$sessions}_device` (`device_id`),
            CONSTRAINT `fk_{$sessions}_user` FOREIGN KEY (`user_id`) REFERENCES `{$users}` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_{$sessions}_device` FOREIGN KEY (`device_id`) REFERENCES `{$devices}` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `{$ipBlocks}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `ip` VARCHAR(45) NOT NULL,
            `type` VARCHAR(16) NOT NULL,
            `reason` VARCHAR(255) NULL,
            `expires_at` DATETIME NULL,
            `created_by` BIGINT UNSIGNED NULL,
            `created_at` DATETIME NOT NULL,
            `updated_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_{$ipBlocks}_ip` (`ip`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `{$riskLogs}` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `ip` VARCHAR(45) NULL,
            `event` VARCHAR(64) NOT NULL,
            `detail` TEXT NULL,
            `user_id` BIGINT UNSIGNED NULL,
            `created_at` DATETIME NOT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_{$riskLogs}_ip` (`ip`, `created_at`),
            KEY `idx_{$riskLogs}_event` (`event`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}
