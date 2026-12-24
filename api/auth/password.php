<?php
/**
 * POST /api/auth/password.php
 * 修改密码：body JSON { oldPassword, newPassword, newPassword2 }
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('POST');
gc_require_same_origin();
gc_start_session();

$user = gc_require_user();
$input = gc_read_input();

$oldPassword = (string)($input['oldPassword'] ?? '');
$newPassword = (string)($input['newPassword'] ?? '');
$newPassword2 = (string)($input['newPassword2'] ?? '');

if ($oldPassword === '') {
    gc_fail('请输入旧密码', 400, 'validation_error');
}
if ($newPassword === '') {
    gc_fail('请输入新密码', 400, 'validation_error');
}
if ($newPassword2 !== '' && $newPassword !== $newPassword2) {
    gc_fail('两次输入的新密码不一致', 400, 'validation_error');
}
$error = gc_validate_password($newPassword);
if ($error !== null) {
    gc_fail($error, 400, 'validation_error');
}

$hash = (string)($user['password_hash'] ?? '');
if ($hash === '') {
    gc_fail('当前账号未设置登录密码', 400, 'no_password');
}
if (!password_verify($oldPassword, $hash)) {
    gc_fail('旧密码不正确', 400, 'invalid_old_password');
}

gc_update_user_password((int)$user['id'], password_hash($newPassword, PASSWORD_DEFAULT));

gc_ok(['message' => '密码修改成功']);
