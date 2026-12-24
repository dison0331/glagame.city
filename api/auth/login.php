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
if (!$row || !isset($row['password_hash']) || $row['password_hash'] === null || $row['password_hash'] === '') {
    // 统一提示，避免枚举账号
    gc_fail('账号或密码错误', 401, 'invalid_credentials');
}
if (!password_verify($password, (string)$row['password_hash'])) {
    gc_fail('账号或密码错误', 401, 'invalid_credentials');
}
if ((string)($row['status'] ?? 'active') !== 'active') {
    gc_fail('账号已被禁用，请联系管理员', 403, 'account_disabled');
}

// 算法升级时自动重算哈希
if (password_needs_rehash((string)$row['password_hash'], PASSWORD_DEFAULT)) {
    gc_update_user_password((int)$row['id'], password_hash($password, PASSWORD_DEFAULT));
}

$row = gc_login_session($row);
gc_ok([
    'message' => '登录成功',
    'user' => gc_public_user($row),
]);
