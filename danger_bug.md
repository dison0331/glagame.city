# 安全漏洞清单（danger_bug.md）

> 用途：记录本项目已发现但**尚未修复**的安全漏洞，作为修复排期与跟踪清单。
> 生成时间：2026-12-27
> 基线：`main` 分支，`VERSION` = `0.2.0`
> 检查方式：**静态代码审计**（未做端到端实测；本机为 PHP 8.4，目标运行时 PHP 7.4）。逐条均已在当前磁盘代码中定位确认。
> 状态说明：部分条目已在 `fix/security-bugs` 分支修复（见表格状态与文末「四、修复记录」）；其余条目仍为未修复，仅登记。

---

## 一、概要

| 编号 | 标题 | 等级 | 主要位置 | 状态 |
|---|---|---|---|---|
| DB-01 | 登录 IP 封禁检查位于密码校验之后（可探测密码） | 中 | `api/auth/login.php` | 已修复（fix/security-bugs，2026-12-27） |
| DB-02 | 2FA 高危变更无二次确认 + 未确认 TOTP 密钥残留 | 中 | `api/auth/two_factor.php` | 已修复（fix/security-bugs，2026-12-27） |
| DB-03 | OIDC 回调登录绕过 2FA | 中 | `api/oidc/callback.php:58-60` | 暂不处理（延期，2026-12-27） |
| DB-04 | 邮件模板域名与 CNAME 不符 + 站点地址依赖 Host 头 | 中 | `docs/mail rev.html`、`api/config.php`、`api/lib/bootstrap.php:68-77` | 已修复（fix/security-bugs，2026-12-27；生产需配置 `site.base_url`） |
| DB-05 | TOTP 校验无防重放 | 低-中 | `api/lib/totp.php`、`api/lib/auth.php`、`api/auth/two_factor.php`、`api/auth/two_factor_login.php`、`api/lib/db.php` | 已修复（fix/security-bugs，2026-12-27） |
| DB-06 | 全站单一设备 Cookie 导致多账号信任串扰 | 低 | `api/lib/device.php:15-24,122-171` | 未修复 |
| DB-07 | 邮箱后缀白名单清空即放开全部后缀 | 低 | `api/lib/settings.php:190-208` | 未修复 |
| DB-08 | 管理员角色/状态变更无审计、最后管理员检查非事务 | 低 | `api/lib/admin.php:155-167` | 未修复 |
| DB-09 | 前端 2FA 状态处理细节缺陷 | 低 | `assets/js/auth.js`、`assets/js/uc.js` | 部分修复（仅第 3 点随 DB-02 修复：取消 TOTP 通知后端清理；登录页过期/超限提示与 setUser 字段未改） |
| DB-10 | `api/storage` 敏感文件在 `php -S`/Nginx 下的暴露风险 | 低 | `api/storage/` | 未修复（运维加固） |

---

## 二、详细说明

### DB-01 登录 IP 封禁检查位于密码校验之后（中）

- **位置**：`api/auth/login.php:29`（`password_verify`）早于 `:39-41`（`gc_require_ip_allowed()`）。
- **风险**：被封禁 IP 下，错误密码返回 `401 invalid_credentials`，正确密码返回 `403 ip_blocked`，攻击者据此可区分密码是否正确，从而在封禁期间继续暴力探测密码。
- **影响**：削弱 IP 封禁与风控的实际防护效果。
- **修复建议**：对非管理员账号在校验密码**之前**执行 IP 封禁检查（或对登录失败统一响应状态与文案），使被封 IP 无法区分密码正确性。

### DB-02 2FA 高危变更无二次确认 + 未确认 TOTP 密钥残留（中）

- **位置**：`api/auth/two_factor.php` 的 `setup_totp`（`:55-70`）、`confirm_totp`（`:72-91`）、`enable_email`（`:93-105`）、`disable`（`:107-115`）。
- **风险**：
  1. 上述动作仅校验登录会话（`gc_require_user()`），不要求当前密码或现有 2FA，会话一旦被盗即可关闭/重绑 2FA。
  2. `setup_totp` 在用户尚未输入验证码确认前就写入 `totp_secret`（`:60`），前端取消只隐藏面板、不清理，库中会残留未确认密钥；且 API 可覆盖已启用 TOTP 的密钥。
