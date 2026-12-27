# 用户账号与登录策略说明（现行版）

> 适用项目：E:\gla（雾港·纸月 — Galgame 收录展示站）
> 更新时间：2026-12-27（同步至 **0.2.0**）
> 状态：**PHP 7.4 后端已接入**（`api/`）。早期「localStorage 演示登录（用户名 admin 即管理员）」方案已废弃，本文为现行策略。

---

## 一、一句话概括

真实登录态由 **PHP 服务端会话**决定；浏览器 `localStorage['site-auth']` 仅作首屏渲染缓存，不再作为鉴权依据。账号支持 **邮箱 / 用户名 / UUID** 登录，角色存于数据库 `gc_users.role`（`user` / `super_admin`），管理员通过命令行脚本（或在 `/console` 用户管理中调整）设置。

0.2.0 起追加：**注册邮箱后缀白名单与邮箱验证码、登录 2FA（TOTP / 邮箱验证码）、受信任设备与登录设备管理、IP 风控与封禁、SMTP 配置与测试发信、管理后台用户管理 / 站点设置 / 风控面板**。

---

## 二、涉及文件

| 文件 | 作用 |
|---|---|
| `api/` | PHP 7.4 后端：`auth/`（认证）、`admin/`（管理员）、`oidc/`（预留）、`lib/`（公共库：auth / db / device / email_code / mailer / risk / settings / toml / totp / admin）、`sql/`（建表）、`tools/set_role.php`；详见 `api/README.md` |
| `api/storage/` | 运行期文件：`users.sqlite`（或 MySQL）、`settings.toml`（后缀白名单 / SMTP / 验证码风控 / 2FA / 风控策略）；已 gitignore，**禁止公网访问** |
| `assets/js/auth.js` | 前端认证模块 `window.Auth`：调用 `/api/auth/*.php`、缓存用户、异步守卫、公共导航账户区 |
| `login/index.html` | 登录页：`Auth.login(account, password)`；开启 2FA 时展示二次验证表单（TOTP / 邮箱验证码 + 重发倒计时）；OIDC 按钮按 `providers()` 显隐 |
| `register/index.html` | 注册页：读取 `publicConfig()` 显示允许后缀；SMTP 可用时展示邮箱验证码与 60s 倒计时；`Auth.register(payload)` 成功自动登录进 `/uc/` |
| `uc/index.html` + `assets/js/uc.js` | 用户后台：资料 / 改密 / 身份认证 2FA / 登录设备 / 消息中心（空数据）/ 退出 |
| `console/index.html` + `assets/js/console.js` | 管理后台：总览 / 游戏与热门草稿 / 用户管理 / 站点设置 / 风控 / 退出 |
| `api/tools/set_role.php` | 命令行设置管理员：`php api/tools/set_role.php <邮箱\|用户名\|UUID> super_admin`（也可设为 `user` 降级） |
| `ooi.md` | 无后端能力清单：改绑邮箱、消息中心、通知配置、头像 / 背景、评论、游戏持久化等 |

---

## 三、账号与注册规则（后端）

| 字段 | 规则 |
|---|---|
| `uuid` | 服务端生成 UUID v4，唯一；**可作登录账号** |
| `username` | 唯一、不区分大小写；3–32 位，仅字母 / 数字 / `_` / `-`；**可作登录账号** |
| `email` | 唯一、不区分大小写；**可作登录账号**（OIDC 专用账号可为空） |
| `display_name` | 昵称，**允许重复**，≤ 50 字符，默认同用户名 |
| `password_hash` | `password_hash()` 存储（bcrypt 自带随机盐） |
| `role` | `user`（默认）/ `super_admin` |
| `status` | `active` / `disabled`（禁用后无法登录） |

