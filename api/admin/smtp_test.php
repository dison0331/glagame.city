<?php
/**
 * POST /api/admin/smtp_test.php
 * 管理员：使用当前 SMTP 配置发送测试邮件
 * body JSON: { to }
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin.php';

gc_require_method('POST');
gc_require_same_origin();
$actor = gc_require_admin();

$input = gc_read_input();
$to = gc_normalize_email((string)($input['to'] ?? ''));
if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
    gc_fail('请输入正确的收件邮箱', 400, 'validation_error');
}
if (!gc_smtp_configured()) {
    gc_fail('请先填写并保存 SMTP 主机与发件邮箱', 400, 'smtp_not_configured');
}
try {
    $plain = "这是一封来自 雾港·纸月 管理后台的 SMTP 配置测试邮件。\n\n"
        . "发送时间：" . gc_now() . "\n"
        . "如果你收到此邮件，说明 SMTP 配置可用。\n";
    $html = gc_mail_render_code_html('000000', $to, 10, 'SMTP 测试');
    gc_smtp_send($to, '【雾港·纸月】SMTP 测试邮件', $plain, $html);
} catch (Throwable $e) {
    gc_risk_log('smtp_test_failed', 'to=' . gc_mask_email($to) . ';err=' . mb_substr($e->getMessage(), 0, 160, 'UTF-8'), null, (int)$actor['id']);
    gc_fail('测试邮件发送失败：' . $e->getMessage(), 502, 'smtp_failed');
}
gc_risk_log('smtp_test_sent', 'to=' . gc_mask_email($to), null, (int)$actor['id']);
gc_ok(['message' => '测试邮件已发送，请检查收件箱']);