- **影响**：攻击者可绕过或重置受害者的二次验证。
- **修复建议**：变更 2FA 前要求重新输入当前密码（或现有 2FA 验证）；`setup_totp` 将待确认密钥写入临时态/会话，确认后再落库，取消时清理；已启用 TOTP 时禁止直接覆盖。

### DB-03 OIDC 回调登录绕过 2FA（中）

- **位置**：`api/oidc/callback.php:58-60`，`gc_oidc_login_or_create()` 后直接 `gc_login_session()`。
- **风险**：未像密码登录那样检查 `two_factor_method`；若开启 OIDC 且本地账号已启用 2FA，从 Halo 登录会跳过二次验证。
- **影响**：2FA 保护在 OIDC 通道失效。
- **修复建议**：OIDC 登录成功后复用与密码登录一致的 2FA 判定流程，未受信任设备需进入二次验证。
- **处理决定（2026-12-27，fix/security-bugs）**：**暂不处理（延期）**。当前 OIDC 默认关闭（`oidc.enabled=false`）；开启 OIDC 前须按上述建议补齐 2FA 判定后再上线。

### DB-04 邮件模板域名与 CNAME 不符 + 站点地址依赖 Host 头（中）

- **位置**：`docs/mail rev.html:12-13` 引用 `https://www.galgame.city/...`；`api/lib/bootstrap.php:68-77` 的 `gc_base_url()` 在 `site.base_url` 为空时取自请求 `Host` 头。
- **风险**：当前 `CNAME` = `preview.gc.aoeb101la.top`，与模板硬编码域名不一致，邮件中外链 CSS 可能 404；生产未配置 `site.base_url` 时，验证码邮件里的 `{{site_url}}` 会随请求 Host 头变化，存在被伪造/钓鱼风险。
- **影响**：邮件样式失效，且站点地址可被 Host 头影响。
- **修复建议**：生产在 `api/config.local.php` 设置 `site.base_url`；邮件模板改用 `{{site_url}}` 占位或内联样式，去除硬编码外部域名。

### DB-05 TOTP 校验无防重放（低-中）

- **位置**：`api/lib/totp.php:75-90`（`gc_totp_verify` 遍历 ±1 窗口比对，无已用记录）。
- **风险**：±30 秒窗口内同一验证码可被重复使用（重放）。
- **影响**：在验证码泄露/被截获的时间窗内可被重复利用。
- **修复建议**：记录用户最近一次通过的 time-step，拒绝重复或更早的 step。

### DB-06 全站单一设备 Cookie 多账号信任串扰（低）

- **位置**：`api/lib/device.php:15-24`（`gc_device` 为全站单 Cookie）、`:122-171`（`gc_device_ensure`）。
- **风险**：同一浏览器切换账号时，`gc_device` token 会被新账号重建并覆盖，旧账号下次登录会失去“受信任设备”身份并残留历史设备记录。
- **影响**：受信任设备判定在多账号场景下不准确，产生多余设备记录。
- **修复建议**：按用户维度隔离设备 token（如 Cookie 内保存多用户映射，或按用户分键），避免互相覆盖。

### DB-07 邮箱后缀白名单清空即放开全部后缀（低）

- **位置**：`api/lib/settings.php:190-208`（`gc_email_suffix_allowed`，`count($suffixes) === 0` 时 `return true`）。
- **风险**：管理员在后台把后缀白名单全部移除后，注册校验退化为“允许任意邮箱后缀”。
- **影响**：误操作可能导致注册策略失效。
- **修复建议**：白名单为空时默认拒绝（或前端/后端给出明确提示并强制至少保留一条）。

### DB-08 管理员角色/状态变更无审计、最后管理员检查非事务（低）

- **位置**：`api/lib/admin.php:155-167`。
- **风险**：角色/状态变更未写风控日志，缺少可追溯性；“至少保留一个可用管理员”的 `SELECT COUNT` 与后续 `UPDATE` 无事务包裹，极端并发下可能同时降级两个管理员。
- **影响**：审计缺失；并发下可能出现无可用管理员。
- **修复建议**：变更操作写风控/审计日志；用事务 + 行级锁（或更新后复核）保证最后管理员约束。

### DB-09 前端 2FA 状态处理细节缺陷（低）

