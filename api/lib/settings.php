<?php
/**
 * 管理员可配置项（TOML 落盘：api/storage/settings.toml）
 * - 注册邮箱后缀白名单
 * - SMTP 与邮箱验证码 / 限流 / 临时封禁参数
 * - 2FA 选项
 * - 风控基础开关
 */
declare(strict_types=1);

if (!defined('GC_API')) {
    http_response_code(404);
    exit;
}

function gc_settings_path(): string
{
    return dirname(__DIR__) . '/storage/settings.toml';
}

function gc_settings_defaults(): array
{
    return [
        'registration' => [
            'allowed_email_suffixes' => ['gmail.com', 'qq.com', '163.com', '126.com'],
            'require_email_verification' => true,
        ],
        'smtp' => [
            'host' => '',
            'port' => 465,
            'secure' => 'ssl',
            'username' => '',
            'password' => '',
            'from_email' => '',
            'from_name' => '雾港·纸月',
            'timeout' => 15,
        ],
        'email_verify' => [
            'code_ttl_minutes' => 10,
            'max_requests' => 10,
            'window_minutes' => 10,
            'block_minutes' => 30,
            'max_attempts' => 5,
        ],
        'two_factor' => [
            'allow_totp' => true,
            'allow_email' => true,
            'code_ttl_minutes' => 10,
            'totp_issuer' => '雾港·纸月',
        ],
        'risk' => [
            'enabled' => true,
            'trust_proxy' => false,
        ],
    ];
}

function gc_array_is_list(array $arr): bool
{
    if (function_exists('array_is_list')) {
        return array_is_list($arr);
    }
    if (count($arr) === 0) {
        return true;
    }
    return array_keys($arr) === range(0, count($arr) - 1);
}

/**
 * 递归合并（列表整体替换，关联数组逐键合并）
 */
function gc_settings_merge(array $defaults, array $override): array
{
    foreach ($override as $key => $value) {
        if (array_key_exists($key, $defaults) && is_array($defaults[$key]) && is_array($value)
            && !gc_array_is_list($defaults[$key]) && !gc_array_is_list($value)) {
            $defaults[$key] = gc_settings_merge($defaults[$key], $value);
        } else {
            $defaults[$key] = $value;
        }
    }
    return $defaults;
}

/**
 * 读取设置（合并默认值；文件缺失或解析失败时回退默认值）
 */
function gc_settings_load(bool $reload = false): array
{
    static $cache = null;
    if ($reload) {
        $cache = null;
    }
    if ($cache !== null) {
        return $cache;
    }
    $defaults = gc_settings_defaults();
    $parsed = [];
    $path = gc_settings_path();
    if (is_file($path)) {
        $raw = @file_get_contents($path);
        if ($raw !== false && trim($raw) !== '') {
            try {
                $data = gc_toml_parse($raw);
                if (is_array($data)) {
                    $parsed = $data;
                }
            } catch (Throwable $e) {
                error_log('[gc-settings] TOML 解析失败，使用默认设置：' . $e->getMessage());
            }
        }
    }
    $cache = gc_settings_merge($defaults, $parsed);
    // 类型归一
    $cache['registration']['allowed_email_suffixes'] = gc_normalize_suffix_list(
        (array)($cache['registration']['allowed_email_suffixes'] ?? [])
    );
    $cache['registration']['require_email_verification'] = (bool)$cache['registration']['require_email_verification'];
    $cache['risk']['enabled'] = (bool)$cache['risk']['enabled'];
    $cache['risk']['trust_proxy'] = (bool)$cache['risk']['trust_proxy'];
    $cache['smtp']['port'] = (int)$cache['smtp']['port'];
    $cache['smtp']['timeout'] = max(3, (int)$cache['smtp']['timeout']);
    $cache['smtp']['secure'] = strtolower((string)$cache['smtp']['secure']);
    if (!in_array($cache['smtp']['secure'], ['ssl', 'tls', 'none'], true)) {
        $cache['smtp']['secure'] = 'ssl';
    }
    foreach (['code_ttl_minutes', 'max_requests', 'window_minutes', 'block_minutes', 'max_attempts'] as $k) {
        $cache['email_verify'][$k] = max(1, (int)$cache['email_verify'][$k]);
    }
    $cache['two_factor']['allow_totp'] = (bool)$cache['two_factor']['allow_totp'];
    $cache['two_factor']['allow_email'] = (bool)$cache['two_factor']['allow_email'];
    $cache['two_factor']['code_ttl_minutes'] = max(1, (int)$cache['two_factor']['code_ttl_minutes']);
    return $cache;
}

function gc_settings_save(array $settings): bool
{
    $path = gc_settings_path();
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $header = "# 雾港·纸月 运行时设置（由管理后台写入，请勿提交到 Git）\n"
        . "# 生成时间：" . date('Y-m-d H:i:s') . "\n\n";
    $content = $header . gc_toml_encode($settings);
    $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
    $ok = @file_put_contents($tmp, $content, LOCK_EX);
    if ($ok === false) {
        return false;
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    gc_settings_load(true);
    return true;
}

function gc_normalize_suffix_list(array $list): array
{
    $out = [];
    foreach ($list as $item) {
        $s = strtolower(trim((string)$item));
        $s = ltrim($s, '@');
        $s = ltrim($s, '.');
        if ($s === '') {
            continue;
        }
        if ($s === '*') {
            // '*' 表示放开全部邮箱后缀，独占白名单
            return ['*'];
        }
        if (!preg_match('/^[a-z0-9][a-z0-9.-]*\.[a-z]{2,}$/', $s)) {
            continue;
        }
        if (!in_array($s, $out, true)) {
            $out[] = $s;
        }
    }
    return $out;
}

function gc_email_domain(string $email): string
{
    $email = strtolower(trim($email));
    $at = strrpos($email, '@');
    if ($at === false) {
        return '';
    }
    return substr($email, $at + 1);
}

function gc_email_suffix_allowed(string $email): bool
{
    $settings = gc_settings_load();
    $suffixes = $settings['registration']['allowed_email_suffixes'] ?? [];
    if (!is_array($suffixes) || count($suffixes) === 0) {
        // 白名单不允许为空（保存设置时已拦截）；此处兜底拒绝，避免误放开全部后缀
        return false;
    }
    if (in_array('*', $suffixes, true)) {
        // 管理后台显式填写 '*' 表示全开放
        return true;
    }
    $domain = gc_email_domain($email);
    if ($domain === '') {
        return false;
    }
    foreach ($suffixes as $suffix) {
        $suffix = strtolower((string)$suffix);
        if ($domain === $suffix || substr($domain, -strlen('.' . $suffix)) === '.' . $suffix) {
            return true;
        }
    }
    return false;
}

function gc_smtp_configured(): bool
{
    $smtp = gc_settings_load()['smtp'] ?? [];
    $host = trim((string)($smtp['host'] ?? ''));
    $from = trim((string)($smtp['from_email'] ?? ''));
    return $host !== '' && $from !== '' && filter_var($from, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * 注册是否必须邮箱验证码：需要 SMTP 已配置且开启 require_email_verification
 */
function gc_email_verification_required(): bool
{
    $settings = gc_settings_load();
    return !empty($settings['registration']['require_email_verification']) && gc_smtp_configured();
}

function gc_two_factor_email_available(): bool
{
    $settings = gc_settings_load();
    return !empty($settings['two_factor']['allow_email']) && gc_smtp_configured();
}

function gc_two_factor_totp_available(): bool
{
    $settings = gc_settings_load();
    return !empty($settings['two_factor']['allow_totp']);
}
