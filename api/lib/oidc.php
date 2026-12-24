<?php
/**
 * OpenID Connect 客户端（预留接入 halo-plugin-oidc-server）
 * 标准授权码流程 + PKCE S256 + state/nonce + RS256 ID Token（JWKS 验签）+ UserInfo
 * 仅依赖 PHP 7.4 内置 curl / openssl / json，无 Composer 依赖。
 *
 * 身份关联规则：provider='oidc' + issuer + sub（不使用用户名或邮箱识别身份）。
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

/* ------------------------------------------------------------------ */
/* 基础工具                                                            */
/* ------------------------------------------------------------------ */

function gc_oidc_config(): array
{
    return gc_config()['oidc'] ?? [];
}

function gc_oidc_enabled(): bool
{
    $cfg = gc_oidc_config();
    return !empty($cfg['enabled'])
        && trim((string)($cfg['issuer'] ?? '')) !== ''
        && trim((string)($cfg['client_id'] ?? '')) !== '';
}

function gc_oidc_redirect_uri(): string
{
    $cfg = gc_oidc_config();
    $uri = trim((string)($cfg['redirect_uri'] ?? ''));
    if ($uri !== '') {
        return $uri;
    }
    return gc_base_url() . '/api/oidc/callback.php';
}

function gc_oidc_storage_dir(): string
{
    $dir = dirname(__DIR__) . '/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function gc_oidc_cache_read(string $file, int $ttl): ?array
{
    if (!is_file($file)) {
        return null;
    }
    $mtime = @filemtime($file);
    if ($mtime === false || (time() - $mtime) > $ttl) {
        return null;
    }
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

function gc_oidc_cache_write(string $file, array $data): void
{
    @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
    @chmod($file, 0600);
}

function gc_b64url_encode(string $raw): string
{
    return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
}

function gc_b64url_decode(string $input): string
{
    $input = (string)$input;
    $remainder = strlen($input) % 4;
    if ($remainder !== 0) {
        $input .= str_repeat('=', 4 - $remainder);
    }
    $decoded = base64_decode(strtr($input, '-_', '+/'), true);
    if ($decoded === false) {
        throw new RuntimeException('Base64URL 解码失败');
    }
    return $decoded;
}

/**
 * 简易 HTTP 请求（curl）。返回 ['status' => int, 'body' => string, 'headers' => array]
 */
function gc_http_request(string $method, string $url, array $headers = [], ?string $body = null): array
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('服务器未启用 PHP curl 扩展，无法发起 OIDC 请求');
    }
    $cfg = gc_oidc_config();
    $timeout = (int)($cfg['http_timeout'] ?? 10);
    if ($timeout <= 0) {
        $timeout = 10;
    }

    $respHeaders = [];
    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('初始化 HTTP 请求失败');
    }
    $options = [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => $timeout,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'GalgameCity-OIDC/1.0',
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$respHeaders): int {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
            }
            return $len;
        },
    ];
    if ($body !== null) {
        $options[CURLOPT_POSTFIELDS] = $body;
    }
    curl_setopt_array($ch, $options);

    $responseBody = curl_exec($ch);
    if ($responseBody === false) {
        $err = curl_error($ch);
        curl_close($ch);
        throw new RuntimeException('HTTP 请求失败：' . $err);
    }
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    return [
        'status' => $status,
        'body' => (string)$responseBody,
        'headers' => $respHeaders,
    ];
}

/* ------------------------------------------------------------------ */
/* Discovery / JWKS                                                    */
/* ------------------------------------------------------------------ */

