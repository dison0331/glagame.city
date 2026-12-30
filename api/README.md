# 主站后端（注册 / 登录 / OIDC 预留）

> 目录：`api/`；技术栈：**PHP 7.4+ + PDO（SQLite / MySQL）**，无 Composer 依赖。
> 前端页面仍为静态 HTML/CSS/JS，认证通过 `fetch('/api/...')` + 服务端会话（Cookie）完成。

## 1. 环境要求

- PHP 7.4 及以上（宝塔面板 / PHP 内置服务器均可）
- PHP 扩展：`pdo_sqlite`（本地默认）或 `pdo_mysql`（生产推荐）、`curl`、`openssl`、`json`、`mbstring`、`session`
- HTTPS（生产环境必须；本地 `http://127.0.0.1` 也可）

## 2. 本地运行

```bash
# 在项目根目录执行（PHP 内置服务器会同时托管静态页面与执行 PHP 接口）
php -S 127.0.0.1:8000

# 浏览器打开 http://127.0.0.1:8000/
```

> 注意：`python demo/serve.py` 只能预览静态页面，**不会执行 PHP**，注册/登录会提示无法连接认证服务。
> 需要同时保留热重载时，可在另一个端口运行 PHP：`php -S 127.0.0.1:8001 -t .`。

首次访问会自动在 `api/storage/users.sqlite` 创建 `gc_users`、`gc_user_identities`、`gc_email_codes`、`gc_login_devices`、`gc_user_sessions`、`gc_ip_blocks`、`gc_risk_logs` 等表（已存在的旧库会自动补齐新增字段）。
管理员在后台保存的邮箱后缀白名单、SMTP、验证码频控、2FA 与风控策略会写入 `api/storage/settings.toml`（不在 Git 中，首次启动使用默认值）。

## 3. 数据库配置

默认使用 **SQLite**（开箱即用）。生产环境推荐 **MySQL**（宝塔建库后配置）：

复制 `api/config.php` 为 `api/config.local.php`（已被 `.gitignore` 忽略），填写：

```php
<?php
return [
    'site' => [
        'base_url' => 'https://galgame.city', // 站点对外地址（无结尾斜杠）
    ],
    'db' => [
        'driver' => 'mysql',
        'mysql' => [
            'host' => '127.0.0.1',
            'port' => '3306',
            'database' => 'galgame_city',
            'username' => 'your_db_user',
            'password' => 'your_db_password',
            'charset' => 'utf8mb4',
        ],
    ],
];
```

也可以手动导入建表脚本：

- MySQL：`api/sql/schema.mysql.sql`
- SQLite：`api/sql/schema.sqlite.sql`（SQLite 模式下后端也会自动建表）

> 安全提示：
> - 生产环境建议使用 MySQL，并确保 `api/storage/` 与 `api/config.local.php` 不可被公网直接下载；
>   Apache 已由 `api/storage/.htaccess` 拒绝，Nginx 需自行添加 `location ^~ /api/storage/ { deny all; }`。
> - 不要把 `api/config.local.php`、`api/storage/*.sqlite` 提交到 Git。

## 4. 账号规则

| 字段 | 说明 |
|------|------|
| `uuid` | 服务端生成的 UUID v4，唯一，**可作为登录账号** |
| `username` | 用户名，唯一、不区分大小写，**可作为登录账号**；3–32 位，仅字母/数字/`_`/`-` |
| `email` | 邮箱，唯一、不区分大小写，**可作为登录账号**（OIDC 专用账号可为空） |
| `display_name` | 显示名称 / 昵称，**允许重复**，≤ 50 字符，默认同用户名 |
| `password_hash` | `password_hash()`（PHP 7.4 默认 bcrypt，自带随机盐）；OIDC 专用账号可为空 |
| `role` | `user`（默认）/ `super_admin`（可进入 `/console`） |
| `status` | `active`（默认）/ `disabled`（禁用后无法登录） |
| `two_factor_method` | `none`（默认）/ `totp` / `email` |
| `totp_secret` | TOTP Base32 密钥（启用随机码 2FA 时生成，关闭时清空） |
| `totp_last_step` | 最近一次通过的 TOTP 时间步（防重放；关闭 / 清空 TOTP 密钥时重置） |

