<?php
/**
 * POST /api/admin/user.php
 * 管理员：修改用户角色 / 账号状态
 * body JSON: { id, role?, status? }
 *   role:   user | super_admin
 *   status: active | disabled
 * 安全：不能降级/禁用当前登录账号；系统至少保留一个可用管理员。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin.php';

gc_require_method('POST');
gc_require_same_origin();
$actor = gc_require_admin();

$input = gc_read_input();
$targetId = (int)($input['id'] ?? 0);
$newRole = array_key_exists('role', $input) && $input['role'] !== null && $input['role'] !== ''
    ? (string)$input['role']
    : null;
$newStatus = array_key_exists('status', $input) && $input['status'] !== null && $input['status'] !== ''
    ? (string)$input['status']
    : null;

$row = gc_admin_update_user((int)$actor['id'], $targetId, $newRole, $newStatus);

gc_ok([
    'message' => '用户信息已更新',
    'user' => gc_public_user($row),
]);
