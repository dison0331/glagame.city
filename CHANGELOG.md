# 更新日志（CHANGELOG）

本项目版本号统一采用三段式（语义化版本）：`主版本号.次版本号.修订号`（MAJOR.MINOR.PATCH，如 V0.1.0）。
所有对外展示位置（VERSION 文件、页面「关于/版本」、发布标签、安装包名）须保持一致。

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
