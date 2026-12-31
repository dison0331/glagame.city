# 雾港·纸月 — Galgame 收录展示站（主站 V1）

> Mistport & Paper Moon — a city of visual novels

依据 `docs/main-index.md` 搭建的主站 V1 前端框架。纯静态站点，**HTML 与 CSS 分离**，通过 JSON 提供数据，JavaScript 负责自适应菜单与热门游戏交互。

## 目录结构

```
/
├── index.html              # 主页面（结构语义化，无内联样式）
├── 404.html                # 自定义 404 页面（配合 Nginx error_page 404 /404.html）
├── about/index.html        # 关于页（/about）
├── bbc/index.html          # 论坛页（/bbc）
├── hot/index.html          # 热门游戏 / 全部游戏列表页（/hot，读取 data/all.json，支持 ?q= 搜索）
├── login/index.html        # 登录页（/login）
├── register/index.html     # 注册页（/register）
├── uc/index.html           # 用户后台（/uc）
├── console/index.html      # 管理后台（/console，Halo 风格后台）
├── VERSION                 # 版本号（三段式 MAJOR.MINOR.PATCH）
├── README.md               # 本文件
├── CHANGELOG.md            # 更新日志
├── CONTRIBUTORS.md         # 贡献者名单与贡献指南
├── ooi.md                  # 无后端能力清单（待后端接口的功能、前端现状与建议契约）
├── .github/ISSUE_TEMPLATE/ # GitHub Issue 模板（Bug 报告 / 功能建议 / 游戏数据纠错 / 安全漏洞 / 文档问题 / 使用咨询）
├── run.py                  # 本地开发助手（跨平台菜单 + 命令行参数 -N/-m：检查 PHP / 启动 PHP / 前端预览 / 查看与终止服务）
├── api/                    # PHP 7.4 后端（注册 / 登录 / 2FA / 风控 / 管理后台 / OIDC 预留）
│   ├── README.md           # 后端部署、接口、安全配置与 OIDC 接入说明
│   ├── config.php          # 数据库 / 会话 / OIDC 配置（可用 config.local.php 覆盖）
│   ├── auth/               # register / login / logout / me / profile / password / providers / email_code / two_factor / two_factor_login / devices / public-config
│   ├── admin/              # users / user / user_create / stats / settings / risk / smtp_test
│   ├── oidc/               # login.php（发起授权）/ callback.php（回调）
│   ├── lib/                # bootstrap / db / auth / admin / settings / toml / risk / mailer / email_code / totp / device / oidc
│   ├── sql/                # schema.mysql.sql / schema.sqlite.sql
│   ├── tools/set_role.php  # 命令行设置管理员角色
│   └── storage/            # SQLite 数据文件、settings.toml 运行期配置与 OIDC 缓存（已禁止公网访问，已 gitignore）
├── assets/
│   ├── css/
│   │   ├── style.css       # 结构样式（布局/尺寸/动效/排版，< 768px 断点）
│   │   ├── theme-dark.css  # 暗色主题变量（兼 :root 兜底）
│   │   ├── theme-light.css # 亮色主题变量（暖米黄底 + 蓝紫主色）
│   │   ├── uc.css          # 用户后台 /uc 页面级样式（左侧栏 + 顶栏 + 标签页 + 弹窗）
│   │   └── console.css     # 管理后台 /console 页面级样式（侧栏 + 统计 + 表格 + 弹窗）
│   ├── js/
│   │   ├── config.js       # 站点配置（标题/副标题/背景/数据地址）
│   │   ├── menu.js         # 自适应菜单 + 滚动收起/滑出
│   │   ├── hotgames.js     # 热门游戏渲染 + 卡片放大
│   │   ├── game-list.js    # 全部游戏列表（/hot）：读 all.json、搜索 ?q=、卡片弹窗
│   │   ├── site-search.js  # 站内搜索适配层（本地 data/all.json；config.searchEndpoint 预留切换后端搜索）
│   │   ├── a11y.js         # 无障碍辅助（弹窗焦点管理 / Tab 焦点循环 / 关闭回焦）
│   │   ├── auth.js         # 登录态（服务端会话 + 缓存）与页面守卫（Auth.requireLogin / login / register / logout）
│   │   ├── theme.js        # 主题切换（亮/暗/系统）
│   │   ├── main.js         # 入口：注入站点信息、背景轮换、初始化模块
│   │   ├── uc.js           # 用户后台 /uc 交互（标签页/抽屉/主题/编辑弹窗/表单校验）
│   │   └── console.js      # 管理后台 /console 交互（视图路由/游戏与热门管理/弹窗/主题）
│   └── img/
│       └── placeholder.svg # 封面占位图
├── data/
│   ├── hot.json            # 热门游戏数据
│   └── all.json            # 全部游戏数据
├── docs/                   # 需求文档（main-index.md / idea.md / developpage.md）
├── demo/                   # 本地开发辅助与说明
│   ├── serve.py            # 静态预览服务器（Python 3.12，自动热重载，不执行 PHP）
│   ├── check-php/          # PHP 环境检测脚本（check-php.ps1 / check-php.bat / check-php.sh）
│   ├── run/                # run.py 运行状态与日志（srv-<pid>.json、logs/，已 gitignore）
│   ├── php-install.md      # PHP 安装与运行指南
│   └── demo-user.md        # 用户账号与登录策略说明
└── jjwd/                   # 交接文档
    ├── jq.md               # 机器交接版（结构化 JSON，供后续 AI/程序读取）
    └── rh.md               # 人话交接版（自然语言说明）
```