- **位置**：`assets/js/auth.js`（`setUser()`）、`assets/js/uc.js`（2FA 面板 / 取消 TOTP）。
- **风险/表现**：
  1. `setUser()` 未缓存 2FA 扩展字段（当前无消费者，属潜在隐患）；
  2. 登录页 2FA 面板在 `two_factor_expired` / `too_many_attempts` 后仍停留在验证码界面，应引导返回重新登录；
  3. 取消 TOTP 设置不通知后端清理临时密钥（与 DB-02 关联）。
- **影响**：用户状态展示/流程与后端不一致，体验与安全提示不完整。
- **修复建议**：`setUser` 缓存完整 2FA 字段；2FA 过期/超限时切回登录步骤；取消时调用后端清理接口。

### DB-10 `api/storage` 敏感文件在 `php -S`/Nginx 下的暴露风险（低，运维加固）

- **位置**：`api/storage/`（`settings.toml` 含明文 SMTP 密码、`users.sqlite` 含 TOTP 密钥）。
- **风险**：`api/storage/.htaccess`（`Require all denied`）仅在 Apache 生效；`php -S` 不读 `.htaccess`，Nginx 默认也不读取，可能导致敏感文件被直接下载。`settings.toml` 写盘为 0600，但 Windows 下 chmod 语义有限。
- **影响**：敏感凭据/数据泄露。
- **修复建议**：生产 Nginx 显式加 `location ^~ /api/storage/ { deny all; }`；`php -S` 仅限本机；确保存储目录在 Web 根下不可直接访问。

---

## 三、修复优先级建议

1. 优先修复 **DB-01 ~ DB-03**（认证流程核心）与 **DB-04**（邮件域名/站点地址），并补对应回归用例。
2. 其次 **DB-05 ~ DB-08**。
3. 运维侧先落实 **DB-10**（Nginx 拒绝 `/api/storage/`、生产配置 `site.base_url`）。

> 注：本文件仅登记漏洞.

---

## 四、修复记录（分支 `fix/security-bugs`，2026-12-27）

### DB-01 已修复

- `api/auth/login.php`：将 IP 封禁检查移到密码校验之前——
  - 先按 `account` 查询用户并判断是否管理员；**非管理员账号（含不存在的账号）**在 `password_verify` 之前调用 `gc_require_ip_allowed()`，被封 IP 下一律返回 403 `ip_blocked`，不再出现「错密码 401、正确密码 403」的差异，也不暴露账号是否存在。
  - 管理员账号仍跳过该检查，可在封禁 IP 下登录后台处理风控 / 解封（保留原有设计）。
- 回归验证（本地 PHP 8.4.29 内置服务器 + curl，127.0.0.1 临时封禁 30 分钟）：
  - 封禁中：普通用户 + 错误密码 / 普通用户 + 正确密码 / 不存在账号 → 均 403 `ip_blocked`（响应一致）；管理员 + 错误密码 → 401 `invalid_credentials`；管理员 + 正确密码 → 200 登录成功。
  - 解封后：普通用户错误密码 → 401 `invalid_credentials`；正确密码 → 200 登录成功。
  - 风控日志：封禁期间 3 次 `ip_blocked_access`；管理员错误密码与解封后普通用户错误密码各写入 `login_failed`。测试数据库已清理。
- 已知边界：管理员账号因保留「封禁 IP 可登录解封」豁免，仍可在封禁 IP 下进行密码校验（设计取舍，已在 `api/README.md` 与 `jjwd/rh.md` 说明）。

### DB-02 已修复

- `api/auth/two_factor.php`：
  - 新增 `gc_two_factor_require_password()`：`setup_totp`、`enable_email`、`disable` 前校验 `body.password`（当前登录密码）；空密码返回 400 `password_required`，错误返回 400 `invalid_password` 并写风控日志 `two_factor_reauth_failed`。
  - `setup_totp` 不再写库：待确认密钥存于会话 `$_SESSION['gc_totp_pending']`（600 秒有效）；新增 `cancel_totp` 动作清理待确认密钥；已启用 TOTP 时再次 `setup_totp` 返回 409 `totp_already_enabled`，禁止覆盖。
  - `confirm_totp` 仅从会话待确认密钥校验，通过后才把 `totp_secret` 与 `two_factor_method='totp'` 写入数据库；`enable_email` / `disable` 同步清理会话待确认密钥。
