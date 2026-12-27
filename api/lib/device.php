<?php
/**
 * 登录设备与用户会话管理
 * - 设备 Cookie：gc_device（HttpOnly，1 年），数据库只存 sha256 哈希
 *   值为「用户 ID → 设备 token」映射（v2.<base64url(JSON)>），同一浏览器多账号互不覆盖；
 *   兼容旧版单个 64 位 token Cookie，命中后自动升级为映射格式
 * - 会话记录：gc_user_sessions（可撤销；移除设备 / 退出登录会撤销对应会话）
 * - two_factor_verified：该设备是否已通过二级验证（通过后下次登录免 2FA）
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

/** 单个浏览器 Cookie 最多保留的用户设备 token 数量 */
const GC_DEVICE_COOKIE_MAX_USERS = 10;

function gc_device_cookie_name(): string
{
    return 'gc_device';
}

/**
 * 读取 Cookie 中的多用户设备 token 映射 [userId => token]。
 * - 新格式：v2.<base64url(JSON object {userId: token})>
 * - 旧格式：单个 64 位十六进制 token，按其数据库归属转换为映射（不在此处写 Cookie）
 */
function gc_device_cookie_tokens(): array
{
    $raw = trim((string)($_COOKIE[gc_device_cookie_name()] ?? ''));
    if ($raw === '') {
        return [];
    }
    if (preg_match('/^[a-f0-9]{64}$/', $raw)) {
        $table = gc_table('login_devices');
        $stmt = gc_db()->prepare("SELECT user_id FROM {$table} WHERE device_hash = ?");
        $stmt->execute([gc_device_hash($raw)]);
        $map = [];
        foreach ($stmt->fetchAll() as $r) {
            $uid = (int)($r['user_id'] ?? 0);
            if ($uid > 0) {
                $map[$uid] = $raw;
            }
        }
        return $map;
    }
    if (strpos($raw, 'v2.') !== 0) {
        return [];
    }
    $encoded = strtr(substr($raw, 3), '-_', '+/');
    $pad = strlen($encoded) % 4;
    if ($pad > 0) {
        $encoded .= str_repeat('=', 4 - $pad);
    }
    $json = base64_decode($encoded, true);
    if ($json === false || $json === '') {
        return [];
    }
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return [];
    }
    $map = [];
    foreach ($data as $uid => $token) {
        $uid = (int)$uid;
        if ($uid <= 0 || !is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            continue;
        }
        $map[$uid] = $token;
    }
    return $map;
}

function gc_device_cookie_user_token(int $userId): string
{
    $tokens = gc_device_cookie_tokens();
    return isset($tokens[$userId]) ? (string)$tokens[$userId] : '';
}

function gc_device_cookie_is_legacy(): bool
{
    $raw = trim((string)($_COOKIE[gc_device_cookie_name()] ?? ''));
    return (bool)preg_match('/^[a-f0-9]{64}$/', $raw);
}

/**
 * 写入多用户设备 token 映射 Cookie；超过数量上限时丢弃最早写入的条目
 */
function gc_device_write_cookie_tokens(array $tokens): void
{
    $clean = [];
    foreach ($tokens as $uid => $token) {
        $uid = (int)$uid;
        if ($uid <= 0 || !is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            continue;
        }
        $clean[$uid] = $token;
    }
    while (count($clean) > GC_DEVICE_COOKIE_MAX_USERS) {
        array_shift($clean);
    }
    if (!$clean) {
        gc_device_clear_cookie();
        return;
    }
    $json = json_encode((object)$clean);
    $encoded = rtrim(strtr(base64_encode((string)$json), '+/', '-_'), '=');
    gc_device_set_cookie('v2.' . $encoded, time() + 365 * 24 * 3600);
}

/**
 * 仅移除指定用户的设备 token（保留同浏览器其他账号的映射）
 */
function gc_device_forget_user_token(int $userId): void
{
    $tokens = gc_device_cookie_tokens();
    unset($tokens[$userId]);
    gc_device_write_cookie_tokens($tokens);
}

function gc_device_hash(string $token): string
{
    return hash('sha256', $token);
}

function gc_device_user_agent(): string
{
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    return mb_substr($ua, 0, 255, 'UTF-8');
}

function gc_device_name_from_ua(string $ua): string
{
    $os = '未知系统';
    if (stripos($ua, 'Windows') !== false) {
        $os = 'Windows';
    } elseif (stripos($ua, 'Android') !== false) {
        $os = 'Android';
    } elseif (preg_match('/iPhone|iPad|iPod/i', $ua)) {
        $os = 'iOS';
    } elseif (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) {
        $os = 'macOS';
    } elseif (stripos($ua, 'Linux') !== false) {
        $os = 'Linux';
    }

    $browser = '浏览器';
    if (stripos($ua, 'Edg/') !== false || stripos($ua, 'Edge/') !== false) {
        $browser = 'Edge';
    } elseif (stripos($ua, 'OPR/') !== false || stripos($ua, 'Opera') !== false) {
        $browser = 'Opera';
    } elseif (stripos($ua, 'Chrome/') !== false && stripos($ua, 'Chromium') === false) {
        $browser = 'Chrome';
    } elseif (stripos($ua, 'Firefox/') !== false) {
        $browser = 'Firefox';
    } elseif (stripos($ua, 'Safari/') !== false) {
        $browser = 'Safari';
    }
    if ($ua === '') {
        return '未知设备';
    }
    return $os . ' · ' . $browser;
}

