# 更新日志（CHANGELOG）

本项目版本号统一采用三段式（语义化版本）：`主版本号.次版本号.修订号`（MAJOR.MINOR.PATCH，如 V0.1.0）。
所有对外展示位置（VERSION 文件、页面「关于/版本」、发布标签、安装包名）须保持一致。

## [Unreleased] - 2026-12-27

### 安全修复

- **DB-01**：登录 IP 封禁检查提前到密码校验之前（`api/auth/login.php`）——非管理员账号及不存在的账号在封禁 IP 下统一返回 403 `ip_blocked`，不再通过 401/403 差异暴露密码正确性或账号是否存在；管理员仍可在封禁 IP 下登录以便解封。
- **DB-02**：2FA 启用 / 切换 / 关闭前校验当前登录密码（`api/auth/two_factor.php`；缺失 `password_required`、错误 `invalid_password`，失败写风控日志 `two_factor_reauth_failed`）；`setup_totp` 待确认密钥改存会话（10 分钟）不再提前落库，新增 `cancel_totp` 清理；`confirm_totp` 通过后才写入 `totp_secret`；已启用 TOTP 时拒绝覆盖（409 `totp_already_enabled`）。`/uc` 身份认证新增「当前登录密码」输入框，取消 TOTP 设置会调用 `cancel_totp`。
- **DB-04**：`docs/mail rev.html` 外链 CSS 改用 `{{site_url}}` 占位、不再写死域名，实际地址由 `site.base_url` 决定（`api/config.php` 补充生产配置说明）；`api/lib/auth.php` 登录时清除会话待确认 TOTP 密钥。**后续（2026-12-30）**：邮件模板已全部改为内联样式，移除站点 CSS 引用、CSS 变量与渐变透明字，修复部分邮件客户端文字不可见问题。
- **DB-05**：TOTP 防重放——新增 `gc_totp_verify_step()` 返回命中时间步、`gc_totp_consume_step()` 原子更新 `gc_users.totp_last_step`；同一时间步或更早时间步返回 400 `code_replayed` 并记风控日志 `two_factor_failed`（`reason=replayed`）；`confirm_totp` 确认时同样消耗时间步；关闭 / 清空 TOTP 密钥时重置该列；`api/lib/db.php` 与 SQL schema 新增列并自动迁移旧表。
- **DB-06**：设备 Cookie `gc_device` 改为按用户隔离映射（`v2.<base64url(JSON)>`，最多 10 个账号，兼容旧版单 token 并自动升级）；同一浏览器切换账号不再互相覆盖受信任设备，移除当前设备只移除当前账号 token。
- **DB-07**：邮箱后缀白名单不允许为空（保存返回 400 并提示填写 `*`）；`*` 表示全开放并独占白名单；空列表兜底拒绝注册；后台设置页支持 `*` 并禁止移除最后一项。
- **DB-08**：管理员角色 / 状态变更改为事务 + 锁（SQLite `BEGIN IMMEDIATE`，MySQL `FOR UPDATE`）内检查“至少保留一个可用管理员”；变更提交后写审计日志 `admin_user_updated`（含操作者、目标与前后值）。
- **DB-03**：暂不处理（延期）——OIDC 默认关闭，开启前需补齐回调 2FA 判定（见 `danger_bug.md`）。
- **DB-09**：暂存——第 3 点已随 DB-02 修复（取消 TOTP 调用后端清理）；剩余两点（`setUser` 未缓存 2FA 字段、登录页 2FA 过期/超限未切回登录步骤）暂不改动，留待后续迭代。
- **DB-10**：不预置修复（Nginx 配置项）——需在站点 Nginx 配置中拒绝 `/api/storage/` 等敏感路径，仓库侧保留 `.htaccess` 与 0600 权限。

### 前端

