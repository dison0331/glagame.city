<?php
/**
 * GET /api/admin/users.php?q=&role=&status=&page=&pageSize=
 * 管理员：用户列表（搜索 / 筛选 / 分页）
 * 权限：super_admin（或兼容的 admin）
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin.php';

gc_require_method('GET');
gc_require_admin();

$result = gc_admin_list_users([
    'q' => (string)($_GET['q'] ?? ''),
    'role' => (string)($_GET['role'] ?? ''),
    'status' => (string)($_GET['status'] ?? ''),
    'page' => (int)($_GET['page'] ?? 1),
    'pageSize' => (int)($_GET['pageSize'] ?? 10),
]);

gc_ok($result);
