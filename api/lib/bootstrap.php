<?php
/**
 * 后端公共引导：配置、JSON 响应、会话、同源校验
 * 兼容 PHP 7.4+
 */
declare(strict_types=1);

// 禁止直接访问 lib 目录下的脚本
if (isset($_SERVER['SCRIPT_FILENAME']) && realpath((string)$_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(404);
    exit;
}

if (!defined('GC_API')) {
    define('GC_API', true);
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/toml.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/risk.php';
require_once __DIR__ . '/device.php';
require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/email_code.php';
require_once __DIR__ . '/games.php';

/**
 * 读取配置（单例）
 */
function gc_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require dirname(__DIR__) . '/config.php';
        $timezone = (string)($config['site']['timezone'] ?? 'Asia/Shanghai');
        if ($timezone !== '') {
            date_default_timezone_set($timezone);
        }
    }
    return $config;
}

function gc_now(): string
{
    return date('Y-m-d H:i:s');
}

function gc_request_method(): string
{
    return strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
}

function gc_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    return false;
}

function gc_base_url(): string
{
    $config = gc_config();
    $base = trim((string)($config['site']['base_url'] ?? ''));
    if ($base !== '') {
        return rtrim($base, '/');
    }
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    return (gc_is_https() ? 'https://' : 'http://') . $host;
}

/**
 * 只允许站内绝对路径（以 / 开头且非 //、不含反斜杠/换行），防开放重定向
 */
function gc_safe_local_path(string $path, string $fallback = ''): string
{
    $path = trim($path);
    if ($path === '') {
        return $fallback;
    }
    if ($path[0] !== '/') {
        return $fallback;
    }
    if (isset($path[1]) && ($path[1] === '/' || $path[1] === '\\')) {
        return $fallback;
    }
    if (strpos($path, '\\') !== false || strpos($path, "\r") !== false || strpos($path, "\n") !== false) {
        return $fallback;
    }
    return $path;
}

/**
 * 未捕获异常统一转 JSON（避免泄露堆栈；CLI 工具保持文本输出）
 */
if (PHP_SAPI !== 'cli') {
    set_exception_handler(static function (Throwable $e): void {
        error_log('[gc-api] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        if (!headers_sent()) {
            gc_json_response([
                'ok' => false,
                'code' => 'server_error',
                'message' => '服务器内部错误，请稍后重试',
            ], 500);
        }
        echo '服务器内部错误';
        exit;
    });
}

/* ------------------------------------------------------------------ */
/* JSON 响应                                                           */
/* ------------------------------------------------------------------ */

function gc_json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function gc_ok(array $data = [], int $status = 200): void
{
    gc_json_response(array_merge(['ok' => true], $data), $status);
}

function gc_fail(string $message, int $status = 400, string $code = 'error'): void
{
    gc_json_response([
        'ok' => false,
        'code' => $code,
        'message' => $message,
    ], $status);
}

/**
 * 浏览器直接访问的 OIDC 回调等场景：返回简单 HTML 页面
 */
function gc_html_message(string $title, string $message, string $link = '/login', string $linkText = '返回登录页', int $status = 400): void
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    $e = static function (string $s): string {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    };
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="UTF-8" />'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0" />'
        . '<title>' . $e($title) . ' — 雾港·纸月</title>'
        . '<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;'
        . 'font-family:"PingFang SC","Microsoft YaHei",system-ui,sans-serif;background:#0b1020;color:#eef2ff}'
        . '.box{max-width:440px;padding:32px;border-radius:18px;background:rgba(255,255,255,.06);'
        . 'border:1px solid rgba(255,255,255,.12)}h1{margin:0 0 12px;font-size:1.3rem}'
        . 'p{margin:0 0 20px;line-height:1.7;color:#b9c4e0}a{color:#8fd3ff;font-weight:600}</style></head><body>'
        . '<div class="box"><h1>' . $e($title) . '</h1><p>' . $e($message) . '</p>'
        . '<a href="' . $e($link) . '">' . $e($linkText) . '</a></div></body></html>';
    exit;
}

/**
 * 读取 JSON 请求体（兼容 application/x-www-form-urlencoded）
 */
function gc_read_input(): array
{
    $contentType = (string)($_SERVER['CONTENT_TYPE'] ?? '');
    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw === false || $raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            gc_fail('请求体不是合法的 JSON', 400, 'invalid_json');
        }
        return $data;
    }
    if (!empty($_POST)) {
        return $_POST;
    }
    // 没有 Content-Type 时也尝试按 JSON 解析
    $raw = file_get_contents('php://input');
    if ($raw !== false && $raw !== '') {
        $data = json_decode($raw, true);
        if (is_array($data)) {
            return $data;
        }
    }
    return [];
}

function gc_require_method(string $method): void
{
    if (gc_request_method() !== strtoupper($method)) {
        header('Allow: ' . strtoupper($method));
        gc_fail('请求方法不允许', 405, 'method_not_allowed');
    }
}

/**
 * 防 CSRF：校验 Origin / Sec-Fetch-Site（配合 SameSite=Lax 会话 Cookie）
 */
function gc_require_same_origin(): void
{
    $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($origin !== '') {
        $parts = parse_url($origin);
        $originHost = (string)($parts['host'] ?? '');
        if (isset($parts['port'])) {
            $originHost .= ':' . $parts['port'];
        }
        if ($host === '' || strcasecmp($originHost, $host) !== 0) {
            gc_fail('跨站请求被拒绝', 403, 'forbidden_origin');
        }
        return;
    }
    $fetchSite = (string)($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '');
    if ($fetchSite !== '' && $fetchSite !== 'same-origin' && $fetchSite !== 'none') {
        gc_fail('跨站请求被拒绝', 403, 'forbidden_origin');
    }
}

/* ------------------------------------------------------------------ */
/* 会话                                                                */
/* ------------------------------------------------------------------ */

function gc_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $config = gc_config();
    $lifetime = (int)($config['session']['lifetime'] ?? 604800);
    if ($lifetime <= 0) {
        $lifetime = 604800;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)$lifetime);
    session_name((string)($config['session']['name'] ?? 'gc_session'));
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'domain' => '',
        'secure' => gc_is_https(),
        'httponly' => true,
        'samesite' => (string)($config['session']['samesite'] ?? 'Lax'),
    ]);
    session_start();
}