function gc_oidc_discovery(bool $refresh = false): array
{
    $cfg = gc_oidc_config();
    $issuer = rtrim((string)($cfg['issuer'] ?? ''), '/');
    if ($issuer === '') {
        throw new RuntimeException('OIDC issuer 未配置');
    }
    $cacheFile = gc_oidc_storage_dir() . '/oidc-discovery-' . substr(sha1($issuer), 0, 12) . '.json';
    if (!$refresh) {
        $cached = gc_oidc_cache_read($cacheFile, 3600);
        if ($cached !== null) {
            return $cached;
        }
    }

    $url = $issuer . '/.well-known/openid-configuration';
    $res = gc_http_request('GET', $url, ['Accept: application/json']);
    if ($res['status'] < 200 || $res['status'] >= 300) {
        throw new RuntimeException('OIDC Discovery 获取失败（HTTP ' . $res['status'] . '）');
    }
    $doc = json_decode($res['body'], true);
    if (!is_array($doc)) {
        throw new RuntimeException('OIDC Discovery 返回内容无法解析');
    }
    if (rtrim((string)($doc['issuer'] ?? ''), '/') !== $issuer) {
        throw new RuntimeException('OIDC Discovery issuer 与配置不一致');
    }
    foreach (['authorization_endpoint', 'token_endpoint', 'jwks_uri'] as $key) {
        if (empty($doc[$key])) {
            throw new RuntimeException('OIDC Discovery 缺少字段：' . $key);
        }
    }
    gc_oidc_cache_write($cacheFile, $doc);
    return $doc;
}

function gc_oidc_jwks(string $jwksUri, bool $refresh = false): array
{
    $cacheFile = gc_oidc_storage_dir() . '/oidc-jwks-' . substr(sha1($jwksUri), 0, 12) . '.json';
    if (!$refresh) {
        $cached = gc_oidc_cache_read($cacheFile, 600);
        if ($cached !== null) {
            return $cached;
        }
    }
    $res = gc_http_request('GET', $jwksUri, ['Accept: application/json']);
    if ($res['status'] < 200 || $res['status'] >= 300) {
        throw new RuntimeException('获取 OIDC JWKS 失败（HTTP ' . $res['status'] . '）');
    }
    $data = json_decode($res['body'], true);
    if (!is_array($data) || !isset($data['keys']) || !is_array($data['keys'])) {
        throw new RuntimeException('OIDC JWKS 内容无法解析');
    }
    gc_oidc_cache_write($cacheFile, $data);
    return $data;
}

/* ------------------------------------------------------------------ */
/* RS256（JWK → PEM → openssl_verify）                                  */
/* ------------------------------------------------------------------ */

function gc_der_length(int $length): string
{
    if ($length < 0x80) {
        return chr($length);
    }
    $bytes = '';
    while ($length > 0) {
        $bytes = chr($length & 0xFF) . $bytes;
        $length >>= 8;
    }
    return chr(0x80 | strlen($bytes)) . $bytes;
}

function gc_der_tlv(int $tag, string $value): string
{
    return chr($tag) . gc_der_length(strlen($value)) . $value;
}

function gc_der_uint(string $bytes): string
{
    $bytes = ltrim($bytes, "\x00");
    if ($bytes === '') {
        $bytes = "\x00";
    }
    if (ord($bytes[0]) & 0x80) {
        $bytes = "\x00" . $bytes;
    }
    return gc_der_tlv(0x02, $bytes);
}

/**
 * 由 JWK（kty=RSA，n/e 为 Base64URL）构造 PEM 公钥
 */
function gc_rsa_pem_from_jwk(array $jwk): ?string
{
    if (empty($jwk['n']) || empty($jwk['e'])) {
        return null;
    }
    $n = gc_b64url_decode((string)$jwk['n']);
    $e = gc_b64url_decode((string)$jwk['e']);
    $rsaPublicKey = gc_der_tlv(0x30, gc_der_uint($n) . gc_der_uint($e));
    $bitString = gc_der_tlv(0x03, "\x00" . $rsaPublicKey);
    // AlgorithmIdentifier: rsaEncryption (1.2.840.113549.1.1.1) + NULL
    $algorithm = gc_der_tlv(0x30, "\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00");
    $subjectPublicKeyInfo = gc_der_tlv(0x30, $algorithm . $bitString);
    $pem = "-----BEGIN PUBLIC KEY-----\n"
        . chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
    return $pem;
}

/**
 * 校验 ID Token：RS256 签名 + iss / aud / exp / nbf / nonce
 * 返回 claims；失败抛出 RuntimeException
 */
