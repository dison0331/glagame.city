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
 * 管理员用户变更事务辅助：SQLite 使用 BEGIN IMMEDIATE 先占写锁；MySQL 使用事务 + 行锁
 */
function gc_admin_tx_begin(PDO $pdo): string
{
    $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $pdo->exec('BEGIN IMMEDIATE');
    } else {
        $pdo->beginTransaction();
    }
    return $driver;
}

function gc_admin_tx_commit(PDO $pdo, string $driver): void
{
    if ($driver === 'sqlite') {
        $pdo->exec('COMMIT');
    } else {
        $pdo->commit();
    }
}

function gc_admin_tx_rollback(PDO $pdo, string $driver): void
{
    try {
        if ($driver === 'sqlite') {
            $pdo->exec('ROLLBACK');
        } elseif ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    } catch (Throwable $e) {
        // 忽略回滚异常（连接关闭时数据库会自动回滚未提交事务）
    }
}

/**
 * 修改用户角色 / 状态：POST /api/admin/user.php
 * $newRole: null | user | super_admin
 * $newStatus: null | active | disabled
 * 角色 / 状态变更在事务 + 锁内完成（防止并发绕过“至少保留一个可用管理员”），提交后写审计日志。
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
    $driver = gc_admin_tx_begin($pdo);
    try {
        if ($driver !== 'sqlite') {
            // 按固定顺序先锁定全部可用管理员行，再锁定目标行，避免并发降级绕过约束与死锁
            $pdo->query(
                "SELECT id FROM {$table}
                 WHERE status = 'active' AND (role = 'super_admin' OR role = 'admin')
                 ORDER BY id FOR UPDATE"
            )->fetchAll();
            $lockStmt = $pdo->prepare("SELECT * FROM {$table} WHERE id = ? FOR UPDATE");
            $lockStmt->execute([$targetId]);
            $target = $lockStmt->fetch();
        } else {
            // SQLite：BEGIN IMMEDIATE 已持有全局写锁，事务内检查与更新原子进行
            $target = gc_find_user_by_id($targetId);
        }
        if (!$target) {
            gc_admin_tx_rollback($pdo, $driver);
            gc_fail('用户不存在', 404, 'user_not_found');
        }

        $currentRole = (string)($target['role'] ?? 'user');
        $currentStatus = (string)($target['status'] ?? 'active');
        $targetRole = $newRole !== null ? $newRole : $currentRole;
        $targetStatus = $newStatus !== null ? $newStatus : $currentStatus;

        // 不能降级 / 禁用当前登录的管理员账号
        if ($targetId === $actorId) {
            if (!gc_is_admin_role($targetRole)) {
                gc_admin_tx_rollback($pdo, $driver);
                gc_fail('不能降级当前登录的管理员账号', 400, 'self_demote');
            }
            if ($targetStatus !== 'active') {
                gc_admin_tx_rollback($pdo, $driver);
                gc_fail('不能禁用当前登录的管理员账号', 400, 'self_disable');
            }
        }

        // 至少保留一个可用的管理员账号（事务内计数，并发下不会同时降级两个管理员）
        $wasActiveAdmin = $currentStatus === 'active' && gc_is_admin_role($currentRole);
        $willBeActiveAdmin = $targetStatus === 'active' && gc_is_admin_role($targetRole);
        if ($wasActiveAdmin && !$willBeActiveAdmin) {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM {$table}
                 WHERE id <> ? AND status = 'active' AND (role = 'super_admin' OR role = 'admin')"
            );
            $stmt->execute([$targetId]);
            if ((int)$stmt->fetchColumn() < 1) {
                gc_admin_tx_rollback($pdo, $driver);
                gc_fail('系统至少需要保留一个可用的管理员账号', 409, 'last_admin');
            }
        }

        $stmt = $pdo->prepare("UPDATE {$table} SET role = ?, status = ?, updated_at = ? WHERE id = ?");
        $stmt->execute([$targetRole, $targetStatus, gc_now(), $targetId]);

        $fresh = gc_find_user_by_id($targetId);
        if (!$fresh) {
            gc_admin_tx_rollback($pdo, $driver);
            gc_fail('更新用户失败', 500, 'user_update_failed');
        }
        gc_admin_tx_commit($pdo, $driver);
    } catch (Throwable $e) {
        gc_admin_tx_rollback($pdo, $driver);
        throw $e;
    }

    // 审计日志：角色 / 状态发生变化时写入风控日志（userId 记为目标用户，detail 记录操作者与变更）
    $changes = [];
    if ($currentRole !== $targetRole) {
        $changes[] = 'role=' . $currentRole . '->' . $targetRole;
    }
    if ($currentStatus !== $targetStatus) {
        $changes[] = 'status=' . $currentStatus . '->' . $targetStatus;
    }
    if ($changes) {
        gc_risk_log(
            'admin_user_updated',
            'by=' . $actorId . ';target_id=' . $targetId . ';username=' . (string)($fresh['username'] ?? '') . ';' . implode(';', $changes),
            null,
            $targetId
        );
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

/* ------------------------------------------------------------------ */
/* 站点设置（TOML 落盘）                                                */
/* ------------------------------------------------------------------ */