- **`/hot` 全部游戏列表页**：替换原「建设中」占位；读取 `data/all.json` 渲染卡片网格，支持按名称 / 作者 / 简介搜索并同步 `?q=`、结果计数、空态与加载失败提示；卡片点击 / Enter / Space 打开弹窗（ESC / 遮罩 / × 关闭，关闭后焦点回卡片）；新增 `assets/js/game-list.js`，在 `assets/css/style.css` 补充 `.allgames*` 与 `.btn-ghost` 样式（全部使用已有主题变量）；`/hot` 导航搜索框已接入 `/hot/?q=`。
- **404 页面**：新增根目录 `404.html`（沿用主站导航 / 主题变量，提供返回首页与浏览全部游戏入口，`noindex`）；配合线上 Nginx 的 `error_page 404 /404.html` 生效；导航搜索框已接入 `/hot/?q=`。
- **全站导航搜索补齐与后端搜索预留**：`index / about / bbc / login / register` 5 个页面的 `.nav-search` 均改为 `action="/hot/" method="get"` + `name="q"`（全站公共页与 404 统一跳 `/hot/?q=`）；新增 `assets/js/site-search.js`（`window.SiteSearch` 搜索适配层：当前本地搜索 `data/all.json`，`config.searchEndpoint` 填写后自动切换后端 `GET {endpoint}?q=`，兼容顶层数组 / `{ ok, items, total? }`；远程模式 250ms 防抖 + 请求序号防竞态）；`assets/js/game-list.js` 改用该适配层。
- **无障碍优化**：新增 `assets/js/a11y.js`（`window.A11y`：弹窗首选聚焦、Tab 焦点循环、关闭回焦），接入 `/uc`、`/console`、`/hot` 弹窗；`/uc` 编辑下拉菜单支持 ArrowUp / ArrowDown / Home / End / Esc / Enter / Space 与 `aria-expanded` 管理；`/uc` 侧栏「文章」「收藏和点赞」占位入口改为 `<button type="button">`；`/uc`、`/console` toast 增加 `aria-live="polite"`、`aria-atomic="true"`；`/uc` 与登录 / 注册的错误提示增加 `role="alert"`。

### 仓库与协作

- 新增 GitHub Issue 表单模板（`.github/ISSUE_TEMPLATE/`）：Bug 报告（`bug_report.yml`，自动标签 `bug`）、功能建议（`feature_request.yml`）、游戏数据纠错 / 补充收录（`game_data.yml`）、安全漏洞报告（`security_report.yml`）、文档问题（`documentation.yml`）、使用 / 部署咨询（`question.yml`），以及模板选择配置 `config.yml`（关闭空白 Issue，附文档与已知漏洞清单入口）；原 Markdown 模板 `bug-report---漏洞报告.md` 已移除，全部模板统一为 YAML 表单。

### 游戏 / 热门持久化（2026-12-30）

- **后端**：新增 `api/lib/games.php`、`api/admin/games.php`、`api/admin/hot.php`，提供 `GET/POST/PUT/DELETE /api/admin/games.php` 与 `GET/PUT /api/admin/hot.php`；管理员鉴权 + 写操作同源校验，字段固定 `name / img / author / desc / link`，校验重名、URL、热门存在性与重复；写入前自动备份到 `api/storage/backups/`（保留最近 20 组），通过 `api/storage/games.lock` 文件锁串行并用临时文件 + `rename` 原子替换 `data/all.json` / `data/hot.json`；操作写风控日志 `admin_game_created` / `admin_game_updated` / `admin_game_deleted` / `admin_hot_updated`。
- **前端 `/console`**：游戏管理与热门推荐改为调用接口持久化，移除 `localStorage['console-draft']` 草稿与「重置演示」（改为「刷新数据」），保留「导出 JSON」；新增/编辑（支持改名同步热门）/删除/热门开关/排序/移除均实时保存到服务器。
- **文档**：同步更新 `api/README.md` 第 8 节、`ooi.md`（标记游戏管理/热门推荐已完成）、`README.md`、`jjwd/rh.md` 第十六节、`jjwd/jq.md`（`games_persistence` 节点）。

## [0.2.0] - 2026-12-26

### 新增（安全能力与后台风控）

