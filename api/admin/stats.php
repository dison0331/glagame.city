<?php
/**
 * GET /api/admin/stats.php
 * 管理员：总览统计（游戏 / 热门 / 注册用户 / 待审评论占位）
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin.php';

gc_require_method('GET');
gc_require_admin();

gc_ok(['stats' => gc_admin_stats()]);
