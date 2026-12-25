# 用户账号与登录策略说明（现行版）

> 适用项目：E:\gla（雾港·纸月 — Galgame 收录展示站）
> 更新时间：2026-12-25
> 状态：**PHP 7.4 后端已接入**（`api/`，提交 `a2b86e5`「后台V1测试接入」）。
> 早期「localStorage 演示登录（用户名 admin 即管理员）」方案已废弃，本文为现行策略。

---

## 一、一句话概括

真实登录态由 **PHP 服务端会话**决定；浏览器 `localStorage['site-auth']` 仅作首屏渲染缓存，不再作为鉴权依据。账号支持 **邮箱 / 用户名 / UUID** 登录，角色存于数据库 `gc_users.role`，管理员通过命令行脚本设置（或在 `/console` 用户管理中调整），不再有「用户名 admin 自动成为管理员」的规则。

---

## 二、涉及文件

| 文件 | 作用 |
|---|---|
| `api/` | PHP 7.4 后端（登录 / 注册 / 会话 / 资料 / 改密 / OIDC 预留），详见 `api/README.md` |
| `assets/js/auth.js` | 前端认证模块 `window.Auth`：调用 `/api/auth/*.php`、缓存用户、异步守卫、公共导航账户区 |
| `login/index.html` | 登录页：`Auth.login(account, password)` → `POST /api/auth/login.php`；按角色默认跳转；OIDC 按钮仅在启用时显示 |
| `register/index.html` | 注册页：`Auth.register(payload)` → `POST /api/auth/register.php`，成功自动登录进 `/uc/` |
| `uc/index.html` + `assets/js/uc.js` | 用户后台：`Auth.requireLogin()`；资料/改密调用真实接口；退出调用 `Auth.logout()` |
| `console/index.html` + `assets/js/console.js` | 管理后台：`Auth.requireAdmin()`；侧栏管理员信息取 `Auth.ready()`；退出调用 `Auth.logout()` |
| `api/tools/set_role.php` | 命令行设置管理员：`php api/tools/set_role.php <邮箱\|用户名\|UUID> super_admin` |

---

## 三、账号与注册规则（后端）

| 字段 | 规则 |
|---|---|
| `uuid` | 服务端生成 UUID v4，唯一；**可作登录账号** |
| `username` | 唯一、不区分大小写；3–32 位，仅字母/数字/`_`/`-`；**可作登录账号** |
| `email` | 唯一、不区分大小写；**可作登录账号**（OIDC 专用账号可为空） |
| `display_name` | 昵称，**允许重复**，≤ 50 字符，默认同用户名 |
| `password_hash` | `password_hash()` 存储（bcrypt 自带随机盐） |
| `role` | `user`（默认）/ `super_admin` |
| `status` | `active` / `disabled`（禁用后无法登录） |

- 密码规则（注册与 `/uc` 改密一致）：**5–257 位**，仅允许字母、数字与 `!@#$%^&*.?`。
- 注册成功自动登录并返回用户信息，前端跳 `/uc/`。

---

## 四、登录、角色与跳转

