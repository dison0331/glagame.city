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
gc_start_session();

$input = gc_read_input();
$username = gc_normalize_username((string)($input['username'] ?? ''));
$email = gc_normalize_email((string)($input['email'] ?? ''));
$password = (string)($input['password'] ?? '');
$password2 = array_key_exists('password2', $input) ? (string)$input['password2'] : null;
$nicknameRaw = (string)($input['nickname'] ?? ($input['displayName'] ?? ''));
$nickname = trim($nicknameRaw);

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

if ($nickname === '') {
    $nickname = $username;
}

if (gc_username_exists($username)) {
    gc_fail('该用户名已被注册', 409, 'username_taken');
}
if (gc_email_exists($email)) {
    gc_fail('该邮箱已被注册', 409, 'email_taken');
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
        'email_verified' => 0,
    ]);
} catch (PDOException $e) {
    // 并发下由唯一索引兜底
    if ((string)$e->getCode() === '23000') {
        gc_fail('用户名或邮箱已被注册', 409, 'account_taken');
    }
    gc_fail('注册失败，请稍后重试', 500, 'register_failed');
}

$row = gc_login_session($row);
gc_ok([
    'message' => '注册成功',
    'user' => gc_public_user($row),
], 201);
