<?php
/**
 * TOTP（RFC 6238 / Google Authenticator 兼容，SHA1 / 6 位 / 30 秒）
 * 无第三方依赖
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

function gc_base32_encode(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    $len = strlen($bytes);
    for ($i = 0; $i < $len; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    for ($i = 0; $i < strlen($bits); $i += 5) {
        $chunk = substr($bits, $i, 5);
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        }
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function gc_base32_decode(string $input): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $input = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $input));
    $bits = '';
    $len = strlen($input);
    for ($i = 0; $i < $len; $i++) {
        $pos = strpos($alphabet, $input[$i]);
        if ($pos === false) {
            continue;
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    for ($i = 0; $i + 8 <= strlen($bits); $i += 8) {
        $out .= chr(bindec(substr($bits, $i, 8)));
    }
    return $out;
}

function gc_totp_generate_secret(int $bytes = 20): string
{
    return gc_base32_encode(random_bytes($bytes));
}

function gc_totp_code(string $secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
{
    $key = gc_base32_decode($secret);
    if ($key === '') {
        return '';
    }
    $counter = (int)floor(($timestamp !== null ? $timestamp : time()) / $period);
    // 64 位大端计数器（counter < 2^32，前 4 字节为 0）
    $binaryCounter = pack('N2', 0, $counter);
    $hash = hash_hmac('sha1', $binaryCounter, $key, true);
    $offset = ord($hash[19]) & 0x0f;
    $binary = substr($hash, $offset, 4);
    $unpacked = unpack('N', $binary);
    $value = ((int)$unpacked[1]) & 0x7fffffff;
    $mod = 10 ** $digits;
    return str_pad((string)($value % $mod), $digits, '0', STR_PAD_LEFT);
}

/**
 * 校验 TOTP 并返回命中的时间步（floor(timestamp / period)），失败返回 null。
 * 注意：本函数只做算法校验，不负责防重放；调用方通过后需用 gc_totp_consume_step() 记录时间步。
 */
function gc_totp_verify_step(string $secret, string $code, int $window = 1, ?int $timestamp = null): ?int
{
    $secret = trim($secret);
    $code = preg_replace('/\s+/', '', trim($code));
    if ($secret === '' || !preg_match('/^\d{6}$/', $code)) {
        return null;
    }
    $now = $timestamp !== null ? $timestamp : time();
    $window = max(0, $window);
    for ($i = -$window; $i <= $window; $i++) {
        $ts = $now + $i * 30;
        $expected = gc_totp_code($secret, $ts, 30, 6);
        if ($expected !== '' && hash_equals($expected, $code)) {
            return (int)floor($ts / 30);
        }
    }
    return null;
}

function gc_totp_verify(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool
{
    return gc_totp_verify_step($secret, $code, $window, $timestamp) !== null;
}

function gc_totp_uri(string $issuer, string $account, string $secret): string
{
    $label = rawurlencode($issuer . ':' . $account);
    $query = http_build_query([
        'secret' => $secret,
        'issuer' => $issuer,
        'algorithm' => 'SHA1',
        'digits' => 6,
        'period' => 30,
    ], '', '&', PHP_QUERY_RFC3986);
    return 'otpauth://totp/' . $label . '?' . $query;
}