- 密码规则（注册与 `/uc` 改密一致）：**5–257 位**，仅允许字母、数字与 `!@#$%^&*.?`。
- **邮箱后缀白名单**：普通注册仅允许后台配置的邮箱后缀，默认 `gmail.com`、`qq.com`、`163.com`、`126.com`；白名单**不允许为空**（保存时拦截，空列表兜底也拒绝注册）；如需放开全部邮箱后缀请填写 `*`（全开放，`*` 独占白名单）。`/api/auth/public-config.php` 向前端提供当前配置；后端 `register.php` 强校验（否则 `email_suffix_not_allowed`）。
- **邮箱验证码**：`settings.toml` 的 `require_email_verification = true` **且 SMTP 已配置**时，普通注册必须提交 `code`（6 位数字，10 分钟有效，最多尝试 5 次，bcrypt 存库，新申请作废旧码）。SMTP 未配置时不强制。
- **频控与风控**：邮箱验证码按 IP 限制（默认 10 分钟 10 次），超限返回 429 并自动临时封禁该 IP 30 分钟、写入风控日志。注册、验证码申请、登录、2FA 校验受 IP 黑名单拦截；登录接口对非管理员账号（含不存在账号）在密码校验前即返回 403 `ip_blocked`，被封 IP 下无法区分密码是否正确；管理员账号不受登录限制，可登录后台解封。
- **管理员新增用户**（`/api/admin/user_create.php`）：可用任意合法邮箱，不校验后缀、不发验证码，直接建号（用于绕过白名单或 SMTP 未配置时的人工开号）。
- 注册成功自动登录并返回用户信息，前端跳 `/uc/`。

---

## 四、登录、2FA、角色与跳转

1. 登录表单提交 `POST /api/auth/login.php`，参数 `{ account, password }`；`account` 可为邮箱、用户名或 UUID（均不区分大小写）。
2. 服务端校验 `password_hash` 与账号状态。若账号开启 2FA **且当前设备未被标记受信任**，返回 `{ requires2fa: true, method, email?, message }`（不建立登录会话）。
   - 前端切换为二次验证表单：TOTP 输入 6 位随机码；邮箱验证码可「发送验证码」（60s 重发倒计时）。
   - 提交 `POST /api/auth/two_factor_login.php`：`{ action: 'verify', code }` 或 `{ action: 'send_email' }`；通过后建立会话，设备标记 `two_factor_verified = 1`（受信任），下次同设备登录跳过 2FA。
   - TOTP 验证码一次性使用：服务端记录 `gc_users.totp_last_step`，同一时间步或更早时间步的验证码返回 400 `code_replayed`；`confirm_totp` 确认时也会消耗当前时间步。