> 协作与安全相关文件：根目录 `agent_join_speak_rules.md` 为多 Agent 协作规则、`danger_bug.md` 为安全漏洞清单（已知未修复）、`agent/` 为多 agent 协作档案（共享日志 `agent/log.md` 等）。接手 / 接入前请先读 `agent_join_speak_rules.md`。

## 本地预览

> 由于页面通过 `fetch` 读取 JSON，**请用 HTTP 服务访问，不要直接双击打开 `index.html`**（`file://` 下 fetch 会被浏览器拦截）。

```bash
# 方式一：交互式开发助手（推荐：自动识别 Windows / Linux / macOS）
python run.py              

# 方式二：PHP 内置服务器（注册/登录等后端接口需要 PHP 7.4+）
php -S 127.0.0.1:8000

# 方式三：仅预览静态页面（不执行 PHP，注册/登录会提示无法连接认证服务）
python demo/serve.py       # 默认 http://127.0.0.1:8000，带自动热重载

# 方式四：Python 标准库（无热重载）
python -m http.server 8000
```
**python 建议使用虚拟环境**

浏览器打开 <http://127.0.0.1:8000/> 即可。

**开发助手 `run.py`**：启动的服务在后台运行，PID 记录与日志位于 `demo/run/`（已由 `demo/.gitignore` 忽略）。菜单与命令行参数的完整说明见下方 [本地开发助手 run.py](#本地开发助手-runpy)。

**自动热重载**：使用 `demo/serve.py` 时，修改 `html/css/js/json` 或图片等文件并保存后，浏览器会自动刷新，无需手动 F5。关闭热重载：`python demo/serve.py --no-reload`；换端口：`python demo/serve.py 8080`。

**PHP 内置服务器**：`php -S` **不读取 `.htaccess`**，不会自动拒绝 `/api/storage/` 访问，仅限本机开发使用，切勿用于公网。生产部署需在 Web 服务器层拒绝 `/api/storage/`：Apache 已随附 `api/storage/.htaccess`（`Require all denied`）；Nginx 需手动添加 `location ^~ /api/storage/ { deny all; }`。

**php 7.4+**：主站前端无需 PHP，但注册/登录等后端接口需要 PHP 7.4+（`api/` 目录必须可被 PHP 执行）。

**php 安装与检测**：[php 安装与运行指南](demo/php-install.md)；环境检测脚本见 `demo/check-php/`（Windows 双击 `check-php.bat`，Linux/macOS 运行 `bash demo/check-php/check-php.sh`，或直接用 `python run.py` 菜单 1）。

## 本地开发助手 run.py

`run.py` 是跨平台（Windows / Linux / macOS）的本地开发助手，仅依赖 Python 标准库（Python 3.8+），以交互菜单为主，也可用命令行参数直接执行指定操作。

### 交互菜单

不带参数运行 `python run.py` 进入菜单：

| 编号 | 功能 |
|------|------|
| 1 | 检查 PHP 环境（调用 `demo/check-php/` 下对应平台脚本） |
| 2 | 启动 PHP 服务端（`php -S`，含 `/api/` 后端；默认端口 8000，可自定义） |
| 3 | 启动前端预览（`demo/serve.py`，仅静态预览 + 热重载，不执行 PHP；默认端口 8000，可自定义） |
| 4 | 查看运行中的服务端（含手动启动的 `php -S` / `serve.py`） |
| 5 | 终止所有运行中的服务端 |
| 6 | 按 PID 停止指定服务端 |
| 0 | 退出 |

连续操作：每个操作完成后可直接输入下一个操作编号继续（无需先回车回菜单），直接回车则返回菜单。为避免误触：

- 输入“下一个操作”编号后，会先说明该编号将执行的内容，并以 `[Y/n]`（默认执行）确认；
- “下一个操作”输入框**不接受 0**（如需退出，请先回车回菜单再选 0）；
- 菜单 5 / 6 的终止操作另有 `[y/N]`（默认不执行）二次确认。

### 命令行参数

| 命令 | 行为 |
|------|------|
| `python run.py` | 进入交互菜单 |
| `python run.py -1 -4` | 按顺序直接执行操作 1、4，执行完退出 |
| `python run.py -1 -4 -m` | 按顺序执行 1、4 后再进入交互菜单 |
| `python run.py -m` | 直接进入交互菜单 |
| `python run.py -h` / `--help` | 显示用法 |

- `-N`（也可写作 `N`）：指定操作编号（1–6，`0` 表示到此结束），可多个、按出现顺序执行。
- `-m` / `--menu`：执行完指定操作后仍进入菜单（不加则执行完直接退出）。
- 非法或越界编号会打印用法并以退出码 `2` 结束。
- 注意：`-2` / `-3` 启动服务时仍会交互询问端口，`-5` / `-6` 仍有终止确认（这些需要输入或确认）。

### 运行状态与平台差异

启动的服务在后台运行，PID 记录与日志位于 `demo/run/`（`srv-<pid>.json` 与 `logs/`，已被 `demo/.gitignore` 忽略）。
菜单 4 / 5 / 6 通过“状态文件 + 进程扫描”双重识别，可管理由本助手或其他方式启动的开发服务。
Windows 用 `taskkill /T /F` 与无窗口方式运行，Linux / macOS 用进程组信号（`SIGTERM → SIGKILL`）终止。

## 注册 / 登录后端

- 后端位于 `api/`（PHP 7.4 + PDO，默认 SQLite 开箱即用，生产可切 MySQL），详见 `api/README.md`。
- 登录账号支持 **邮箱 / 用户名 / UUID**（均不区分大小写）；用户名、邮箱唯一，**昵称允许重复**。
- 注册 / 登录页已接入真实接口，登录态为 PHP 会话（Cookie `gc_session`，HttpOnly + SameSite=Lax）。
- `/uc` 读取真实用户资料，支持修改显示名称 / 描述 / 密码；支持「身份认证」配置 2FA（TOTP / 邮箱验证码）与「登录设备」查看 / 移除登录设备；改绑邮箱接口仍待接入。
- 管理员：先注册账号，再执行 `php api/tools/set_role.php <邮箱|用户名|UUID> super_admin` 后即可进入 `/console`。
- 管理后台用户管理已接入后端：`/console` 总览显示真实注册用户数，用户管理支持搜索 / 筛选 / 分页、角色调整、启用 / 禁用、新增用户（管理员创建可绕过邮箱后缀白名单）；后端保护：不能降级或禁用当前登录账号，系统至少保留一个可用管理员。
- **游戏 / 热门持久化**：`/console` 游戏管理与热门推荐通过 `/api/admin/games.php`、`/api/admin/hot.php` 直接写入 `data/all.json` 与 `data/hot.json`；写入前自动备份到 `api/storage/backups/`（保留最近 20 组），使用文件锁与临时文件原子替换；需 PHP 对 `data/` 与 `api/storage/` 有写权限。
- **邮箱后缀白名单**：普通注册仅允许后台配置的邮箱后缀（默认 `gmail.com`、`qq.com`、`163.com`、`126.com`），可在 `/console` 站点设置增删。
- **SMTP 与邮箱验证码**：后台可配置 SMTP 并发送测试邮件；开启后注册需邮箱验证码；按 IP 限制验证码申请次数（默认 10 分钟 10 次），超限自动临时封禁该 IP 30 分钟并写入风控日志。
- **2FA 与登录设备**：支持 TOTP 随机码 / 邮箱验证码二次验证；通过二次验证的受信任设备下次登录免验证，在「登录设备」中移除后需重新验证并强制下线。
- **风控**：`/console` 新增风控面板，支持 IP 永久 / 临时黑名单添加与移除、风控事件日志查看；运行期配置保存于 `api/storage/settings.toml`（PHP 7.4 自定义 TOML 读写）。
- **OIDC 预留**：已内置 `halo-plugin-oidc-server` 的 OIDC 客户端（授权码 + PKCE + JWKS 验签），在 `api/config.local.php` 的 `oidc` 中开启并填写凭据后，登录页会出现「使用 Halo 账号登录」。
- 生产部署：站点根目录可直接托管静态文件，但主机需支持 PHP 7.4+（宝塔 / 虚拟主机 PHP）；Nginx 需拒绝 `/api/storage/` 访问。
- 前端与认证后端已接轨：已登录访问 `/login`、`/register` 自动按角色 / `redirect` 跳转，登录 ↔ 注册互链保留 `redirect`；退出登录失败不会误跳；会话过期（401）统一跳登录；`/uc` 的「管理中心」仅管理员显示；`/console` 不再展示演示用户与写死统计。
- **仍没有后端接口的功能**（改绑邮箱、消息中心、通知配置、头像/背景、待审评论统计与评论审核、论坛等）统一登记在 [ooi.md](ooi.md)，前端不伪造数据；`/console` 用户管理、注册用户统计、游戏/热门持久化、站点设置与风控已完成接入；纯前端待办（`/about`、`/bbc`、主题收敛、2FA 前端细节等）见 [ooi.md](ooi.md) 第四节。



## 如何新增/修改游戏

编辑 `data/hot.json`（热门）或 `data/all.json`（全部），每条记录字段：

| 字段   | 类型        | 说明       |
|--------|-------------|------------|
| name   | string      | 游戏名称   |
| img    | string(URL) | 封面图片   |
| author | string      | 作者       |
| desc   | string      | 简介       |
| link   | string(URL) | 跳转链接   |

## 版本规范

统一三段式 `主版本号.次版本号.修订号`（MAJOR.MINOR.PATCH，如 `0.2.0`）。
发布时需同步更新：`VERSION` 文件、`CHANGELOG.md`、页面「关于/版本」展示、Git 标签与安装包名。

## 部署说明

- 主站前端为静态资源，可直接托管于站点根目录；**注册/登录需要 PHP 7.4+ 运行环境**（`api/` 目录必须可被 PHP 执行）。
- 数据库默认 SQLite（`api/storage/users.sqlite`，自动建表）；生产建议在 `api/config.local.php` 中切换为 MySQL，并导入 `api/sql/schema.mysql.sql`。
- 部署站（`p.galgame.city`）为 PHP 7.4 项目，详见 `docs/developpage.md`，后续单独搭建。
- 统一登录继承主站点；主站导航使用站内路由（关于 `/about`、论坛 `/bbc`）。

## 交接

后续开发或 AI 接手请先阅读：`jjwd/rh.md`（人话版）与 `jjwd/jq.md`（机器版）；后端与 OIDC 细节见 `api/README.md`。多 Agent 协作规则见 `agent_join_speak_rules.md`、安全漏洞清单见 `danger_bug.md`、协作现状与各 agent 档案见 `agent/`。
