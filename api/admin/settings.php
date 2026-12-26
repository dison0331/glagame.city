<?php
/**
 * GET  /api/admin/settings.php   读取站点运行设置（TOML，SMTP 密码不下发）
 * POST /api/admin/settings.php   保存设置（邮箱后缀白名单 / SMTP / 验证码限流 / 2FA / 风控开关）
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin.php';

gc_require_admin();

if (gc_request_method() === 'GET') {
    gc_ok(['settings' => gc_admin_settings_view()]);
}

gc_require_method('POST');
gc_require_same_origin();

$input = gc_read_input();
$view = gc_admin_settings_update($input);
gc_risk_log('admin_settings_updated', 'by_admin', null, (int)gc_current_user()['id']);
gc_ok([
    'message' => '设置已保存',
    'settings' => $view,
]);