- 登录框 `account` 支持 **邮箱 / 用户名 / UUID**，后端统一按不区分大小写匹配。
- 密码规则（与 `/uc` 修改密码提示一致）：5–257 位，仅允许字母、数字与 `!@#$%^&*.?`。
- **邮箱后缀白名单**：普通注册仅允许管理后台配置的白名单后缀（默认 `gmail.com`、`qq.com`、`163.com`、`126.com`）；白名单**不允许为空**（保存时拦截；空列表兜底也拒绝注册）；如需放开全部邮箱后缀请填写 `*`（全开放，`*` 独占白名单）。管理员在「用户管理 → 新增用户」创建账号时可使用任意合法邮箱，并跳过邮箱验证码。
- **邮箱验证码**：配置 SMTP 且开启「注册需邮箱验证」后，注册必须提交邮箱验证码（`/api/auth/email_code.php` 获取、`register.php` 的 `code` 字段校验）。
- 注册成功后自动登录并返回用户信息；前端跳转 `/uc/`。
- 普通用户访问 `/console` 会被重定向回 `/uc/`。
- 启用 2FA 后，新设备登录会返回 `requires2fa=true`，通过 `/api/auth/two_factor_login.php` 校验；通过后的设备记为受信任设备，下次登录免 2FA（在 `/uc` 登录设备中移除后重新验证）。

### 设置管理员

先注册一个账号，再用命令行提升为超级管理员：

```bash
php api/tools/set_role.php <邮箱|用户名|UUID> super_admin
# 例：php api/tools/set_role.php admin@example.com super_admin
```

提升后即可进入 `/console`，并在「用户管理」中调整其他用户的角色与启用 / 禁用状态（不能降级或禁用当前登录账号，系统至少保留一个可用管理员）。

## 5. 接口一览

统一返回 JSON：成功 `{ "ok": true, ... }`；失败 `{ "ok": false, "code": "...", "message": "..." }`。

