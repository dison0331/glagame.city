<?php
/**
 * 邮箱验证码：申请（限流 + 超限临时封禁 IP + 风控上报）与校验
 * purpose: register | login_2fa
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

function gc_mask_email(string $email): string
{
    $email = strtolower(trim($email));
    $at = strrpos($email, '@');
    if ($at === false) {
        return $email !== '' ? substr($email, 0, 2) . '***' : '';
    }
    $local = substr($email, 0, $at);
    $domain = substr($email, $at);
    $head = substr($local, 0, min(2, strlen($local)));
    return $head . '***' . $domain;
}

function gc_email_code_subject_body(string $purpose, string $code, int $ttlMinutes): array
{
    switch ($purpose) {
        case 'login_2fa':
            return [
                '【雾港·纸月】登录二次验证码',
                "您正在登录 雾港·纸月，二次验证码为：{$code}\n\n"
                . "验证码 {$ttlMinutes} 分钟内有效。如非本人操作，请立即修改密码并检查账号安全。\n",
            ];
        case 'register':
        default:
            return [
                '【雾港·纸月】注册邮箱验证码',
                "您正在注册 雾港·纸月 账号，邮箱验证码为：{$code}\n\n"
                . "验证码 {$ttlMinutes} 分钟内有效。如非本人操作，请忽略本邮件。\n",
            ];
    }
}

/**
 * 申请发送邮箱验证码
 * - 按 IP 统计窗口内申请次数，超限则临时封禁该 IP（默认 10 分钟 10 次，超限封禁 30 分钟）
 * - 成功返回 ['expiresIn' => 秒, 'message' => ...]
 */