3. 无需 2FA 时：校验通过后 `session_regenerate_id`，写入 HttpOnly + SameSite=Lax 的 `gc_session` 会话 Cookie，并记录 `gc_user_sessions`。
4. 登录成功默认跳转：
   - `role === 'super_admin'` → `/console/`（自动规范为 `/console/?view=dashboard`）；
   - 其他 → `/uc/`（自动规范为 `/uc/?view=profile&tab=detail`）；
   - 若地址带 `?redirect=`，优先跳回该站内路径（`Auth.safeRedirect` 仅允许以 `/` 开头且非 `//`、`/\` 的站内地址；指向 `/login`、`/register` 时回退默认）。
   - 已登录访问 `/login`、`/register` 自动按角色 / `redirect` 跳转；登录 ↔ 注册互链保留 `?redirect=`。
5. 管理员：`php api/tools/set_role.php <账号> super_admin`，或由现有管理员在 `/console` →「用户管理」切换角色 / 启用禁用 / 新增用户。后端保护：**不能降级或禁用当前登录管理员**；系统至少保留一个可用管理员。普通用户访问 `/console` 被送回 `/uc/`。
6. OIDC（预留）：默认关闭；开启后登录页显示「使用 Halo 账号登录」。注意：当前 OIDC 回调直接建立会话、**尚未经过 2FA 判断**，账号已开 2FA 时经 Halo 登录会跳过二次验证（**暂不处理 / 延期**：OIDC 默认关闭，开启前需加固，见 `danger_bug.md` DB-03）。

---

## 五、会话与缓存

- **权威登录态**：PHP 会话 Cookie `gc_session` + `/api/auth/me.php` 校验；会话记录存于 `gc_user_sessions`（含设备、IP、UA、过期与撤销状态，每次请求校验并滑动续期）。
- **受信任设备**：设备 Cookie `gc_device`（1 年，HttpOnly + SameSite=Lax），值为按用户隔离的映射 `v2.<base64url(JSON {userId: token})>`（最多 10 个账号；库中仅存 token 的 sha256；兼容旧版单个 token 并自动升级）。同一浏览器切换账号互不覆盖：登录账号 B 不会清除账号 A 的受信任设备；移除当前设备只移除当前账号在映射中的 token。2FA 通过后该设备记 `two_factor_verified`；在 `/uc` →「登录设备」移除设备会撤销其会话、删除记录，移除当前设备则立即退出登录。
- **`localStorage['site-auth']`**：仅首屏缓存，字段来自 `Auth.setUser(user)`：
  ```json
  {
    "loggedIn": true, "id": 1, "uuid": "…", "username": "…", "email": "…",
    "role": "user", "displayName": "…", "description": "…", "status": "active",
    "emailVerified": false, "createdAt": "…", "updatedAt": "…",
    "lastLoginAt": "…", "loginAt": 1766…
  }
  ```
- 清理缓存 ≠ 注销：仅删 localStorage 不会销毁服务端会话；真正退出必须走 `Auth.logout()`（`POST /api/auth/logout.php` 成功或 401 才清缓存；退出会撤销当前会话但保留设备记录与信任）。
- 相关存储：`site-theme`（主题 `light|dark|system`）、`console-draft`（管理后台游戏草稿，尚未落库）。

---

## 六、前端 API（`window.Auth`）

| 方法 | 说明 |
|---|---|
| `get()` / `setUser(user)` / `clearCache()` | 读取 / 写入 / 清除本地缓存（仅用于首屏渲染） |
| `isLoggedIn()` / `isAdmin()` / `isAdminUser(user)` | 基于缓存判断；`isAdminUser` 兼容 `super_admin` / `admin` |
| `ready()` / `refresh()` / `fetchMe()` | 请求 `/api/auth/me.php?optional=1` 获取 / 刷新服务端用户并同步缓存 |
| `login(account, password)` | `POST /api/auth/login.php`；返回用户对象，或 `{ requires2fa: true, method, email?, message }` |
| `verifyTwoFactor(code)` / `sendTwoFactorEmail()` | `POST /api/auth/two_factor_login.php`（`verify` / `send_email`） |
| `register(payload)` | `POST /api/auth/register.php`（`{ username, email, password, password2?, nickname?, code? }`） |
| `logout()` | `POST /api/auth/logout.php`；成功或 401 返回 `true` 并清缓存，其他失败保留登录态返回 `false` |
| `updateProfile({ displayName, description })` | `POST /api/auth/profile.php`（成功后更新缓存） |
| `changePassword({ oldPassword, newPassword, newPassword2 })` | `POST /api/auth/password.php` |
| `providers()` / `publicConfig()` | `GET /api/auth/providers.php`（OIDC 是否启用）/ `GET /api/auth/public-config.php`（注册后缀白名单等） |
| `sendEmailCode(email, purpose)` | `POST /api/auth/email_code.php`（`purpose` 默认 `register`） |
| `getTwoFactor()` | `GET /api/auth/two_factor.php`（当前 2FA 状态） |
| `setupTotp(password)` / `confirmTotp(code)` / `cancelTotpSetup()` / `enableEmailTwoFactor(password)` / `disableTwoFactor(password)` | `POST /api/auth/two_factor.php`（`action = setup_totp / confirm_totp / cancel_totp / enable_email / disable`）；启用 / 切换 / 关闭需传当前登录密码；TOTP 待确认密钥存会话（10 分钟），确认后才落库 |
| `getDevices()` / `removeDevice(id)` | `GET /api/auth/devices.php` / `POST { action: 'remove', id }` |
| `loginUrl()` / `homeFor(user)` / `redirectTarget(fallback)` / `safeRedirect(fallback)` | 登录地址 / 角色默认首页 / `?redirect=` 安全解析 |
| `handleUnauthorized(err)` | 接口返回 401 时清缓存并跳 `/login?redirect=当前地址` |
| `requireLogin()` | 异步守卫：`<html>.auth-pending` 隐藏页面 → 校验会话 → 未登录 `location.replace('/login?redirect=…')` |
| `requireAdmin()` | 异步守卫：未登录 → `/login?redirect=…`；已登录非管理员 → `/uc/?view=profile&tab=detail` |

- 接口返回统一 `{ ok: true, ... }` / `{ ok: false, code, message }`；请求默认 `credentials: 'same-origin'`、JSON、`cache: 'no-store'`。
- 失败提示：后端不可用时前端提示「无法连接认证服务，请确认已通过 PHP 运行本站在线 / 本地环境」。
- `auth.js` 监听 `auth:change` 事件，自动更新公共页面导航 `#account`（已登录显示头像 + 昵称，未登录显示「登陆」）。

