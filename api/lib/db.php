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
 * 建表（幂等）：MySQL 与 SQLite 各自的 DDL
 */
function gc_db_migrate(PDO $pdo, string $driver, string $prefix): void
{
    $users = $prefix . 'users';
    $identities = $prefix . 'user_identities';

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
                last_login_at TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )"
        );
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
}
