<?php
/**
 * POST /api/admin/user_create.php
 * 管理员创建用户（邮箱后缀白名单不适用）
 * body JSON: { username, email, password, password2?, nickname?, role?, status? }
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin.php';

gc_require_method('POST');
gc_require_same_origin();
$actor = gc_require_admin();

$input = gc_read_input();
$row = gc_admin_create_user($input, (int)$actor['id']);

gc_ok([
    'message' => '用户已创建',
    'user' => gc_public_user($row),
], 201);