---

## 七、页面数据：真实与演示边界

| 位置 | 现状 |
|---|---|
| 公共页面导航账户区 | 真实：读取服务端登录态 |
| `/login`、`/register` | 真实接口（含 2FA 挑战、注册邮箱后缀校验与邮箱验证码） |
| `/uc` 资料（显示名称 / 用户名 / UUID / 邮箱 / 角色 / 描述 / 注册时间） | 真实后端用户数据（`Auth.ready()` 回填） |
| `/uc` 修改显示名称 / 描述、修改密码 | 真实落库（`/api/auth/profile.php`、`/password.php`） |
| `/uc` 身份认证 | 真实：`/api/auth/two_factor.php`（启用 / 确认 TOTP、切换邮箱 2FA、关闭；启用 / 切换 / 关闭前校验当前登录密码） |
| `/uc` 登录设备 | 真实：`/api/auth/devices.php`（列表 / 移除并退出） |
| `/uc` 修改电子邮箱弹窗 | 仅保留界面；SMTP / 验证码基础能力已用于注册与 2FA，但**改绑邮箱接口尚未提供**，发送验证码 / 提交提示暂未开放（见 `ooi.md`） |
| `/uc` 消息中心 | 前端空数据（`MSG_DATA = []`），待后端消息接口 |
| `/uc` 通知配置 | 空态占位「暂无通知配置」，后端无接口 |
| `/console` 侧栏管理员信息、退出登录、路由守卫 | 真实会话（`/api/auth/me.php`、`/logout.php`） |
| `/console` 总览注册用户统计 | 真实接口 `/api/admin/stats.php`（`gc_users` 总数）；待审评论仍占位（`commentsReady=false`） |
| `/console` 用户管理 | 真实：`/api/admin/users.php`（搜索 / 筛选 / 分页）、`/api/admin/user.php`（角色 / 启用禁用）、`/api/admin/user_create.php`（新增用户）；防自降自禁、至少保留一个可用管理员（事务 + 行锁）；角色 / 状态变更写审计日志 `admin_user_updated` |
| `/console` 站点设置 | 真实可编辑（邮箱后缀白名单、SMTP 与测试发信、验证码频控 / 2FA / 风控策略，落 `settings.toml`）；`SITE_CONFIG` 标题等静态项仍只读 |
| `/console` 风控 | 真实：`/api/admin/risk.php`（策略摘要、IP 永久 / 临时黑名单添加与移除、风控日志） |
| `/console` 游戏管理 / 热门推荐 | 读取 `data/all.json` + `data/hot.json`，改动仅写 `localStorage['console-draft']`，可导出 JSON / 重置演示；**未落库** |
| `/console` 评论审核 | 占位空态 |
| 前台 `/hot`、`/about`、`/bbc` | 「建设中」占位（纯前端改造，无需后端） |

---

## 八、本地运行与测试路径

> 需要 PHP 7.4+（扩展 `pdo_sqlite` 或 `pdo_mysql`、`curl`、`openssl`、`json`、`mbstring`、`session`）。
> `python demo/serve.py` 只托管静态页面、**不执行 PHP**，注册 / 登录会提示无法连接认证服务。

