<?php
/**
 * GET  /api/auth/devices.php         当前用户的登录设备列表（含当前设备 / 在线状态 / 历史设备）
 * POST /api/auth/devices.php         body: { action: 'remove', id }
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';

gc_start_session();
$user = gc_require_user();
$userId = (int)$user['id'];

if (gc_request_method() === 'GET') {
    $sessionRow = gc_session_current_row();
    $currentDeviceId = ($sessionRow && !empty($sessionRow['device_id'])) ? (int)$sessionRow['device_id'] : 0;
    $devices = gc_user_devices_list($userId, $currentDeviceId);
    gc_ok([
        'devices' => $devices,
        'currentDeviceId' => $currentDeviceId,
    ]);
}

gc_require_method('POST');
gc_require_same_origin();

$input = gc_read_input();
$action = strtolower(trim((string)($input['action'] ?? 'remove')));
if ($action !== 'remove') {
    gc_fail('无效的操作', 400, 'invalid_action');
}
$deviceId = (int)($input['id'] ?? 0);
if ($deviceId <= 0) {
    gc_fail('缺少设备 ID', 400, 'validation_error');
}
$sessionRow = gc_session_current_row();
$currentDeviceId = ($sessionRow && !empty($sessionRow['device_id'])) ? (int)$sessionRow['device_id'] : 0;
$result = gc_device_remove($userId, $deviceId, $currentDeviceId);

if (!empty($result['wasCurrent'])) {
    // 当前设备已被移除：立即销毁当前会话
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?? '/',
            'domain' => $params['domain'] ?? '',
            'secure' => (bool)($params['secure'] ?? false),
            'httponly' => (bool)($params['httponly'] ?? true),
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

gc_ok([
    'message' => '设备已移除',
    'wasCurrent' => !empty($result['wasCurrent']),
]);