function gc_oidc_verify_id_token(string $idToken, string $expectedNonce, array $discovery): array
{
    $parts = explode('.', $idToken);
    if (count($parts) !== 3) {
        throw new RuntimeException('ID Token 格式不正确');
    }
    list($headerB64, $payloadB64, $signatureB64) = $parts;

    $header = json_decode(gc_b64url_decode($headerB64), true);
    $claims = json_decode(gc_b64url_decode($payloadB64), true);
    if (!is_array($header) || !is_array($claims)) {
        throw new RuntimeException('ID Token 无法解析');
    }
    if ((string)($header['alg'] ?? '') !== 'RS256') {
        throw new RuntimeException('ID Token 签名算法不支持：' . (string)($header['alg'] ?? ''));
    }

    $kid = (string)($header['kid'] ?? '');
    $jwks = gc_oidc_jwks((string)$discovery['jwks_uri']);
    $pem = null;
    foreach ($jwks['keys'] as $key) {
        if (!is_array($key) || (string)($key['kty'] ?? '') !== 'RSA') {
            continue;
        }
        if ($kid !== '' && (string)($key['kid'] ?? '') !== $kid) {
            continue;
        }
        $candidate = gc_rsa_pem_from_jwk($key);
        if ($candidate !== null) {
            $pem = $candidate;
            break;
        }
    }
    if ($pem === null) {
        throw new RuntimeException('未找到匹配的 ID Token 签名公钥');
    }

    $signature = gc_b64url_decode($signatureB64);
    $verified = openssl_verify($headerB64 . '.' . $payloadB64, $signature, $pem, OPENSSL_ALGO_SHA256);
    if ($verified !== 1) {
        throw new RuntimeException('ID Token 签名校验失败');
    }

    $cfg = gc_oidc_config();
    $expectedIssuer = rtrim((string)($cfg['issuer'] ?? ''), '/');
    $claimIssuer = rtrim((string)($claims['iss'] ?? ''), '/');
    if ($claimIssuer !== $expectedIssuer) {
        throw new RuntimeException('ID Token issuer 不匹配');
    }

    $clientId = (string)($cfg['client_id'] ?? '');
    $aud = $claims['aud'] ?? '';
    $audOk = is_array($aud) ? in_array($clientId, array_map('strval', $aud), true) : ((string)$aud === $clientId);
    if (!$audOk) {
        throw new RuntimeException('ID Token aud 不匹配');
    }

    $now = time();
    if (!isset($claims['exp']) || (int)$claims['exp'] <= $now - 60) {
        throw new RuntimeException('ID Token 已过期');
    }
    if (isset($claims['nbf']) && (int)$claims['nbf'] > $now + 60) {
        throw new RuntimeException('ID Token 尚未生效');
    }
    if (!isset($claims['sub']) || (string)$claims['sub'] === '') {
        throw new RuntimeException('ID Token 缺少 sub');
    }
    if (!hash_equals($expectedNonce, (string)($claims['nonce'] ?? ''))) {
        throw new RuntimeException('ID Token nonce 不匹配');
    }

    return $claims;
}

/* ------------------------------------------------------------------ */
/* 令牌兑换 / UserInfo                                                 */
/* ------------------------------------------------------------------ */

function gc_oidc_exchange_code(string $code, string $verifier, array $discovery): array
{
    $cfg = gc_oidc_config();
    $params = [
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => gc_oidc_redirect_uri(),
        'client_id' => (string)($cfg['client_id'] ?? ''),
        'code_verifier' => $verifier,
    ];
    $secret = (string)($cfg['client_secret'] ?? '');
    if ($secret !== '') {
        $params['client_secret'] = $secret;
    }
    $body = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $res = gc_http_request(
        'POST',
        (string)$discovery['token_endpoint'],
        [
            'Accept: application/json',
            'Content-Type: application/x-www-form-urlencoded',
        ],
        $body
    );
    $data = json_decode($res['body'], true);
    if ($res['status'] < 200 || $res['status'] >= 300 || !is_array($data) || empty($data['id_token'])) {
        $detail = '';
        if (is_array($data)) {
            $detail = (string)($data['error_description'] ?? ($data['error'] ?? ''));
        }
        throw new RuntimeException('OIDC 令牌兑换失败' . ($detail !== '' ? '：' . $detail : '（HTTP ' . $res['status'] . '）'));
    }
    return $data;
}