1. 登录表单提交 `POST /api/auth/login.php`，参数 `{ account, password }`；`account` 可为邮箱、用户名或 UUID（均不区分大小写）。
2. 服务端校验 `password_hash`、账号状态，成功后 `session_regenerate_id`，写入 HttpOnly + SameSite=Lax 的 `gc_session` 会话 Cookie。
3. 登录成功默认跳转：
   - `role === 'super_admin'` → `/console/`（自动规范为 `/console/?view=dashboard`）；
   - 其他 → `/uc/`（自动规范为 `/uc/?view=profile&tab=detail`）。
   - 若地址带 `?redirect=`，优先跳回该站内路径（`Auth.safeRedirect` 仅允许以 `/` 开头且非 `//`、`/\` 的站内地址）。
4. 管理员设置：先正常注册账号，再执行 `php api/tools/set_role.php <邮箱|用户名|UUID> super_admin`；普通用户访问 `/console` 被送回 `/uc/`。

---

## 五、会话与缓存

- **权威登录态**：PHP 会话 Cookie `gc_session` + `/api/auth/me.php` 校验。
- **`localStorage['site-auth']`**：仅首屏缓存，字段来自 `Auth.setUser(user)`：
  ```json
  {
    "loggedIn": true, "id": 1, "uuid": "…", "username": "…", "email": "…",
    "role": "user", "displayName": "…", "description": "…", "status": "active",
    "emailVerified": false, "createdAt": "…", "updatedAt": "…",
    "lastLoginAt": "…", "loginAt": 1766…
  }
  ```
- 清理缓存 ≠ 注销：仅删 localStorage 不会销毁服务端会话；真正退出必须走 `Auth.logout()`（调用 `POST /api/auth/logout.php` 并清缓存）。需要强制刷新用户信息用 `Auth.refresh()`。
- 相关存储：`site-theme`（主题 `light|dark|system`）、`console-draft`（管理后台游戏草稿，尚未落库）。

---

## 六、前端 API（`window.Auth`）

| 方法 | 说明 |
|---|---|
| `get()` | 读取本地缓存的用户对象或 `null`（仅用于首屏渲染） |
| `isLoggedIn()` / `isAdmin()` | 基于缓存判断；`isAdminUser(user)` 兼容 `super_admin` / `admin` |
| `ready()` / `refresh()` / `fetchMe()` | 请求 `/api/auth/me.php?optional=1` 获取/刷新服务端用户并同步缓存 |
| `login(account, password)` | `POST /api/auth/login.php` |
| `register(payload)` | `POST /api/auth/register.php`（`{ username, email, password, password2?, nickname? }`） |
| `logout()` | 清缓存并 `POST /api/auth/logout.php` |
| `updateProfile({ displayName, description })` | `POST /api/auth/profile.php`（成功后更新缓存） |
| `changePassword({ oldPassword, password, password_confirm })` | `POST /api/auth/password.php` |
| `providers()` | `GET /api/auth/providers.php`，探测 OIDC 是否启用 |
| `requireLogin()` | 异步守卫：`<html>.auth-pending` 隐藏页面 → 校验会话 → 未登录 `location.replace('/login?redirect=…')` |
| `requireAdmin()` | 异步守卫：未登录 → `/login?redirect=…`；已登录非管理员 → `/uc/?view=profile&tab=detail` |
| `safeRedirect(fallback)` | 读取 `?redirect=` 并做站内地址白名单校验 |

- 接口返回统一 `{ ok: true, ... }` / `{ ok: false, code, message }`；请求默认 `credentials: 'same-origin'`、JSON、`cache: 'no-store'`。
- 失败提示：后端不可用时前端会提示「无法连接认证服务，请确认已通过 PHP 运行本站在线/本地环境」。
- `auth.js` 还会监听 `auth:change` 事件，自动更新公共页面导航 `#account`（已登录显示头像 + 昵称，未登录显示「登陆」）。

---

## 七、页面数据：真实与演示边界

| 位置 | 现状 |
|---|---|
| 公共页面导航账户区 | 真实：读取服务端登录态 |
| `/login`、`/register` | 真实接口 |
| `/uc` 资料（显示名称 / 用户名 / UUID / 邮箱 / 角色 / 描述 / 注册时间） | 真实后端用户数据（`Auth.ready()` 回填） |
| `/uc` 修改显示名称 / 描述、修改密码 | 真实落库（`/api/auth/profile.php`、`/password.php`） |
| `/uc` 修改电子邮箱弹窗 | 仅保留界面；后端无邮件验证码服务，提交会提示未接入 |
| `/uc` 消息中心 | 前端空数据（`MSG_DATA = []`），待后端消息接口 |
| `/console` 侧栏管理员信息、退出登录、路由守卫 | 真实会话（`/api/auth/me.php`、`/logout.php`） |
| `/console` 游戏管理 / 热门推荐 | 读取 `data/all.json` + `data/hot.json`，改动仅写 `localStorage['console-draft']`，可导出 JSON / 重置演示；**未落库** |
| `/console` 总览注册用户统计 | 真实接口 `/api/admin/stats.php`（`gc_users` 总数）；待审评论仍占位 |
| `/console` 用户管理 | 真实接口 `/api/admin/users.php`（搜索/筛选/分页）与 `/api/admin/user.php`（角色/启用禁用）；防自降自禁、至少保留一个可用管理员 |
| `/console` 评论审核 / 站点设置 | 占位空态 / 只读展示 `SITE_CONFIG` |

