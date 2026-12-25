<?php
/**
 * 管理后台（/console）管理员能力
 * - 用户列表（搜索 / 筛选 / 分页）
 * - 用户角色与状态修改（防自降、防自禁、至少保留一个可用管理员）
 * - 总览统计（游戏 / 热门 / 注册用户 / 待审评论占位）
 * 兼容 PHP 7.4+
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

/**
 * 要求当前登录用户为管理员（super_admin 或兼容的 admin），否则 403
 */
function gc_require_admin(): array
{
    $user = gc_require_user();
    if (!gc_is_admin_role((string)($user['role'] ?? 'user'))) {
        gc_fail('需要管理员权限', 403, 'forbidden');
    }
    return $user;
}

/**
 * 用户列表：GET /api/admin/users.php
 * $opts: q, role(all|admin|user), status(all|active|disabled), page, pageSize
 */
function gc_admin_list_users(array $opts): array
{
    $q = trim((string)($opts['q'] ?? ''));
    if (mb_strlen($q, 'UTF-8') > 100) {
        $q = mb_substr($q, 0, 100, 'UTF-8');
    }
    $role = strtolower(trim((string)($opts['role'] ?? '')));
    $status = strtolower(trim((string)($opts['status'] ?? '')));

    $page = max(1, (int)($opts['page'] ?? 1));
    $pageSize = (int)($opts['pageSize'] ?? 10);
    if ($pageSize < 1) {
        $pageSize = 10;
    }
    if ($pageSize > 50) {
        $pageSize = 50;
    }

    $table = gc_table('users');
    $where = [];
    $params = [];

    if ($q !== '') {
        // 转义 LIKE 通配符（! 作为 ESCAPE 字符，MySQL / SQLite 通用）
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
        $where[] = "(username LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!' OR display_name LIKE ? ESCAPE '!' OR uuid LIKE ? ESCAPE '!')";
        for ($i = 0; $i < 4; $i++) {
            $params[] = $like;
        }
    }
    if ($role === 'admin') {
        $where[] = "(role = 'super_admin' OR role = 'admin')";
    } elseif ($role === 'super_admin' || $role === 'user') {
        $where[] = 'role = ?';
        $params[] = $role;
    }
    if ($status === 'active' || $status === 'disabled') {
        $where[] = 'status = ?';
        $params[] = $status;
    }

    $whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';
    $pdo = gc_db();

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM {$table}{$whereSql}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $pages = max(1, (int)ceil($total / $pageSize));
    if ($page > $pages) {
        $page = $pages;
    }
    $offset = ($page - 1) * $pageSize;

    // $pageSize / $offset 已强制转为整数
    $listStmt = $pdo->prepare(
        "SELECT * FROM {$table}{$whereSql} ORDER BY id DESC LIMIT {$pageSize} OFFSET {$offset}"
    );
    $listStmt->execute($params);
    $rows = $listStmt->fetchAll();

    $items = [];
    foreach ($rows as $row) {
        $items[] = gc_public_user($row);
    }

    return [
        'items' => $items,
        'total' => $total,
        'page' => $page,
        'pageSize' => $pageSize,
        'pages' => $pages,
    ];
}

/**
 * 修改用户角色 / 状态：POST /api/admin/user.php
 * $newRole: null | user | super_admin
 * $newStatus: null | active | disabled
 */
function gc_admin_update_user(int $actorId, int $targetId, ?string $newRole, ?string $newStatus): array
{
    if ($targetId <= 0) {
        gc_fail('缺少用户 ID', 400, 'validation_error');
    }
    if ($newRole !== null) {
        $newRole = strtolower(trim($newRole));
        if (!in_array($newRole, ['user', 'super_admin'], true)) {
            gc_fail('无效的角色值', 400, 'invalid_role');
        }
    }
    if ($newStatus !== null) {
        $newStatus = strtolower(trim($newStatus));
        if (!in_array($newStatus, ['active', 'disabled'], true)) {
            gc_fail('无效的状态值', 400, 'invalid_status');
        }
    }
    if ($newRole === null && $newStatus === null) {
        gc_fail('没有需要修改的内容', 400, 'validation_error');
    }

    $table = gc_table('users');
    $pdo = gc_db();
    $target = gc_find_user_by_id($targetId);
    if (!$target) {
        gc_fail('用户不存在', 404, 'user_not_found');
    }

    $currentRole = (string)($target['role'] ?? 'user');
    $currentStatus = (string)($target['status'] ?? 'active');
    $targetRole = $newRole !== null ? $newRole : $currentRole;
    $targetStatus = $newStatus !== null ? $newStatus : $currentStatus;

    // 不能降级 / 禁用当前登录的管理员账号
    if ($targetId === $actorId) {
        if (!gc_is_admin_role($targetRole)) {
            gc_fail('不能降级当前登录的管理员账号', 400, 'self_demote');
        }
        if ($targetStatus !== 'active') {
            gc_fail('不能禁用当前登录的管理员账号', 400, 'self_disable');
        }
    }

    // 至少保留一个可用的管理员账号
    $wasActiveAdmin = $currentStatus === 'active' && gc_is_admin_role($currentRole);
    $willBeActiveAdmin = $targetStatus === 'active' && gc_is_admin_role($targetRole);
    if ($wasActiveAdmin && !$willBeActiveAdmin) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM {$table}
             WHERE id <> ? AND status = 'active' AND (role = 'super_admin' OR role = 'admin')"
        );
        $stmt->execute([$targetId]);
        if ((int)$stmt->fetchColumn() < 1) {
            gc_fail('系统至少需要保留一个可用的管理员账号', 409, 'last_admin');
        }
    }

    $stmt = $pdo->prepare("UPDATE {$table} SET role = ?, status = ?, updated_at = ? WHERE id = ?");
    $stmt->execute([$targetRole, $targetStatus, gc_now(), $targetId]);

    $fresh = gc_find_user_by_id($targetId);
    if (!$fresh) {
        gc_fail('更新用户失败', 500, 'user_update_failed');
    }
    return $fresh;
}

function gc_admin_count_json_records(string $file): int
{
    if (!is_file($file)) {
        return 0;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return 0;
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return 0;
    }
    if (isset($data['games']) && is_array($data['games'])) {
        return count($data['games']);
    }
    return count($data);
}

/**
 * 总览统计：GET /api/admin/stats.php
 * 说明：评论功能尚未接入，pendingComments 固定 0 且 commentsReady=false。
 */
function gc_admin_stats(): array
{
    $root = dirname(__DIR__, 2);
    $table = gc_table('users');
    $users = (int)gc_db()->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();

    return [
        'games' => gc_admin_count_json_records($root . '/data/all.json'),
        'hot' => gc_admin_count_json_records($root . '/data/hot.json'),
        'users' => $users,
        'pendingComments' => 0,
        'commentsReady' => false,
    ];
}