- `api/lib/auth.php`：`gc_login_session()` 登录时清除 `gc_totp_pending`（防跨账号/会话遗留）。
- 前端：`assets/js/auth.js`（`setupTotp(password)` / `enableEmailTwoFactor(password)` / `disableTwoFactor(password)` / 新增 `cancelTotpSetup()`）、`uc/index.html`（身份认证新增「当前登录密码」输入框）、`assets/js/uc.js`（提交前校验密码、取消时调用 `cancel_totp`、过期/禁用时收起设置面板）、`assets/css/uc.css`（输入框样式）。
- 回归验证（本地 PHP 8.4.29 内置服务器 + curl）：无密码/错误密码均 400；`setup_totp` 成功后数据库 `totp_secret` 仍为 NULL；`cancel_totp` 后 `confirm_totp` 返回 `totp_not_setup`；确认后落库且再次 `setup_totp` 返回 409；`disable` / `enable_email` 无密码与错误密码均被拒；风控日志记录 `two_factor_reauth_failed`。测试数据库已清理。

### DB-04 已修复

- `docs/mail rev.html`：两处外链 CSS 由硬编码 `https://www.galgame.city/...` 改为 `{{site_url}}/assets/css/style.css`、`{{site_url}}/assets/css/theme-light.css`，由 `gc_mail_render_code_html()` 用 `gc_base_url()` 渲染。
- `api/config.php`：补充 `site.base_url` 注释（生产务必在 `config.local.php` 或 `GC_BASE_URL` 配置，留空才退化为 Host 头推导）。
- 回归验证：`GC_BASE_URL=https://mail-test.example` 渲染模板，输出链接为 `https://mail-test.example/assets/css/style.css`，输出中无 `www.galgame.city`、无残留占位符。
- 运维待办：生产环境仍需在 `api/config.local.php` 设置 `site.base_url`（否则 Host 头退化逻辑仍在，属于部署配置项）。

### DB-05 已修复

- `api/lib/totp.php`：新增 `gc_totp_verify_step()`，校验成功时返回命中的时间步 `floor(timestamp / 30)`，失败返回 `null`；原 `gc_totp_verify()` 改为其布尔封装。
- `api/lib/auth.php`：新增 `gc_totp_consume_step(int $userId, int $step)`，以原子条件更新 `UPDATE gc_users SET totp_last_step = ? WHERE id = ? AND (totp_last_step IS NULL OR totp_last_step < ?)` 记录已用时间步；并发提交同一验证码只有一个请求能成功。`gc_update_user_two_factor()` 在 `clearSecret=true`（关闭 2FA / 切换为邮箱）时同步重置 `totp_last_step = NULL`。
- `api/auth/two_factor_login.php`：TOTP 登录校验改用 `gc_totp_verify_step()` + `gc_totp_consume_step()`；同一时间步或更早时间步返回 400 `code_replayed`（message「该验证码已使用，请等待下一次动态码」），累加尝试次数并写风控日志 `two_factor_failed`（detail 含 `reason=replayed`）。
- `api/auth/two_factor.php`：`confirm_totp` 确认成功后同样消耗当前时间步，避免确认用过的验证码在同一时间窗内被立即用于登录；重放返回 400 `code_replayed`。
- 数据库：`api/lib/db.php`（SQLite/MySQL 建表 + `gc_db_ensure_column` 旧表自动补列）、`api/sql/schema.sqlite.sql`、`api/sql/schema.mysql.sql` 均新增 `gc_users.totp_last_step`。
- 回归验证（本地 PHP 8.4.29 内置服务器 8143 + curl，先构造无 `totp_last_step` 列的旧版 `gc_users` 表）：
  - 首次请求自动迁移，`PRAGMA table_info(gc_users)` 出现 `totp_last_step`。
  - `confirm_totp` 成功后数据库记录 `totp_last_step = 当前时间步`。
  - 登录二次验证使用 confirm 同一时间步验证码 → 400 `code_replayed`；使用下一时间步验证码 → 200 登录成功且 `totp_last_step` 递增。
  - 重放已用时间步 / 更早时间步验证码 → 400 `code_replayed`；风控日志记录 `two_factor_failed | method=totp;reason=replayed;attempts=N`。
  - `disable` 后 `two_factor_method=none`、`totp_secret=NULL`、`totp_last_step=NULL`。
  - 测试服务已停止、测试数据库与临时文件已清理。
