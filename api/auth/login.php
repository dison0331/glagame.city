<?php
/**
 * POST /api/auth/login.php
 * 登录：body JSON { account, password }
 * account 支持 邮箱 / 用户名 / UUID（均不区分大小写）。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('POST');
gc_require_same_origin();
gc_start_session();

$input = gc_read_input();
$account = trim((string)($input['account'] ?? ($input['username'] ?? '')));
$password = (string)($input['password'] ?? '');

if ($account === '' || $password === '') {
    gc_fail('请输入账号和密码', 400, 'validation_error');
}

$row = gc_find_user_by_account($account);

// IP 封禁拦截：非管理员账号（含不存在的账号）在密码校验之前检查，
// 避免被封 IP 通过 401/403 差异探测密码或枚举账号；
// 管理员账号允许在封禁 IP 下登录，以便进入后台管理风控 / 解除封禁。
$isAdminAccount = $row && gc_is_admin_role((string)($row['role'] ?? 'user'));
if (!$isAdminAccount) {
    gc_require_ip_allowed();
}

if (!$row || !isset($row['password_hash']) || $row['password_hash'] === null || $row['password_hash'] === '') {
    // 统一提示，避免枚举账号
    gc_risk_log('login_failed', 'account=' . mb_substr($account, 0, 5, 'UTF-8') . '***;reason=invalid');
    gc_fail('账号或密码错误', 401, 'invalid_credentials');
}
if (!password_verify($password, (string)$row['password_hash'])) {
    gc_risk_log('login_failed', 'account=' . mb_substr($account, 0, 5, 'UTF-8') . '***;reason=invalid', null, (int)$row['id']);
    gc_fail('账号或密码错误', 401, 'invalid_credentials');
}
if ((string)($row['status'] ?? 'active') !== 'active') {
    gc_risk_log('login_failed', 'reason=disabled', null, (int)$row['id']);
    gc_fail('账号已被禁用，请联系管理员', 403, 'account_disabled');
}

// 算法升级时自动重算哈希
if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
    gc_update_user_password((int)$row['id'], password_hash($password, PASSWORD_DEFAULT));
}

$twoFactorMethod = (string)($row['two_factor_method'] ?? 'none');
$deviceRow = gc_device_find_by_token((int)$row['id']);
$deviceTrusted = $deviceRow && (int)$deviceRow['two_factor_verified'] === 1;

// 二级验证：已开启 2FA 且当前设备未通过过二次验证（或被移除后重新登录）
if (in_array($twoFactorMethod, ['totp', 'email'], true) && !$deviceTrusted) {
    if ($twoFactorMethod === 'email') {
        $email = (string)($row['email'] ?? '');
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            gc_fail('当前账号未绑定可用邮箱，无法使用邮箱验证码，请联系管理员', 400, 'two_factor_email_unavailable');
        }
        if (!gc_two_factor_email_available()) {
            gc_fail('邮箱验证码服务尚未配置，请改用其他二次验证方式或联系管理员', 503, 'smtp_not_configured');
        }
    }
    // 若已有登录态，先撤销旧会话再进入待验证状态
    if (!empty($_SESSION['usid'])) {
        gc_session_revoke_current();
    }
    unset($_SESSION['uid'], $_SESSION['usid'], $_SESSION['login_at']);
    $_SESSION['2fa'] = [
        'uid' => (int)$row['id'],
        'method' => $twoFactorMethod,
        'created_at' => time(),
        'attempts' => 0,
    ];
    if ($twoFactorMethod === 'email') {
        // 发送邮箱验证码（受 IP 频控，超限会临时封禁并抛错）
        gc_email_code_request((string)$row['email'], 'login_2fa');
        gc_ok([
            'requires2fa' => true,
            'method' => 'email',
            'email' => gc_mask_email((string)$row['email']),
            'message' => '验证码已发送至邮箱',
        ]);
    }
    gc_ok([
        'requires2fa' => true,
        'method' => 'totp',
        'message' => '请输入身份验证器中的 6 位验证码',
    ]);
}

$deviceRow = gc_device_ensure((int)$row['id'], false);
$row = gc_login_session($row, (int)$deviceRow['id']);
gc_ok([
    'message' => '登录成功',
    'user' => gc_public_user($row),
]);
