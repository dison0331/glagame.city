<?php
/**
 * POST /api/auth/two_factor_login.php
 * 登录二次验证：body JSON { action: 'verify' | 'send_email', code? }
 * 待验证状态保存在会话 $_SESSION['2fa']（登录第一步密码校验通过后写入）。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('POST');
gc_require_same_origin();
gc_start_session();

$input = gc_read_input();
$action = strtolower(trim((string)($input['action'] ?? 'verify')));
if ($action === '') {
    $action = 'verify';
}

$pending = isset($_SESSION['2fa']) && is_array($_SESSION['2fa']) ? $_SESSION['2fa'] : null;
if (!$pending) {
    gc_fail('登录验证已过期，请重新登录', 400, 'two_factor_expired');
}
$createdAt = (int)($pending['created_at'] ?? 0);
if ($createdAt <= 0 || (time() - $createdAt) > 600) {
    unset($_SESSION['2fa']);
    gc_fail('登录验证已过期，请重新登录', 400, 'two_factor_expired');
}

$userId = (int)($pending['uid'] ?? 0);
$method = (string)($pending['method'] ?? '');
$user = gc_find_user_by_id($userId);
if (!$user || (string)($user['status'] ?? 'active') !== 'active') {
    unset($_SESSION['2fa']);
    gc_fail('账号不可用，请重新登录', 403, 'account_disabled');
}
if (!gc_is_admin_role((string)($user['role'] ?? 'user'))) {
    gc_require_ip_allowed();
}
if ((string)($user['two_factor_method'] ?? 'none') !== $method) {
    unset($_SESSION['2fa']);
    gc_fail('二次验证配置已变更，请重新登录', 400, 'two_factor_changed');
}

if ($action === 'send_email') {
    if ($method !== 'email') {
        gc_fail('当前验证方式无需发送邮箱验证码', 400, 'invalid_action');
    }
    $email = (string)($user['email'] ?? '');
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        gc_fail('当前账号未绑定可用邮箱', 400, 'two_factor_email_unavailable');
    }
    if (!gc_two_factor_email_available()) {
        gc_fail('邮箱验证码服务尚未配置', 503, 'smtp_not_configured');
    }
    $result = gc_email_code_request($email, 'login_2fa');
    $pending['created_at'] = time();
    $_SESSION['2fa'] = $pending;
    gc_ok([
        'message' => '验证码已重新发送',
        'email' => gc_mask_email($email),
        'expiresIn' => (int)($result['expiresIn'] ?? 600),
    ]);
}

if ($action !== 'verify') {
    gc_fail('无效的操作', 400, 'invalid_action');
}

$code = trim((string)($input['code'] ?? ''));
if ($code === '') {
    gc_fail('请输入验证码', 400, 'validation_error');
}
$maxAttempts = (int)(gc_settings_load()['email_verify']['max_attempts'] ?? 5);
$attempts = (int)($pending['attempts'] ?? 0);
if ($attempts >= $maxAttempts) {
    unset($_SESSION['2fa']);
    gc_fail('验证码错误次数过多，请重新登录', 400, 'too_many_attempts');
}

if ($method === 'totp') {
    $secret = (string)($user['totp_secret'] ?? '');
    $step = null;
    if ($secret !== '' && preg_match('/^\d{6}$/', $code)) {
        $step = gc_totp_verify_step($secret, $code);
    }
    if ($step === null) {
        $pending['attempts'] = $attempts + 1;
        $_SESSION['2fa'] = $pending;
        gc_risk_log('two_factor_failed', 'method=totp;attempts=' . $pending['attempts'], null, $userId);
        if ($pending['attempts'] >= $maxAttempts) {
            unset($_SESSION['2fa']);
            gc_fail('验证码错误次数过多，请重新登录', 400, 'too_many_attempts');
        }
        gc_fail('验证码错误', 400, 'invalid_code');
    }
    // 防重放：同一时间步（或更早时间步）的验证码只允许使用一次
    if (!gc_totp_consume_step($userId, $step)) {
        $pending['attempts'] = $attempts + 1;
        $_SESSION['2fa'] = $pending;
        gc_risk_log('two_factor_failed', 'method=totp;reason=replayed;attempts=' . $pending['attempts'], null, $userId);
        if ($pending['attempts'] >= $maxAttempts) {
            unset($_SESSION['2fa']);
            gc_fail('验证码错误次数过多，请重新登录', 400, 'too_many_attempts');
        }
        gc_fail('该验证码已使用，请等待下一次动态码', 400, 'code_replayed');
    }
} elseif ($method === 'email') {
    $email = (string)($user['email'] ?? '');
    if ($email === '') {
        gc_fail('当前账号未绑定可用邮箱', 400, 'two_factor_email_unavailable');
    }
    // 失败会直接 gc_fail，并自动累计验证码尝试次数 / 记录风控日志
    gc_email_code_verify($email, 'login_2fa', $code, $userId);
} else {
    unset($_SESSION['2fa']);
    gc_fail('无效的二次验证方式', 400, 'invalid_two_factor_method');
}

// 校验通过：建立受信任设备 + 正式会话
unset($_SESSION['2fa']);
$device = gc_device_ensure($userId, true);
$fresh = gc_login_session($user, (int)$device['id']);
gc_ok([
    'message' => '登录成功',
    'user' => gc_public_user($fresh),
]);
