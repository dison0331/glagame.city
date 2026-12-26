<?php
/**
 * GET /api/oidc/callback.php?code=...&state=...
 * Halo OIDC 回调：校验 state → 兑换令牌 → 校验 ID Token（RS256/JWKS/iss/aud/exp/nonce）
 * → UserInfo（校验 sub 一致）→ 按 issuer + sub 关联或创建用户 → 建立本站会话。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/oidc.php';

if (!gc_oidc_enabled()) {
    gc_html_message('未启用 Halo 登录', 'OIDC 登录尚未配置。', '/login');
}

gc_start_session();
$tx = isset($_SESSION['oidc_tx']) && is_array($_SESSION['oidc_tx']) ? $_SESSION['oidc_tx'] : null;
unset($_SESSION['oidc_tx']); // 一次性使用，失败也作废

try {
    if (!is_array($tx)) {
        throw new RuntimeException('登录会话已过期，请重新发起 Halo 登录。');
    }
    $createdAt = (int)($tx['created_at'] ?? 0);
    if ($createdAt <= 0 || (time() - $createdAt) > 600) {
        throw new RuntimeException('登录请求已过期，请重新发起 Halo 登录。');
    }

    if (!empty($_GET['error'])) {
        $desc = (string)($_GET['error_description'] ?? $_GET['error']);
        throw new RuntimeException('Halo 授权未完成：' . $desc);
    }

    $code = (string)($_GET['code'] ?? '');
    $state = (string)($_GET['state'] ?? '');
    if ($state === '' || !hash_equals((string)($tx['state'] ?? ''), $state)) {
        throw new RuntimeException('state 校验失败');
    }
    if ($code === '') {
        throw new RuntimeException('缺少授权码（code）');
    }

    $cfg = gc_oidc_config();
    $issuer = rtrim((string)($cfg['issuer'] ?? ''), '/');
    $discovery = gc_oidc_discovery();

    $tokens = gc_oidc_exchange_code($code, (string)($tx['verifier'] ?? ''), $discovery);
    $claims = gc_oidc_verify_id_token((string)$tokens['id_token'], (string)($tx['nonce'] ?? ''), $discovery);

    $profile = [];
    if (!empty($tokens['access_token'])) {
        $profile = gc_oidc_userinfo((string)$tokens['access_token'], $discovery);
        if ((string)($profile['sub'] ?? '') !== (string)$claims['sub']) {
            throw new RuntimeException('UserInfo 的 sub 与 ID Token 不一致');
        }
    }

    $user = gc_oidc_login_or_create($issuer, $claims, $profile);
    $device = gc_device_ensure((int)$user['id'], false);
    $user = gc_login_session($user, (int)$device['id']);

    $target = gc_safe_local_path((string)($tx['redirect'] ?? ''), '/uc/');
    header('Cache-Control: no-store');
    header('Location: ' . $target, true, 302);
    exit;
} catch (Throwable $e) {
    error_log('[gc-oidc] ' . $e->getMessage());
    gc_html_message('Halo 登录失败', $e->getMessage(), '/login');
}
