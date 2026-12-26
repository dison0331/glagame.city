<?php
/**
 * 极简 SMTP 发信客户端（PHP 7.4，无第三方依赖）
 * 支持：ssl（465）/ tls（STARTTLS，587）/ none（25）
 * 认证：AUTH LOGIN，失败尝试 AUTH PLAIN
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

function gc_smtp_read_response($socket): array
{
    $lines = [];
    $code = 0;
    while (true) {
        $line = fgets($socket, 2048);
        if ($line === false) {
            throw new RuntimeException('SMTP 读取响应失败');
        }
        $line = rtrim($line, "\r\n");
        $lines[] = $line;
        if (strlen($line) >= 3) {
            $code = (int)substr($line, 0, 3);
        }
        if (strlen($line) < 4 || $line[3] !== '-') {
            break;
        }
    }
    return [$code, $lines];
}

function gc_smtp_write_line($socket, string $line): void
{
    $data = $line . "\r\n";
    $written = @fwrite($socket, $data);
    if ($written === false || $written < strlen($data)) {
        throw new RuntimeException('SMTP 写入失败');
    }
}

function gc_smtp_expect($socket, array $expected, string $action): array
{
    list($code, $lines) = gc_smtp_read_response($socket);
    if (!in_array($code, $expected, true)) {
        throw new RuntimeException('SMTP ' . $action . '失败（' . $code . '）：' . implode(' ', $lines));
    }
    return $lines;
}

function gc_smtp_cmd($socket, string $command, array $expected, string $action): array
{
    gc_smtp_write_line($socket, $command);
    return gc_smtp_expect($socket, $expected, $action);
}

function gc_smtp_encode_header(string $text): string
{
    if (preg_match('/^[\x20-\x7E]*$/', $text)) {
        return $text;
    }
    return '=?UTF-8?B?' . base64_encode($text) . '?=';
}

/**
 * 读取验证码邮件 HTML 模板（优先 docs/mail rev.html；缺失时使用内置兼容兜底）
 */
function gc_mail_code_template(): string
{
    static $template = null;
    if ($template !== null) {
        return $template;
    }
    $root = dirname(__DIR__, 2);
    $candidates = [
        $root . '/docs/mail rev.html',
        $root . '/docs/mail-rev.html',
    ];
    foreach ($candidates as $path) {
        if (is_file($path)) {
            $raw = @file_get_contents($path);
            if ($raw !== false && trim($raw) !== '') {
                $template = $raw;
                return $template;
            }
        }
    }
    $template = '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>邮箱验证码</title></head>'
        . '<body style="margin:0;padding:32px 16px;background:#f4ead3;font-family:\'PingFang SC\',\'Microsoft YaHei\',Arial,sans-serif;color:#2a2436;">'
        . '<div style="max-width:480px;margin:0 auto;padding:28px;border-radius:22px;background:#fff;border:1px solid rgba(60,50,40,.1);">'
        . '<div style="font-weight:700;font-size:17px;margin-bottom:24px;color:#2a2436;">{{site_name}}</div>'
        . '<h1 style="margin:0 0 10px;text-align:center;font-size:28px;color:#2a2436;">邮箱验证码</h1>'
        . '<p style="margin:0 0 24px;text-align:center;color:#6f6577;">你正在为 <strong style="color:#2a2436;">{{email}}</strong> 完成{{type}}验证</p>'
        . '<div style="margin:0 0 24px;padding:24px 16px;text-align:center;border-radius:16px;border:1px dashed rgba(106,92,240,.28);background:rgba(255,255,255,.8);">'
        . '<div style="margin-bottom:10px;font-size:13px;color:#6f6577;letter-spacing:2px;">本次验证码</div>'
        . '<div style="font-size:38px;font-weight:700;letter-spacing:10px;color:#6a5cf0;">{{code}}</div>'
        . '<p style="margin:16px 0 0;font-size:14px;color:#6f6577;">为保护账号安全，验证码在 {{minutes}} 分钟内有效</p></div>'
        . '<div style="text-align:center;margin:24px 0 8px;"><a href="{{site_url}}" style="display:inline-block;padding:13px 32px;border-radius:999px;background:#6a5cf0;color:#fff;text-decoration:none;font-weight:600;">前往验证</a></div>'
        . '<p style="margin:20px 0 0;text-align:center;font-size:14px;color:#6f6577;">若按钮无法点击，可复制验证码到验证页面输入；若这不是你的操作，请忽略本邮件。</p>'
        . '<div style="margin-top:24px;padding-top:18px;border-top:1px solid rgba(60,50,40,.1);text-align:center;font-size:13px;color:#6f6577;">'
        . '<p style="margin:0 0 6px;">本邮件由「{{site_name}}」系统自动发送，请勿回复。</p>'
        . '<p style="margin:0 0 6px;">如验证码非本人申请，账号可能存在风险，请及时修改密码。</p>'
        . '<p style="margin:0;"><a href="{{site_url}}" style="color:#6f6577;">{{site_url}}</a></p></div></div></body></html>';
    return $template;
}

/**
 * 按 docs/mail rev.html 模板渲染验证码邮件 HTML
 * 占位：{{code}} {{email}} {{minutes}} {{type}} {{site_name}} {{site_url}}
 */
function gc_mail_render_code_html(string $code, string $email, int $minutes, string $type): string
{
    $config = gc_config();
    $siteName = trim((string)($config['site']['name'] ?? ''));
    if ($siteName === '') {
        $siteName = trim((string)(gc_settings_load()['smtp']['from_name'] ?? ''));
    }
    if ($siteName === '') {
        $siteName = '雾港·纸月';
    }
    $siteUrl = gc_base_url();
    $escape = static function (string $value): string {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };
    return strtr(gc_mail_code_template(), [
        '{{code}}' => $escape($code),
        '{{email}}' => $escape($email),
        '{{minutes}}' => (string)$minutes,
        '{{type}}' => $escape($type),
        '{{site_name}}' => $escape($siteName),
        '{{site_url}}' => $escape($siteUrl),
    ]);
}