- **运行期配置**：新增 `api/lib/toml.php`、`api/lib/settings.php`，配置落盘 `api/storage/settings.toml`（权限 0600，已 gitignore），默认提供邮箱后缀白名单、SMTP、验证码频控、2FA 与风控默认值。
- **邮箱后缀白名单**：普通注册仅允许后台配置的后缀（默认 `gmail.com`、`qq.com`、`163.com`、`126.com`）；`api/auth/public-config.php` 向注册页提供公开配置；管理员创建用户绕过白名单。
- **SMTP 与邮箱验证码**：新增 `api/lib/mailer.php`、`api/lib/email_code.php`、`api/auth/email_code.php`；支持 SSL/TLS/明文 SMTP、`AUTH LOGIN/PLAIN`、中文邮件；验证码 bcrypt 存储、有效期与错误次数限制、新申请作废旧码；后台可配置 SMTP 并发起测试邮件。
- **邮件格式**：`gc_smtp_send()` 支持 `multipart/alternative`（纯文本兜底 + HTML）；HTML 模板复用 `docs/mail rev.html` 的版式与占位符（`{{code}}` / `{{email}}` / `{{minutes}}` / `{{type}}` / `{{site_name}}` / `{{site_url}}`），注册、2FA 与 SMTP 测试邮件统一使用；模板全部改为内联样式、不引用站点 CSS，并移除导致部分客户端文字透明的渐变文字样式。
- **验证码频控与自动封禁**：按 IP 统计窗口内申请次数（默认 10 分钟 10 次），超限返回 429、自动临时封禁 IP 30 分钟（可在后台修改）并写入风控日志。
- **风控面板**：新增 `api/lib/risk.php`、`api/admin/risk.php`；支持 IP 永久/临时黑名单添加移除、封禁拦截、风控事件日志查看；管理员账号可在封禁 IP 下登录后台进行解封；`/console` 新增「风控」视图。
- **2FA**：新增 `api/lib/totp.php`、`api/auth/two_factor.php`、`api/auth/two_factor_login.php`；支持 TOTP（身份验证器）与邮箱验证码两种方式；新设备登录需二次验证，受信任设备下次登录免验证。
- **登录设备与会话管理**：新增 `api/lib/device.php`、`api/auth/devices.php`；设备 Cookie `gc_device`（数据库存 sha256）、会话表可撤销；`/uc` →「登录设备」可查看当前/历史设备并移除，移除后该设备退出登录并需重新 2FA。
- **后台设置与新增用户**：新增 `api/admin/settings.php`、`api/admin/user_create.php`、`api/admin/smtp_test.php`；`/console` 站点设置支持邮箱后缀 chips、SMTP 表单与测试、安全策略表单；用户管理新增「新增用户」弹窗。
- **数据库迁移**：`gc_users` 新增 `two_factor_method` / `totp_secret`；新增 `gc_email_codes`、`gc_login_devices`、`gc_user_sessions`、`gc_ip_blocks`、`gc_risk_logs` 表；SQLite/MySQL 自动建表与旧表补列；同步更新 `api/sql/schema.*.sql`。

### 前端

- 注册页：展示允许的邮箱后缀提示；SMTP 可用时显示邮箱验证码输入与 60s 倒计时发送按钮；提交携带 `code`。
- 登录页：支持二次验证表单（TOTP / 邮箱验证码）、切换验证方式与返回登录；重新发送邮箱验证码带倒计时。
- `/uc`：身份认证支持 2FA 启用（TOTP 密钥/otpauth 链接确认）、切换邮箱验证码、关闭 2FA；登录设备展示设备名/IP/时间/受信任状态，支持移除并退出。
- `/console`：新增风控视图（策略摘要、封禁添加与移除、日志列表）、站点设置扩展（后缀白名单、SMTP、安全策略）、用户管理新增用户弹窗。

### 文档与版本

- `VERSION`、`assets/js/config.js` 升级为 `0.2.0`；同步更新 `README.md`、`api/README.md`、`ooi.md`、`jjwd/rh.md`、`jjwd/jq.md`、`CHANGELOG.md`。
- 安全规则：管理员登录不受 IP 封禁限制（用于后台解封）；普通账号在封禁 IP 下无法注册、申请验证码、登录或完成 2FA；同浏览器切换账号会撤销旧会话记录。

## [0.1.0] - 2026-12-21

