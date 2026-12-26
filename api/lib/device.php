<?php
/**
 * 登录设备与用户会话管理
 * - 设备 Cookie：gc_device（HttpOnly，1 年），数据库只存 sha256 哈希
 * - 会话记录：gc_user_sessions（可撤销；移除设备 / 退出登录会撤销对应会话）
 * - two_factor_verified：该设备是否已通过二级验证（通过后下次登录免 2FA）
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

function gc_device_cookie_name(): string
{
    return 'gc_device';
}

function gc_device_cookie_token(): string
{
    $token = (string)($_COOKIE[gc_device_cookie_name()] ?? '');
    return preg_match('/^[a-f0-9]{64}$/', $token) ? $token : '';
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
    $token = gc_device_cookie_token();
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
    gc_device_set_cookie($token, time() + 365 * 24 * 3600);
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
        gc_device_clear_cookie();
    }
    gc_risk_log(
        'device_removed',
        'device=' . (string)$row['name'] . ';device_id=' . $deviceId . ';current=' . ($wasCurrent ? '1' : '0'),
        null,
        $userId
    );
    return ['removed' => true, 'wasCurrent' => $wasCurrent];
}