/**
 * 发送邮件；失败抛出 RuntimeException
 * - $html 为 null 时发送纯文本
 * - 提供 $html 时发送 multipart/alternative（纯文本 + HTML）
 */
function gc_smtp_send(string $to, string $subject, string $body, ?string $html = null): void
{
    if (!gc_smtp_configured()) {
        throw new RuntimeException('SMTP 邮件服务尚未配置');
    }
    $to = trim($to);
    if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('收件邮箱格式不正确');
    }
    if (!function_exists('stream_socket_client')) {
        throw new RuntimeException('当前 PHP 环境不支持 socket 连接');
    }

    $smtp = gc_settings_load()['smtp'];
    $host = trim((string)$smtp['host']);
    $port = (int)$smtp['port'];
    $secure = (string)$smtp['secure'];
    $timeout = max(3, (int)$smtp['timeout']);
    $username = (string)($smtp['username'] ?? '');
    $password = (string)($smtp['password'] ?? '');
    $fromEmail = trim((string)$smtp['from_email']);
    $fromName = trim((string)($smtp['from_name'] ?? ''));
    if ($port < 1 || $port > 65535) {
        throw new RuntimeException('SMTP 端口配置不正确');
    }
    if (filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('SMTP 发件邮箱配置不正确');
    }

    $transport = $secure === 'ssl' ? 'ssl://' : 'tcp://';
    $remote = $transport . $host . ':' . $port;
    $context = stream_context_create([
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => $host,
        ],
    ]);
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        throw new RuntimeException('无法连接 SMTP 服务器：' . ($errstr !== '' ? $errstr : ('#' . $errno)));
    }
    @stream_set_timeout($socket, $timeout);

    try {
        gc_smtp_expect($socket, [220], '连接');
        $ehloHost = preg_replace('/[^A-Za-z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) ?: 'localhost';
        gc_smtp_cmd($socket, 'EHLO ' . $ehloHost, [250], 'EHLO');

        if ($secure === 'tls') {
            gc_smtp_cmd($socket, 'STARTTLS', [220], 'STARTTLS');
            $crypto = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto !== true) {
                throw new RuntimeException('SMTP STARTTLS 握手失败');
            }
            gc_smtp_cmd($socket, 'EHLO ' . $ehloHost, [250], 'EHLO(TLS)');
        }

        if ($username !== '') {
            gc_smtp_write_line($socket, 'AUTH LOGIN');
            list($code, $lines) = gc_smtp_read_response($socket);
            if ($code === 334) {
                gc_smtp_write_line($socket, base64_encode($username));
                gc_smtp_expect($socket, [334], 'AUTH 用户名');
                gc_smtp_write_line($socket, base64_encode($password));
                gc_smtp_expect($socket, [235], 'AUTH 密码');
            } elseif (in_array($code, [500, 502, 504], true)) {
                gc_smtp_cmd($socket, 'AUTH PLAIN ' . base64_encode("\0" . $username . "\0" . $password), [235], 'AUTH PLAIN');
            } else {
                throw new RuntimeException('SMTP 认证失败（' . $code . '）：' . implode(' ', $lines));
            }
        }

        gc_smtp_cmd($socket, 'MAIL FROM:<' . $fromEmail . '>', [250, 251], 'MAIL FROM');
        gc_smtp_cmd($socket, 'RCPT TO:<' . $to . '>', [250, 251], 'RCPT TO');
        gc_smtp_cmd($socket, 'DATA', [354], 'DATA');

        $domain = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
        $messageId = '<' . bin2hex(random_bytes(12)) . '@' . preg_replace('/[^A-Za-z0-9.-]/', '', $domain) . '>';
        $headers = [];
        $headers[] = 'Date: ' . date('r');
        $headers[] = 'From: ' . ($fromName !== '' ? gc_smtp_encode_header($fromName) . ' ' : '') . '<' . $fromEmail . '>';
        $headers[] = 'To: <' . $to . '>';
        $headers[] = 'Subject: ' . gc_smtp_encode_header($subject);
        $headers[] = 'Message-ID: ' . $messageId;
        $headers[] = 'MIME-Version: 1.0';
        if ($html === null || trim($html) === '') {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $encodedBody = chunk_split(base64_encode($body), 76, "\r\n");
        } else {
            $boundary = '=_gc_' . bin2hex(random_bytes(12));
            $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';
            $textPart = rtrim(chunk_split(base64_encode($body), 76, "\r\n"), "\r\n");
            $htmlPart = rtrim(chunk_split(base64_encode($html), 76, "\r\n"), "\r\n");
            $encodedBody = '--' . $boundary . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . $textPart . "\r\n\r\n"
                . '--' . $boundary . "\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . $htmlPart . "\r\n\r\n"
                . '--' . $boundary . '--';
        }
        $payload = implode("\r\n", $headers) . "\r\n\r\n" . $encodedBody;

        // 行首点转义（base64 正文一般不会出现行首单点，但按规范处理）
        $payload = preg_replace('/^\./m', '..', rtrim($payload, "\r\n"));
        gc_smtp_write_line($socket, $payload . "\r\n.");
        gc_smtp_expect($socket, [250], '发送正文');

        // 礼貌退出，失败不影响已发送结果
        @fwrite($socket, "QUIT\r\n");
        @fgets($socket, 2048);
    } finally {
        @fclose($socket);
    }
}