### 新增
- 依据 `docs/main-index.md` 搭建主站 V1 前端框架，HTML 与 CSS 分离。
- 顶部菜单栏：logo、首页/论坛/热门游戏/关于 导航、账户信息占位，移动端折叠为伸缩按钮，滚动收起/滑出动效。
- 主板块：半透明蒙版、背景每次刷新轮换、站点标题 `{main_title}` 与简介、`开始探索` 按钮。
- 热门游戏板块（`id=hotgames`）：读取 `data/hot.json` 渲染窗格，点击放大（含关闭 X、简介、跳转按钮），设备自适应。
- 数据契约：`data/hot.json` / `data/all.json`，字段 `name/img/author/desc/link`。
- 本地预览 `serve.py` 支持自动热重载：修改 html/css/js/json 等文件后浏览器自动刷新，`--no-reload` 可关闭。
- 主导航改为站内路由（`/` `/hot` `/bbc` `/about`），新增对应路由占位页及后台占位页（`/uc` `/console`）。
- 新增亮/暗/系统主题切换（按钮 + 下拉菜单，记忆选择）；精修亮色主题（柔和背景光晕、白玻璃导航、渐变 hero、浅色占位封面）。
- 交接文档：`jjwd/jq.md`（机器交接版）、`jjwd/rh.md`（人话交接版）。

### 2026-12-22 ~ 12-23 增量（版本号维持 0.1.0）

**新增**

- 用户后台 `/uc`（Halo 风格个人中心）：左侧栏（品牌字标 / 我的 / 消息 / 内容分组 / 底部用户菜单）+ 右侧主区（顶栏 + 4 个标签页：详情、通知配置、身份认证、登录设备）。
- 消息中心：未读 / 已读切换、选择 / 删除 / 标记已读、消息详情、空态提示；URL 视图持久化（`?view=notifications`）；不预置任何示例通知。
- 编辑下拉与三个弹窗：修改资料（必填 / 长度校验、回写顶栏与详情表）、修改密码（规则对齐 Halo 5–257 位、显隐切换）、修改电子邮箱（验证码 60s 倒计时）；通用 Ctrl+Enter 提交、Esc 关闭。
- 登录态模块 `assets/js/auth.js`（`window.Auth`）：`get / isLoggedIn / login / logout / requireLogin / safeRedirect`；`/uc` 未登录自动跳 `/login?redirect=`，退出登录清除登录态跳 `/login`。
- 登录页 `/login` 接入 `auth.js`，账号字段对齐「邮箱 / 用户名」，登录后跳回站内 `redirect`。
- 主题架构重构：亮 / 暗拆分为独立变量文件（`theme-light.css` / `theme-dark.css`），单一蓝紫强调色 + 暖米黄底 + 毛玻璃导航；`/uc`「跟随系统」实时响应系统深浅色切换。
- 响应式：`/uc` 遵循 768px 断点，窄屏侧边栏转抽屉（汉堡按钮 + 遮罩 + Esc）。

**修复**

- 清理 `/uc` 无引用的 `.uc-caret` / `.uc-subnav` 死样式与过时注释。
- 统一 `/uc` 路由规范（`?view=profile&tab=…` / `?view=notifications`），支持刷新与前进 / 后退保持视图。

### 2026-12-24 增量（版本号维持 0.1.0）

**新增（注册 / 登录后端，PHP 7.4）**