function gc_device_set_cookie(string $token, int $expires): void
{
    setcookie(gc_device_cookie_name(), $token, [
        'expires' => $expires,
        'path' => '/',
        'domain' => '',
        'secure' => gc_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[gc_device_cookie_name()] = $token;
}

function gc_device_clear_cookie(): void
{
    setcookie(gc_device_cookie_name(), '', [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => '',
        'secure' => gc_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[gc_device_cookie_name()]);
}

function gc_device_find_by_token(int $userId): ?array
{
    $token = gc_device_cookie_user_token($userId);
    if ($token === '') {
        return null;
    }
    $table = gc_table('login_devices');
    $stmt = gc_db()->prepare("SELECT * FROM {$table} WHERE user_id = ? AND device_hash = ? LIMIT 1");
    $stmt->execute([$userId, gc_device_hash($token)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function gc_device_find_by_id(int $userId, int $deviceId): ?array
{
    $table = gc_table('login_devices');
    $stmt = gc_db()->prepare("SELECT * FROM {$table} WHERE id = ? AND user_id = ? LIMIT 1");
    $stmt->execute([$deviceId, $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * 获取或创建设备记录
 * @param bool $markTrusted 是否标记为已通过二级验证（2FA 成功 / 启用 2FA 的当前设备）
 */
function gc_device_ensure(int $userId, bool $markTrusted = false): array
{
    $table = gc_table('login_devices');
    $pdo = gc_db();
    $now = gc_now();
    $ua = gc_device_user_agent();
    $name = gc_device_name_from_ua($ua);
    $ip = gc_client_ip();
    $tokens = gc_device_cookie_tokens();
    $row = gc_device_find_by_token($userId);

    if ($row) {
        $verified = (int)$row['two_factor_verified'];
        if ($markTrusted) {
            $verified = 1;
        }
        $stmt = $pdo->prepare(
            "UPDATE {$table}
             SET name = ?, user_agent = ?, ip = ?, two_factor_verified = ?, last_seen_at = ?, last_login_at = ?
             WHERE id = ?"
        );
        $stmt->execute([$name, $ua, $ip, $verified, $now, $now, (int)$row['id']]);
        // 旧版单账号 Cookie 首次命中后升级为多用户映射（保留原 token，不使旧设备失效）
        if (gc_device_cookie_is_legacy()) {
            gc_device_write_cookie_tokens($tokens);
        }
        $fresh = gc_device_find_by_id($userId, (int)$row['id']);
        return $fresh ?: $row;
    }

    $token = bin2hex(random_bytes(32));
    $hash = gc_device_hash($token);
    $verified = $markTrusted ? 1 : 0;
    $stmt = $pdo->prepare(
        "INSERT INTO {$table}
            (user_id, device_hash, name, user_agent, ip, two_factor_verified, created_at, last_seen_at, last_login_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$userId, $hash, $name, $ua, $ip, $verified, $now, $now, $now]);
    $id = (int)$pdo->lastInsertId();
    // 仅替换当前用户的 token，保留 Cookie 中其他账号的设备映射
    $tokens[$userId] = $token;
    gc_device_write_cookie_tokens($tokens);
    $fresh = gc_device_find_by_id($userId, $id);
    return $fresh ?: [
        'id' => $id,
        'user_id' => $userId,
        'device_hash' => $hash,
        'name' => $name,
        'user_agent' => $ua,
        'ip' => $ip,
        'two_factor_verified' => $verified,
        'created_at' => $now,
        'last_seen_at' => $now,
        'last_login_at' => $now,
    ];
}

function gc_device_mark_trusted(int $deviceId): void
{
    if ($deviceId <= 0) {
        return;
    }
    $table = gc_table('login_devices');
    $stmt = gc_db()->prepare("UPDATE {$table} SET two_factor_verified = 1 WHERE id = ?");
    $stmt->execute([$deviceId]);
}

function gc_session_create(int $userId, ?int $deviceId): int
{
    $table = gc_table('user_sessions');
    $config = gc_config();
    $lifetime = (int)($config['session']['lifetime'] ?? 604800);
    if ($lifetime <= 0) {
        $lifetime = 604800;
    }
    $now = gc_now();
    $expires = date('Y-m-d H:i:s', time() + $lifetime);
    $stmt = gc_db()->prepare(
        "INSERT INTO {$table}
            (user_id, device_id, session_hash, ip, user_agent, created_at, last_seen_at, expires_at, revoked_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL)"
    );
    $stmt->execute([
        $userId,
        $deviceId,
        hash('sha256', session_id()),
        gc_client_ip(),
        gc_device_user_agent(),
        $now,
        $now,
        $expires,
    ]);
    return (int)gc_db()->lastInsertId();
}

/**
 * 校验当前会话记录并滑动续期；无效返回 null
 */
function gc_session_current_row(): ?array
{
    if (empty($_SESSION['usid']) || empty($_SESSION['uid'])) {
        return null;
    }
    $table = gc_table('user_sessions');
    $stmt = gc_db()->prepare("SELECT * FROM {$table} WHERE id = ? LIMIT 1");
    $stmt->execute([(int)$_SESSION['usid']]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    if ((int)$row['user_id'] !== (int)$_SESSION['uid']) {
        return null;
    }
    if (!empty($row['revoked_at'])) {
        return null;
    }
    if ((string)$row['session_hash'] !== hash('sha256', session_id())) {
        return null;
    }
    $now = time();
    if ((string)$row['expires_at'] < date('Y-m-d H:i:s', $now)) {
        return null;
    }
    $config = gc_config();
    $lifetime = (int)($config['session']['lifetime'] ?? 604800);
    if ($lifetime <= 0) {
        $lifetime = 604800;
    }
    $nowStr = date('Y-m-d H:i:s', $now);
    $expires = date('Y-m-d H:i:s', $now + $lifetime);
    $upd = gc_db()->prepare("UPDATE {$table} SET last_seen_at = ?, expires_at = ? WHERE id = ?");
    $upd->execute([$nowStr, $expires, (int)$row['id']]);
    if (!empty($row['device_id'])) {
        $devTable = gc_table('login_devices');
        $devUpd = gc_db()->prepare("UPDATE {$devTable} SET last_seen_at = ? WHERE id = ?");
        $devUpd->execute([$nowStr, (int)$row['device_id']]);
    }
    return $row;
}

function gc_session_revoke_current(): void
{
    if (empty($_SESSION['usid'])) {
        return;
    }
    $table = gc_table('user_sessions');
    $stmt = gc_db()->prepare("UPDATE {$table} SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL");
    $stmt->execute([gc_now(), (int)$_SESSION['usid']]);
}

function gc_session_revoke_device(int $deviceId): void
{
    if ($deviceId <= 0) {
        return;
    }
    $table = gc_table('user_sessions');
    $stmt = gc_db()->prepare("UPDATE {$table} SET revoked_at = ? WHERE device_id = ? AND revoked_at IS NULL");
    $stmt->execute([gc_now(), $deviceId]);
}

/**
 * 用户设备列表（含在线/历史状态）
 */
function gc_user_devices_list(int $userId, int $currentDeviceId = 0): array
{
    $devTable = gc_table('login_devices');
    $sessTable = gc_table('user_sessions');
    $pdo = gc_db();

    $stmt = $pdo->prepare("SELECT * FROM {$devTable} WHERE user_id = ? ORDER BY last_seen_at DESC, id DESC");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    $now = gc_now();
    $activeStmt = $pdo->prepare(
        "SELECT device_id, COUNT(*) AS cnt FROM {$sessTable}
         WHERE user_id = ? AND revoked_at IS NULL AND expires_at > ? AND device_id IS NOT NULL
         GROUP BY device_id"
    );
    $activeStmt->execute([$userId, $now]);
    $activeMap = [];
    foreach ($activeStmt->fetchAll() as $r) {
        $activeMap[(int)$r['device_id']] = (int)$r['cnt'];
    }

    $items = [];
    foreach ($rows as $row) {
        $id = (int)$row['id'];
        $count = $activeMap[$id] ?? 0;
        $items[] = [
            'id' => $id,
            'name' => (string)$row['name'],
            'userAgent' => (string)($row['user_agent'] ?? ''),
            'ip' => (string)($row['ip'] ?? ''),
            'trusted' => (bool)(int)$row['two_factor_verified'],
            'active' => $count > 0,
            'sessionCount' => $count,
            'current' => $currentDeviceId > 0 && $id === $currentDeviceId,
            'createdAt' => (string)$row['created_at'],
            'lastSeenAt' => (string)$row['last_seen_at'],
            'lastLoginAt' => $row['last_login_at'] !== null ? (string)$row['last_login_at'] : null,
        ];
    }
    return $items;
}

/**
 * 移除设备：撤销该设备的所有会话并删除设备记录（下次登录需重新进行 2FA）
 */
function gc_device_remove(int $userId, int $deviceId, int $currentDeviceId = 0): array
{
    $row = gc_device_find_by_id($userId, $deviceId);
    if (!$row) {
        gc_fail('设备不存在或已移除', 404, 'device_not_found');
    }
    $wasCurrent = $deviceId === $currentDeviceId;
    gc_session_revoke_device($deviceId);
    $table = gc_table('login_devices');
    $stmt = gc_db()->prepare("DELETE FROM {$table} WHERE id = ? AND user_id = ?");
    $stmt->execute([$deviceId, $userId]);
    if ($wasCurrent) {
        gc_device_forget_user_token($userId);
    }
    gc_risk_log(
        'device_removed',
        'device=' . (string)$row['name'] . ';device_id=' . $deviceId . ';current=' . ($wasCurrent ? '1' : '0'),
        null,
        $userId
    );
    return ['removed' => true, 'wasCurrent' => $wasCurrent];
}