function gc_email_code_request(string $email, string $purpose = 'register', ?string $ip = null): array
{
    $email = gc_normalize_email($email);
    $purpose = strtolower(trim($purpose)) ?: 'register';
    if (!in_array($purpose, ['register', 'login_2fa'], true)) {
        gc_fail('无效的验证码用途', 400, 'invalid_purpose');
    }
    $error = gc_validate_email($email);
    if ($error !== null) {
        gc_fail($error, 400, 'validation_error');
    }
    if ($purpose === 'register' && !gc_email_suffix_allowed($email)) {
        gc_fail('该邮箱后缀暂不支持注册', 400, 'email_suffix_not_allowed');
    }
    if (!gc_smtp_configured()) {
        gc_fail('SMTP 邮件服务尚未配置，无法发送验证码', 503, 'smtp_not_configured');
    }

    $ip = $ip !== null ? $ip : gc_client_ip();
    $settings = gc_settings_load();
    $verifyCfg = $settings['email_verify'];
    $maxRequests = (int)$verifyCfg['max_requests'];
    $windowMinutes = (int)$verifyCfg['window_minutes'];
    $blockMinutes = (int)$verifyCfg['block_minutes'];
    if ($purpose === 'login_2fa') {
        $ttlMinutes = (int)($settings['two_factor']['code_ttl_minutes'] ?? $verifyCfg['code_ttl_minutes']);
    } else {
        $ttlMinutes = (int)$verifyCfg['code_ttl_minutes'];
    }
    if ($ttlMinutes < 1) {
        $ttlMinutes = 10;
    }

    // 1) 频控：窗口内次数超限 → 临时封禁 IP + 风控上报
    if ($ip !== '') {
        $count = gc_risk_count_events('email_code_request', $ip, $windowMinutes);
        if ($count >= $maxRequests) {
            gc_risk_log(
                'email_code_rate_limit',
                'ip=' . $ip . ';count=' . $count . ';window=' . $windowMinutes . 'min;block=' . $blockMinutes . 'min;purpose=' . $purpose,
                $ip
            );
            if (!empty($settings['risk']['enabled'])) {
                gc_ip_block_add($ip, 'temp', '邮箱验证码申请过于频繁（' . $windowMinutes . ' 分钟内 ' . $count . ' 次）', $blockMinutes, null);
            }
            gc_fail(
                '验证码申请过于频繁，当前 IP 已被临时限制注册 ' . $blockMinutes . ' 分钟',
                429,
                'email_code_rate_limited'
            );
        }
        // 记录本次申请（用于后续频控统计，发送失败也计入申请次数）
        gc_risk_log('email_code_request', 'purpose=' . $purpose . ';email=' . gc_mask_email($email), $ip);
    }

    // 2) 生成并保存验证码（旧的未使用验证码作废）
    $code = (string)random_int(100000, 999999);
    $now = gc_now();
    $expiresAt = date('Y-m-d H:i:s', time() + $ttlMinutes * 60);
    $pdo = gc_db();
    $table = gc_table('email_codes');
    try {
        $pdo->beginTransaction();
        $invalidate = $pdo->prepare(
            "UPDATE {$table} SET used_at = ? WHERE email = ? AND purpose = ? AND used_at IS NULL"
        );
        $invalidate->execute([$now, $email, $purpose]);
        $insert = $pdo->prepare(
            "INSERT INTO {$table} (email, purpose, code_hash, ip, attempts, expires_at, used_at, created_at)
             VALUES (?, ?, ?, ?, 0, ?, NULL, ?)"
        );
        $insert->execute([$email, $purpose, password_hash($code, PASSWORD_DEFAULT), $ip, $expiresAt, $now]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[gc-email-code] 保存验证码失败：' . $e->getMessage());
        gc_fail('验证码生成失败，请稍后重试', 500, 'email_code_save_failed');
    }

    // 3) 发送邮件（HTML 使用 docs/mail rev.html 模板，另附纯文本兜底）
    list($subject, $body) = gc_email_code_subject_body($purpose, $code, $ttlMinutes);
    $htmlType = $purpose === 'login_2fa' ? '登录' : '注册';
    $html = gc_mail_render_code_html($code, $email, $ttlMinutes, $htmlType);
    try {
        gc_smtp_send($email, $subject, $body, $html);
    } catch (Throwable $e) {
        error_log('[gc-email-code] SMTP 发送失败：' . $e->getMessage());
        gc_risk_log('email_code_send_failed', 'purpose=' . $purpose . ';email=' . gc_mask_email($email) . ';err=' . mb_substr($e->getMessage(), 0, 120, 'UTF-8'), $ip);
        gc_fail('验证码邮件发送失败，请稍后重试', 502, 'smtp_failed');
    }

    return [
        'expiresIn' => $ttlMinutes * 60,
        'message' => '验证码已发送，请查收邮箱',
    ];
}

/**
 * 校验邮箱验证码；失败直接 gc_fail
 */
function gc_email_code_verify(string $email, string $purpose, string $code, ?int $userId = null): void
{
    $email = gc_normalize_email($email);
    $purpose = strtolower(trim($purpose)) ?: 'register';
    $code = trim($code);
    if (!preg_match('/^\d{6}$/', $code)) {
        gc_fail('请输入 6 位数字验证码', 400, 'invalid_code');
    }
    $table = gc_table('email_codes');
    $pdo = gc_db();
    $stmt = $pdo->prepare(
        "SELECT * FROM {$table} WHERE email = ? AND purpose = ? AND used_at IS NULL ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$email, $purpose]);
    $row = $stmt->fetch();
    if (!$row) {
        gc_fail('验证码无效或已过期，请重新获取', 400, 'invalid_code');
    }
    $now = gc_now();
    if ((string)$row['expires_at'] < $now) {
        $pdo->prepare("UPDATE {$table} SET used_at = ? WHERE id = ?")->execute([$now, (int)$row['id']]);
        gc_fail('验证码已过期，请重新获取', 400, 'code_expired');
    }
    $maxAttempts = (int)(gc_settings_load()['email_verify']['max_attempts'] ?? 5);
    $attempts = (int)$row['attempts'];
    if ($attempts >= $maxAttempts) {
        $pdo->prepare("UPDATE {$table} SET used_at = ? WHERE id = ?")->execute([$now, (int)$row['id']]);
        gc_fail('验证码错误次数过多，请重新获取', 400, 'code_attempts_exceeded');
    }

    if (!password_verify($code, (string)$row['code_hash'])) {
        $newAttempts = $attempts + 1;
        if ($newAttempts >= $maxAttempts) {
            $pdo->prepare("UPDATE {$table} SET attempts = ?, used_at = ? WHERE id = ?")->execute([$newAttempts, $now, (int)$row['id']]);
            gc_risk_log('email_code_failed', 'purpose=' . $purpose . ';email=' . gc_mask_email($email) . ';attempts=' . $newAttempts, null, $userId);
            gc_fail('验证码错误次数过多，请重新获取', 400, 'code_attempts_exceeded');
        }
        $pdo->prepare("UPDATE {$table} SET attempts = ? WHERE id = ?")->execute([$newAttempts, (int)$row['id']]);
        gc_risk_log('email_code_failed', 'purpose=' . $purpose . ';email=' . gc_mask_email($email) . ';attempts=' . $newAttempts, null, $userId);
        gc_fail('验证码错误', 400, 'invalid_code');
    }

    $pdo->prepare("UPDATE {$table} SET used_at = ? WHERE id = ?")->execute([$now, (int)$row['id']]);
}