- 新增 `api/` 后端：`config.php`、`lib/{bootstrap,db,auth,oidc}.php`、`sql/` 建表脚本、`tools/set_role.php`、`README.md`。
- 用户表 `gc_users`：`uuid / username / email / password_hash / display_name / role / status / created_at …`；邮箱、用户名、UUID 均可作为登录账号（不区分大小写）；用户名与邮箱唯一，**昵称（display_name）允许重复**。
- 接口：`/api/auth/register.php`、`login.php`、`logout.php`、`me.php`、`profile.php`、`password.php`、`providers.php`。
- 安全：`password_hash()` 存储密码，登录后 `session_regenerate_id`，HttpOnly + SameSite=Lax 会话 Cookie，写操作同源校验（Origin / Sec-Fetch-Site），OIDC state/nonce/PKCE 校验。
- 数据库默认 SQLite（`api/storage/users.sqlite`，自动建表，已 gitignore 并禁止公网访问）；生产可在 `api/config.local.php` 切换 MySQL。
- 前端 `auth.js` 重写：登录态改为 PHP 会话（`localStorage['site-auth']` 仅作首屏缓存），新增 `login / register / logout / updateProfile / changePassword / providers / ready`；异步页面守卫（`html.auth-pending` 隐藏页面避免闪烁）；公共页面导航账户区自动显示头像 + 昵称或「登陆」。
- 登录页接入真实登录（账号支持 邮箱 / 用户名 / UUID），注册页新增昵称字段并接入真实注册；注册成功自动登录进入 `/uc/`。
- `/uc` 接入真实用户数据：显示名称 / 用户名 / UUID / 邮箱 / 角色 / 描述 / 注册时间；修改资料、修改密码调用后端接口；退出登录调用接口销毁会话；修改邮箱保留界面并明确提示需邮件验证码服务（未接入）。
- `/console` 管理员信息与退出登录接入真实会话；普通用户访问 `/console` 自动回 `/uc/`；管理员需通过 `php api/tools/set_role.php <账号> super_admin` 提升。

**新增（OIDC 预留：halo-plugin-oidc-server）**

- 新增 `api/lib/oidc.php` + `/api/oidc/login.php` + `/api/oidc/callback.php`：标准授权码流程、PKCE S256、state/nonce、Discovery、JWKS（RS256）验签、UserInfo sub 一致性校验。
- 新增 `gc_user_identities` 表：按 `provider + issuer + sub` 关联外部身份，不按用户名 / 邮箱识别身份。
- `api/config.php` 增加 `oidc` 配置段（默认 `enabled=false`）；`/api/auth/providers.php` 供登录页按需显示「使用 Halo 账号登录」按钮；详细接入步骤见 `api/README.md`。

### 2026-12-25 增量（版本号维持 0.1.0）

**新增**

- 根目录 `run.py`（跨平台开发助手，Python 3.8+ 标准库）：自动识别 Windows / Linux / macOS，菜单提供 1 检查 PHP 环境、2 启动 PHP 服务端、3 启动前端预览（`demo/serve.py`，无后端）、4 查看运行中的服务端、5 终止所有运行中的服务端、6 按 PID 停止指定服务端；选项 2、3 支持自定义端口（默认 8000），PID 记录与日志写入 `demo/run/`（已由 `demo/.gitignore` 忽略）。
- PHP 环境自动检测脚本 `demo/check-php/`：`check-php.ps1` / `check-php.bat`（Windows PowerShell 5.1+）与 `check-php.sh`（Linux/macOS bash），均支持 JSON 输出；检测 php 是否存在及版本、`php.ini`、必需扩展（按 SQLite/MySQL 驱动判断）、项目文件、`api/storage` 可写性、8000 端口占用。
- `demo/php-install.md`（PHP 安装与运行指南）、`demo/demo-user.md`（用户账号与登录策略说明，含测试数据备份 / 恢复 / 清理）。

**仓库结构调整**

- `serve.py` 移至 `demo/serve.py`（`ROOT` 改为项目根目录，静态资源与热重载范围不变）。
- 文档引用同步：`README.md`、`jjwd/rh.md`、`jjwd/jq.md`、`api/README.md`、`CONTRIBUTORS.md`、`demo/*` 中的 `python serve.py` 改为 `python demo/serve.py`（或统一使用 `python run.py`）。

### 2026-12-26 增量（版本号维持 0.1.0）

**前端与现有认证后端接轨（M1）**

