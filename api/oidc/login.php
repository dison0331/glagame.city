<?php
/**
 * GET /api/oidc/login.php?redirect=/uc/
 * 发起 Halo OIDC 授权（授权码 + PKCE S256 + state + nonce）
 * 说明：仅在 api/config.php 中 oidc.enabled = true 且填写客户端凭据后可用。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/oidc.php';

if (!gc_oidc_enabled()) {
    gc_html_message('未启用 Halo 登录', 'OIDC 登录尚未配置，请先在 api/config.php 中启用并填写 Halo OIDC 应用凭据。', '/login');
}

try {
    gc_start_session();
    $cfg = gc_oidc_config();
    $discovery = gc_oidc_discovery();

    $verifier = gc_b64url_encode(random_bytes(32));
    $challenge = gc_b64url_encode(hash('sha256', $verifier, true));
    $state = gc_b64url_encode(random_bytes(32));
    $nonce = gc_b64url_encode(random_bytes(32));
    $redirect = gc_safe_local_path((string)($_GET['redirect'] ?? ''), '');

    $_SESSION['oidc_tx'] = [
        'state' => $state,
        'nonce' => $nonce,
        'verifier' => $verifier,
        'redirect' => $redirect,
        'created_at' => time(),
    ];

    $scopes = $cfg['scopes'] ?? ['openid', 'profile', 'email'];
    if (!is_array($scopes) || count($scopes) === 0) {
        $scopes = ['openid', 'profile', 'email'];
    }

    $params = [
        'response_type' => 'code',
        'client_id' => (string)$cfg['client_id'],
        'redirect_uri' => gc_oidc_redirect_uri(),
        'scope' => implode(' ', array_map('strval', $scopes)),
        'state' => $state,
        'nonce' => $nonce,
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
    ];
    $authorize = (string)$discovery['authorization_endpoint'];
    $separator = strpos($authorize, '?') === false ? '?' : '&';
    $url = $authorize . $separator . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

    header('Cache-Control: no-store');
    header('Location: ' . $url, true, 302);
    exit;
} catch (Throwable $e) {
    gc_html_message('Halo 登录失败', $e->getMessage(), '/login');
}