```bash
# 项目根目录启动（静态页面 + PHP 接口）
php -S 127.0.0.1:8000

# 或者用开发助手（跨平台；菜单 2 启动 PHP 服务端，默认 8000，可自定义端口）
python run.py
```

首次访问自动在 `api/storage/users.sqlite` 建表（`gc_users`、`gc_user_identities`、`gc_email_codes`、`gc_login_devices`、`gc_user_sessions`、`gc_ip_blocks`、`gc_risk_logs`）；后台保存设置时生成 / 更新 `api/storage/settings.toml`。

测试路径：
1. **注册**：打开 `/register`，普通注册需使用白名单邮箱（默认 `@gmail.com` / `@qq.com` / `@163.com` / `@126.com`；用 `example.com` 会被拒绝；管理员在站点设置填 `*` 则放开全部后缀）。SMTP 未配置时注册不强制邮箱验证码；配置 SMTP 且 `require_email_verification = true` 时才要求验证码。也可由管理员在 `/console` →「用户管理」→「新增用户」直接建号（任意合法邮箱）。
2. **守卫**：未登录访问 `/uc/` 或 `/console/` → 跳 `/login?redirect=…`；普通用户访问 `/console/` 被送回 `/uc/`。
3. **提权**：`php api/tools/set_role.php <邮箱|用户名|UUID> super_admin`，重新登录后默认进 `/console/`。
4. **资料 / 改密**：修改显示名称 / 描述、修改密码 → 刷新后仍保留（真实落库）。
5. **2FA**：`/uc` →「身份认证」先输入当前登录密码，再启用 TOTP（扫码 / 手动密钥 + 6 位码确认）或切换邮箱验证码 2FA（需先配置 SMTP）；退出重登触发二次验证；同一受信任设备下次登录免验证；`/uc` →「登录设备」可查看并移除设备。
6. **站点设置 / SMTP**：`/console` →「站点设置」增删后缀白名单（不允许为空；添加 `*` 表示全开放）、配置 SMTP 并点「测试发信」；测试可用本地假 SMTP（`secure = none`，仅限本地，勿用于生产）。
7. **风控**：`/console` →「风控」手动添加永久 / 临时黑名单与移除；注意临时封禁以 IP 为单位，会同时拦截本机其他普通账号的认证请求（管理员不受限）。
8. **游戏草稿**：`/console` →「游戏管理 / 热门推荐」新增、编辑、排序写入 `console-draft`，可导出 JSON / 重置演示。
9. **退出登录**：调 `/api/auth/logout.php` 撤销会话并跳 `/login`。

---

## 九、测试数据的备份、恢复与清理

测试注册的账号与运行期数据都在 `api/storage/` 下：默认 SQLite 为 `users.sqlite`（表 `gc_users`、`gc_user_identities`、`gc_email_codes`、`gc_login_devices`、`gc_user_sessions`、`gc_ip_blocks`、`gc_risk_logs`），配置文件为 `settings.toml`。`api/storage/*` 已被 `.gitignore` 忽略，不会进入 Git。以下命令均在项目根目录执行，按实际账号替换示例值。

### 9.1 测试前备份、测试后还原（SQLite，推荐）

```powershell
# 测试前：先 Ctrl + C 停掉 php -S，再备份
Copy-Item E:\gla\api\storage\users.sqlite E:\gla\api\storage\users.sqlite.bak
Copy-Item E:\gla\api\storage\settings.toml E:\gla\api\storage\settings.toml.bak

# 测试结束：服务停止状态下还原，再删掉备份文件
Copy-Item E:\gla\api\storage\users.sqlite.bak E:\gla\api\storage\users.sqlite -Force
Copy-Item E:\gla\api\storage\settings.toml.bak E:\gla\api\storage\settings.toml -Force
Remove-Item E:\gla\api\storage\users.sqlite.bak, E:\gla\api\storage\settings.toml.bak
```

> `settings.toml` 可能包含测试时填入的 SMTP 密码、白名单与风控开关；若不需要保留，直接删除该文件即可恢复默认配置（首次读取时按默认值处理 / 重新写入）。

