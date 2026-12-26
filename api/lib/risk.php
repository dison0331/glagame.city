<?php
/**
 * 风控：客户端 IP 识别、IP 封禁（永久/临时）、风控日志
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

function gc_client_ip(): string
{
    $settings = gc_settings_load();
    $trustProxy = !empty($settings['risk']['trust_proxy']);
    $candidates = [];
    if ($trustProxy) {
        $xff = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($xff !== '') {
            foreach (explode(',', $xff) as $part) {
                $candidates[] = trim($part);
            }
        }
        if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $candidates[] = trim((string)$_SERVER['HTTP_X_REAL_IP']);
        }
    }
    $candidates[] = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    foreach ($candidates as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
            return $ip;
        }
    }
    return '';
}

function gc_risk_log(string $event, string $detail = '', ?string $ip = null, ?int $userId = null): void
{
    try {
        $table = gc_table('risk_logs');
        $stmt = gc_db()->prepare(
            "INSERT INTO {$table} (ip, event, detail, user_id, created_at) VALUES (?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $ip !== null ? $ip : gc_client_ip(),
            $event,
            $detail !== '' ? $detail : null,
            $userId,
            gc_now(),
        ]);
    } catch (Throwable $e) {
        error_log('[gc-risk-log] ' . $e->getMessage());
    }
}

/**
 * 查询某 IP 当前生效的封禁（blacklist 永久 / temp 到期前）
 */
