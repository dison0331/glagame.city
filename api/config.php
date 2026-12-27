<?php
/**
 * 雾港·纸月 — 后端配置（唯一配置入口）
 *
 * 运行环境：PHP 7.4+（宝塔面板 / PHP 内置服务器均可）
 * 本地覆盖：复制本文件为 api/config.local.php 修改即可（已被 .gitignore 忽略）
 * 也支持通过环境变量覆盖数据库与站点地址。
 */
declare(strict_types=1);

$config = [
    'site' => [
        // 站点名称（用于邮件模板 {{site_name}}）
        'name' => '雾港·纸月',
        // 站点对外地址（含协议、不含结尾斜杠）；验证码邮件 {{site_url}} 与外链地址均由此决定。
        // 生产环境务必在 config.local.php 中设置（或环境变量 GC_BASE_URL），
        // 留空时会退化为按请求 Host 头推导，可能受伪造 Host 影响。
        // 例：https://www.galgame.city
        'base_url' => getenv('GC_BASE_URL') ?: '',
        'timezone' => 'Asia/Shanghai',
    ],

    'db' => [
        // 数据库驱动：sqlite（开箱即用，适合本地/小站）| mysql（宝塔生产推荐）
        'driver' => getenv('GC_DB_DRIVER') ?: 'sqlite',
        // SQLite 数据文件（请勿置于可被公网直接下载的位置；api/storage 已附带 .htaccess 拒绝访问）
        'sqlite_path' => __DIR__ . '/storage/users.sqlite',
        'mysql' => [
            'host' => getenv('GC_DB_HOST') ?: '127.0.0.1',
            'port' => getenv('GC_DB_PORT') ?: '3306',
            'database' => getenv('GC_DB_NAME') ?: 'galgame_city',
            'username' => getenv('GC_DB_USER') ?: 'root',
            'password' => getenv('GC_DB_PASS') ?: '',
            'charset' => 'utf8mb4',
        ],
        'table_prefix' => 'gc_',
    ],

    'session' => [
        'name' => 'gc_session',
        // 会话有效期（秒），默认 7 天
        'lifetime' => 7 * 24 * 3600,
        'samesite' => 'Lax',
    ],

    'password' => [
        'min' => 5,
        'max' => 257,
        // 与 /uc 修改密码提示保持一致：字母、数字与 !@#$%^&*.?
        'regex' => '/^[A-Za-z0-9!@#$%^&*.?]+$/',
    ],

    'registration' => [
        'username_min' => 3,
        'username_max' => 32,
        // 用户名仅允许字母、数字、下划线、连字符（登录时不区分大小写）
        'username_regex' => '/^[A-Za-z0-9_-]+$/',
        'nickname_max' => 50,
        'description_max' => 2048,
    ],

    /*
     * OpenID Connect（预留接入：halo-plugin-oidc-server）
     * 说明：该 Halo 插件让 Halo 成为 OIDC 身份提供方，本站作为第三方应用（OIDC Client）
     * 使用现有 Halo 账户登录。接入步骤：
     *   1. 在 Halo 后台「OIDC 服务端」创建应用（confidential 客户端）
     *   2. 回调地址填写：{站点地址}/api/oidc/callback.php（需与下方 redirect_uri 完全一致）
     *   3. 允许 scope：openid profile email
     *   4. 将 enabled 改为 true，并填写 issuer / client_id / client_secret
     * issuer 为 Halo 外部地址 + /oidc，例如 https://halo.example.com/oidc
     */
    'oidc' => [
        'enabled' => false,
        'issuer' => getenv('GC_OIDC_ISSUER') ?: 'https://halo.example.com/oidc',
        'client_id' => getenv('GC_OIDC_CLIENT_ID') ?: '',
        'client_secret' => getenv('GC_OIDC_CLIENT_SECRET') ?: '',
        // 留空则自动使用 {base_url}/api/oidc/callback.php
        'redirect_uri' => getenv('GC_OIDC_REDIRECT_URI') ?: '',
        'scopes' => ['openid', 'profile', 'email'],
        // OIDC 首次登录是否自动创建本站用户（按 issuer + sub 关联，不复用用户名/邮箱识别身份）
        'auto_create' => true,
        // 是否允许将 OIDC 身份按“已验证邮箱”绑定到已有本地账号（默认关闭，避免邮箱未验证/同名风险）
        'link_by_email' => false,
        'http_timeout' => 10,
    ],
];

// 本地私有配置覆盖（不入库）
$localFile = __DIR__ . '/config.local.php';
if (is_file($localFile)) {
    $override = require $localFile;
    if (is_array($override)) {
        $config = array_replace_recursive($config, $override);
    }
}

return $config;