### 9.2 全量清空（回到「无用户」初始状态）

适用于测试账号不需要保留、希望交付时库是干净的场景。**先 Ctrl + C 停掉 `php -S`**：

```powershell
Remove-Item E:\gla\api\storage\users.sqlite* -Force
```

- 通配符同时清理可能存在的 `users.sqlite-wal` / `-shm` / `-journal`。
- 删除后无需手动建表：下一次注册 / 登录请求时后端会自动重建全部空表。
- 如需连后台设置一起恢复默认：`Remove-Item E:\gla\api\storage\settings.toml -Force`。

### 9.3 只删测试账号 / 恢复角色（保留其他账号）

不必停服务。查看当前所有用户：

```powershell
php -r '$p=new PDO("sqlite:E:/gla/api/storage/users.sqlite"); foreach($p->query("SELECT id,username,email,display_name,role,status,created_at FROM gc_users") as $r){ echo $r["id"]." | ".$r["username"]." | ".$r["email"]." | ".$r["display_name"]." | ".$r["role"]." | ".$r["status"]." | ".$r["created_at"].PHP_EOL; }'
```

按用户名或邮箱删除测试账号：

```powershell
php -r '$p=new PDO("sqlite:E:/gla/api/storage/users.sqlite"); $st=$p->prepare("DELETE FROM gc_users WHERE username = ? OR email = ?"); $st->execute(["测试用户名","测试邮箱"]); echo "deleted rows: ".$st->rowCount().PHP_EOL;'
```

仅把测试管理员恢复为普通用户：

```powershell
php api/tools/set_role.php 测试账号 user
```

如只需解除某个测试 IP 的封禁，可在 `/console` →「风控」移除，或清空测试库中的 `gc_ip_blocks`。

### 9.4 MySQL 环境

切换 MySQL 后（`api/config.local.php` 中 `db.driver = 'mysql'`），在数据库管理工具（宝塔 phpMyAdmin 或命令行）执行：

```sql
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE gc_user_identities;
TRUNCATE TABLE gc_user_sessions;
TRUNCATE TABLE gc_login_devices;
TRUNCATE TABLE gc_email_codes;
TRUNCATE TABLE gc_ip_blocks;
TRUNCATE TABLE gc_risk_logs;
TRUNCATE TABLE gc_users;
SET FOREIGN_KEY_CHECKS = 1;
```

或删除数据库后重新导入 `api/sql/schema.mysql.sql`。

### 9.5 注意事项

- **删除用户后浏览器里的旧会话**：`gc_session` Cookie 可能还在，但后端查不到对应用户会按未登录处理；保险起见在页面上退出登录，或清除该站点 Cookie。
- **OIDC 关联**：当前 `oidc.enabled = false`，`gc_user_identities` 为空。以后启用 OIDC 并产生关联记录时，删除某个用户前先删 `gc_user_identities` 中对应 `user_id` 的行（SQLite 外键级联需显式开启 `PRAGMA foreign_keys = ON`，默认未开）。
- **风控测试影响面**：自动 / 手动临时封禁按 IP 生效，会同时影响本机其他普通账号的注册、登录、验证码申请；管理员账号不受限，可在 `/console` →「风控」移除封禁。
- **生产禁止随意清库**：9.2 与 9.4 会删除全部账号，只能在本地 / 测试环境执行。

---

## 十、安全边界与部署