function gc_ip_block_active_row(string $ip): ?array
{
    if ($ip === '') {
        return null;
    }
    $table = gc_table('ip_blocks');
    $stmt = gc_db()->prepare(
        "SELECT * FROM {$table} WHERE ip = ? AND (type = 'blacklist' OR expires_at IS NULL OR expires_at > ?) LIMIT 1"
    );
    $stmt->execute([$ip, gc_now()]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function gc_ip_is_blocked(string $ip): bool
{
    return gc_ip_block_active_row($ip) !== null;
}

/**
 * 在被封禁时直接返回 403 JSON 并记录访问拦截日志
 */
function gc_require_ip_allowed(?string $ip = null): void
{
    $ip = $ip !== null ? $ip : gc_client_ip();
    if ($ip === '') {
        return;
    }
    $block = gc_ip_block_active_row($ip);
    if (!$block) {
        return;
    }
    gc_risk_log('ip_blocked_access', 'type=' . (string)$block['type'] . ';reason=' . (string)($block['reason'] ?? ''), $ip);
    if ((string)$block['type'] === 'temp') {
        $until = (string)($block['expires_at'] ?? '');
        gc_fail('当前 IP 已被临时限制访问' . ($until !== '' ? '（至 ' . $until . '）' : '') . '，请稍后再试', 403, 'ip_blocked');
    }
    gc_fail('当前 IP 已被限制访问', 403, 'ip_blocked');
}

/**
 * 添加 / 更新 IP 封禁
 * @param string $type blacklist | temp
 * @param int $minutes 仅 temp 使用
 */
function gc_ip_block_add(string $ip, string $type, string $reason = '', int $minutes = 30, ?int $createdBy = null): array
{
    $ip = trim($ip);
    if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
        gc_fail('请输入正确的 IP 地址', 400, 'invalid_ip');
    }
    if (!in_array($type, ['blacklist', 'temp'], true)) {
        gc_fail('无效的封禁类型', 400, 'invalid_block_type');
    }
    $expiresAt = null;
    if ($type === 'temp') {
        if ($minutes < 1) {
            $minutes = 30;
        }
        if ($minutes > 10080) {
            $minutes = 10080; // 最长 7 天
        }
        $expiresAt = date('Y-m-d H:i:s', time() + $minutes * 60);
    }
    $reason = trim($reason);
    if (mb_strlen($reason, 'UTF-8') > 200) {
        $reason = mb_substr($reason, 0, 200, 'UTF-8');
    }

    $table = gc_table('ip_blocks');
    $pdo = gc_db();
    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE ip = ? LIMIT 1");
    $stmt->execute([$ip]);
    $existing = $stmt->fetch();
    $now = gc_now();
    if ($existing) {
        $upd = $pdo->prepare(
            "UPDATE {$table} SET type = ?, reason = ?, expires_at = ?, created_by = ?, updated_at = ? WHERE id = ?"
        );
        $upd->execute([$type, $reason !== '' ? $reason : null, $expiresAt, $createdBy, $now, (int)$existing['id']]);
    } else {
        $ins = $pdo->prepare(
            "INSERT INTO {$table} (ip, type, reason, expires_at, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $ins->execute([$ip, $type, $reason !== '' ? $reason : null, $expiresAt, $createdBy, $now, $now]);
    }

    gc_risk_log(
        'ip_block_added',
        'ip=' . $ip . ';type=' . $type . ($expiresAt ? ';expires=' . $expiresAt : '') . ($reason !== '' ? ';reason=' . $reason : ''),
        $ip
    );

    $row = gc_ip_block_get($ip);
    return $row ?: [];
}

function gc_ip_block_get(string $ip): ?array
{
    $table = gc_table('ip_blocks');
    $stmt = gc_db()->prepare("SELECT * FROM {$table} WHERE ip = ? LIMIT 1");
    $stmt->execute([$ip]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function gc_ip_block_remove(string $ip): bool
{
    $ip = trim($ip);
    if ($ip === '') {
        return false;
    }
    $table = gc_table('ip_blocks');
    $stmt = gc_db()->prepare("DELETE FROM {$table} WHERE ip = ?");
    $stmt->execute([$ip]);
    $deleted = $stmt->rowCount() > 0;
    if ($deleted) {
        gc_risk_log('ip_block_removed', 'ip=' . $ip, $ip);
    }
    return $deleted;
}

function gc_ip_block_list(int $limit = 200): array
{
    $table = gc_table('ip_blocks');
    $limit = max(1, min(500, $limit));
    $stmt = gc_db()->query("SELECT * FROM {$table} ORDER BY id DESC LIMIT {$limit}");
    $rows = $stmt ? $stmt->fetchAll() : [];
    $now = gc_now();
    $items = [];
    foreach ($rows as $row) {
        $isTemp = (string)$row['type'] === 'temp';
        $expiresAt = $row['expires_at'] !== null ? (string)$row['expires_at'] : null;
        $active = !$isTemp || $expiresAt === null || $expiresAt > $now;
        $items[] = [
            'id' => (int)$row['id'],
            'ip' => (string)$row['ip'],
            'type' => (string)$row['type'],
            'reason' => (string)($row['reason'] ?? ''),
            'expiresAt' => $expiresAt,
            'active' => $active,
            'createdBy' => $row['created_by'] !== null ? (int)$row['created_by'] : null,
            'createdAt' => (string)$row['created_at'],
            'updatedAt' => (string)$row['updated_at'],
        ];
    }
    return $items;
}

function gc_risk_log_list(int $limit = 100, string $event = ''): array
{
    $table = gc_table('risk_logs');
    $limit = max(1, min(500, $limit));
    $pdo = gc_db();
    if ($event !== '') {
        $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE event = ? ORDER BY id DESC LIMIT {$limit}");
        $stmt->execute([$event]);
    } else {
        $stmt = $pdo->query("SELECT * FROM {$table} ORDER BY id DESC LIMIT {$limit}");
    }
    $rows = $stmt ? $stmt->fetchAll() : [];
    $items = [];
    foreach ($rows as $row) {
        $items[] = [
            'id' => (int)$row['id'],
            'ip' => (string)($row['ip'] ?? ''),
            'event' => (string)$row['event'],
            'detail' => (string)($row['detail'] ?? ''),
            'userId' => $row['user_id'] !== null ? (int)$row['user_id'] : null,
            'createdAt' => (string)$row['created_at'],
        ];
    }
    return $items;
}

/**
 * 统计某 IP 在时间窗口内的某个事件次数
 */
function gc_risk_count_events(string $event, string $ip, int $minutes): int
{
    if ($ip === '') {
        return 0;
    }
    $table = gc_table('risk_logs');
    $since = date('Y-m-d H:i:s', time() - max(1, $minutes) * 60);
    $stmt = gc_db()->prepare(
        "SELECT COUNT(*) FROM {$table} WHERE event = ? AND ip = ? AND created_at >= ?"
    );
    $stmt->execute([$event, $ip, $since]);
    return (int)$stmt->fetchColumn();
}
