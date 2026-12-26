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
 * 发送纯文本邮件；失败抛出 RuntimeException
 */
function gc_smtp_send(string $to, string $subject, string $body): void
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
        $headers[] = 'Content-Type: text/plain; charset=UTF-8';
        $headers[] = 'Content-Transfer-Encoding: base64';
        $encodedBody = chunk_split(base64_encode($body), 76, "\r\n");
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
