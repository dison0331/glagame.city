<?php
/**
 * GET  /api/admin/risk.php   风控数据：IP 封禁列表 + 风控日志 + 当前参数
 * POST /api/admin/risk.php   body { action: 'add_blacklist' | 'add_temp' | 'remove', ip, reason?, minutes? }
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once dirname(__DIR__) . '/lib/admin.php';

$actor = gc_require_admin();
$actorId = (int)$actor['id'];

if (gc_request_method() === 'GET') {
    $settings = gc_settings_load();
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
    gc_ok([
        'blocks' => gc_ip_block_list(200),
        'logs' => gc_risk_log_list($limit),
        'policy' => [
            'email_verify' => $settings['email_verify'],
            'risk' => $settings['risk'],
            'client_ip' => gc_client_ip(),
        ],
    ]);
}

gc_require_method('POST');
gc_require_same_origin();

$input = gc_read_input();
$action = strtolower(trim((string)($input['action'] ?? '')));
$ip = trim((string)($input['ip'] ?? ''));
$reason = trim((string)($input['reason'] ?? ''));

if ($action === 'add_blacklist') {
    $row = gc_ip_block_add($ip, 'blacklist', $reason, 0, $actorId);
    gc_ok(['message' => '已添加到 IP 黑名单', 'block' => $row]);
}

if ($action === 'add_temp') {
    $settings = gc_settings_load();
    $minutes = isset($input['minutes']) && $input['minutes'] !== '' ? (int)$input['minutes'] : (int)$settings['email_verify']['block_minutes'];
    if ($minutes < 1 || $minutes > 10080) {
        gc_fail('临时封禁时长需为 1–10080 分钟', 400, 'validation_error');
    }
    $row = gc_ip_block_add($ip, 'temp', $reason, $minutes, $actorId);
    gc_ok(['message' => '已添加到临时黑名单（' . $minutes . ' 分钟）', 'block' => $row]);
}

if ($action === 'remove') {
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        gc_fail('请输入正确的 IP 地址', 400, 'invalid_ip');
    }
    $ok = gc_ip_block_remove($ip);
    if (!$ok) {
        gc_fail('该 IP 不在封禁列表中', 404, 'block_not_found');
    }
    gc_ok(['message' => '已移除该 IP 的封禁']);
}

gc_fail('无效的操作', 400, 'invalid_action');