| 接口 | 方法 | 说明 |
|------|------|------|
| `/api/auth/register.php` | POST | 注册 `{ username, email, password, password2?, nickname?, code? }`，成功后自动登录；受后缀白名单、邮箱验证码与 IP 风控限制 |
| `/api/auth/login.php` | POST | 登录 `{ account, password }`，`account` 可为邮箱/用户名/UUID；开启 2FA 且设备不受信任时返回 `{ requires2fa: true, method, email?, message }`；IP 封禁下非管理员账号在校验密码前返回 403 `ip_blocked` |
| `/api/auth/two_factor_login.php` | POST | 完成登录二次验证 `{ action: 'verify' \| 'send_email', code? }`；通过后信任当前设备并建立会话 |
| `/api/auth/two_factor.php` | GET / POST | 登录用户读取 / 修改自己的 2FA：`setup_totp`、`confirm_totp`、`cancel_totp`、`enable_email`、`disable`；`setup_totp` / `enable_email` / `disable` 需在 body 传 `password`（当前登录密码）；TOTP 待确认密钥仅存会话（10 分钟），`confirm_totp` 后才落库 |
| `/api/auth/devices.php` | GET / POST | 登录用户查看登录设备 / 历史设备（`{ devices, currentDeviceId }`）；`action: 'remove', id` 移除并撤销该设备会话 |
| `/api/auth/email_code.php` | POST | 发送注册邮箱验证码 `{ email, purpose: 'register' }`；受 IP 频控，超限自动临时封禁并记录风控日志 |
| `/api/auth/public-config.php` | GET | 公开配置：注册允许的邮箱后缀、是否需要邮箱验证、SMTP 是否已配置、2FA 可用方式 |
| `/api/auth/logout.php` | POST | 退出登录（撤销当前会话记录并销毁会话；保留设备记录用于历史与信任） |
| `/api/auth/me.php` | GET | 当前登录用户；未登录返回 401（`?optional=1` 返回 200 + `user: null`） |
| `/api/auth/profile.php` | POST | 修改资料 `{ displayName, description }`（需登录） |
| `/api/auth/password.php` | POST | 修改密码 `{ oldPassword, newPassword, newPassword2 }`（需登录） |
| `/api/auth/providers.php` | GET | 探测第三方登录方式（是否启用 Halo OIDC） |
| `/api/admin/users.php` | GET | 管理员：用户列表，支持 `q`（用户名/昵称/邮箱/UUID）、`role`（`admin`/`user`）、`status`（`active`/`disabled`）、`page`、`pageSize`（≤50） |
| `/api/admin/user.php` | POST | 管理员：修改用户 `{ id, role?, status? }`；`role` 可为 `user`/`super_admin`，`status` 可为 `active`/`disabled`；防自降自禁、至少保留一个可用管理员（事务 + 行锁），变更写审计日志 `admin_user_updated` |
| `/api/admin/user_create.php` | POST | 管理员：创建用户 `{ username, email, password, nickname?, role? }`；绕过邮箱后缀白名单与邮箱验证码 |
| `/api/admin/settings.php` | GET / POST | 管理员：读取 / 更新运行期配置（邮箱后缀白名单、SMTP、验证码频控、2FA 开关、风控开关），写入 `settings.toml` |
| `/api/admin/risk.php` | GET / POST | 管理员：风控面板（IP 封禁列表、风控日志、当前策略）；`add_blacklist` / `add_temp`（含 `minutes`）/ `remove` |
| `/api/admin/smtp_test.php` | POST | 管理员：发送测试邮件 `{ to }` 验证 SMTP 配置 |
| `/api/admin/games.php` | GET / POST / PUT / DELETE | 管理员：游戏持久化。GET → `{ games, hot }`；POST 新增 `{ name, img?, author, desc, link }`；PUT 修改 `{ originalName, name, img?, author, desc, link }`；DELETE 删除 `{ name }` 或 `{ names: [] }`；写操作返回最新 `games` / `hot` |
| `/api/admin/hot.php` | GET / PUT | 管理员：热门持久化。GET → `{ hot }`；PUT `{ names: ["游戏名", ...] }`（不得重复且必须存在于 `data/all.json`，空数组表示清空） |
| `/api/admin/stats.php` | GET | 管理员：总览统计 `{ stats: { games, hot, users, pendingComments, commentsReady } }`（评论未接入时 `commentsReady=false`） |

管理员接口说明：

- 需登录且 `role` 为 `super_admin`（兼容 `admin`），否则 `403 forbidden`；未登录 `401`。
- 保护规则：不能修改当前登录账号的管理员角色 / 禁用自己；系统至少保留一个可用的管理员账号。
- 禁用用户后，其已有会话会在下一次请求校验时失效（`gc_current_user()` 每次都会检查 `status`）。
- 前端 `/console` 的用户管理页、总览统计、游戏管理、热门推荐、站点设置与风控页调用上述接口。
- IP 封禁默认拦截普通账号的注册 / 邮箱验证码申请 / 登录 / 二次验证；登录接口对非管理员账号（含不存在的账号）在密码校验之前执行 IP 封禁检查（统一返回 403 `ip_blocked`，避免通过 401/403 差异探测密码或枚举账号）；管理员账号允许在封禁 IP 下登录后台处理风控与解封。

会话说明：