- `assets/js/auth.js`：新增 `homeFor(user)`、`redirectTarget(fallback)`（复用 `safeRedirect` 白名单并防止跳回 `/login`、`/register` 造成循环）、`handleUnauthorized(err)`（401 清缓存并跳 `/login?redirect=当前地址`）；`logout()` 改为「服务端注销成功或 401 已失效才清缓存并返回 true，其他失败保留登录态并返回 false」，消除退出失败仍误跳登录的问题。
- `login/index.html`、`register/index.html`：已登录访问自动按角色 / `?redirect=` 跳转；登录 ↔ 注册互链保留 `?redirect=`；登录成功改用 `redirectTarget(homeFor(user))`；注册成功同样按角色 / redirect 跳转。
- `assets/js/uc.js`、`uc/index.html`、`assets/css/uc.css`：修改资料 / 修改密码收到 401 时统一跳登录；退出登录失败提示「退出失败，请稍后重试」且不跳转；「管理中心」入口仅管理员显示（`data-admin-only` 默认 hidden）；修改邮箱弹窗打开时新邮箱留空并保持「邮件服务未接入」真实提示；清理 HTML 中静态演示账号兜底值。
- `assets/js/console.js`、`console/index.html`：移除 `DEMO_USERS_COUNT` 与静态演示用户行；总览注册用户 / 待审评论改为「–」+「待用户统计接口 / 待评论接口」，用户管理改为空态占位；退出登录按成功 / 失败分别处理；管理员名兜底改为「管理员」。
- 新增根目录 `ooi.md`：登记所有**后端尚未提供接口**的能力（修改邮箱、消息中心、通知配置、身份认证、登录设备、头像/背景、`/console` 用户管理与统计、游戏/热门持久化、评论审核、站点设置保存、论坛等）及前端现状、建议接口契约与优先级；同时列出不依赖后端的纯前端待办（`/hot`、`/about`、导航搜索、主题收敛、无障碍）。
- 同步文档：`jjwd/rh.md`、`jjwd/jq.md`（修正旧「演示登录 / 静态示例」描述）、`README.md`、`agent/plan.md`（状态更新）、`agent/log.md`（实施记录）。

### 2026-12-26 增量（用户管理后端与后台接入，版本号维持 0.1.0）

**新增后端（`api/admin/` + `api/lib/admin.php`）**

- `GET /api/admin/users.php`：管理员用户列表；支持 `q`（用户名 / 昵称 / 邮箱 / UUID 模糊搜索，LIKE 通配符已转义）、`role`（`admin` / `user`）、`status`（`active` / `disabled`）、`page` / `pageSize`（≤50）；返回 `{ items, total, page, pageSize, pages }`，字段与 `gc_public_user` 一致。
- `POST /api/admin/user.php`：管理员修改用户 `{ id, role?, status? }`（`role`: `user` / `super_admin`；`status`: `active` / `disabled`）；校验目标存在、角色/状态白名单；不能降级或禁用当前登录管理员；系统至少保留一个可用管理员。
- `GET /api/admin/stats.php`：管理员总览统计 `{ games, hot, users, pendingComments, commentsReady }`；`users` 取 `gc_users` 总数，`games`/`hot` 读取 `data/*.json`，评论未接入时 `pendingComments=0` 且 `commentsReady=false`。
- 权限：新增 `gc_require_admin()`（登录且 `role` 为 `super_admin` 或兼容 `admin`，否则 403）；写操作沿用同源校验；禁用用户后其已有会话在下一次请求校验时自动失效。

**前端 `/console` 接入**

- 用户管理视图由空态占位改为真实表格：用户（头像 + 显示名称 + `@用户名`）、邮箱 / UUID、角色徽章、状态徽章（正常 / 已禁用）、注册时间、最近登录、操作（设为管理员 / 取消管理员、禁用 / 启用）；支持搜索（250ms 防抖）、筛选全部 / 管理员 / 普通用户 / 已禁用、每页 10 条分页与刷新。
- 操作前二次确认；当前登录账号显示「当前账号」并禁止操作（后端同样校验）；成功后更新列表并按当前筛选重新拉取；401 统一跳登录，403/404/409/400 以 toast 提示。
- 总览「注册用户」接入 `/api/admin/stats.php` 显示真实总数（副标题 `gc_users 表`）；评论未接入，待审评论保持「– / 待评论接口」。
- 新增用户管理样式（头像、角色/状态徽章、行内操作），窄屏 960px 下对用户表格隐藏邮箱/时间辅助列、对游戏表格隐藏作者/简介列，避免横向滚动。

**文档同步**

- 更新 `ooi.md`（标记用户管理与注册用户统计已完成，评论统计仍待接口；变更记录追加）、`api/README.md`（管理员接口表与保护规则）、`README.md`、`jjwd/rh.md`、`jjwd/jq.md`。
