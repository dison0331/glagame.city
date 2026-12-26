<?php
/**
 * POST /api/auth/email_code.php
 * 申请邮箱验证码（当前用于注册）
 * body JSON: { email, purpose? }
 * 限流：按 IP 统计申请次数（默认 10 分钟 10 次），超限临时封禁 30 分钟并记入风控日志。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('POST');
gc_require_same_origin();
gc_require_ip_allowed();
gc_start_session();

$input = gc_read_input();
$email = gc_normalize_email((string)($input['email'] ?? ''));
$purpose = strtolower(trim((string)($input['purpose'] ?? 'register')));
if ($purpose === '') {
    $purpose = 'register';
}
if (!in_array($purpose, ['register'], true)) {
    // login_2fa 验证码在登录流程中由后端自动发送 / 重发，不对外开放此入口
    gc_fail('不支持通过此接口申请该用途的验证码', 400, 'invalid_purpose');
}

$error = gc_validate_email($email);
if ($error !== null) {
    gc_fail($error, 400, 'validation_error');
}
if (!gc_email_suffix_allowed($email)) {
    $suffixes = gc_settings_load()['registration']['allowed_email_suffixes'];
    gc_fail('该邮箱后缀暂不支持注册' . ($suffixes ? '（允许：' . implode('、', $suffixes) . '）' : ''), 400, 'email_suffix_not_allowed');
}
if (gc_email_exists($email)) {
    gc_fail('该邮箱已被注册，请直接登录', 409, 'email_taken');
}

$result = gc_email_code_request($email, $purpose);
gc_ok($result);