function gc_oidc_userinfo(string $accessToken, array $discovery): array
{
    if (empty($discovery['userinfo_endpoint'])) {
        return [];
    }
    $res = gc_http_request(
        'GET',
        (string)$discovery['userinfo_endpoint'],
        [
            'Accept: application/json',
            'Authorization: Bearer ' . $accessToken,
        ]
    );
    if ($res['status'] < 200 || $res['status'] >= 300) {
        throw new RuntimeException('OIDC UserInfo 获取失败（HTTP ' . $res['status'] . '）');
    }
    $data = json_decode($res['body'], true);
    if (!is_array($data) || empty($data['sub'])) {
        throw new RuntimeException('OIDC UserInfo 内容无法解析');
    }
    return $data;
}

/* ------------------------------------------------------------------ */
/* 身份关联 / 自动创建用户                                              */
/* ------------------------------------------------------------------ */

function gc_oidc_login_or_create(string $issuer, array $claims, array $profile): array
{
    $sub = (string)$claims['sub'];
    $identity = gc_find_identity('oidc', $issuer, $sub);
    if ($identity) {
        $user = gc_find_user_by_id((int)$identity['user_id']);
        if (!$user) {
            throw new RuntimeException('关联的本站账号不存在');
        }
        if ((string)($user['status'] ?? 'active') !== 'active') {
            throw new RuntimeException('关联的本站账号已被禁用');
        }
        return $user;
    }

    $cfg = gc_oidc_config();
    $emailRaw = trim((string)($profile['email'] ?? ($claims['email'] ?? '')));
    $emailVerified = !empty($profile['email_verified']) || !empty($claims['email_verified']);
    $email = ($emailRaw !== '' && filter_var($emailRaw, FILTER_VALIDATE_EMAIL) !== false)
        ? gc_normalize_email($emailRaw)
        : '';

    // 可选：按已验证邮箱关联到已有本地账号（默认关闭）
    if (!empty($cfg['link_by_email']) && $emailVerified && $email !== '') {
        $existing = gc_find_user_by_account($email);
        if ($existing && (string)($existing['status'] ?? 'active') === 'active') {
            gc_link_identity((int)$existing['id'], 'oidc', $issuer, $sub, $email);
            return $existing;
        }
    }

    if (empty($cfg['auto_create'])) {
        throw new RuntimeException('该 Halo 账号尚未绑定本站账号，请先使用本站账号登录后再绑定');
    }

    // 仅在邮箱已验证时写入 users.email（避免占用/冒用他人邮箱）
    $storedEmail = ($emailVerified && $email !== '') ? $email : '';
    if ($storedEmail !== '' && gc_email_exists($storedEmail)) {
        $storedEmail = '';
    }

    $displayName = trim((string)($profile['name'] ?? ($claims['name'] ?? '')));
    if ($displayName === '') {
        $displayName = trim((string)($profile['preferred_username'] ?? ($claims['preferred_username'] ?? '')));
    }
    if ($displayName === '') {
        $displayName = 'Halo 用户';
    }
    if (mb_strlen($displayName, 'UTF-8') > 50) {
        $displayName = mb_substr($displayName, 0, 50, 'UTF-8');
    }

    $preferredUsername = trim((string)($profile['preferred_username'] ?? ($claims['preferred_username'] ?? '')));
    if ($preferredUsername === '' && $email !== '') {
        $at = strpos($email, '@');
        $preferredUsername = $at !== false ? substr($email, 0, $at) : $email;
    }
    if ($preferredUsername === '') {
        $preferredUsername = 'halo_' . substr(preg_replace('/[^a-zA-Z0-9]/', '', $sub) ?: bin2hex(random_bytes(3)), 0, 8);
    }
    $username = gc_generate_unique_username($preferredUsername);

    $user = gc_create_user([
        'uuid' => gc_uuid_v4(),
        'username' => $username,
        'email' => $storedEmail,
        'password_hash' => null,
        'display_name' => $displayName,
        'description' => '',
        'role' => 'user',
        'status' => 'active',
        'email_verified' => ($emailVerified && $storedEmail !== '') ? 1 : 0,
    ]);
    gc_link_identity((int)$user['id'], 'oidc', $issuer, $sub, $storedEmail);
    return $user;
}
