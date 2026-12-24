<?php
/**
 * 用户表操作、校验、会话登录态
 * - 登录账号：uuid / username / email 三者均可
 * - username / email 唯一且不区分大小写；display_name（昵称）可重复
 * 兼容 PHP 7.4+
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

/* ------------------------------------------------------------------ */
/* 生成与校验                                                          */
/* ------------------------------------------------------------------ */

function gc_uuid_v4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function gc_normalize_username(string $username): string
{
    return strtolower(trim($username));
}

function gc_normalize_email(string $email): string
{
    return strtolower(trim($email));
}

/**
 * 返回错误信息；合法返回 null
 */
function gc_validate_username(string $username): ?string
{
    $config = gc_config()['registration'];
    $min = (int)$config['username_min'];
    $max = (int)$config['username_max'];
    if ($username === '') {
        return '请输入用户名';
    }
    $len = strlen($username);
    if ($len < $min || $len > $max) {
        return '用户名长度需为 ' . $min . '–' . $max . ' 位';
    }
    if (!preg_match((string)$config['username_regex'], $username)) {
        return '用户名仅支持字母、数字、下划线和连字符';
    }
    return null;
}

function gc_validate_email(string $email): ?string
{
    if ($email === '') {
        return '请输入邮箱';
    }
    if (strlen($email) > 100) {
        return '邮箱长度不能超过 100 个字符';
    }
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return '请输入正确的邮箱地址';
    }
    return null;
}

function gc_validate_password(string $password): ?string
{
    $config = gc_config()['password'];
    $min = (int)$config['min'];
    $max = (int)$config['max'];
    if ($password === '') {
        return '请输入密码';
    }
    $len = strlen($password);
    if ($len < $min || $len > $max) {
        return '密码长度需为 ' . $min . '–' . $max . ' 位';
    }
    if (!preg_match((string)$config['regex'], $password)) {
        return '密码仅支持字母、数字和 !@#$%^&*.? 字符';
    }
    return null;
}

function gc_validate_nickname(string $nickname): ?string
{
    $max = (int)gc_config()['registration']['nickname_max'];
    if (mb_strlen($nickname, 'UTF-8') > $max) {
        return '昵称不能超过 ' . $max . ' 个字符';
    }
    return null;
}

function gc_validate_description(string $description): ?string
{
    $max = (int)gc_config()['registration']['description_max'];
    if (mb_strlen($description, 'UTF-8') > $max) {
        return '描述不能超过 ' . $max . ' 个字符';
    }
    return null;
}

/* ------------------------------------------------------------------ */
/* 用户查询                                                            */
/* ------------------------------------------------------------------ */

