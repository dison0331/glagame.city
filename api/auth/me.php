<?php
/**
 * GET /api/auth/me.php
 * 返回当前登录用户；未登录返回 401。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('GET');
gc_start_session();

$row = gc_current_user();
if (!$row) {
    // ?optional=1：页面首屏探测登录态时返回 200 + user:null，避免控制台出现 401
    if (!empty($_GET['optional'])) {
        gc_ok(['user' => null]);
    }
    gc_fail('未登录', 401, 'unauthenticated');
}

gc_ok(['user' => gc_public_user($row)]);