function gc_admin_settings_view(): array
{
    $settings = gc_settings_load();
    $smtp = $settings['smtp'];
    $hasPassword = (string)($smtp['password'] ?? '') !== '';
    $smtp['password'] = '';
    $smtp['hasPassword'] = $hasPassword;
    return [
        'registration' => $settings['registration'],
        'smtp' => $smtp,
        'email_verify' => $settings['email_verify'],
        'two_factor' => $settings['two_factor'],
        'risk' => $settings['risk'],
    ];
}

function gc_admin_settings_update(array $input): array
{
    $current = gc_settings_load();

    if (isset($input['registration']) && is_array($input['registration'])) {
        $reg = $input['registration'];
        if (array_key_exists('allowed_email_suffixes', $reg)) {
            $raw = is_array($reg['allowed_email_suffixes']) ? $reg['allowed_email_suffixes'] : preg_split('/[\s,;]+/', (string)$reg['allowed_email_suffixes']);
            $normalized = gc_normalize_suffix_list(is_array($raw) ? $raw : []);
            if (count($normalized) === 0) {
                gc_fail('邮箱后缀白名单不能为空；如需放开全部邮箱后缀请填写 *', 400, 'validation_error');
            }
            $current['registration']['allowed_email_suffixes'] = $normalized;
        }
        if (array_key_exists('require_email_verification', $reg)) {
            $current['registration']['require_email_verification'] = (bool)$reg['require_email_verification'];
        }
    }

    if (isset($input['smtp']) && is_array($input['smtp'])) {
        $smtp = $input['smtp'];
        if (array_key_exists('host', $smtp)) {
            $host = trim((string)$smtp['host']);
            if (strlen($host) > 255) {
                gc_fail('SMTP 主机长度不能超过 255', 400, 'validation_error');
            }
            $current['smtp']['host'] = $host;
        }
        if (array_key_exists('port', $smtp)) {
            $port = (int)$smtp['port'];
            if ($port < 1 || $port > 65535) {
                gc_fail('SMTP 端口需为 1–65535', 400, 'validation_error');
            }
            $current['smtp']['port'] = $port;
        }
        if (array_key_exists('secure', $smtp)) {
            $secure = strtolower(trim((string)$smtp['secure']));
            if (!in_array($secure, ['ssl', 'tls', 'none'], true)) {
                gc_fail('SMTP 加密方式无效', 400, 'validation_error');
            }
            $current['smtp']['secure'] = $secure;
        }
        if (array_key_exists('username', $smtp)) {
            $current['smtp']['username'] = trim((string)$smtp['username']);
        }
        if (!empty($smtp['clear_password'])) {
            $current['smtp']['password'] = '';
        } elseif (array_key_exists('password', $smtp) && (string)$smtp['password'] !== '') {
            $current['smtp']['password'] = (string)$smtp['password'];
        }
        if (array_key_exists('from_email', $smtp)) {
            $fromEmail = trim((string)$smtp['from_email']);
            if ($fromEmail !== '' && filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
                gc_fail('发件邮箱格式不正确', 400, 'validation_error');
            }
            $current['smtp']['from_email'] = $fromEmail;
        }
        if (array_key_exists('from_name', $smtp)) {
            $current['smtp']['from_name'] = mb_substr(trim((string)$smtp['from_name']), 0, 100, 'UTF-8');
        }
        if (array_key_exists('timeout', $smtp)) {
            $timeout = (int)$smtp['timeout'];
            $current['smtp']['timeout'] = max(3, min(60, $timeout));
        }
    }

    if (isset($input['email_verify']) && is_array($input['email_verify'])) {
        $ev = $input['email_verify'];
        $limits = [
            'code_ttl_minutes' => [1, 1440],
            'max_requests' => [1, 10000],
            'window_minutes' => [1, 1440],
            'block_minutes' => [1, 10080],
            'max_attempts' => [1, 20],
        ];
        foreach ($limits as $key => $range) {
            if (array_key_exists($key, $ev)) {
                $val = (int)$ev[$key];
                if ($val < $range[0] || $val > $range[1]) {
                    gc_fail('邮件验证参数超出范围：' . $key, 400, 'validation_error');
                }
                $current['email_verify'][$key] = $val;
            }
        }
    }

    if (isset($input['two_factor']) && is_array($input['two_factor'])) {
        $tf = $input['two_factor'];
        foreach (['allow_totp', 'allow_email'] as $key) {
            if (array_key_exists($key, $tf)) {
                $current['two_factor'][$key] = (bool)$tf[$key];
            }
        }
        if (array_key_exists('code_ttl_minutes', $tf)) {
            $val = (int)$tf['code_ttl_minutes'];
            if ($val < 1 || $val > 60) {
                gc_fail('2FA 验证码有效期需为 1–60 分钟', 400, 'validation_error');
            }
            $current['two_factor']['code_ttl_minutes'] = $val;
        }
        if (array_key_exists('totp_issuer', $tf)) {
            $issuer = trim((string)$tf['totp_issuer']);
            $current['two_factor']['totp_issuer'] = $issuer !== '' ? mb_substr($issuer, 0, 50, 'UTF-8') : '雾港·纸月';
        }
    }

    if (isset($input['risk']) && is_array($input['risk'])) {
        $risk = $input['risk'];
        foreach (['enabled', 'trust_proxy'] as $key) {
            if (array_key_exists($key, $risk)) {
                $current['risk'][$key] = (bool)$risk[$key];
            }
        }
    }

    if (!gc_settings_save($current)) {
        gc_fail('设置保存失败，请检查 api/storage 目录是否可写', 500, 'settings_save_failed');
    }
    return gc_admin_settings_view();
}

