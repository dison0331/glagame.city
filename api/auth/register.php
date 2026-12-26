<?php
/**
 * POST /api/auth/register.php
 * 注册：body JSON { username, email, password, password2?, nickname? }
 * 成功返回 201 + user，并自动登录（写入会话）。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('POST');
gc_require_same_origin();
gc_require_ip_allowed();
gc_start_session();

$input = gc_read_input();
$username = gc_normalize_username((string)($input['username'] ?? ''));
$email = gc_normalize_email((string)($input['email'] ?? ''));
$password = (string)($input['password'] ?? '');
$password2 = array_key_exists('password2', $input) ? (string)$input['password2'] : null;
$nicknameRaw = (string)($input['nickname'] ?? ($input['displayName'] ?? ''));
$nickname = trim($nicknameRaw);
$emailCode = trim((string)($input['code'] ?? ($input['emailCode'] ?? '')));

$error = gc_validate_username($username);
if ($error === null) {
    $error = gc_validate_email($email);
}
if ($error === null) {
    $error = gc_validate_password($password);
}
if ($error === null && $password2 !== null && $password2 !== '') {
    if ($password !== $password2) {
        $error = '两次输入的密码不一致';
    }
}
if ($error === null && $nickname !== '') {
    $error = gc_validate_nickname($nickname);
}
if ($error !== null) {
    gc_fail($error, 400, 'validation_error');
}

// 普通注册：邮箱后缀白名单（管理员后台创建用户不受此限制）
if (!gc_email_suffix_allowed($email)) {
    $suffixes = gc_settings_load()['registration']['allowed_email_suffixes'];
    gc_fail('该邮箱后缀暂不支持注册' . ($suffixes ? '（允许：' . implode('、', $suffixes) . '）' : ''), 400, 'email_suffix_not_allowed');
}

if ($nickname === '') {
    $nickname = $username;
}

if (gc_username_exists($username)) {
    gc_fail('该用户名已被注册', 409, 'username_taken');
}
if (gc_email_exists($email)) {
    gc_fail('该邮箱已被注册', 409, 'email_taken');
}

// 邮箱验证码：仅在 SMTP 已配置且开启 require_email_verification 时强制要求
$needEmailVerify = gc_email_verification_required();
if ($needEmailVerify) {
    if ($emailCode === '') {
        gc_fail('请输入邮箱验证码', 400, 'email_code_required');
    }
    gc_email_code_verify($email, 'register', $emailCode);
}

$uuid = gc_uuid_v4();
$passwordHash = password_hash($password, PASSWORD_DEFAULT);

try {
    $row = gc_create_user([
        'uuid' => $uuid,
        'username' => $username,
        'email' => $email,
        'password_hash' => $passwordHash,
        'display_name' => $nickname,
        'description' => '',
        'role' => 'user',
        'status' => 'active',
        'email_verified' => $needEmailVerify ? 1 : 0,
    ]);
} catch (PDOException $e) {
    // 并发下由唯一索引兜底
    if ((string)$e->getCode() === '23000') {
        gc_fail('用户名或邮箱已被注册', 409, 'account_taken');
    }
    gc_fail('注册失败，请稍后重试', 500, 'register_failed');
}

$device = gc_device_ensure((int)$row['id'], false);
$row = gc_login_session($row, (int)$device['id']);
gc_ok([
    'message' => '注册成功',
    'user' => gc_public_user($row),
], 201);