- 前端守卫（`auth-pending` / `requireLogin` / `requireAdmin`）只改善体验，**敏感操作必须由服务端会话与角色鉴权**；业务接口需继续校验会话与 `role` / `status`。
- 生产环境必须 HTTPS（Cookie 在 HTTPS 下带 Secure）；建议切 MySQL（`api/config.local.php`，建表脚本 `api/sql/schema.mysql.sql`）。
- `api/storage/` 禁止公网访问（Apache 用 `.htaccess`，Nginx 加 `location ^~ /api/storage/ { deny all; }`；`php -S` 不读取 `.htaccess`，仅限本机使用）；`settings.toml` 含明文 SMTP 密码，`users.sqlite` 含 TOTP 密钥，均不可提交 Git；`api/tools/set_role.php` 生产环境禁止 Web 访问（仅 CLI 执行）。
- 写操作有同源校验（Origin / Sec-Fetch-Site）；密码永不明文存储（`password_hash`；注意 bcrypt 仅取前 72 字节，密码上限 257 为字符长度限制）。
- 建议在 `api/config.local.php` 配置 `site.base_url`：邮件模板外链已改用 `{{site_url}}` 占位（不写死域名），实际域名由 `site.base_url` 决定；该值为空时仍会退化为按请求 `Host` 头推导，可能受 Host 注入影响。
- **0.2.0 审视发现的待加固项**（详见 `danger_bug.md`）：DB-01 / DB-02 / DB-04 / DB-05 / DB-06 / DB-07 / DB-08 已在 `fix/security-bugs` 修复；DB-03（OIDC 回调未过 2FA）暂不处理 / 延期；DB-09 剩余两点（`setUser` 未缓存 2FA 字段、登录页 2FA 过期/超限未切回登录步骤）暂存，留待后续迭代；DB-10 不预置修复，属 Nginx 配置项（需在站点 Nginx 配置中拒绝 `/api/storage/` 等敏感路径）。

---

## 十一、OIDC 预留（halo-plugin-oidc-server）

- 标准授权码流程 + PKCE S256；state / nonce；Discovery；JWKS（RS256）验签；UserInfo `sub` 一致性校验。
- 默认 `oidc.enabled = false`；在 `api/config.local.php` 填 `issuer / client_id / client_secret` 并开启后，登录页自动显示「使用 Halo 账号登录」。
- 回调地址：`{站点地址}/api/oidc/callback.php`（Halo 中登记需完全一致）；Scope：`openid profile email`。
- 外部身份按 `(provider, issuer, sub)` 存于 `gc_user_identities`，不按用户名 / 邮箱识别；`link_by_email` 默认关闭，`auto_create` 默认开启。
- 当前 OIDC 回调直接建立会话、不检查 `two_factor_method`，已开 2FA 的账号经 Halo 登录会跳过二次验证（**暂不处理 / 延期**，见 `danger_bug.md` DB-03；开启 OIDC 前需补齐）。
- 详细步骤见 `api/README.md`。

---

## 十二、常见问题

- **为什么登录后不再认 `admin` 用户名？**
  旧演示规则已废弃；现在角色只看数据库 `gc_users.role`，需用 `api/tools/set_role.php` 提权或在 `/console` 用户管理中调整。
- **注册提示邮箱后缀不允许？**
  普通注册默认只允许 `gmail.com / qq.com / 163.com / 126.com`，管理员可在 `/console` →「站点设置」增删白名单（不允许为空；添加 `*` 表示全部开放），或用「用户管理 → 新增用户」直接建号。
- **为什么注册没要求邮箱验证码？**
  SMTP 未配置时不强制；配置 SMTP 且 `require_email_verification = true` 后才要求，此时收不到邮件请到「站点设置」用「测试发信」排查。
- **邮箱 2FA 收不到验证码？**
  需先配置 SMTP 并测试发信成功；未配置时请使用 TOTP 随机码。
- **被风控封禁了怎么办？**
  管理员账号可在被封 IP 下正常登录 `/console`，到「风控」面板移除该 IP 封禁；临时封禁到期会自动解除。
- **删了 localStorage 为什么还算登录？**
  `site-auth` 只是缓存；真正登录态在 PHP 会话 Cookie，需 `Auth.logout()` 或退出登录。
- **注册 / 登录提示无法连接认证服务？**
  当前用的不是 PHP 服务器（例如 `python demo/serve.py`）；改用 `php -S 127.0.0.1:8000` 或 `python run.py` 菜单 2。
- **修改邮箱 / 游戏改动的数据去哪了？**
  改绑邮箱接口尚未提供（SMTP / 验证码已用于注册与 2FA），前端提示暂未开放；游戏改动在 `console-draft`（可导出 JSON），均未落库。
