<?php
/**
 * GET /api/auth/public-config.php
 * 公开的注册 / 登录配置（不包含任何密钥）：
 * - 注册邮箱后缀白名单
 * - 注册是否需要邮箱验证码（SMTP 已配置且开启 require_email_verification）
 * - 2FA 可用方式（TOTP / 邮箱验证码）
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('GET');

$settings = gc_settings_load();
$suffixes = $settings['registration']['allowed_email_suffixes'];
$smtpConfigured = gc_smtp_configured();

gc_ok([
    'registration' => [
        'allowed_email_suffixes' => $suffixes,
        'email_verification_required' => gc_email_verification_required(),
        'smtp_configured' => $smtpConfigured,
    ],
    'two_factor' => [
        'totp_available' => gc_two_factor_totp_available(),
        'email_available' => gc_two_factor_email_available(),
        'smtp_configured' => $smtpConfigured,
    ],
]);
