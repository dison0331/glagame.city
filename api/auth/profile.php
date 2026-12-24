<?php
/**
 * POST /api/auth/profile.php
 * 修改资料：body JSON { displayName, description }
 * 昵称（displayName）允许重复；用户名 / 邮箱 / UUID 不可在此修改。
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_require_method('POST');
gc_require_same_origin();
gc_start_session();

$user = gc_require_user();
$input = gc_read_input();

$displayName = trim((string)($input['displayName'] ?? ($input['nickname'] ?? '')));
$description = (string)($input['description'] ?? ($input['desc'] ?? ''));

if ($displayName === '') {
    gc_fail('请填写显示名称', 400, 'validation_error');
}
$error = gc_validate_nickname($displayName);
if ($error === null) {
    $error = gc_validate_description($description);
}
if ($error !== null) {
    gc_fail($error, 400, 'validation_error');
}

$row = gc_update_user_profile((int)$user['id'], $displayName, $description);
if (!$row) {
    gc_fail('保存失败，请稍后重试', 500, 'profile_update_failed');
}

gc_ok([
    'message' => '保存成功',
    'user' => gc_public_user($row),
]);
