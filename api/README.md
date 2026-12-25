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

首次访问会自动在 `api/storage/users.sqlite` 创建 `gc_users`、`gc_user_identities` 两张表。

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

- 登录框 `account` 支持 **邮箱 / 用户名 / UUID**，后端统一按不区分大小写匹配。
- 密码规则（与 `/uc` 修改密码提示一致）：5–257 位，仅允许字母、数字与 `!@#$%^&*.?`。
- 注册成功后自动登录并返回用户信息；前端跳转 `/uc/`。
- 普通用户访问 `/console` 会被重定向回 `/uc/`。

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
| `/api/auth/register.php` | POST | 注册 `{ username, email, password, password2?, nickname? }`，成功后自动登录 |
| `/api/auth/login.php` | POST | 登录 `{ account, password }`，`account` 可为邮箱/用户名/UUID |
| `/api/auth/logout.php` | POST | 退出登录（销毁会话） |
| `/api/auth/me.php` | GET | 当前登录用户；未登录返回 401（`?optional=1` 返回 200 + `user: null`） |
| `/api/auth/profile.php` | POST | 修改资料 `{ displayName, description }`（需登录） |
| `/api/auth/password.php` | POST | 修改密码 `{ oldPassword, newPassword, newPassword2 }`（需登录） |
| `/api/auth/providers.php` | GET | 探测第三方登录方式（是否启用 Halo OIDC） |
| `/api/admin/users.php` | GET | 管理员：用户列表，支持 `q`（用户名/昵称/邮箱/UUID）、`role`（`admin`/`user`）、`status`（`active`/`disabled`）、`page`、`pageSize`（≤50） |
| `/api/admin/user.php` | POST | 管理员：修改用户 `{ id, role?, status? }`；`role` 可为 `user`/`super_admin`，`status` 可为 `active`/`disabled` |
| `/api/admin/stats.php` | GET | 管理员：总览统计 `{ stats: { games, hot, users, pendingComments, commentsReady } }`（评论未接入时 `commentsReady=false`） |

管理员接口说明：

- 需登录且 `role` 为 `super_admin`（兼容 `admin`），否则 `403 forbidden`；未登录 `401`。
- 保护规则：不能修改当前登录账号的管理员角色 / 禁用自己；系统至少保留一个可用的管理员账号。
- 禁用用户后，其已有会话会在下一次请求校验时失效（`gc_current_user()` 每次都会检查 `status`）。
- 前端 `/console` 的用户管理页与总览「注册用户」统计即调用上述接口。

会话说明：

- Cookie 名 `gc_session`，`HttpOnly`、`SameSite=Lax`、HTTPS 下自动 `Secure`，默认有效期 7 天。
- 登录成功后 `session_regenerate_id(true)` 防会话固定；退出销毁会话并清除 Cookie。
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
