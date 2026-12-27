<?php
/**
 * GET  /api/auth/two_factor.php        获取当前二级验证配置
 * POST /api/auth/two_factor.php        设置二级验证
 *      action: setup_totp | confirm_totp | cancel_totp | enable_email | disable
 *      说明：启用 / 切换 / 关闭 2FA 前必须校验当前登录密码（body.password）；
 *            TOTP 待确认密钥仅保存在会话中（10 分钟有效），确认后才写入数据库。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_start_session();
$user = gc_require_user();
$userId = (int)$user['id'];

/** 会话中待确认 TOTP 密钥的存储键与有效期（秒） */
const GC_TOTP_PENDING_KEY = 'gc_totp_pending';
const GC_TOTP_PENDING_TTL = 600;

if (gc_request_method() === 'GET') {
    $method = (string)($user['two_factor_method'] ?? 'none');
    $settings = gc_settings_load();
    gc_ok([
        'two_factor' => [
            'method' => in_array($method, ['totp', 'email'], true) ? $method : 'none',
            'totp_configured' => (string)($user['totp_secret'] ?? '') !== '',
            'email' => (string)($user['email'] ?? ''),
            'email_masked' => gc_mask_email((string)($user['email'] ?? '')),
            'email_available' => gc_two_factor_email_available(),
            'totp_available' => gc_two_factor_totp_available(),
            'smtp_configured' => gc_smtp_configured(),
            'totp_issuer' => (string)($settings['two_factor']['totp_issuer'] ?? '雾港·纸月'),
        ],
    ]);
}

gc_require_method('POST');
gc_require_same_origin();

$input = gc_read_input();
$action = strtolower(trim((string)($input['action'] ?? '')));

/**
 * 2FA 高危变更前的二次确认：校验当前登录密码
 */
function gc_two_factor_require_password(array $user, array $input, string $action): void
{
    $password = (string)($input['password'] ?? '');
    if ($password === '') {
        gc_fail('请输入当前登录密码', 400, 'password_required');
    }
    $hash = (string)($user['password_hash'] ?? '');
    if ($hash === '') {
        gc_fail('当前账号未设置登录密码', 400, 'no_password');
    }
    if (!password_verify($password, $hash)) {
        gc_risk_log('two_factor_reauth_failed', 'action=' . $action, null, (int)$user['id']);
        gc_fail('当前登录密码不正确', 400, 'invalid_password');
    }
}

/**
 * 读取会话中的待确认 TOTP 密钥；不存在或已过期时返回空串并清理
 */
function gc_two_factor_pending_secret(): string
{
    $pending = $_SESSION[GC_TOTP_PENDING_KEY] ?? null;
    if (!is_array($pending) || empty($pending['secret'])) {
        unset($_SESSION[GC_TOTP_PENDING_KEY]);
        return '';
    }
    if (time() - (int)($pending['created_at'] ?? 0) > GC_TOTP_PENDING_TTL) {
        unset($_SESSION[GC_TOTP_PENDING_KEY]);
        return '';
    }
    return (string)$pending['secret'];
}

/**
 * 将当前登录设备标记为受信任；并把该用户其他设备重置为需要二次验证
 */
function gc_two_factor_apply_current_device(int $userId): void
{
    $sessionRow = gc_session_current_row();
    $deviceId = $sessionRow && !empty($sessionRow['device_id']) ? (int)$sessionRow['device_id'] : 0;
    if ($deviceId <= 0) {
        $device = gc_device_ensure($userId, true);
        $deviceId = (int)$device['id'];
    }
    $table = gc_table('login_devices');
    $stmt = gc_db()->prepare("UPDATE {$table} SET two_factor_verified = 0 WHERE user_id = ? AND id <> ?");
    $stmt->execute([$userId, $deviceId]);
    gc_device_mark_trusted($deviceId);
}