---

## 八、本地运行与测试路径

> 需要 PHP 7.4+（扩展 `pdo_sqlite` 或 `pdo_mysql`、`curl`、`openssl`、`json`、`mbstring`、`session`）。
> `python demo/serve.py` 只托管静态页面、**不执行 PHP**，注册/登录会提示无法连接认证服务。

```bash
# 项目根目录启动（静态页面 + PHP 接口）
php -S 127.0.0.1:8000

# 或者用开发助手（跨平台；菜单 2 启动 PHP 服务端，默认 8000，可自定义端口）
python run.py
```

首次访问自动在 `api/storage/users.sqlite` 建表（`gc_users`、`gc_user_identities`）。

测试路径：
1. 打开 `/register` 注册账号（含昵称）→ 自动登录并进入 `/uc/`。
2. 未登录直接访问 `/uc/` 或 `/console/` → 跳 `/login?redirect=…`。
3. 普通用户登录 → 默认进 `/uc/`；手动访问 `/console/` 应被送回 `/uc/`。
4. 提升管理员：`php api/tools/set_role.php <邮箱|用户名|UUID> super_admin`，重新登录后默认进 `/console/`。
5. 修改显示名称/描述、修改密码 → 刷新后仍保留（真实落库）。
6. 退出登录 → 调 `/api/auth/logout.php` 销毁会话并跳 `/login`。

---

## 九、测试数据的备份、恢复与清理

测试注册的账号存在数据库里：默认 SQLite 为 `api/storage/users.sqlite`（表 `gc_users`、`gc_user_identities`）；`api/storage/*` 已被 `.gitignore` 忽略，不会进入 Git。以下命令均在项目根目录执行，按实际账号替换示例值。

### 9.1 测试前备份、测试后还原（SQLite，推荐）

```powershell
# 测试前：先 Ctrl + C 停掉 php -S，再备份
Copy-Item E:\gla\api\storage\users.sqlite E:\gla\api\storage\users.sqlite.bak

# 测试结束：服务停止状态下还原，再删掉备份文件
Copy-Item E:\gla\api\storage\users.sqlite.bak E:\gla\api\storage\users.sqlite -Force
Remove-Item E:\gla\api\storage\users.sqlite.bak
```

### 9.2 全量清空（回到「无用户」初始状态）

适用于测试账号不需要保留、希望交付时库是干净的场景。**先 Ctrl + C 停掉 `php -S`**：

```powershell
Remove-Item E:\gla\api\storage\users.sqlite* -Force
```

- 通配符同时清理可能存在的 `users.sqlite-wal` / `-shm` / `-journal`。
- 删除后无需手动建表：下一次注册/登录请求时后端会自动重建 `gc_users`、`gc_user_identities` 空表。

### 9.3 只删测试账号 / 恢复角色（保留其他账号）

不必停服务。查看当前所有用户：

```powershell
php -r '$p=new PDO("sqlite:E:/gla/api/storage/users.sqlite"); foreach($p->query("SELECT id,username,email,display_name,role,created_at FROM gc_users") as $r){ echo $r["id"]." | ".$r["username"]." | ".$r["email"]." | ".$r["display_name"]." | ".$r["role"]." | ".$r["created_at"].PHP_EOL; }'
```

