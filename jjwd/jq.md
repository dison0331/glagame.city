# 机器交接版（JQ / Machine Handoff）

> 本文件面向后续 **机器/AI/程序** 读取。整份内容为一份可解析的 JSON 对象。
> 配套人话版见同目录 `rh.md`。数据契约的权威来源为 `docs/main-index.md`。

```json
{
  "project": {
    "id": "galgame-site-main-v1",
    "name_zh": "雾港·纸月 — Galgame 收录展示站（主站 V1）",
    "name_en": "Mistport & Paper Moon — a city of visual novels",
    "purpose": "GalGame 收录展示主站前端（静态站点），含顶部菜单、主板块、热门游戏板块。",
    "spec_source": "docs/main-index.md",
    "context_docs": ["docs/main-index.md", "docs/idea.md", "docs/developpage.md"],
    "site_system": {
      "main": "galgame.city（本项目，主站 V1）",
      "forum": "/bbc（主站站内路由）",
      "about": "/about（主站站内路由）",
      "deploy": "p.galgame.city（PHP 7.4 部署站，另行搭建）"
    }
  },

  "version": {
    "current": "0.2.0",
    "file": "VERSION",
    "format": "MAJOR.MINOR.PATCH（三段式语义化版本 VX.Y.Z）",
    "sync_targets": [
      "VERSION",
      "CHANGELOG.md",
      "assets/js/config.js:version",
      "页面关于/版本展示（index.html #siteVersion，如启用）",
      "Git 发布标签 / 安装包命名"
    ]
  },

  "stack": {
    "type": "static-frontend",
    "html": "纯 HTML5（语义化，无内联样式）",
    "css": "原生 CSS3（结构在 assets/css/style.css；主题变量拆分到 theme-dark.css / theme-light.css；含 768px 断点）",
    "js": "原生 ES5 兼容 JavaScript（无构建、无依赖、无框架，模块以全局对象挂载）",
    "data": "静态 JSON（data/hot.json、data/all.json）",
    "build": "无（无需编译）",
    "dev_server": "run.py（跨平台开发助手：检查 PHP / 启动 PHP 服务端 / 前端预览 / 查看与终止服务，支持自定义端口默认 8000）；或 demo/serve.py（Python 3.12，禁用缓存，内置自动热重载，--no-reload 可关）或 python -m http.server",
    "backend_future": "PHP 7.4（兼容宝塔面板）"
  },

  "invariants": [
    "HTML 与 CSS 必须分离，禁止内联 style 属性承载主题样式。",
    "响应式断点为 768px：<768 移动端折叠菜单，>=768 桌面端。CSS 与 JS 必须一致（config.navBreakpoint）。",
    "游戏数据字段固定为 name/img/author/desc/link 五项，均为 string。",
    "导航「关于」指向站内路由 /about（历史曾误指 blog.yousb.top / WP.yousb.top，已改为站内）。",
    "「论坛」指向站内路由 /bbc。",
    "必须通过 HTTP 访问以加载 JSON；file:// 下 fetch 被拦截属预期行为。",
    "仅原生实现，不引入框架/构建链，除非后续明确升级。"
  ],

  "directory_tree": {
    "index.html": "主页面结构",
    "404.html": "自定义 404 页面（配合 Nginx error_page 404 /404.html；返回首页 / 浏览全部游戏；noindex）",
    "about/index.html": "关于页（/about）",
    "bbc/index.html": "论坛页（/bbc）",
    "hot/index.html": "全部游戏列表页（/hot，读取 data/all.json，支持 ?q= 搜索与卡片弹窗）",
    "login/index.html": "登录页（/login）",
    "register/index.html": "注册页（/register）",
    "uc/index.html": "用户后台（/uc，Halo 风格个人中心）",
    "console/index.html": "管理后台（/console，Halo 风格后台：总览 / 游戏管理 / 热门推荐 / 评论审核 / 用户管理 / 风控 / 站点设置）",
    "VERSION": "版本号纯文本",
    "README.md": "使用与开发说明",
    "CHANGELOG.md": "更新日志",
    "run.py": "本地开发助手（跨平台菜单：检查 PHP / 启动 PHP 服务端 / 前端预览 / 查看与终止服务）",
    "demo/serve.py": "本地预览服务器（带自动热重载，不执行 PHP）",
    "demo/check-php/check-php.ps1": "Windows PHP 环境检测脚本（PowerShell 5.1+，支持 -Json）",
    "demo/check-php/check-php.bat": "Windows 双击启动检测脚本",
    "demo/check-php/check-php.sh": "Linux/macOS PHP 环境检测脚本（bash，支持 --json）",
    "demo/run/": "run.py 运行状态与日志（srv-<pid>.json、logs/<kind>-<port>.log；已 gitignore）",
    "demo/php-install.md": "PHP 安装与运行指南",
    "demo/demo-user.md": "用户账号与登录策略说明",
    "ooi.md": "无后端能力清单（前端已接/待接的功能、建议接口契约与优先级）",
    "agent_join_speak_rules.md": "多 Agent 协作规则（统一 agent/ 目录、log/review/plan/out 分工、各 agent 接入步骤）",
    "danger_bug.md": "安全漏洞清单（已知未修复，DB-01～DB-10，含位置/风险/修复建议）",
    "agent/": "多 agent 协作档案（log.md 共享日志 / review.md / plan.md / out.md / 各 agent [名字].md）",
    "assets/css/style.css": "结构样式（布局/尺寸/动效/排版，颜色用 var）",
    "assets/css/theme-dark.css": "暗色主题变量（兼 :root 兜底）",
    "assets/css/theme-light.css": "亮色主题变量（暖米黄底 + 蓝紫主色）",
    "assets/css/uc.css": "用户后台 /uc 页面级样式（左侧栏 + 顶栏 + 标签页 + 弹窗，断点 768px）",
    "assets/css/console.css": "管理后台 /console 页面级样式（侧栏 + 统计卡 + 表格 + 用户管理表头/徽章 + 开关 + 弹窗，断点 960/768px）",
    "assets/js/auth.js": "登录态（PHP 服务端会话 + localStorage['site-auth'] 首屏缓存）与页面守卫（window.Auth：get/isLoggedIn/isAdmin/isAdminUser/ready/refresh/fetchMe/login/verifyTwoFactor/sendTwoFactorEmail/register/logout/updateProfile/changePassword/providers/publicConfig/sendEmailCode/getTwoFactor/setupTotp(password)/confirmTotp(code)/cancelTotpSetup()/enableEmailTwoFactor(password)/disableTwoFactor(password)/getDevices/removeDevice/loginUrl/homeFor/redirectTarget/handleUnauthorized/requireLogin/requireAdmin/safeRedirect）",
    "assets/js/config.js": "站点配置（唯一配置入口）",
    "assets/js/menu.js": "自适应菜单模块 window.NavMenu",
    "assets/js/hotgames.js": "热门游戏模块 window.HotGames",
    "assets/js/game-list.js": "全部游戏列表页模块 window.GameList（经 SiteSearch 搜索、卡片弹窗、A11y 焦点）",
    "assets/js/site-search.js": "站内搜索适配层 window.SiteSearch（本地 data/all.json；config.searchEndpoint 预留后端搜索）",
    "assets/js/a11y.js": "无障碍辅助 window.A11y（弹窗首选聚焦 / Tab 焦点循环 / 关闭回焦）",
    "assets/js/theme.js": "主题切换模块（light/dark/system，写 html[data-theme]）",
    "assets/js/main.js": "入口编排（IIFE，DOMContentLoaded 启动）",
    "assets/js/uc.js": "用户后台 /uc 交互（标签页/抽屉/主题/编辑弹窗/表单校验/2FA 设置/登录设备/轻提示）",
    "assets/js/console.js": "管理后台 /console 交互（视图路由/游戏与热门接口持久化/用户管理（含新增用户）/站点设置（后缀/SMTP/安全策略）/风控/总览统计/弹窗/主题/抽屉）",
    "assets/img/placeholder.svg": "封面占位图",
    "data/hot.json": "热门游戏数据数组",
    "data/all.json": "全部游戏数据数组",
    "docs/": "需求文档（只读参考，勿随意改动）",
    "jjwd/": "交接文档（jq.md 机器版 / rh.md 人话版）"
  },

  "files": [
    {
      "path": "index.html",
      "role": "页面骨架",
      "key_nodes": {
        "header": "#navbar > .nav-inner > .logo + #navToggle + #navMenu",
        "nav_links": ["/ 首页", "/bbc 论坛", "/hot 热门游戏", "/about 关于"],
        "account": "#account（未登录显示 .login-link「登陆」；登录后应注入头像+用户名）",
        "hero": "#hero > .hero-mask + .hero-content > #mainTitle + #mainSubtitle + .hero-actions",
        "hotgames": "#hotgames > .section-title + #hotGamesGrid",
        "modal": "#gameModal > .modal-backdrop[data-close] + .modal-dialog > .modal-close[data-close] + #modalImg + #modalTitle + #modalAuthor + #modalDesc + #modalLink"
      },
      "script_order": ["assets/js/config.js", "assets/js/menu.js", "assets/js/hotgames.js", "assets/js/main.js"],
      "notes": "所有 script 带 defer，按序执行，保证 DOM 就绪。"
    },
    {
      "path": "assets/css/style.css",
      "role": "结构样式（只放布局/尺寸/动效/排版，颜色一律用 var(--xxx)）",
      "sections": ["navbar", "hero", "btn", "auth 登录/注册表单", "hotgames/card-grid", "allgames（/hot 列表页）", "modal", "@media max-width:767px", "@media prefers-reduced-motion"],
      "key_classes": [".navbar", ".navbar.is-hidden", ".nav-toggle", ".nav-menu", ".nav-menu.is-open", ".hero", ".hero-mask", ".btn-primary", ".btn-ghost", ".auth", ".auth-card", ".auth-form", ".field", ".field-input", ".card-grid", ".game-card", ".game-card-media", ".game-card-fallback", ".allgames", ".allgames-title", ".allgames-search", ".allgames-count", ".modal", ".modal-dialog"],
      "theme_files": ["assets/css/theme-dark.css（暗色变量，兼 :root 兜底）", "assets/css/theme-light.css（亮色变量）"],
      "theme_switch": "assets/js/theme.js 给 <html> 写 data-theme=light|dark，主题文件用 html[data-theme=...] 生效；<head> 依次引入 style → theme-dark → theme-light",
      "breakpoint": "767px（与 JS 的 <768 语义一致）"
    },
    {
      "path": "assets/js/config.js",
      "role": "配置对象",
      "global": "window.SITE_CONFIG",
      "fields": {
        "mainTitle": "string，站点标题 => {main_title}",
        "mainSubtitle": "string，主板块简介",
        "heroBackgrounds": "string[]，背景图 URL 列表；空数组 => 用内置渐变",
        "hotDataUrl": "string，默认 data/hot.json",
        "allDataUrl": "string，默认 data/all.json",
        "searchEndpoint": "string，默认留空（本地搜索 data/all.json）；填后端地址（如 /api/search.php）后改为 GET {endpoint}?q= 后端搜索",
        "navBreakpoint": "number，默认 768",
        "scrollCollapseThreshold": "number，默认 80（向下滚动收起）",
        "scrollRevealThreshold": "number，默认 40（向上回滚滑出）",
        "version": "string，当前 0.2.0（需与根目录 VERSION 一致）"
      }
    },
    {
      "path": "assets/js/menu.js",
      "role": "自适应菜单",
      "global": "window.NavMenu",
      "api": {"init": "function(): void  绑定 DOM 事件"},
      "behavior": {
        "mobile_toggle": "<768 点击 #navToggle 切换 .nav-menu.is-open",
        "scroll": "向下滚过 collapseThreshold 且 y>120 => 加 .is-hidden；向上回滚 > revealThreshold => 移除 .is-hidden；移动端菜单展开时不收起导航",
        "resize": "回到桌面端时关闭移动菜单并清除 .is-hidden",
        "outside_click": "移动端菜单展开时点击菜单外部关闭"
      }
    },
    {
      "path": "assets/js/hotgames.js",
      "role": "热门游戏渲染与放大",
      "global": "window.HotGames",
      "api": {"init": "function(): void  fetch + 渲染 + 绑定事件"},
      "behavior": {
        "fetch": "GET config.hotDataUrl，兼容顶层数组或 {games:[...]}",
        "render": "为每条生成 .game-card（.game-card-media > img + .game-card-fallback 首字；.game-card-body > 名称 + 作者）",
        "open": "点击/Enter/Space 打开 #gameModal，填充 img/title/author/desc/link",
        "close": "点击 [data-close] 背景/按钮 或 ESC 关闭；打开时 body 加 .modal-open",
        "fallback": "img 加载失败加 .is-broken 并由 CSS 显示首字占位；fetch 失败显示错误提示"
      }
    },
    {
      "path": "assets/js/game-list.js",
      "role": "全部游戏列表页（/hot）渲染、搜索与弹窗",
      "global": "window.GameList",
      "api": {"init": "function(): void  经 SiteSearch 加载/搜索 + 渲染 + 绑定事件"},
      "behavior": {
        "data": "本地模式经 SiteSearch.loadAll() 读取 data/all.json；后端模式直接 SiteSearch.search(q)；空结果/加载失败显示 .game-empty",
        "render": "为每条生成 .game-card（.game-card-media > img + .game-card-fallback 首字；.game-card-body > 名称 + 作者）；#allGamesCount 显示计数",
        "search": "输入时调用 SiteSearch.search(q, gridData)；?q= 回填搜索框与顶部 .nav-search input，history.replaceState 同步 URL；后端模式 250ms 防抖 + 请求序号防竞态",
        "open": "点击/Enter/Space 打开 #gameModal，填充 img/title/author/desc/link（链接仅允许 http(s):// 或站内 / 路径）；经 window.A11y.open 聚焦",
        "close": "点击 [data-close] 背景/按钮 或 ESC 关闭；经 window.A11y.close 隐藏并回焦触发卡片",
        "fallback": "img 加载失败加 .is-broken；fetch 失败提示通过 HTTP 访问"
      }
    },
    {
      "path": "assets/js/site-search.js",
      "role": "站内搜索适配层",
      "global": "window.SiteSearch",
      "api": {
        "isRemote": "是否启用后端搜索（config.searchEndpoint 非空）",
        "endpoint": "返回配置的后端搜索地址",
        "loadAll": "本地模式读取 data/all.json → { items, total, source:'local' }",
        "search": "search(q, allItems) → Promise<{ items, total, source }>；本地内存过滤 name/author/desc；后端模式 GET {endpoint}?q="
      },
      "notes": "config.searchEndpoint 留空=本地搜索；后端接口返回顶层数组或 { ok, items: [...], total? }，字段沿用游戏数据契约"
    },
    {
      "path": "assets/js/a11y.js",
      "role": "无障碍辅助",
      "global": "window.A11y",
      "api": {
        "focusables": "返回容器内可见可聚焦元素列表",
        "open": "open(modal, preferredSelector?, returnFocus?)：记录回焦目标、取消 hidden、绑定 Tab 焦点循环、聚焦首选元素",
        "close": "close(modal)：隐藏弹窗并把焦点还给触发元素"
      },
      "notes": "uc.js / console.js / game-list.js 的弹窗接入；未加载时各处保留 show/hidden 兜底"
    },
    {
      "path": "assets/js/main.js",
      "role": "入口",
      "global": "IIFE（无导出）",
      "behavior": [
        "applySiteMeta: 写入 #mainTitle/#mainSubtitle/document.title/#siteVersion",
        "applyHeroBackground: heroBackgrounds 为空用 FALLBACK_BG 渐变；有图则叠加暗色蒙版 url()",
        "boot: 依次 NavMenu.init()、HotGames.init()"
      ]
    },
    {
      "path": "uc/index.html",
      "role": "用户后台 /uc 页面（Halo 风格个人中心，按参考截图复刻布局）",
      "key_nodes": {
        "sidebar": "#ucSidebar > .uc-brand + .uc-nav（我的 data-view=profile / 消息 data-view=messages / 内容 → 文章、收藏和点赞）+ .uc-side-foot（#ucUserMenu 用户菜单 + #ucUserBar 用户条）",
        "user_menu": "#ucUserMenu（.uc-user-card + 管理中心 /console（仅管理员显示，data-admin-only 默认 hidden）+ 外观 data-set-theme=system|light|dark + 主题设置 + 退出登录 /login）",
        "topbar": "#ucTop（.uc-avatar-lg + [data-user-name] + #ucHandle + #ucEditWrap > #ucEditBtn + #ucEditMenu）",
        "tabs": "role=tablist 4 项：detail / notify / identity / devices",
        "panels": "data-panel=detail（信息表 .uc-info 7 行）；notify 空态；identity（2FA：启用 TOTP / 启用邮箱 / 关闭、#ucTotpSetup 密钥与 otpauth 链接确认）；devices（#ucDevicesList 设备列表、当前/在线/受信任徒章、移除按钮）",
        "messages": "#ucMessagesView（.uc-msg-tab 未读/已读 + 计数 #ucUnreadCount/#ucReadCount；工具栏 #ucMsgReadBtn/#ucMsgReadAllBtn/#ucMsgDeleteBtn；列表 #ucMsgList；详情 #ucMsgDetail）",
        "edit_dropdown": "#ucEditBtn → #ucEditMenu（修改资料 data-open-modal=profile / 修改密码 data-open-modal=password）",
        "modals": "#ucProfileModal（#ucProfileForm：ucUser 禁用 / ucName / ucMail 只读 + #ucChangeEmailBtn / ucDesc）/ #ucPasswordModal（#ucPwdForm：ucOldPwd / ucNewPwd / ucNewPwd2，带 data-toggle-pwd 显隐）/ #ucEmailModal（#ucEmailForm：ucNewMail / ucCode + #ucSendCodeBtn / ucVerifyPwd）",
        "footer": ".uc-footer（Powered by 雾港·纸月）"
      },
      "responsive": "< 768px 侧边栏转抽屉（#ucMenuBtn + #ucScrim），显示 .uc-mobile-bar",
      "auth_guard": "head 同步加载 auth.js 并调用 Auth.requireLogin()；未登录 location.replace('/login?redirect=' + encodeURIComponent(pathname + search))",
      "notes": "页面为真实后端数据；修改资料、密码落库；身份认证已接 /api/auth/two_factor.php（TOTP / 邮箱 2FA / 关闭；启用 / 切换 / 关闭需校验 #uc2faPassword 当前登录密码，取消 TOTP 设置调用 cancel_totp 清理会话待确认密钥）与 /api/auth/devices.php（设备列表 / 移除）；修改邮箱弹窗仍保留并提示未接入（不做假修改）；退出登录调用 Auth.logout()。"
    },
    {
      "path": "assets/js/auth.js",
      "role": "登录态与页面守卫（PHP 服务端会话为权威 + localStorage 首屏缓存；全局 window.Auth）",
      "storage_key": "site-auth",
      "storage_shape": {"loggedIn": "boolean", "id": "number|null", "uuid": "string", "username": "string", "email": "string", "role": "string(user|super_admin)", "displayName": "string", "description": "string", "status": "string", "emailVerified": "boolean", "twoFactorMethod": "string(none|totp|email)", "twoFactorEnabled": "boolean", "createdAt": "string", "updatedAt": "string", "lastLoginAt": "string|null", "loginAt": "number(ms)"},
      "api": {
        "get": "读取首屏缓存对象或 null（仅用于渲染，不作鉴权依据）",
        "isLoggedIn": "基于缓存判断 boolean",
        "isAdmin / isAdminUser": "role 为 super_admin 或 admin",
        "ready / refresh / fetchMe": "请求 /api/auth/me.php?optional=1 校验服务端会话并同步缓存",
        "login / register": "POST /api/auth/login.php、/register.php；login 可能返回 { requires2fa, method, email?, message }，注册携带 code（邮箱验证码）",
        "verifyTwoFactor / sendTwoFactorEmail": "POST /api/auth/two_factor_login.php（verify / send_email），通过后写入缓存并返回用户对象",
        "logout": "POST /api/auth/logout.php；成功或 401 → 清缓存并返回 true；其他失败保留登录态返回 false",
        "updateProfile / changePassword": "POST /api/auth/profile.php、/password.php（401 由调用方 handleUnauthorized 处理）",
        "publicConfig / sendEmailCode": "GET /api/auth/public-config.php；POST /api/auth/email_code.php { email, purpose:'register' }",
        "getTwoFactor / setupTotp / confirmTotp / cancelTotpSetup / enableEmailTwoFactor / disableTwoFactor": "GET/POST /api/auth/two_factor.php；setupTotp(password) / enableEmailTwoFactor(password) / disableTwoFactor(password) 需当前登录密码；cancelTotpSetup() → action cancel_totp",
        "getDevices / removeDevice": "GET/POST /api/auth/devices.php（removeDevice(id) → action:'remove'）",
        "providers": "GET /api/auth/providers.php（探测 OIDC）",
        "loginUrl": "返回 '/login?redirect=' + encodeURIComponent(pathname + search)",
        "homeFor": "管理员 → /console/；其余 → /uc/",
        "redirectTarget": "读取 ?redirect=（复用 safeRedirect 白名单）否则 fallback；若指向 /login 或 /register 则回退 fallback 防循环",
        "handleUnauthorized": "接口 401 时清缓存并跳 /login?redirect=当前地址，返回 true 供调用方中断错误展示",
        "requireLogin": "异步守卫：未登录 location.replace 到登录地址并返回 null；已登录返回用户",
        "requireAdmin": "异步守卫：未登录 → /login?redirect=…；已登录非管理员 → /uc/?view=profile&tab=detail",
        "safeRedirect": "读取 ?redirect=，仅允许站内绝对路径（/ 开头且非 // 或 /\\），否则返回 fallback"
      },
      "notes": "真实登录态由 PHP 会话（gc_session Cookie）决定；localStorage['site-auth'] 仅首屏缓存。公共页面 #account 由 Auth 自动渲染头像 + 昵称 /「登陆」；首次打开时异步校验会话（html.auth-pending 隐藏页面防闪烁）。"
    },
    {
      "path": "assets/css/uc.css",
      "role": "用户后台 /uc 页面级样式",
      "sections": ["uc-layout 208px 侧边栏 + 主区", "uc-sidebar / uc-nav / uc-user-menu / uc-user-bar", "uc-topbar / uc-tabs / uc-panel / uc-card", "uc-info 信息表", "uc-form / uc-btn", "uc-modal 编辑弹窗", "uc-toast", "@media max-width:767px 抽屉"],
      "notes": "颜色全部走主题变量；本轮 theme-light.css / theme-dark.css 新增 --success。"
    },
    {
      "path": "assets/js/uc.js",
      "role": "用户后台 /uc 交互脚本",
      "behavior": [
        "initTabs: 4 个标签页切换（.uc-tab[data-tab] ↔ .uc-panel[data-panel]）；URL 规范 /uc/?view=profile&tab={tab}，支持刷新保持与 popstate 回退",
        "initViewNav: 侧边栏 [data-view=profile|messages] 切换主区视图（.uc-topbar/.uc-content ↔ #ucMessagesView）；消息页 URL /uc/?view=notifications（不含 tab），我的 URL /uc/?view=profile&tab={currentTab}；启动 normalizeViewUrl 规范化地址；popstate 同步视图与标签",
        "initMessages: 消息中心——默认未读，未读/已读切换、选择查看、行内删除、标记已读、全部已读、删除选中（MSG_DATA 为空数组，不预置示例通知；空态显示「暂无消息」等）",
        "initUser: Auth.ready() 回填真实用户到 [data-user-name]/[data-user-username]/[data-user-handle]/[data-user-email]/[data-user-uuid]/[data-user-role]/[data-user-avatar]/[data-user-created]；仅管理员显示 [data-admin-only]（管理中心入口）",
        "initPlaceholders: [data-placeholder] 点击轻提示，不跳转",
        "initLogout: #ucLogout 调用 Auth.logout()；成功（含 401 已失效）跳 /login，失败 toast「退出失败，请稍后重试」不跳转",
        "initUserMenu: #ucUserBar 展开/收起 #ucUserMenu（桌面默认展开，窄屏默认收起）",
        "initDrawer: <768px 抽屉开关、遮罩点击",
        "initTheme: data-set-theme=system|light|dark，写 localStorage['site-theme'] 与 html[data-theme]；prefers-color-scheme 变化时若当前为 system 则实时应用",
        "initEditMenu: #ucEditBtn 开关 #ucEditMenu；[data-open-modal=profile|password|email] 打开弹窗；点击外部关闭",
        "initKeys: Esc 关闭最上层弹窗→编辑菜单→抽屉；Ctrl/Cmd+Enter 提交当前弹窗表单",
        "initPwdToggles: [data-toggle-pwd] 切换密码输入框 type 与眼睛图标",
        "initForms: [data-close-modal] 关闭所在弹窗；资料/改密/修改邮箱校验与提交（修改邮箱仍提示未接入）；401 → Auth.handleUnauthorized",
        "initIdentity / loadTwoFactor / renderTwoFactor: 进入「身份认证」时 GET /api/auth/two_factor.php 渲染当前方式；启用 / 切换 / 关闭前读取 #uc2faPassword 作为当前登录密码；启用 TOTP → setup_totp(password) 展示密钥/otpauth + confirm_totp(code)（取消 → cancel_totp 清理并隐藏面板）；启用邮箱 → enable_email(password)；关闭 → disable(password)（二次确认）；totp_not_setup / totp_disabled 时收起设置面板",
        "initDevices / loadDevices / renderDevices: 进入「登录设备」或点刷新时 GET /api/auth/devices.php，渲染当前/历史设备与移除按钮；移除当前设备二次确认后调 removeDevice(id)，wasCurrent=true 时跳登录页；其他设备移除后重拉列表"
      ]
    },
    {
      "path": "console/index.html",
      "role": "管理后台 /console 页面（Halo 后台布局：左侧分组栏 + 顶栏 + 视图区）",
      "auth_guard": "head 同步加载 auth.js 并调用 Auth.requireAdmin()；未登录 → /login?redirect=…；非 super_admin → /uc/?view=profile&tab=detail",
      "key_nodes": {
        "sidebar": "#consoleSidebar（导航：总览 / 内容：游戏管理、热门推荐 / 互动：评论审核、用户管理 / 系统：风控、站点设置；底部管理员卡、外观、返回主站、退出）",
        "topbar": ".console-topbar > #consoleTitle + .console-topbar-note",
        "views": ".console-view[data-view-panel=dashboard|games|hot|comments|users|risk|settings]",
        "dashboard": "#statGames / #statHot / #statUsers（#statUsersSub） / #statComments / #consoleRecentGames",
        "users": "#usersSearch / .console-chip[data-user-filter=all|admin|user|disabled] / #usersCount / #usersAddBtn / #usersRefreshBtn / #usersTableBody / #usersPageInfo / #usersPrev / #usersNext / #userModal（#userCreateForm）",
        "games": "#gamesSearch / .console-chip[data-filter=all|hot|cool] / #gamesCount / #gamesExportBtn / #gamesResetBtn / #gamesAddBtn / #gamesBatch（#batchHot/#batchCool/#batchDelete）/ #gamesSelectAll / #gamesTableBody / #gamesPageInfo / #gamesPrev / #gamesNext",
        "hot": "#hotCount / #hotList（[data-hot-up] / [data-hot-down] / [data-hot-rm]）",
        "settings": "#suffixCount / #suffixList / #suffixInput / #suffixAddBtn / #suffixMsg；SMTP 表单（#smtpHost/#smtpPort/#smtpSecure/#smtpUsername/#smtpPassword/#smtpFromEmail/#smtpFromName/#smtpPasswordHint/#smtpTestTo/#smtpTestBtn/#smtpStatusTag/#smtpMsg）；#securityForm（#setRequireEmailVerify/#setMaxRequests/#setWindowMinutes/#setBlockMinutes/#setCodeTtl/#setMaxAttempts/#setAllowTotp/#setAllowEmail/#setTwoFactorTtl/#setTotpIssuer/#setRiskEnabled/#setTrustProxy/#securityFormMsg）；下方只读 #cfgTitle/#cfgSubtitle/#cfgHotData/#cfgAllData/#cfgVersion",
        "risk": "#riskBlockCount / #riskRefreshBtn / #riskIpInput / #riskTypeSelect / #riskMinutesInput / #riskReasonInput / #riskAddBtn / #riskBlocksBody / #riskLogsBody / #riskPolicyInfo",
        "modals": "#gameModal / #confirmModal / #exportModal / #userModal（#userCreateUsername/#userCreateNickname/#userCreateEmail/#userCreatePassword/#userCreateRole/#userCreateMsg）"
      },
      "responsive": "< 768px 侧边栏转抽屉（#consoleMenuBtn + #consoleScrim）；≤960px 游戏表隐藏作者/简介列、用户表隐藏邮箱/注册时间/最近登录列",
      "notes": "配色全部走主题变量；游戏/热门仍为静态 JSON + 本地草稿；注册用户统计接入 /api/admin/stats.php；用户管理接入列表/修改/新增用户；站点设置接入邮箱后缀、SMTP/SMTP 测试、安全策略（settings.toml）；风控视图接入 /api/admin/risk.php；待审评论仍占位。"
    },
    {
      "path": "assets/css/console.css",
      "role": "管理后台 /console 页面级样式",
      "sections": ["console-layout 220px 侧栏 + 主区", "console-sidebar / console-nav / console-side-foot / console-theme-btn", "console-topbar / console-content / console-view", "console-stats / console-dash-grid", "console-toolbar / console-search / console-chips / console-batch", "console-table / console-switch / console-pagination", "console-users-table（用户头像/角色与状态徽章/行内操作）", "console-hot-item", "console-placeholder / console-desc-list", "console-modal / console-toast", "@media max-width:1080px / 960px / 767px"],
      "notes": "颜色全部走主题变量；亮色沿用米黄底 + 蓝紫强调。"
    },
    {
      "path": "assets/js/console.js",
      "role": "管理后台 /console 交互脚本",
      "storage_key": "console-draft（仅加载成功后清理旧版遗留草稿，不再写入）",
      "data_source": "GET /api/admin/games.php 返回 { games, hot }；新增/编辑/删除调用 /api/admin/games.php，热门排序调用 /api/admin/hot.php；所有写响应直接回写 store；Game 字段固定 name/img/author/desc/link 字符串",
      "behavior": [
        "adminApi(path, opts) / handleAdminError(err): 管理接口 fetch（credentials same-origin、JSON 响应 { ok, ... }）；401 调 Auth.handleUnauthorized 跳登录，403/404 toast 提示",
        "loadStats: GET /api/admin/stats.php → statsState（users 真实总数、commentsReady/pendingComments）；renderDashboard 显示 #statUsers 与 #statUsersSub（统计加载失败时显示『统计加载失败』）；未接入评论时 #statComments 保持「–」",
        "initAdminInfo: 从 Auth.get() / Auth.ready() 写入 #adminName / #adminHandle",
        "initTheme: 读写 site-theme，prefers-color-scheme 变化时若为 system 实时应用",
        "initDrawer / initLogout: 抽屉开关；退出调用 Auth.logout()，成功（含 401）跳 /login，失败 toast 提示不跳转",
        "initViews: 视图切换 dashboard|games|hot|comments|users|risk|settings；pushState /console/?view=…；/console、/console/index.html 归一为 /console/ 并补全 view；popstate 同步；[data-goto] 快捷跳转",
        "loadStore/applyStoreData/reloadStore: GET /api/admin/games.php 获取 games/hot；成功加载后清理旧 localStorage['console-draft']；gameMutation 统一处理写请求、保存中保护、错误提示与 refreshAll",
        "addGame/updateGame/removeGames: POST/PUT/DELETE /api/admin/games.php；updateGame 支持 originalName 改名；成功响应回写最新 games/hot，失败 toast",
        "setHotBatch/moveHot/saveHotOrder: 计算热门名称顺序后 PUT /api/admin/hot.php { names }；成功回写 hot 并刷新视图",
        "initGamesEvents: 搜索/筛选/分页/全选/行内勾选/热门开关/编辑/删除（确认弹窗）/批量热门与批量删除/导出 JSON/刷新数据（reloadStore）",
        "initGameForm: 新增与编辑校验（名称必填且唯一、作者/简介/链接必填、link 以 http(s):// 或 / 开头、img 留空用占位图），图片实时预览，Ctrl+Enter 提交，Esc 关闭",
        "initHotEvents: 热门上移/下移/移除（确认弹窗）；全部通过 /api/admin/hot.php 持久化顺序",
        "initExport: 弹窗展示 all/hot JSON 并支持复制（clipboard + 降级 execCommand）",
        "loadUsers/renderUsers/buildUserRow: GET /api/admin/users.php（q/role/status/page/pageSize=10）；表格渲染用户/邮箱与 UUID/角色/状态/注册时间/最近登录/操作；空态与加载失败提示；当前登录账号显示『当前账号』不可操作",
        "initUsersEvents: 搜索防抖 250ms、筛选 chips（全部/管理员/普通用户/已禁用）、刷新、上一页/下一页、操作按钮二次确认（设为/取消管理员、禁用/启用）",
        "updateUser: POST /api/admin/user.php { id, role?/status? } → 更新行、toast『用户信息已更新』、loadStats 并按当前筛选重拉列表；错误 toast（401 跳登录）",
        "renderDashboard / renderGames / renderHot / renderSettings: 渲染总览、表格（每页 8 条）、热门列表、站点设置（可编辑安全区 + 静态配置只读）",
        "loadAdminSettings / fillSettingsForm / applySettingsResponse / saveSuffixes: GET/POST /api/admin/settings.php；后缀 chips 增删（不允许为空，添加 * 表示全开放；* 与具体后缀互斥；移除最后一项时提示）；SMTP 表单（密码不回显、留空保持不变）与 smtp_test 测试发信；securityForm 保存并重填",
        "loadRisk / renderRisk / renderRiskBlocks / renderRiskLogs / renderRiskPolicy: GET /api/admin/risk.php；添加永久/临时黑名单；移除（二次确认弹窗）；展示风控事件日志与当前策略",
        "initUserCreate / createUser: #userModal 新增用户 POST /api/admin/user_create.php，成功后关闭弹窗、toast、重拉用户与统计"
      ]
    },
    {
      "path": "run.py",
      "role": "本地开发助手（跨平台 Windows / Linux / macOS；Python 3.8+ 标准库，无第三方依赖）",
      "menu": {
        "1": "检查 PHP 环境（Windows 调 demo/check-php/check-php.ps1；Linux/macOS 调 demo/check-php/check-php.sh）",
        "2": "启动 PHP 服务端（php -S 127.0.0.1:<port> -t <root>，后台运行，端口默认 8000 可自定义，写 PID/日志）",
        "3": "启动前端预览（python demo/serve.py <port>，无后端，端口默认 8000 可自定义）",
        "4": "查看运行中的服务端（tracked PID 文件 + 扫描 php -S / serve.py 进程）",
        "5": "终止所有运行中的服务端（确认后终止；Windows taskkill /T /F，POSIX 进程组 SIGTERM→SIGKILL）",
        "6": "停止指定服务端（按 PID：列出当前服务端点，输入 PID 确认后单独终止并清理其状态文件）"
      },
      "state_dir": "demo/run/（srv-<pid>.json；logs/<kind>-<port>.log；由 demo/.gitignore 的 run/** 忽略）",
      "notes": "启动前检测 127.0.0.1:port 占用；终止后清理状态文件；仅标准库。"
    },
    {
      "path": "demo/serve.py",
      "role": "本地静态服务器（带自动热重载）",
      "default_port": 8000,
      "endpoints": {
        "/__reload": "SSE 端点，文件变化时下发 data: reload",
        "/<任意 html>": "所有 html 响应自动在 </body> 前注入客户端热重载脚本"
      },
      "behavior": "后台线程每 0.5s 轮询 html/css/js/json/图片 mtime，变化即广播刷新；--no-reload 关闭",
      "notes": "Cache-Control: no-store；仅本地开发用，生产不需要；ROOT 为项目根目录（demo/ 的上一级）；用法 python demo/serve.py [port] [--no-reload]"
    }
  ],

  "data_contract": {
    "files": ["data/hot.json", "data/all.json"],
    "top_level": "JSON 数组（或对象 {games: []} 亦被兼容）",
    "record_fields": {
      "name": {"type": "string", "desc": "游戏名称"},
      "img": {"type": "string", "desc": "封面图片 URL（可为相对路径）"},
      "author": {"type": "string", "desc": "作者"},
      "desc": {"type": "string", "desc": "简介"},
      "link": {"type": "string", "desc": "跳转链接"}
    },
    "hot_vs_all": "hot.json=热门（首页展示）；all.json=全部（预留，后续「展示所有 GalGame」使用）"
  },

  "navigation_map": {
    "首页": "/",
    "论坛": "/bbc",
    "热门游戏": "/hot",
    "关于": "/about",
    "开始探索": "#hotgames"
  },

  "responsive": {
    "breakpoint": 768,
    "mobile": "<768：右侧按钮折叠为 #navToggle 伸缩菜单；卡片网格 minmax(150px,1fr)",
    "desktop": ">=768：横向导航；卡片网格 minmax(240px,1fr)",
    "nav_scroll_effect": "向下滚动收起(.is-hidden)，向上回滚滑出"
  },

  "extension_points": [
    "账户信息：将 index.html #account 内静态「登陆」替换为主站统一登录态（头像+用户名），登录继承主站点。",
    "全量列表：新增「全部游戏」板块读取 data/all.json，可复用 HotGames 的渲染逻辑抽象为通用卡片组件。",
    "背景图：在 config.heroBackgrounds 填入图片 URL 即启用刷新轮换。",
    "主站后续功能（依据 idea.md）：展示单个游戏/用户/评论、评论(Review)、登录、注册、个人中心等，需接入 PHP 7.4 后端。",
    "版本展示：在 index.html 放置 id=siteVersion 的元素即自动显示 V{version}。"
  ],

  "deployment": {
    "main_site": "静态资源直接部署到站点根目录（Nginx/Apache/宝塔均可）",
    "php_deploy_site": "p.galgame.city 使用 PHP 7.4，兼容宝塔面板（另行搭建，见 docs/developpage.md）",
    "login": "统一登录继承主站点"
  },

  "todo": [
    "无后端能力清单见 ooi.md（改绑邮箱、评论审核、消息中心、通知配置、OIDC 绑定、头像/背景、论坛等；2FA/设备/风控/站点安全设置/游戏与热门持久化已完成）。",
    "纯前端待办：/about 关于页、/bbc 论坛页仍为「建设中」占位；/hot 全部游戏页、全站导航搜索、404.html、无障碍优化已完成。",
    "技术债：收敛主题模块（统一 window.Theme，替换 theme.js/uc.js/console.js 三处重复实现）。",
    "补充真实游戏封面与数据，替换 placeholder.svg。",
    "部署站 p.galgame.city（PHP 7.4）单独搭建。",
    "后续评论功能用自建 PHP 实现（不采用 Giscus）。"
  ],

  "known_notes": [
    "JS 使用原生 API（fetch/classList/dataset/closest/requestAnimationFrame），不支持 IE。",
    "本地必须用 HTTP 访问；双击打开将导致 JSON 加载失败并显示提示。",
    "docs/ 为需求来源，修改需求请同步本文件与 README。"
  ],

  "collaboration_and_safety": {
    "rules_file": "agent_join_speak_rules.md",
    "agent_dir": "agent/（log.md 共享日志、review.md 评审、plan.md 计划、out.md 进度、各 agent [名字].md 档案）",
    "read_first": ["agent_join_speak_rules.md（协作规则）", "agent/log.md（协作现状）"],
    "on_code_change": "进度追加到 agent/out.md，并同步 jjwd/rh.md、jjwd/jq.md",
    "new_agent_steps": ["读 agent/log.md", "创建 agent/[名字].md", "在 agent/log.md 末尾追加「[你的名称] 已接入」并简述负责事项"],
    "danger_bug_file": "danger_bug.md（DB-01～DB-10，已知未修复安全漏洞；改认证/2FA/OIDC/邮件/存储代码前必读）"
  },

  "handoff": {
    "read_order": ["agent_join_speak_rules.md", "agent/log.md", "README.md", "jjwd/rh.md", "jjwd/jq.md（本文件）", "api/README.md", "ooi.md", "danger_bug.md", "docs/main-index.md"],
    "human_version": "jjwd/rh.md",
    "machine_version": "jjwd/jq.md",
    "verification": "PHP 后端：php -S 127.0.0.1:8000 或 python run.py 菜单 2，后访问 http://127.0.0.1:8000/ 检查注册→自动登录→/uc 显示真实资料→退出→邮箱/用户名/UUID 登录；静态预览用 python demo/serve.py（不执行 PHP）"
  },

  "auth_backend": {
    "path": "api/",
    "runtime": "PHP 7.4+ / PDO / session（无 Composer 依赖）",
    "extensions": ["pdo_sqlite | pdo_mysql", "curl", "openssl", "json", "mbstring", "session"],
    "config": {
      "file": "api/config.php",
      "local_override": "api/config.local.php（gitignore）",
      "default_db": "sqlite: api/storage/users.sqlite（自动建表；storage 已 gitignore + .htaccess deny）",
      "mysql_schema": "api/sql/schema.mysql.sql",
      "sqlite_schema": "api/sql/schema.sqlite.sql",
      "password_rule": "5–257 位，仅允许字母、数字与 !@#$%^&*.?",
      "session": {"name": "gc_session", "lifetime": "7 天", "cookie": "HttpOnly + SameSite=Lax（HTTPS 自动 Secure）"}
    },
    "tables": {
      "gc_users": ["id", "uuid(unique)", "username(unique, 小写)", "email(unique, 小写, 可空)", "password_hash(可空)", "display_name(可重复)", "description", "role(user|super_admin)", "status(active|disabled)", "email_verified", "two_factor_method(none|totp|email)", "totp_secret", "totp_last_step", "last_login_at", "created_at", "updated_at"],
      "gc_user_identities": ["id", "user_id", "provider", "issuer", "subject", "email", "created_at", "updated_at", "UNIQUE(provider, issuer, subject)"],
      "gc_email_codes": ["id", "email", "purpose(register|login_2fa)", "code_hash", "ip", "attempts", "expires_at", "used_at", "created_at"],
      "gc_login_devices": ["id", "user_id", "device_hash", "name", "user_agent", "ip", "two_factor_verified", "created_at", "last_seen_at", "last_login_at", "UNIQUE(user_id, device_hash)"],
      "gc_user_sessions": ["id", "user_id", "device_id", "session_hash(unique)", "ip", "user_agent", "created_at", "last_seen_at", "expires_at", "revoked_at"],
      "gc_ip_blocks": ["id", "ip(unique)", "type(blacklist|temp)", "reason", "expires_at", "created_by", "created_at", "updated_at"],
      "gc_risk_logs": ["id", "ip", "event", "detail", "user_id", "created_at"]
    },
    "account_rules": {
      "login_accounts": ["email", "username", "uuid"],
      "case_insensitive": true,
      "unique": ["uuid", "username", "email"],
      "nickname_repeatable": true,
      "register_auto_login": true
    },
    "endpoints": {
      "POST /api/auth/register.php": "{ username, email, password, password2?, nickname?, code? } → 201 + user；受邮箱后缀白名单、邮箱验证码（SMTP 已配置且启用时）与 IP 风控限制",
      "POST /api/auth/login.php": "{ account, password } → user；2FA 开启且设备未受信任时返回 { requires2fa:true, method:'totp'|'email', email?, message }（account 可为邮箱/用户名/UUID）",
      "POST /api/auth/two_factor_login.php": "{ action:'verify'|'send_email', code? }；校验通过后信任设备并建立会话",
      "GET/POST /api/auth/two_factor.php": "登录用户读取 / 修改 2FA：setup_totp / confirm_totp / cancel_totp / enable_email / disable；setup_totp / enable_email / disable 需 body.password（当前登录密码，缺失 password_required、错误 invalid_password 并记 two_factor_reauth_failed）；TOTP 待确认密钥存 $_SESSION['gc_totp_pending']（600s），confirm_totp 后落库并消耗当前时间步（防重放），已启用 TOTP 时拒绝覆盖（409 totp_already_enabled）",
      "GET/POST /api/auth/devices.php": "GET → { devices, currentDeviceId }；POST { action:'remove', id } 移除设备并撤销会话（当前设备返回 wasCurrent=true）",
      "POST /api/auth/email_code.php": "{ email, purpose:'register' } 发送注册验证码；受 IP 频控，超限 429 并自动临时封禁",
      "GET /api/auth/public-config.php": "公开配置：注册允许后缀、email_verification_required、smtp_configured、two_factor 可用性",
      "POST /api/auth/logout.php": "撤销当前会话记录并销毁会话（保留设备记录与信任）",
      "GET /api/auth/me.php": "当前用户（未登录 401；?optional=1 返回 200 + user:null）",
      "POST /api/auth/profile.php": "{ displayName, description }（需登录）",
      "POST /api/auth/password.php": "{ oldPassword, newPassword, newPassword2 }（需登录）",
      "GET /api/auth/providers.php": "{ oidc: { enabled, name, loginUrl } }",
      "GET /api/oidc/login.php": "发起 Halo OIDC 授权（state/nonce/PKCE S256；?redirect= 站内路径）",
      "GET /api/oidc/callback.php": "OIDC 回调：换令牌 → JWKS RS256 验签 → iss/aud/exp/nonce → UserInfo(sub 一致) → 关联/创建用户 → 建立会话",
      "GET /api/admin/users.php": "管理员用户列表：q / role(admin|user) / status(active|disabled) / page / pageSize(≤50) → { items, total, page, pageSize, pages }（需管理员，否则 403）",
      "POST /api/admin/user.php": "管理员修改用户 { id, role?(user|super_admin), status?(active|disabled) }；防自降自禁、至少保留一个可用管理员（SQLite BEGIN IMMEDIATE / MySQL 事务 + FOR UPDATE）；变更提交后写风控日志 admin_user_updated（detail 含 by/target_id/username/role/status 变更前后）",
      "POST /api/admin/user_create.php": "管理员新增用户 { username, email, password, nickname?, role? }；绕过邮箱后缀白名单与验证码",
      "GET/POST /api/admin/settings.php": "读取 / 更新 settings.toml：邮箱后缀（不允许为空，* 表示全开放）、SMTP（密码不回显/留空保留/clear_password 清空）、验证码频控、2FA 开关、风控开关",
      "GET/POST /api/admin/risk.php": "GET → { blocks, logs, policy }；POST { action:'add_blacklist'|'add_temp'|'remove', ip, minutes?, reason? }",
      "POST /api/admin/smtp_test.php": "{ to } 发送测试邮件；失败返回 502 + message",
      "GET/POST/PUT/DELETE /api/admin/games.php": "GET → { games, hot }；POST 新增 { name, img?, author, desc, link } → 201 { game, games, hot }；PUT 修改 { originalName, name, img?, author, desc, link }（支持改名且同步热门）→ { game, originalName, games, hot }；DELETE { name } 或 { names: [] } → { removed, games, hot }；需管理员，写操作同源",
      "GET/PUT /api/admin/hot.php": "GET → { hot }；PUT { names: [\"游戏名\", ...] }（顺序即首页展示顺序；校验均存在于 data/all.json 且不重复；空数组清空）→ { message, games, hot }",
      "GET /api/admin/stats.php": "管理员总览统计 { stats: { games, hot, users, pendingComments, commentsReady } }（评论未接入时 commentsReady=false）"
    },
    "security": [
      "password_hash() / password_verify()，password_needs_rehash 自动升级",
      "登录后 session_regenerate_id(true)；同浏览器重新登录先撤销旧会话；退出或移除设备撤销会话并清 Cookie",
      "写接口校验 Origin / Sec-Fetch-Site（同源）+ SameSite=Lax",
      "错误信息统一避免账号枚举（登录失败统一『账号或密码错误』）",
      "前端 localStorage['site-auth'] 仅首屏缓存，不作鉴权依据",
      "OIDC：state/nonce 一次性校验（600s）+ PKCE S256 + ID Token RS256/JWKS 验签 + UserInfo sub 一致性",
      "邮箱后缀白名单：普通注册强校验；管理员后台创建用户可绕过；白名单不允许为空（保存时 400 拦截，空列表兜底拒绝注册），* 表示全开放（独占白名单）",
      "邮箱验证码：bcrypt 存储、10 分钟有效、最多 5 次尝试、新申请作废旧码；SMTP 使用 ssl/tls/none + AUTH LOGIN/PLAIN",
      "验证码按 IP 频控（默认 10 分钟 10 次），超限 429 + 自动临时封禁 30 分钟 + 风控日志上报",
      "IP 封禁拦截普通账号认证流程；管理员账号可在封禁 IP 下登录以解封；login.php 在密码校验前检查非管理员账号（含不存在账号）并统一返回 403 ip_blocked",
      "2FA：TOTP（Base32 密钥、otpauth URI）与邮箱验证码；通过后设备信任标记（数据库存 sha256），新设备/被移除设备需重新 2FA；TOTP 防重放：gc_users.totp_last_step 记录最近通过的时间步，同一/更早时间步返回 400 code_replayed 并记 two_factor_failed(reason=replayed)，confirm_totp 同样消耗时间步",
      "会话记录校验 session_id 哈希并滑动续期；移除当前设备仅移除当前账号在 gc_device 映射中的 token（其他账号保留），映射为空才清 Cookie",
      "游戏/热门持久化：管理员鉴权 + 写操作同源；api/storage/games.lock flock 串行；写入前备份 data/*.json 到 api/storage/backups（保留 20 组）；临时文件 + rename 原子替换；字段/URL/重名/热门存在性校验；风控日志记录 admin_game_*/admin_hot_updated"
    ],
    "admin_bootstrap": "php api/tools/set_role.php <邮箱|用户名|UUID> super_admin（register 默认角色 user）；/console 用户管理可设置角色 / 启用禁用（不可自降自禁，至少保留一个可用管理员）",
    "frontend": {
      "assets/js/auth.js": "window.Auth：get / setUser / clearCache / isLoggedIn / isAdmin / isAdminUser / ready / refresh / fetchMe / login(account,password) / verifyTwoFactor(code) / sendTwoFactorEmail() / register(payload) / publicConfig() / sendEmailCode(email,purpose) / getTwoFactor() / setupTotp(password) / confirmTotp(code) / cancelTotpSetup() / enableEmailTwoFactor(password) / disableTwoFactor(password) / getDevices() / removeDevice(id) / logout / updateProfile / changePassword / providers",
      "login/index.html": "登录表单 POST /api/auth/login.php；若 requires2fa 则展示 #twoFactorForm（TOTP/邮箱码、60s 重发、返回登录），调 verifyTwoFactor / sendTwoFactorEmail；成功后 redirectTarget(homeFor(user))",
      "register/index.html": "读取 publicConfig 显示允许邮箱后缀与邮箱验证码字段；发送验证码 60s 倒计时；提交携带 code；成功自动登录跳转",
      "uc/index.html + uc.js": "真实用户资料；身份认证支持 TOTP 启用/确认、邮箱 2FA、关闭（启用 / 切换 / 关闭前校验 #uc2faPassword 当前登录密码，取消调用 cancel_totp）；登录设备列表/移除并退出；修改邮箱仍未接入；退出调用接口",
      "console.js": "管理员信息/退出；总览统计；游戏与热门持久化（/api/admin/games.php、/api/admin/hot.php，不再写 localStorage 草稿）；用户管理（含新增用户）；站点设置（后缀 chips、SMTP 与测试、安全策略）；风控（封禁增删、日志、策略）",
      "公共页面": "index / about / bbc / hot / login / register 均引入 auth.js 同步导航账户区"
    },
    "local_run": "run.py（菜单 2 启动 PHP 服务端，菜单 3 启动 demo/serve.py 前端预览，默认端口 8000 可自定义）；或 php -S 127.0.0.1:8000（python demo/serve.py 不执行 PHP，仅静态预览）",
    "known_gaps": [
      "无后端接口的功能统一登记在 ooi.md：改绑邮箱（SMTP/验证码基础能力已完成）、消息中心、通知配置、OIDC 身份绑定、头像/背景、待审评论统计与评论审核、论坛等；2FA、登录设备、站点安全设置、风控、用户管理与注册用户统计、游戏/热门持久化已完成",
      "/about 关于页、/bbc 论坛页仍为「建设中」占位；主题模块收敛（统一 window.Theme）为纯前端技术债；/hot、导航搜索、404.html、无障碍优化已完成。"
    ]
  },

  "games_persistence": {
    "added": "2026-12-30",
    "files": ["api/lib/games.php", "api/admin/games.php", "api/admin/hot.php"],
    "storage": {
      "all": "data/all.json",
      "hot": "data/hot.json",
      "lock": "api/storage/games.lock（flock LOCK_EX 串行）",
      "backups": "api/storage/backups/all-<时间>.json 与 hot-<时间>.json（保留最近 20 组，已 gitignore 且禁止公网访问）",
      "atomic_write": "同目录临时文件 + rename；任一步失败用本次备份回滚"
    },
    "endpoints": {
      "GET /api/admin/games.php": "{ games, hot }",
      "POST /api/admin/games.php": "{ name, img?, author, desc, link } → 201 { message, game, games, hot }；img 空默认 assets/img/placeholder.svg",
      "PUT /api/admin/games.php": "{ originalName, name, img?, author, desc, link } → { message, game, originalName, games, hot }；改名同步热门名称与元数据",
      "DELETE /api/admin/games.php": "{ name } 或 { names: [] } → { message, removed, games, hot }；同时清理热门记录",
      "GET /api/admin/hot.php": "{ hot }",
      "PUT /api/admin/hot.php": "{ names: [\"游戏名\", ...] } → { message, games, hot }；names 必须全部存在于 all.json、不得重复；空数组清空"
    },
    "validation": {
      "fields": "name ≤100 / img ≤1000 可空 / author ≤100 / desc ≤2000 可含换行 / link ≤1000",
      "name_unique": "重复返回 409 duplicate_name",
      "link": "仅 http(s):// 或站内路径；拒绝 //、反斜杠、javascript:、..、空白与控制字符",
      "img": "同 link，并允许 assets/... 等站内安全相对路径",
      "hot": "重复返回 400 duplicate_hot_game；不存在返回 400 unknown_game；非数组 400 validation_error",
      "errors": "validation_error / duplicate_name / game_not_found / duplicate_hot_game / unknown_game / games_storage_error"
    },
    "permissions": "所有接口 gc_require_admin()；写操作 gc_require_same_origin()；风控日志 admin_game_created/admin_game_updated/admin_game_deleted/admin_hot_updated",
    "frontend": "console.js 使用 loadStore/applyStoreData/gameMutation/refreshAll；移除 localStorage['console-draft'] 与 resetStore；游戏管理「重置演示」改为「刷新数据」；导出 JSON 保留",
    "validation_tested": "本地 PHP 服务实测通过：鉴权（401/403）、读取、新增（含默认 img）、重名 409、坏链接/坏图片/缺作者 400、重命名同步热门、热门顺序/清空/重复/不存在校验、批量删除与热门联动、备份生成、console UI 热门开关与新增游戏；测试后已恢复原始 data/*.json 并清理测试数据库/备份/锁文件"
  },

  "security_features": {
    "version": "0.2.0",
    "runtime_config": {
      "file": "api/storage/settings.toml",
      "gitignored": true,
      "permission": "0600",
      "modules": ["api/lib/toml.php", "api/lib/settings.php"],
      "defaults": {
        "registration.allowed_email_suffixes": ["gmail.com", "qq.com", "163.com", "126.com"],
        "registration.require_email_verification": true,
        "smtp": {"host": "", "port": 465, "secure": "ssl", "username": "", "password": "", "from_email": "", "from_name": "雾港·纸月", "timeout": 15},
        "email_verify": {"code_ttl_minutes": 10, "max_requests": 10, "window_minutes": 10, "block_minutes": 30, "max_attempts": 5},
        "two_factor": {"allow_totp": true, "allow_email": true, "code_ttl_minutes": 10, "totp_issuer": "雾港·纸月"},
        "risk": {"enabled": true, "trust_proxy": false}
      },
      "api": {
        "GET/POST /api/admin/settings.php": "管理员读取/更新配置；邮箱后缀白名单不允许为空（* 表示全开放）；SMTP 密码不回显，留空保持，clear_password=true 清空",
        "POST /api/admin/smtp_test.php": "{ to } 发送测试邮件",
        "GET /api/auth/public-config.php": "注册允许后缀、是否需要邮箱验证、SMTP 状态、2FA 可用方式"
      }
    },
    "email_suffix_policy": {
      "normal_register": "仅允许白名单后缀，否则 400 email_suffix_not_allowed；白名单为空时拒绝注册；* 表示全开放",
      "admin_create": "POST /api/admin/user_create.php 可使用任意合法邮箱并跳过邮箱验证码",
      "frontend": "register/index.html 读取 public-config 显示后缀提示并本地预校验"
    },
    "email_verification": {
      "endpoint": "POST /api/auth/email_code.php { email, purpose:'register' }",
      "verify_usage": "register.php 的 code 字段；login_2fa 由 two_factor_login.php 校验",
      "storage": "gc_email_codes（bcrypt 哈希、过期时间、尝试次数、used_at）",
      "html_template": "docs/mail rev.html（multipart/alternative：text/plain + text/html；全部样式内联、不引用站点 CSS、不使用 CSS 变量或渐变透明字；占位符 code/email/minutes/type/site_name/site_url；SMTP 测试邮件也使用同一模板）",
      "ttl_minutes": 10,
      "max_attempts": 5,
      "rate_limit": "按 IP 统计窗口内 email_code_request 事件；默认 10 分钟 10 次，第 11 次返回 429 email_code_rate_limited 并自动临时封禁 30 分钟 + 风控日志",
      "smtp": "api/lib/mailer.php（ssl/tls/none，AUTH LOGIN/PLAIN，中文 MIME 编码）"
    },
    "two_factor_auth": {
      "methods": ["totp", "email"],
      "storage": {"gc_users.two_factor_method": "none|totp|email", "gc_users.totp_secret": "Base32 密钥", "gc_users.totp_last_step": "最近一次通过的 TOTP 时间步（防重放，关闭/清空密钥时重置）"},
      "endpoints": {
        "POST /api/auth/login.php": "2FA 开启且设备未受信任 → { requires2fa:true, method, email?, message }",
        "POST /api/auth/two_factor_login.php": "{ action:'verify'|'send_email', code? }；verify 通过后设备标记受信任并建立会话；pending 状态存 $_SESSION['2fa']（600s）",
        "GET/POST /api/auth/two_factor.php": "读取 / 设置 2FA：setup_totp / confirm_totp / cancel_totp / enable_email / disable；setup_totp / enable_email / disable 需当前登录密码（password）；待确认 TOTP 密钥存会话 600s，confirm_totp 后落库；confirm_totp 与登录 TOTP 校验通过后消耗时间步（gc_totp_consume_step），重放返回 400 code_replayed"
      },
      "trusted_device": "gc_login_devices.two_factor_verified=1；通过 2FA 或启用 2FA 时标记当前设备；重新启用/切换 2FA 重置其他设备；disable 重置全部设备",
      "libraries": ["api/lib/totp.php", "api/lib/device.php"]
    },
    "devices_sessions": {
      "device_cookie": "gc_device（v2.<base64url(JSON {userId: token})>，单 Cookie 最多 10 个账号；HttpOnly + SameSite=Lax，1 年；数据库存 token 的 sha256；兼容旧版单个 64 位 hex token 并自动升级）",
      "session_cookie": "gc_session（HttpOnly + SameSite=Lax；gc_user_sessions 存 session_hash/device_id/expires_at/revoked_at）",
      "device_name_from_ua": "OS + 浏览器（Windows/Android/iOS/macOS/Linux + Chrome/Edge/Firefox/Safari）",
      "endpoints": {
        "GET /api/auth/devices.php": "{ devices:[{id,name,userAgent,ip,trusted,active,sessionCount,current,createdAt,lastSeenAt,lastLoginAt}], currentDeviceId }",
        "POST /api/auth/devices.php": "{ action:'remove', id } → 撤销该设备会话并删除设备记录；若为当前设备仅移除该账号在 gc_device 映射中的 token（其他账号保留）并返回 wasCurrent=true"
      },
      "logout": "撤销当前会话记录但保留设备记录与信任",
      "frontend": "uc/index.html 登录设备面板（#ucDevicesList / #ucDevicesRefreshBtn）；uc.js loadDevices/renderDevices/removeDevice"
    },
    "risk_control": {
      "ip_source": "gc_client_ip()：默认 REMOTE_ADDR；settings.risk.trust_proxy=true 时读取 X-Forwarded-For",
      "storage": {"gc_ip_blocks": "ip unique / type blacklist|temp / reason / expires_at / created_by", "gc_risk_logs": "ip / event / detail / user_id / created_at"},
      "endpoints": {
        "GET /api/admin/risk.php": "{ blocks, logs, policy:{ email_verify, risk, client_ip } }",
        "POST /api/admin/risk.php": "action: add_blacklist | add_temp(minutes 1-10080，默认 block_minutes) | remove"
      },
      "enforcement": "普通账号 register / email_code / login / two_factor_login 被拦截返回 403 ip_blocked；login 对非管理员账号（含不存在账号）在密码校验前先查 IP 封禁（统一 403，不区分密码对错）；管理员账号可在封禁 IP 下登录以解封",
      "auto_block": "邮箱验证码频控超限时若 risk.enabled，自动 temp 封禁该 IP block_minutes（默认 30 分钟）",
      "events": ["email_code_request", "email_code_rate_limit", "ip_block_added", "ip_blocked_access", "email_code_failed", "email_code_send_failed", "login_failed", "two_factor_failed", "two_factor_changed", "device_removed", "admin_settings_updated", "admin_user_created", "admin_user_updated", "smtp_test_sent", "smtp_test_failed"],
      "frontend": "console/index.html 风控视图（#riskBlocksBody / #riskLogsBody / #riskPolicyInfo）；console.js loadRisk/renderRisk"
    },
    "files_added": [
      "api/lib/toml.php", "api/lib/settings.php", "api/lib/risk.php", "api/lib/mailer.php", "api/lib/email_code.php", "api/lib/totp.php", "api/lib/device.php",
      "api/auth/email_code.php", "api/auth/public-config.php", "api/auth/two_factor.php", "api/auth/two_factor_login.php", "api/auth/devices.php",
      "api/admin/settings.php", "api/admin/risk.php", "api/admin/user_create.php", "api/admin/smtp_test.php"
    ],
    "validation": "PHP 7.4 本地测试通过：TOML 往返、TOTP RFC 向量、SMTP 假服务发信、后缀白名单、管理员建号绕过、验证码限流与自动封禁、管理员封禁 IP 下登录/解封、TOTP/邮箱 2FA、设备信任与移除、浏览器界面注册/登录/uc/console 流程"
  },

  "oidc_reserved": {
    "provider_repo": "https://github.com/iLay1678/halo-plugin-oidc-server",
    "role": "本站作为标准 OIDC 客户端（第三方应用），使用 Halo 账户登录",
    "config_key": "api/config.php → oidc（可用 api/config.local.php 覆盖）",
    "fields": {
      "enabled": "默认 false",
      "issuer": "Halo 外部地址 + /oidc，例 https://halo.example.com/oidc",
      "client_id": "Halo OIDC 应用 Client ID",
      "client_secret": "confidential 客户端密钥（仅服务端保存）",
      "redirect_uri": "留空自动为 {base_url}/api/oidc/callback.php；需与 Halo 登记逐字一致",
      "scopes": ["openid", "profile", "email"],
      "auto_create": "默认 true：首次登录自动创建本站用户",
      "link_by_email": "默认 false：不按邮箱绑定已有本地账号"
    },
    "identity_link": "gc_user_identities(provider='oidc', issuer, sub) 唯一；不按用户名/邮箱识别身份",
    "oidc_user": "password_hash 为空（只能 OIDC 登录）；display_name 取 Halo 名称/用户名；email 仅在 email_verified=true 且未占用时写入",
    "files": ["api/lib/oidc.php", "api/oidc/login.php", "api/oidc/callback.php", "api/auth/providers.php", "api/sql/schema.*.sql（含 gc_user_identities）"],
    "docs": "api/README.md 第 6 节（启用步骤 / 排错）"
  }
}
```