if ($action === 'setup_totp') {
    gc_two_factor_require_password($user, $input, 'setup_totp');
    if (!gc_two_factor_totp_available()) {
        gc_fail('管理员已关闭 2FA 随机码功能', 403, 'totp_disabled');
    }
    $method = (string)($user['two_factor_method'] ?? 'none');
    if ($method === 'totp' && (string)($user['totp_secret'] ?? '') !== '') {
        gc_fail('已启用 2FA 随机码，如需重新设置请先关闭二级验证', 409, 'totp_already_enabled');
    }
    $secret = gc_totp_generate_secret(20);
    // 待确认密钥只保存在会话中，确认前不写库；取消、过期或重新登录即失效
    $_SESSION[GC_TOTP_PENDING_KEY] = ['secret' => $secret, 'created_at' => time()];
    $settings = gc_settings_load();
    $issuer = (string)($settings['two_factor']['totp_issuer'] ?? '雾港·纸月');
    $email = (string)($user['email'] ?? '');
    $account = $email !== '' ? $email : (string)($user['username'] ?? '');
    gc_ok([
        'message' => '请使用身份验证器扫码或手动添加密钥，并输入验证码确认',
        'secret' => $secret,
        'otpauth_uri' => gc_totp_uri($issuer, $account, $secret),
        'user' => gc_public_user($user),
    ]);
}

if ($action === 'confirm_totp') {
    if (!gc_two_factor_totp_available()) {
        gc_fail('管理员已关闭 2FA 随机码功能', 403, 'totp_disabled');
    }
    $secret = gc_two_factor_pending_secret();
    if ($secret === '') {
        gc_fail('请先验证当前登录密码并重新获取 2FA 密钥', 400, 'totp_not_setup');
    }
    $code = trim((string)($input['code'] ?? ''));
    if (!preg_match('/^\d{6}$/', $code)) {
        gc_fail('请输入 6 位数字验证码', 400, 'invalid_code');
    }
    $step = gc_totp_verify_step($secret, $code);
    if ($step === null) {
        gc_fail('验证码错误，请检查设备时间是否准确', 400, 'invalid_code');
    }
    // 防重放：确认用过的验证码在同一时间步内不能再用于登录
    if (!gc_totp_consume_step($userId, $step)) {
        gc_fail('该验证码已使用，请等待下一次动态码', 400, 'code_replayed');
    }
    $fresh = gc_update_user_two_factor($userId, 'totp', $secret, false);
    unset($_SESSION[GC_TOTP_PENDING_KEY]);
    gc_two_factor_apply_current_device($userId);
    gc_risk_log('two_factor_changed', 'method=totp', null, $userId);
    gc_ok(['message' => '已开启 2FA 随机码', 'user' => gc_public_user($fresh ?: $user)]);
}

if ($action === 'cancel_totp') {
    unset($_SESSION[GC_TOTP_PENDING_KEY]);
    gc_ok(['message' => '已取消 2FA 设置']);
}

if ($action === 'enable_email') {
    gc_two_factor_require_password($user, $input, 'enable_email');
    if (!gc_two_factor_email_available()) {
        gc_fail('邮箱验证码服务尚未配置或已关闭，无法启用', 503, 'smtp_not_configured');
    }
    $email = (string)($user['email'] ?? '');
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        gc_fail('当前账号未绑定可用邮箱，无法启用邮箱验证码', 400, 'email_unavailable');
    }
    $fresh = gc_update_user_two_factor($userId, 'email', null, true);
    unset($_SESSION[GC_TOTP_PENDING_KEY]);
    gc_two_factor_apply_current_device($userId);
    gc_risk_log('two_factor_changed', 'method=email', null, $userId);
    gc_ok(['message' => '已开启邮箱验证码二次验证', 'user' => gc_public_user($fresh ?: $user)]);
}

if ($action === 'disable') {
    gc_two_factor_require_password($user, $input, 'disable');
    $fresh = gc_update_user_two_factor($userId, 'none', null, true);
    unset($_SESSION[GC_TOTP_PENDING_KEY]);
    // 关闭后设备信任标记全部清除，重新开启时需重新验证
    $table = gc_table('login_devices');
    $stmt = gc_db()->prepare("UPDATE {$table} SET two_factor_verified = 0 WHERE user_id = ?");
    $stmt->execute([$userId]);
    gc_risk_log('two_factor_changed', 'method=none(disabled)', null, $userId);
    gc_ok(['message' => '已关闭二级验证', 'user' => gc_public_user($fresh ?: $user)]);
}

gc_fail('无效的操作', 400, 'invalid_action');
