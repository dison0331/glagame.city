<?php
/**
 * POST /api/auth/logout.php
 * 退出登录：销毁会话。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('POST');
gc_require_same_origin();
gc_logout_session();

gc_ok(['message' => '已退出登录']);
