<?php
/**
 * CLI 工具：设置用户角色（仅命令行可执行）
 *
 * 用法：
 *   php api/tools/set_role.php <邮箱|用户名|UUID> <user|super_admin>
 *
 * 例：
 *   php api/tools/set_role.php admin@example.com super_admin
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("CLI only\n");
}

define('GC_API', true);
require_once dirname(__DIR__) . '/lib/bootstrap.php';

$args = array_slice($argv, 1);
if (count($args) < 2) {
    fwrite(STDERR, "用法: php api/tools/set_role.php <邮箱|用户名|UUID> <user|super_admin>\n");
    exit(1);
}

$account = trim((string)$args[0]);
$role = trim((string)$args[1]);
if (!in_array($role, ['user', 'super_admin', 'admin'], true)) {
    fwrite(STDERR, "角色只能是 user / super_admin / admin\n");
    exit(1);
}

$row = gc_find_user_by_account($account);
if (!$row) {
    fwrite(STDERR, "未找到用户: {$account}\n");
    exit(1);
}

$table = gc_table('users');
$stmt = gc_db()->prepare("UPDATE {$table} SET role = ?, updated_at = ? WHERE id = ?");
$stmt->execute([$role, gc_now(), (int)$row['id']]);

echo "已将 @{$row['username']} ({$row['uuid']}) 的角色设置为 {$role}\n";