按用户名或邮箱删除测试账号：

```powershell
php -r '$p=new PDO("sqlite:E:/gla/api/storage/users.sqlite"); $st=$p->prepare("DELETE FROM gc_users WHERE username = ? OR email = ?"); $st->execute(["测试用户名","测试邮箱"]); echo "deleted rows: ".$st->rowCount().PHP_EOL;'
```

仅把测试管理员恢复为普通用户：

```powershell
php api/tools/set_role.php 测试账号 user
```

### 9.4 MySQL 环境

切换 MySQL 后（`api/config.local.php` 中 `db.driver = 'mysql'`），在数据库管理工具（宝塔 phpMyAdmin 或命令行）执行：

```sql
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE gc_user_identities;
TRUNCATE TABLE gc_users;
SET FOREIGN_KEY_CHECKS = 1;
```

或删除数据库后重新导入 `api/sql/schema.mysql.sql`。

### 9.5 注意事项

- **删除用户后浏览器里的旧会话**：`gc_session` Cookie 可能还在，但后端查不到对应用户会按未登录处理；保险起见在页面上退出登录，或清除该站点 Cookie。
- **OIDC 关联**：当前 `oidc.enabled = false`，`gc_user_identities` 为空。以后启用 OIDC 并产生关联记录时，删除某个用户前先删 `gc_user_identities` 中对应 `user_id` 的行（SQLite 外键级联需显式开启 `PRAGMA foreign_keys = ON`，默认未开）。
- **生产禁止随意清库**：9.2 与 9.4 会删除全部账号，只能在本地/测试环境执行。

---

## 十、安全边界与部署

- 前端守卫（`auth-pending` / `requireLogin` / `requireAdmin`）只改善体验，**敏感操作必须由服务端会话与角色鉴权**；业务接口需继续校验会话与 `role`/`status`。
- 生产环境必须 HTTPS（Cookie 在 HTTPS 下带 Secure）；建议切 MySQL（`api/config.local.php`，建表脚本 `api/sql/schema.mysql.sql`）。
- `api/storage/` 禁止公网访问（Apache 用 `.htaccess`，Nginx 加 `location ^~ /api/storage/ { deny all; }`）；`api/config.local.php` 与 `*.sqlite` 已 gitignore。
- 写操作有同源校验（Origin / Sec-Fetch-Site）；密码永不明文存储。

---

## 十一、OIDC 预留（halo-plugin-oidc-server）

- 标准授权码流程 + PKCE S256；state / nonce；Discovery；JWKS（RS256）验签；UserInfo `sub` 一致性校验。
- 默认 `oidc.enabled = false`；在 `api/config.local.php` 填 `issuer / client_id / client_secret` 并开启后，登录页自动显示「使用 Halo 账号登录」。
- 回调地址：`{站点地址}/api/oidc/callback.php`（Halo 中登记需完全一致）；Scope：`openid profile email`。
- 外部身份按 `(provider, issuer, sub)` 存于 `gc_user_identities`，不按用户名/邮箱识别；`link_by_email` 默认关闭，`auto_create` 默认开启。
- 详细步骤见 `api/README.md`。

---

## 十二、常见问题

- **为什么登录后不再认 `admin` 用户名？**
  旧演示规则已废弃；现在角色只看数据库 `gc_users.role`，需用 `api/tools/set_role.php` 提权。
- **删了 localStorage 为什么还算登录？**
  `site-auth` 只是缓存；真正登录态在 PHP 会话 Cookie，需 `Auth.logout()` 或退出登录。
- **注册/登录提示无法连接认证服务？**
  当前用的不是 PHP 服务器（例如 `python demo/serve.py`）；改用 `php -S 127.0.0.1:8000`。
- **修改邮箱 / 游戏改动的数据去哪了？**
  修改邮箱待邮件验证码服务；游戏改动在 `console-draft`（可导出 JSON），均未落库。