/* ------------------------------------------------------------------ */
/* 管理员创建用户（不受注册邮箱后缀白名单限制）                          */
/* ------------------------------------------------------------------ */

function gc_admin_create_user(array $input, int $actorId): array
{
    $username = gc_normalize_username((string)($input['username'] ?? ''));
    $email = gc_normalize_email((string)($input['email'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $password2 = array_key_exists('password2', $input) ? (string)$input['password2'] : null;
    $nickname = trim((string)($input['nickname'] ?? ($input['displayName'] ?? '')));
    $role = strtolower(trim((string)($input['role'] ?? 'user')));
    $status = strtolower(trim((string)($input['status'] ?? 'active')));

    if (!in_array($role, ['user', 'super_admin'], true)) {
        gc_fail('无效的角色值', 400, 'invalid_role');
    }
    if (!in_array($status, ['active', 'disabled'], true)) {
        gc_fail('无效的状态值', 400, 'invalid_status');
    }
    $error = gc_validate_username($username);
    if ($error === null) {
        $error = gc_validate_email($email);
    }
    if ($error === null) {
        $error = gc_validate_password($password);
    }
    if ($error === null && $password2 !== null && $password2 !== '' && $password !== $password2) {
        $error = '两次输入的密码不一致';
    }
    if ($error === null && $nickname !== '') {
        $error = gc_validate_nickname($nickname);
    }
    if ($error !== null) {
        gc_fail($error, 400, 'validation_error');
    }
    if ($nickname === '') {
        $nickname = $username;
    }
    if (gc_username_exists($username)) {
        gc_fail('该用户名已被注册', 409, 'username_taken');
    }
    if (gc_email_exists($email)) {
        gc_fail('该邮箱已被注册', 409, 'email_taken');
    }

    try {
        $row = gc_create_user([
            'uuid' => gc_uuid_v4(),
            'username' => $username,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'display_name' => $nickname,
            'description' => '',
            'role' => $role,
            'status' => $status,
            'email_verified' => 0,
        ]);
    } catch (PDOException $e) {
        if ((string)$e->getCode() === '23000') {
            gc_fail('用户名或邮箱已被注册', 409, 'account_taken');
        }
        gc_fail('创建用户失败，请稍后重试', 500, 'user_create_failed');
    }
    gc_risk_log('admin_user_created', 'by=' . $actorId . ';username=' . $username . ';role=' . $role, null, (int)$row['id']);
    return $row;
}
