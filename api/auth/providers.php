<?php
/**
 * GET /api/auth/providers.php
 * 登录方式探测（供 /login 按需显示第三方登录入口，不泄露密钥）
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('GET');

$oidc = gc_config()['oidc'] ?? [];
$enabled = !empty($oidc['enabled'])
    && trim((string)($oidc['issuer'] ?? '')) !== ''
    && trim((string)($oidc['client_id'] ?? '')) !== '';

gc_ok([
    'oidc' => [
        'enabled' => $enabled,
        'name' => 'Halo',
        'loginUrl' => '/api/oidc/login.php',
    ],
]);