function gc_find_user_by_id(int $id): ?array
{
    $table = gc_table('users');
    $stmt = gc_db()->prepare("SELECT * FROM {$table} WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * 通过 邮箱 / 用户名 / UUID 查找用户（均不区分大小写）
 */
function gc_find_user_by_account(string $account): ?array
{
    $account = strtolower(trim($account));
    if ($account === '') {
        return null;
    }
    $table = gc_table('users');
    $stmt = gc_db()->prepare(
        "SELECT * FROM {$table} WHERE uuid = ? OR username = ? OR email = ? LIMIT 1"
    );
    $stmt->execute([$account, $account, $account]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function gc_username_exists(string $username): bool
{
    $table = gc_table('users');
    $stmt = gc_db()->prepare("SELECT id FROM {$table} WHERE username = ? LIMIT 1");
    $stmt->execute([gc_normalize_username($username)]);
    return (bool)$stmt->fetch();
}

function gc_email_exists(string $email): bool
{
    $table = gc_table('users');
    $stmt = gc_db()->prepare("SELECT id FROM {$table} WHERE email = ? LIMIT 1");
    $stmt->execute([gc_normalize_email($email)]);
    return (bool)$stmt->fetch();
}

function gc_is_admin_role(string $role): bool
{
    return $role === 'super_admin' || $role === 'admin';
}

/**
 * 对外输出的用户结构（不含密码哈希）
 */
function gc_public_user(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'uuid' => (string)$row['uuid'],
        'username' => (string)$row['username'],
        'email' => (string)($row['email'] ?? ''),
        'displayName' => (string)($row['display_name'] ?? $row['username']),
        'description' => (string)($row['description'] ?? ''),
        'role' => (string)($row['role'] ?? 'user'),
        'status' => (string)($row['status'] ?? 'active'),
        'emailVerified' => (bool)(int)($row['email_verified'] ?? 0),
        'createdAt' => (string)($row['created_at'] ?? ''),
        'updatedAt' => (string)($row['updated_at'] ?? ''),
        'lastLoginAt' => $row['last_login_at'] !== null ? (string)$row['last_login_at'] : null,
    ];
}

/* ------------------------------------------------------------------ */
/* 创建与更新                                                          */
/* ------------------------------------------------------------------ */

/**
 * @param array $data uuid, username, email, password_hash, display_name, description, role, status, email_verified
 */
function gc_create_user(array $data): array
{
    $now = gc_now();
    $table = gc_table('users');
    $stmt = gc_db()->prepare(
        "INSERT INTO {$table}
            (uuid, username, email, password_hash, display_name, description, role, status, email_verified, last_login_at, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?)"
    );
    $stmt->execute([
        (string)$data['uuid'],
        gc_normalize_username((string)$data['username']),
        isset($data['email']) && $data['email'] !== '' ? gc_normalize_email((string)$data['email']) : null,
        isset($data['password_hash']) ? $data['password_hash'] : null,
        (string)($data['display_name'] ?? $data['username']),
        isset($data['description']) && $data['description'] !== '' ? (string)$data['description'] : null,
        (string)($data['role'] ?? 'user'),
        (string)($data['status'] ?? 'active'),
        !empty($data['email_verified']) ? 1 : 0,
        $now,
        $now,
    ]);
    $id = (int)gc_db()->lastInsertId();
    $row = gc_find_user_by_id($id);
    if (!$row) {
        gc_fail('创建用户失败', 500, 'user_create_failed');
    }
    return $row;
}

function gc_update_user_profile(int $id, string $displayName, string $description): ?array
{
    $table = gc_table('users');
    $stmt = gc_db()->prepare(
        "UPDATE {$table} SET display_name = ?, description = ?, updated_at = ? WHERE id = ?"
    );
    $stmt->execute([
        $displayName,
        $description !== '' ? $description : null,
        gc_now(),
        $id,
    ]);
    return gc_find_user_by_id($id);
}

function gc_update_user_password(int $id, string $passwordHash): void
{
    $table = gc_table('users');
    $stmt = gc_db()->prepare(
        "UPDATE {$table} SET password_hash = ?, updated_at = ? WHERE id = ?"
    );
    $stmt->execute([$passwordHash, gc_now(), $id]);
}

function gc_touch_last_login(int $id): void
{
    $table = gc_table('users');
    $stmt = gc_db()->prepare("UPDATE {$table} SET last_login_at = ? WHERE id = ?");
    $stmt->execute([gc_now(), $id]);
}

/* ------------------------------------------------------------------ */
/* 外部身份（OIDC 预留）                                                */
/* ------------------------------------------------------------------ */

function gc_find_identity(string $provider, string $issuer, string $subject): ?array
{
    $table = gc_table('user_identities');
    $stmt = gc_db()->prepare(
        "SELECT * FROM {$table} WHERE provider = ? AND issuer = ? AND subject = ? LIMIT 1"
    );
    $stmt->execute([$provider, $issuer, $subject]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function gc_link_identity(int $userId, string $provider, string $issuer, string $subject, ?string $email): void
{
    $existing = gc_find_identity($provider, $issuer, $subject);
    if ($existing) {
        if ((int)$existing['user_id'] !== $userId) {
            gc_fail('该外部身份已绑定其他账号', 409, 'identity_taken');
        }
        return;
    }
    $now = gc_now();
    $table = gc_table('user_identities');
    $stmt = gc_db()->prepare(
        "INSERT INTO {$table} (user_id, provider, issuer, subject, email, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([
        $userId,
        $provider,
        $issuer,
        $subject,
        $email !== null && $email !== '' ? gc_normalize_email($email) : null,
        $now,
        $now,
    ]);
}

/**
 * 根据 OIDC 资料生成一个未被占用的用户名
 */
function gc_generate_unique_username(string $preferred): string
{
    $base = strtolower(trim($preferred));
    $base = preg_replace('/[^a-z0-9_-]+/', '', $base) ?: '';
    if (strlen($base) < 3) {
        $base = 'halo_' . ($base !== '' ? $base : bin2hex(random_bytes(3)));
    }
    if (strlen($base) > 28) {
        $base = substr($base, 0, 28);
    }
    $candidate = $base;
    $i = 1;
    while (gc_username_exists($candidate)) {
        $suffix = (string)$i;
        $trimmed = substr($base, 0, max(3, 32 - strlen($suffix) - 1));
        $candidate = $trimmed . '_' . $suffix;
        $i++;
        if ($i > 1000) {
            $candidate = 'halo_' . bin2hex(random_bytes(4));
            break;
        }
    }
    return $candidate;
}

/* ------------------------------------------------------------------ */
/* 会话登录态                                                          */
/* ------------------------------------------------------------------ */

function gc_current_user(): ?array
{
    gc_start_session();
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $row = gc_find_user_by_id((int)$_SESSION['uid']);
    if (!$row || (string)($row['status'] ?? 'active') !== 'active') {
        unset($_SESSION['uid'], $_SESSION['login_at']);
        return null;
    }
    return $row;
}

function gc_require_user(): array
{
    $row = gc_current_user();
    if (!$row) {
        gc_fail('请先登录', 401, 'unauthenticated');
    }
    return $row;
}

/**
 * 建立登录会话（防会话固定：登录后重新生成 Session ID）
 */
function gc_login_session(array $row): array
{
    gc_start_session();
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$row['id'];
    $_SESSION['login_at'] = time();
    gc_touch_last_login((int)$row['id']);
    $fresh = gc_find_user_by_id((int)$row['id']);
    return $fresh ?: $row;
}

function gc_logout_session(): void
{
    gc_start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?? '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool)($params['secure'] ?? false),
            'httponly' => (bool)($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}