- 登录会话 Cookie 名 `gc_session`，`HttpOnly`、`SameSite=Lax`、HTTPS 下自动 `Secure`，默认有效期 7 天；服务端在 `gc_user_sessions` 保存会话记录并校验撤销 / 过期。
- 设备 Cookie 名 `gc_device`（值为按用户隔离的映射 `v2.<base64url(JSON {userId: token})>`，最多保留 10 个账号；每个 token 64 位十六进制随机值，数据库只存 sha256；兼容旧版单个 64 位 token 并自动升级），`HttpOnly`、`SameSite=Lax`、1 年；用于登录设备列表与受信任设备免 2FA，同一浏览器切换账号互不覆盖。
- 登录成功后 `session_regenerate_id(true)` 防会话固定；退出或移除设备会撤销对应会话并清除 Cookie。
- 写操作要求同源（校验 `Origin` / `Sec-Fetch-Site`），并配合 SameSite Cookie 防 CSRF。
- 前端 `assets/js/auth.js` 的 `localStorage['site-auth']` 仅作为首屏渲染缓存，**不作为鉴权依据**。

## 6. OIDC 预留接入（halo-plugin-oidc-server）

[halo-plugin-oidc-server](https://github.com/iLay1678/halo-plugin-oidc-server) 让 Halo 成为 OpenID Connect 身份提供方。
本站作为标准 OIDC 客户端（授权码 + PKCE S256）接入 Halo 账户登录，已预留完整接口：

| 接口 | 说明 |
|------|------|
| `GET /api/auth/providers.php` | 前端判断是否显示「使用 Halo 账号登录」 |
| `GET /api/oidc/login.php` | 生成 `state` / `nonce` / PKCE 并 302 跳转 Halo 授权端点（支持 `?redirect=` 站内地址） |
| `GET /api/oidc/callback.php` | 回调：兑换令牌 → 校验 ID Token（RS256 / JWKS / iss / aud / exp / nonce）→ UserInfo（校验 sub 一致）→ 关联/创建用户 → 建立本站会话 |

### 启用步骤

1. 在 Halo 后台安装并启用 `halo-plugin-oidc-server`，开启「启用 OIDC 服务」。
2. 在「OIDC 服务端」创建应用：
   - 客户端类型：`confidential`（服务器应用）
   - 回调 URI：`https://galgame.city/api/oidc/callback.php`（必须与配置逐字一致）
   - Scope：`openid profile email`
3. 修改 `api/config.local.php`：

```php
<?php
return [
    'oidc' => [
        'enabled' => true,
        'issuer' => 'https://halo.example.com/oidc', // Halo 外部地址 + /oidc
        'client_id' => '...',
        'client_secret' => '...',
        // 留空则自动使用 {base_url}/api/oidc/callback.php
        'redirect_uri' => '',
        'scopes' => ['openid', 'profile', 'email'],
        'auto_create' => true,   // 首次登录自动创建本站用户
        'link_by_email' => false, // 默认不按邮箱绑定已有本地账号（安全考虑）
    ],
];
```

4. 保存后登录页会自动出现「使用 Halo 账号登录」按钮（未启用时隐藏）。

### 身份关联规则

- 以 `provider='oidc' + issuer + sub` 存入 `gc_user_identities` 并唯一约束，**不按用户名或邮箱识别身份**。
- 自动创建的用户：`username` 自动去重生成、`display_name` 取 Halo 名称、`password_hash` 为空（只能通过 OIDC 登录）、
  `email` 仅在 Halo 返回 `email_verified=true` 且未被占用时写入。
- `link_by_email = true` 时，已由 Halo 验证的邮箱可绑定到已有本地账号（默认关闭）。
- Discovery / JWKS 结果缓存在 `api/storage/oidc-*.json`（已禁止公网访问）。

### 排错

- 登录页不显示 Halo 按钮：检查 `providers.php` 返回的 `oidc.enabled`（需 `enabled` + `issuer` + `client_id`）。
- 回调提示 `state 校验失败` / `登录请求已过期`：会话过期或回调 URI 与配置不一致，重新发起登录。
- 提示 `ID Token 签名校验失败`：检查 JWKS 是否可访问、Halo 时间是否准确；删除 `api/storage/oidc-jwks-*.json` 后重试。
- 提示 `redirect_uri` 不一致：Halo 中登记的回调地址必须与 `redirect_uri`（或自动推导值）逐字一致（协议/主机/端口/路径）。

## 7. 安全配置、2FA 与风控（settings.toml）

> 运行期配置保存在 `api/storage/settings.toml`（已 gitignore，权限 0600；由 `api/lib/toml.php` 读写，PHP 7.4 无需额外扩展）；首次启动自动使用默认值。

### 7.1 默认配置

- **注册**：允许邮箱后缀 `gmail.com`、`qq.com`、`163.com`、`126.com`；`require_email_verification = true`（仅在 SMTP 已配置时实际要求验证码）。
- **SMTP**：`host` / `port`（默认 465）/ `secure`（`ssl` / `tls` / `none`）/ `username` / `password` / `from_email` / `from_name` / `timeout`。
- **邮箱验证码频控**：10 分钟内最多申请 10 次；超限临时封禁该 IP 30 分钟并写入风控日志；验证码 10 分钟有效、最多尝试 5 次。
- **2FA**：允许 TOTP 与邮箱验证码；验证码 10 分钟有效；`totp_issuer = 雾港·纸月`。
- **风控**：`enabled = true`；`trust_proxy = false`（默认仅信任 `REMOTE_ADDR`，开启后才读取 `X-Forwarded-For`）。

### 7.2 后台可管理内容

- **站点设置**（`GET/POST /api/admin/settings.php`）：邮箱后缀白名单增删（不允许为空；填 `*` 表示全开放）；SMTP 配置与测试发信；验证码频控、2FA 开关、风控开关、信任反代开关。SMTP 密码不会回显，留空表示保持不变，传 `smtp.clear_password=true` 可清空。
- **风控**（`GET/POST /api/admin/risk.php`）：IP 永久黑名单 / 临时黑名单（1–10080 分钟）的添加与移除；查看最近风控事件日志（注册验证码申请与超限、封禁拦截、登录失败、2FA 失败、设备移除、管理员用户变更等）。
- **用户管理**：支持管理员创建用户（绕过邮箱后缀白名单与邮箱验证码）；角色 / 状态变更在 SQLite `BEGIN IMMEDIATE` / MySQL 事务 + `FOR UPDATE` 中完成并写审计日志 `admin_user_updated`。

### 7.3 2FA 与登录设备

- 用户可在 `/uc` →「身份认证」启用 TOTP 随机码（返回密钥与 `otpauth://` 链接，确认后生效）或邮箱验证码；关闭后清空 TOTP 密钥并重置所有设备信任。
- 登录时若账号已启用 2FA 且当前设备未被信任：登录接口返回 `requires2fa`，前端展示二次验证表单；TOTP / 邮箱验证通过后设备标记 `two_factor_verified=1` 并建立会话。
- TOTP 防重放：校验命中后以原子方式更新 `gc_users.totp_last_step`（仅接受更大的时间步）；同一时间步或更早时间步的验证码返回 400 `code_replayed` 并记风控日志 `two_factor_failed`（`reason=replayed`）；`confirm_totp` 确认时同样消耗当前时间步。
- 受信任设备下次登录免 2FA；在 `/uc` →「登录设备」中移除设备会撤销该设备所有会话、删除设备记录并清除当前设备 Cookie（若移除的是当前设备），该设备下次登录需重新进行 2FA。
- 设备记录保存设备名（按 UA 解析）、IP、最近活动与首次登录时间；历史设备在退出登录后仍保留展示，可随时移除。

### 7.4 邮件发送

- `api/lib/mailer.php` 使用 PHP 原生 Socket 实现 SMTP，支持 `ssl` / `tls` / 明文（`none`，仅建议本地测试）与 `AUTH LOGIN` / `AUTH PLAIN`；中文主题使用 MIME 编码。
- 邮件正文使用 `multipart/alternative`（纯文本兜底 + HTML）；HTML 模板直接读取 `docs/mail rev.html`，支持占位符 `{{code}}`、`{{email}}`、`{{minutes}}`、`{{type}}`、`{{site_name}}`、`{{site_url}}`；**模板全部使用内联样式，不引用站点 CSS、不使用 CSS 变量或渐变透明字**，避免邮件客户端过滤样式后文字不可见。SMTP 测试邮件也使用该模板（示例验证码 `000000`）。模板缺失时使用内置简版兜底。
- 未配置 SMTP 时：注册不强制邮箱验证码、`/uc` 邮箱 2FA 不可启用；后台 SMTP 测试接口会明确返回错误信息。
- `api/lib/email_code.php` 以 bcrypt 哈希保存验证码，新申请会作废旧验证码，校验成功后立即失效。

## 8. 游戏 / 热门持久化

> 实现文件：`api/lib/games.php`、`api/admin/games.php`、`api/admin/hot.php`；数据仍为站点静态文件 `data/all.json` 与 `data/hot.json`，前台首页、`/hot` 等无需改动。

### 8.1 接口与契约

- **游戏列表 / 新增 / 编辑 / 删除**（`/api/admin/games.php`）：
  - `GET` → `{ games: Game[], hot: Game[] }`
  - `POST`：新增游戏 `{ name, img?, author, desc, link }`，成功 201 返回 `{ message, game, games, hot }`
  - `PUT`：修改游戏 `{ originalName, name, img?, author, desc, link }`，支持改名；若该游戏在热门列表中，热门记录名称与元数据同步更新且顺序不变
  - `DELETE`：`{ name }` 或 `{ names: [] }`，批量删除并同步清理热门记录
- **热门列表**（`/api/admin/hot.php`）：
  - `GET` → `{ hot: Game[] }`
  - `PUT` `{ names: ["游戏名", ...] }`（顺序即首页展示顺序；全部名称必须存在于 `data/all.json`，不得重复；空数组表示清空热门）
- 游戏记录字段固定为 `name / img / author / desc / link` 五个字符串；`img` 留空默认 `assets/img/placeholder.svg`；`link` 仅允许 `http(s)://` 或站内路径；`img` 额外允许 `assets/...` 等站内安全相对路径。
- 错误码：`validation_error`（参数不合法）、`duplicate_name`（游戏名重复，409）、`game_not_found`（404）、`duplicate_hot_game` / `unknown_game`（热门校验 400）、`games_storage_error`（500 存储读写失败）。

### 8.2 并发、备份与权限

- 所有写操作在 `api/storage/games.lock` 文件锁（`flock LOCK_EX`）内串行执行，避免并发修改互相覆盖。
- 每次写入前将当前 `data/all.json` / `data/hot.json` 备份到 `api/storage/backups/`（`all-时间.json` / `hot-时间.json`，保留最近 20 组；已 gitignore 且位于禁止公网访问目录）。
- 写入采用同目录临时文件 + `rename` 原子替换；任一文件写入失败会用本次备份回滚，避免两文件处于不一致状态。
- 需要 PHP 对 `data/` 目录与 `data/*.json` 有写权限、对 `api/storage/` 有写权限；无权限时返回 500 并提示具体权限问题。
- 所有接口均需管理员登录（`gc_require_admin()`）；写操作额外校验同源；操作记录写入风控日志（`admin_game_created` / `admin_game_updated` / `admin_game_deleted` / `admin_hot_updated`）。
- `/console` 的游戏管理 / 热门推荐已改为调用上述接口，不再使用 `localStorage['console-draft']`；原「重置演示」改为「刷新数据」，「导出 JSON」保留作为额外备份手段。
