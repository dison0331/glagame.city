# 人话交接版（RH / Human Handoff）

> 写给**后续接手的人**（或让 AI 快速读懂上下文）。看这一份就够开工，无需先读代码。
> 想看结构化、给机器读的版本，请看同目录 `jq.md`。需求原文在 `docs/main-index.md`。

---

## 一、这是什么

这是 **「雾港·纸月」GalGame 收录展示网站** 的 **主站 V1 前端框架**。

- 目的：一个把 Galgame 收录、展示出来的网站主站首页。
- 依据：完全按 `docs/main-index.md` 的需求搭的骨架。
- 形态：**纯静态站点**——HTML + CSS + 原生 JS + JSON 数据，**没有框架、没有构建步骤、没有依赖**。解压/克隆下来就能跑（但要通过 HTTP 访问，见下文）。
- 站点体系（一个主站 + 一个独立部署站）：
  - 主站 `galgame.city` —— 就是本项目（论坛 `/bbc`、关于 `/about` 是主站的站内页面）；
  - 部署站 `p.galgame.city` —— 用 PHP 7.4 的 GalGame 部署站（托管用户免费部署的静态 HTML 作品），将来单独搭。

---

## 二、30 秒跑起来

因为页面要用 `fetch` 读 JSON，**直接双击 `index.html` 会失败**（浏览器安全策略拦截 `file://` 的跨文件读取）。必须起一个本地服务器：

```bash
python run.py              # 推荐：跨平台开发助手（Windows / Linux / macOS）
                           # 菜单：1 检查 PHP 环境 / 2 启动 PHP 服务端（含后端 API）/ 3 前端预览（无后端）
                           #       4 查看运行中的服务端 / 5 终止所有服务端 / 6 按 PID 停止指定服务端
                           #       2、3 可自定义端口，默认 8000

# 或直接静态预览（不执行 PHP）
python demo/serve.py       # 默认 http://127.0.0.1:8000（带自动热重载）
# 或
python -m http.server 8000  # 无热重载
```

然后浏览器打开 <http://127.0.0.1:8000/>。想要别的端口：`python demo/serve.py 8080`（或 `run.py` 菜单 2/3 启动时输入）。修改文件保存后浏览器会自动刷新（自动热重载），不想用时加 `--no-reload`。

> `run.py` 启动的服务在后台运行，PID 记录与日志位于 `demo/run/`（已由 `demo/.gitignore` 忽略）；菜单 4 可查看本助手启动的以及手动启动的 `php -S` / `serve.py`，菜单 5 统一终止，菜单 6 可按 PID 单独停止。

判断成功的标志：主板块有标题和「开始探索」按钮；往下滚能看到「热门游戏」的 6 个卡片；点卡片会放大弹出详情，右上角 X 或按 ESC 关闭；把窗口缩到 768px 以下，右上角出现「☰」伸缩按钮。

---

## 三、目录里都是啥（逐个文件说明）

```
index.html                    页面结构（骨架，样式全靠外部 CSS）
404.html                      自定义 404 页面（配合 Nginx error_page 404 /404.html）
about/index.html              关于页（/about）
bbc/index.html                论坛页（/bbc）
hot/index.html                全部游戏列表页（/hot，读取 data/all.json，支持 ?q= 搜索与弹窗）
login/index.html              登录页（/login）
register/index.html           注册页（/register）
uc/index.html                 用户后台（/uc，Halo 风格个人中心）
console/index.html            管理后台（/console，Halo 风格后台）
VERSION                       版本号（当前 0.2.0）
README.md                     使用说明（给人看的简版）
CHANGELOG.md                  更新日志
ooi.md                        无后端能力清单（前端已有、后端未提供的功能登记）
api/                          PHP 7.4 后端（注册 / 登录 / 会话 / 2FA / 登录设备 / 风控 / 管理员接口 / OIDC 预留）
agent/                        多 agent 协作档案（log.md / workbuddy.md / plan.md / review.md 等）
run.py                        本地开发助手（跨平台菜单：1 检查 PHP / 2 PHP 服务端 / 3 前端预览 / 4 查看服务 / 5 终止全部 / 6 按 PID 停止）
demo/
  run/                        run.py 运行状态与日志（srv-<pid>.json、logs/，已 gitignore）
  serve.py                    本地预览服务器（Python 3.12，带自动热重载，不执行 PHP）
  check-php/                  PHP 环境检测脚本（check-php.ps1 / check-php.bat / check-php.sh）
  php-install.md              PHP 安装与运行指南
  demo-user.md                用户账号与登录策略说明
assets/
  css/style.css               结构样式（布局/尺寸/动效/排版，含 768px 断点）
  css/theme-dark.css          暗色主题变量（兼 :root 兜底）
  css/theme-light.css         亮色主题变量（暖米黄底 + 蓝紫主色）
  css/uc.css                  用户后台 /uc 页面级样式（左侧栏 + 顶栏 + 标签页 + 弹窗）
  css/console.css             管理后台 /console 页面级样式（侧栏 + 统计 + 表格 + 弹窗）
  js/config.js                站点配置（改标题/背景/数据地址都在这里）
  js/menu.js                  顶部菜单：自适应折叠 + 滚动收起/滑出
  js/hotgames.js              热门游戏：读 JSON、渲染卡片、点击放大
  js/game-list.js             全部游戏列表（/hot）：读 all.json、搜索 ?q=、卡片弹窗（经 window.SiteSearch）
  js/site-search.js           站内搜索适配层（本地 data/all.json；config.searchEndpoint 填后端地址可切后端搜索）
  js/a11y.js                  无障碍辅助（弹窗焦点管理 / Tab 焦点循环 / 关闭回焦）
  js/auth.js                  登录态与页面守卫（PHP 服务端会话 + 首屏缓存；Auth.login / logout / ready / updateProfile / changePassword / homeFor / redirectTarget / handleUnauthorized / requireLogin / requireAdmin / safeRedirect）
  js/theme.js                 主题切换（亮 / 暗 / 系统）
  js/main.js                  入口：设置标题、背景轮换、启动上面两个模块
  js/uc.js                    用户后台 /uc 交互（视图/标签页/抽屉/主题/编辑弹窗/2FA/登录设备/消息中心/表单校验）
  js/console.js               管理后台 /console 交互（视图路由/游戏与热门持久化/用户管理/站点设置/风控/弹窗/主题）
  img/placeholder.svg         封面占位图（还没有真实封面时用它）
data/
  hot.json                    热门游戏数据（首页展示的就是它）
  all.json                    全部游戏数据（/hot 全部游戏列表页与站内搜索使用）
docs/                         需求文档（main-index.md 等，只读参考）
jjwd/                         交接文档（就是本目录）
  rh.md                       人话交接（本文件）
  jq.md                       机器交接（结构化 JSON）
```

> 协作与安全文件（2026-12-27 新增）：根目录 `agent_join_speak_rules.md`（多 Agent 协作规则）、`danger_bug.md`（安全漏洞清单，已知未修复）；`agent/` 为协作档案目录（`log.md` 共享日志、各 agent `[名字].md` 档案、`plan.md` / `review.md` / `out.md`）。

### 每个 JS 文件干什么（大白话）

- **config.js**：一个全局配置对象 `window.SITE_CONFIG`。想改站点标题、副标题、背景图、数据文件路径，改这里就够了，不用动别的地方。`heroBackgrounds` 现在是空数组，所以主板块用内置渐变色；往里面填图片 URL，就会每次刷新随机换一张图。
- **menu.js**：管导航栏。窄屏（<768px）时把右侧菜单收进「☰」按钮，点开/点关；页面**向下滚**菜单自动往上收起，**往回滚一点**又滑出来；手机上点菜单外部会关闭。
- **hotgames.js**：去读 `data/hot.json`，把每一条渲染成一张卡片（封面 + 名称 + 作者）；点卡片弹出大图详情（简介 + 跳转按钮），X / 背景 / ESC 都能关。图片加载失败会自动显示名称首字的占位。
- **main.js**：总调度。页面一加载就把 `config.js` 里的标题写进页面、随机换背景，然后依次启动 `menu.js` 和 `hotgames.js`。

脚本在 `index.html` 底部、都带 `defer`，按 config → menu → hotgames → main 的顺序执行，保证执行时页面元素已经存在。

---

## 四、怎么加游戏 / 改游戏

打开 `data/hot.json`（首页热门）或 `data/all.json`（全部），照着现有的格式加一条就行，字段就五个：

| 字段 | 含义 | 举例 |
|------|------|------|
| `name` | 游戏名称 | `"雾港夜航"` |
| `img` | 封面图片地址 | `"assets/img/placeholder.svg"` 或外链 |
| `author` | 作者 | `"纸月社"` |
| `desc` | 简介 | 一段文字 |
| `link` | 跳转链接 | `"https://..."` |

加完保存，刷新页面即可看到。没有封面图就先写 `assets/img/placeholder.svg` 当占位。

---

## 五、几个必须知道的约定（别踩坑）

1. **HTML 和 CSS 必须分离**：主题样式写进 `assets/css/style.css`，不要往 HTML 里塞内联 `style`。
2. **断点是 768px**：`<768` 走手机逻辑，`>=768` 走桌面逻辑。CSS 和 JS 里的数字必须对齐（JS 用 `config.navBreakpoint`）。
3. **数据字段固定五个**：`name / img / author / desc / link`，都是字符串。别的模块将来也按这个契约读数据。
4. **导航链接别乱改**：论坛=`/bbc`，关于=`/about`（主站站内路由，不走 bbc.galgame.city / blog.yousb.top 等外部域名）。
5. **必须用服务器访问**：不要双击 `index.html`，否则热门游戏会显示「加载失败」提示——那是正常现象，不是 bug。
6. **保持零依赖**：目前刻意不用任何框架和构建工具，方便部署到宝塔/静态空间。要升级请集体决策。

---

## 六、版本号规矩

版本号统一 **三段式**（语义化版本）`主版本号.次版本号.修订号`（MAJOR.MINOR.PATCH），例如 `0.1.0`。

发布新版本时，下面这些地方要**一起改，保证一致**：

- `VERSION` 文件；
- `CHANGELOG.md`；
- `assets/js/config.js` 里的 `version`；
- 页面上的版本展示（如果放了 `id="siteVersion"` 的元素，会自动显示 `V` + 版本号）；
- Git 发布标签、安装包文件名。

---

## 七、还没做完 / 下一步可以干啥（TODO）

> 2026-12-27 以代码为准复核：旧版「登录态写死、个人中心未做」等条目已完成（`auth.js` 自动渲染 `#account`；`/uc`、`/console` 已与认证后端接轨）。

- **无后端接口的能力**（详见根目录 `ooi.md`）：改绑电子邮箱、消息中心数据、通知配置、OIDC 身份绑定、头像 / 个人中心背景、待审评论统计与评论审核、论坛 `/bbc`、文章 / 收藏和点赞。
- **纯前端待办**：`/about` 关于页、`/bbc` 论坛页仍为「建设中」占位（`/hot`、全站导航搜索、`404.html`、无障碍优化已完成 2026-12-28）；主题逻辑在 `theme.js`、`uc.js`、`console.js` 三处重复；DB-09 剩余两点前端细节。游戏/热门持久化已于 2026-12-30 接入真实接口（见第十六节）。
- **真实封面**：把 `placeholder.svg` 换成真图，或把 JSON 里的 `img` 指向真实图片。
- **部署站**：`p.galgame.city`（PHP 7.4 部署站）是独立项目，见 `docs/developpage.md`，单独搭。
- **评论选型**：评论功能用自建 PHP 实现（不采用 Giscus）。
- **0.2.0 回归待补**：SMTP 发信、邮箱验证码、TOTP / 邮箱 2FA、登录设备移除、风控封禁 / 解封尚未完整端到端实测。

---

## 八、主题 / 样式架构（2026-12-22 重构）

**亮色与暗色已拆成两个独立文件，各管一主题（都只写 CSS 变量，结构在 style.css）**：

- `assets/css/style.css` —— **只放结构**：布局、尺寸、动效、排版。颜色一律用 `var(--xxx)`，不含任何主题色。
- `assets/css/theme-dark.css` —— **暗色主题**，并作为 `:root` 全局兜底变量。单一蓝色相（`--accent:#8fd3ff`）。
- `assets/css/theme-light.css` —— **亮色主题**。暖米黄底 `--bg:#f4ead3`（加深，更明显）+ 蓝紫主色 `--accent:#6a5cf0`（色相≈250，对齐博客亮色配置）。

页面 `<head>` 依次引入这三个文件（顺序：style → theme-dark → theme-light）。`theme.js` 会给 `<html>` 写 `data-theme="light|dark"`，两个主题文件用 `html[data-theme="..."]` 选择器生效。

视觉要点（用户认可的方向）：
- **暖米黄底（加深）**：用户嫌 `#f7f4ec` 太淡，改用 `#f4ead3` 更明显的暖米黄。
- **玻璃胶囊导航**：`backdrop-filter: blur(24px) saturate(180%)` + 半透明白→极淡蓝紫渐变 + 顶部高光内描边（`inset 0 1px 0 rgba(255,255,255,.95)`）。
- **单一色相（蓝紫）**：主题色 `--accent:#6a5cf0`（色相≈250，对齐博客）；禁止多色相渐变叠加（曾发灰发绿被否）。
- **hero 背景由 main.js 按主题控制**：`applyHeroBackground()` 在亮色下清空内联背景（交回 CSS 米黄），暗色下才随机深色渐变——这是「亮色和暗色一样」老 bug 的根因，已修。
- 占位封面在亮色下 `filter: invert(1) hue-rotate(180deg)` 反相为浅调。

## 九、给 AI 接手时的阅读顺序建议

1. 先看 `README.md`（快速了解）；
2. 再看本文件 `jjwd/rh.md`（人话全貌）；
3. 需要结构化细节时看 `jjwd/jq.md`（字段/模块/事件的机器版清单）；
4. 要改需求以 `docs/main-index.md` 为准；`docs/idea.md` 是更宏观的构想，`docs/developpage.md` 是部署站需求。
5. **Agent 接入 / 协作**：先读 `agent_join_speak_rules.md`（协作规则）与 `agent/log.md`（协作现状）；改动认证 / 安全相关代码前先查 `danger_bug.md`（已知未修复漏洞清单）。

改动完成后自检：`python run.py` 菜单 2（或 `php -S 127.0.0.1:8000`）启动，浏览器看控制台无报错 → 热门游戏正常渲染 → 缩放窗口测断点 → 上下滚动测菜单动效 → 点卡片测弹窗开关；纯静态预览用 `python demo/serve.py`。

---

## 十、边界与注意

- 项目现为「**静态前端页面 + PHP 7.4 后端（`api/`）**」：前端仍保持零框架零构建；注册 / 登录 / 个人中心 / 管理后台等能力需要 PHP 环境运行（`php -S` 或 `run.py` 菜单 2），`python demo/serve.py` 仅预览静态页面、不执行 PHP。
- `docs/` 是需求来源，一般不要改；除非需求本身变了，再同步更新需求文档、`README.md`、`jq.md`。
- 代码是 ES5 兼容写的原生 JS，用到了 `fetch / classList / dataset / closest / requestAnimationFrame`，**不支持 IE**，现代浏览器都正常。
- 目前版本：**0.2.0**（2026-12-26：用户模块补齐 —— SMTP / 邮箱验证码 / 2FA / 登录设备 / 风控 / 管理后台用户管理；2026-12-30 追加：游戏 / 热门持久化接口）。

---

## 十一、/uc 用户后台（2026-12-22 按截图改版）

> 页面文件：`uc/index.html` + `assets/css/uc.css` + `assets/js/uc.js`，仅 uc 页引入页面级 CSS/JS，其余页面不受影响。

### 布局（对齐 Halo 后台「我的」截图）

- **左侧栏**（208px，毛玻璃）：
  - 品牌字标「雾港·纸月」（使用本站名称，不照搬 Halo 字样）；
  - 导航：「我的」→「消息」（消息中心，切换主区视图）→ 分组标题「内容」→「文章」「收藏和点赞」；
  - 底部用户菜单（桌面端默认展开，对齐截图）：用户卡片（头像 / 显示名称 / @用户名 / 角色徽章）+ 管理中心（跳 `/console`，**仅超级管理员显示**）+ 外观（三态主题切换：跟随系统 / 亮色 / 暗色）+ 主题设置 + 退出登录（调用 `/api/auth/logout.php`，成功或会话已失效才跳 `/login`）；
  - 底部用户条：头像 / 名称 / 角色 / 上下箭头 / 折叠图标，点击可展开或收起用户菜单。
- **右侧主区**：
  - 顶栏：头像、显示名称、`@用户名`、右侧「编辑」按钮；下方为内容区；
  - 标签页（4 个）：详情、通知配置、身份认证、登录设备；
  - **详情**：信息表 7 行 —— 显示名称 / 用户名 / UUID / 电子邮箱（已验证时显示绿色图标）/ 角色 / 描述 / 注册时间（均为真实用户数据）；
  - **身份认证**：真实接口 `/api/auth/two_factor.php` —— 启用 TOTP 随机码（先校验当前登录密码，密钥 / `otpauth://` 确认）、切换邮箱验证码 2FA、关闭（均需当前登录密码，详见第十五节第 3 小节）；
  - **登录设备**：真实接口 `/api/auth/devices.php` —— 设备列表（当前 / 在线 / 受信任徽章、IP、最近活动等）与移除设备（详见第十五节第 4 小节）；
  - **通知配置**：仍为空态占位卡片「暂无通知配置」（后端暂无通知接口，见 `ooi.md`）；
  - 页脚：`Powered by 雾港·纸月`。

### 登录守卫（2026-12-24 已接入 PHP 会话，详见第十三节）

- `/uc` 为受保护页面：`uc/index.html` 在 `<head>` 同步加载 `assets/js/auth.js` 并调用 `Auth.requireLogin()`；守卫为异步：先给 `<html>` 加 `.auth-pending` 隐藏页面，再请求 `/api/auth/me.php` 校验服务端会话，未登录跳 `/login?redirect=<当前路径+查询串>`。
- 登录页 `/login`：调用 `Auth.login(account, password)`（POST `/api/auth/login.php`，账号支持邮箱 / 用户名 / UUID）；成功后按 `Auth.redirectTarget(Auth.homeFor(user))` 跳转（优先 `?redirect=`，经 `Auth.safeRedirect()` 站内白名单校验，默认按角色 `/console/` 或 `/uc/`）；已登录访问 `/login`、`/register` 会自动跳转；登录 ↔ 注册互链保留 `?redirect=`。
- 退出登录：`Auth.logout()` 先请求 `POST /api/auth/logout.php`，成功（或收到 401 表示会话本已失效）才清除本地缓存并返回 true 再跳 `/login`；网络/服务端其他失败时保留登录态、提示「退出失败，请稍后重试」且不误跳。
- `/uc` 修改资料 / 修改密码收到 401（会话过期）时，`Auth.handleUnauthorized()` 会清缓存并跳转 `/login?redirect=当前地址`，不再只显示行内错误。
- `localStorage['site-auth']` 现仅作首屏渲染缓存，**不作为鉴权依据**（真实登录态以 PHP 会话为准）。

### 消息中心（点击侧边栏「消息」进入，对齐 Halo 消息页）

- 顶部标题「消息」；下方 `未读 N` / `已读 N` 分段切换，**默认查看未读**（初始 未读 0 / 已读 0）。
- 左右分栏卡片：
  - 左列：工具栏（标记选中为已读 / 全部标为已读 / 删除选中）+ 消息列表（标题单行省略、摘要单行省略、时间；悬停显示红色「删除」；当前项左侧强调色竖条 + 浅色底）；
  - 右列：消息详情（主题、发件人、加粗标题、正文、外链）；
  - 切换未读 / 已读、点击切换消息、删除消息（行内删除或工具栏删除）、标为已读后计数与列表实时更新；空态显示「暂无消息 / 暂无未读消息 / 暂无已读消息 / 选择一条消息查看内容」；
  - 窄屏（< 768px）上下堆叠。
- URL 规范（视图级持久化）：消息页为 `/uc/?view=notifications`；「我的」为 `/uc/?view=profile&tab={当前标签}`（如 `/uc/?view=profile&tab=notify`）。直接访问 `/uc/` 会自动 `replaceState` 规范化为 `/uc/?view=profile&tab=detail`；刷新 / 前进后退都会停留在当前视图与标签。
- 说明：消息列表**不预置任何示例通知**（`uc.js` 中 `MSG_DATA` 为空数组），仅保留消息中心结构与交互；后续接入后端时按 `{ id, read, time, subject, sender, listTitle, excerpt, headline, lines, link }` 结构填充即可。
- **顶栏「编辑」下拉**（对齐 Halo 交互）：
  - 点击「编辑」弹出下拉菜单，两项：**修改资料**、**修改密码**；
  - **修改资料弹窗（编辑资料）**：左列分组「常规」，右列字段为 用户名（禁用）/ 显示名称 *（必填，≤50，**允许重复**）/ 电子邮箱（只读，内嵌「修改」按钮）/ 描述（≤2048）；底部「提交 (Ctrl + ↵)」「取消」；提交后调用 `/api/auth/profile.php`，成功后回写顶栏与详情表并轻提示「保存成功」；
  - **修改密码弹窗（密码修改）**：旧密码 * / 新密码 * / 确认密码 *，每个输入框右侧带小眼睛显隐切换；新密码规则对齐 Halo：5–257 位，仅允许字母、数字与 `!@#$%^&*.?`；底部「提交 (Ctrl + ↵)」「取消」；提交调用 `/api/auth/password.php` 校验旧密码并更新，成功后关闭弹窗并轻提示；
  - **修改电子邮箱弹窗**：新电子邮箱 *（打开时留空）/ 验证码 *（内嵌「发送验证码」）/ 验证密码 *（带显隐切换 + 提示「当前账号的登录密码」）；底部「验证」「关闭 (Esc)」；**改绑邮箱接口尚未提供**（SMTP / 邮箱验证码基础能力已用于注册与 2FA，见第十五节），发送验证码 / 提交仍提示暂未开放，不做假修改（见 `ooi.md`）；
  - 通用：ESC 关闭最上层弹窗，Ctrl + Enter 提交当前弹窗表单，点击遮罩 / 右上角 × 关闭；
  - 标签页与 Halo 一致把当前标签同步到 URL `?tab=`，支持刷新保持与前进/后退；
  - 说明：个人令牌、应用授权、通行密钥标签已按要求移除；剩余标签中「身份认证」「登录设备」已接入真实后端（见第十五节），「通知配置」仍为空态占位（Halo 中对应通知矩阵开关，当前无后端接口）。

### 交互与约定

- 主题切换与 `theme.js` 共用 localStorage key `site-theme`，外观三按钮与站点主题保持一致；选择「跟随系统」时会实时响应操作系统浅色/深色切换；
- 断点遵循项目规范 **768px**：`< 768px` 侧边栏变抽屉（汉堡按钮 + 遮罩 + ESC 关闭），并显示移动端顶栏；
- 所有颜色走主题变量，亮/暗自动适配；本轮为 `theme-light.css` / `theme-dark.css` 新增 `--success`（已验证 / 成功提示色）；
- 页面数据已接入真实后端用户（登录后由 `/api/auth/me.php` 填充）；资料保存、改密码均已真实落库；
- 「文章 / 收藏和点赞 / 主题设置」为占位入口，点击仅弹出轻提示，不跳转。

---

## 十二、/console 管理后台（2026-12-24）

> 页面文件：`console/index.html`、`assets/css/console.css`、`assets/js/console.js`（另复用 `assets/js/auth.js`、`assets/js/config.js`、`assets/js/theme.js`）。
> 视觉：布局学 Halo 后台（左侧分组栏 + 顶栏 + 内容区），配色与质感沿用站点主题变量（亮色米黄底 + 蓝紫强调 / 暗色 / 毛玻璃）。

### 登录与权限（已接入 PHP 会话）

- `/console` 在 `<head>` 同步加载 `auth.js` 并调用 `Auth.requireAdmin()`（异步校验 `/api/auth/me.php`）：
  - 未登录 → `/login?redirect=<当前地址>`；
  - 已登录但非超级管理员 → 回 `/uc/?view=profile&tab=detail`；
  - 仅 `role === 'super_admin'`（前端亦兼容 `admin`）可进入。
- 角色来自数据库 `gc_users.role`；管理员需先注册账号，再执行 `php api/tools/set_role.php <邮箱|用户名|UUID> super_admin`（不再使用「用户名 admin 自动为管理员」的旧演示规则）。
- 前端守卫仅改善体验，敏感操作由服务端会话与角色鉴权（详见第十三节）。

### 视图与路由

- 默认 `/console/?view=dashboard`；支持 `dashboard / games / hot / comments / users / risk / settings`。
- 地址自动规范化：`/console`、`/console/index.html` → `/console/`，缺省 `view` 补 `dashboard`；标签切换用 `pushState`，`popstate` 还原。
- 左侧栏：品牌「雾港·纸月 / 管理后台」；导航分组：总览、内容（游戏管理 / 热门推荐）、互动（评论审核 / 用户管理）、系统（风控 / 站点设置）；底部管理员卡片（显示 `Auth.ready()` 返回的当前登录用户显示名与 `@用户名`）、外观三态切换、返回主站、退出登录。

### 各视图功能

- **总览**：统计卡（全部游戏 / 热门推荐来自 `data/*.json`；**注册用户接入 `/api/admin/stats.php` 显示真实总数**，副标题 `gc_users 表`；待审评论仍显示「–」并标注「待评论接口」）、最近收录（最后 5 条，带热门标签）、快捷操作入口。
- **游戏管理**：
  - 数据通过 `GET/POST/PUT/DELETE /api/admin/games.php` 读取与持久化到 `data/all.json` 与 `data/hot.json`（不再使用 `localStorage['console-draft']`）；提供「导出 JSON」（弹窗查看并复制 all/hot）与「刷新数据」。
  - 搜索（名称/作者/简介）、筛选（全部/热门/未热门）、分页（每页 8 条）、行内热门开关、编辑/删除、表头全选、勾选后批量设为热门/取消热门/批量删除；所有变更实时保存到服务器。
  - 游戏字段严格保持五项字符串：`name / img / author / desc / link`；名称唯一；img 留空用 `assets/img/placeholder.svg`；link 仅允许 `http(s)://` 或站内路径，img 额外允许 `assets/...` 等安全相对路径。
  - 新增/编辑弹窗复用 `.field` 表单样式，图片实时预览，Ctrl+Enter 提交，Esc 关闭。
- **热门推荐**：按 `hot.json` 顺序列出热门游戏，支持上移/下移调整顺序、移除热门；通过 `PUT /api/admin/hot.php` 持久化；空态提示去游戏管理开启热门。
- **评论审核**：占位空态（待自建 PHP 后端接入）。
- **用户管理**：已接入真实接口（`GET /api/admin/users.php`、`POST /api/admin/user.php`）：表格展示用户（头像 + 显示名称 + `@用户名`）、邮箱 / UUID、角色、状态、注册时间、最近登录、操作；支持搜索（防抖）、筛选全部/管理员/普通用户/已禁用、每页 10 条分页与刷新；可设为管理员/取消管理员、禁用/启用（均二次确认）；当前登录账号显示「当前账号」不可操作；后端额外保护不能自降自禁、至少保留一个可用管理员；401 统一跳登录，其余错误 toast 提示。
- **站点设置**：上半区可编辑邮箱后缀白名单、SMTP 配置与测试发信、验证码频控 / 2FA / 风控策略（写入 `api/storage/settings.toml`）；下方仍只读展示 `window.SITE_CONFIG` 的站点标题、副标题、数据地址、版本号。
- **风控（0.2.0 新增）**：展示当前策略摘要、IP 永久/临时黑名单列表（支持添加与二次确认移除）、最近风控日志（验证码申请、频控超限、封禁拦截、登录失败、2FA 失败、设备移除等），管理员账号可在封禁 IP 下登录以解封。

### 约定与说明

- 窄屏 `< 768px` 侧边栏转抽屉（汉堡按钮 + 遮罩）；统计卡 2 列；`≤ 960px` 时表格隐藏作者/简介两列，保证热门开关与操作列可见；视口高度 `≤ 660px` 时压缩侧栏间距。
- 主题切换与全站共用 `localStorage['site-theme']`，支持系统实时跟随。
- 游戏增删改与热门顺序已通过接口直接写入 `data/*.json`（写锁 + 自动备份，见第十六节）；用户注册登录、个人资料、管理员用户管理与注册用户统计、站点安全设置、风控、游戏/热门持久化已接入真实 PHP 后端（见第十三/十四/十五/十六节）；**仍无后端接口的能力统一登记在仓库根目录 `ooi.md`**（评论与待审评论统计、改绑邮箱、消息、通知配置等），前端不伪造数据。

---

## 十三、注册 / 登录后端与 OIDC 预留（2026-12-24）

> 目录 `api/`，PHP 7.4 + PDO，无 Composer 依赖；完整说明见 `api/README.md`。

### 数据结构（SQL）

- `gc_users`：`id / uuid / username / email / password_hash / display_name / description / role / status / email_verified / last_login_at / created_at / updated_at`。
- `gc_user_identities`：`user_id / provider / issuer / subject / email / created_at / updated_at`，唯一约束 `(provider, issuer, subject)`（OIDC 预留）。
- 默认 SQLite：`api/storage/users.sqlite`（首次访问自动建表，已 gitignore + `.htaccess` 拒绝公网）；生产可在 `api/config.local.php` 切换 MySQL（建表脚本 `api/sql/schema.mysql.sql`）。
- 账号规则：**邮箱 / 用户名 / UUID 均可登录**（不区分大小写）；username、email 唯一；**display_name（昵称）允许重复**；密码 `password_hash()` 存储。

### 接口

| 接口 | 方法 | 说明 |
|------|------|------|
| `/api/auth/register.php` | POST | 注册 `{ username, email, password, password2?, nickname? }`，成功后自动登录 |
| `/api/auth/login.php` | POST | 登录 `{ account, password }`（account 可为邮箱/用户名/UUID） |
| `/api/auth/logout.php` | POST | 销毁会话 |
| `/api/auth/me.php` | GET | 当前用户（未登录 401；`?optional=1` 返回 200 + `user:null`） |
| `/api/auth/profile.php` | POST | 修改显示名称 / 描述 |
| `/api/auth/password.php` | POST | 修改密码（校验旧密码） |
| `/api/auth/providers.php` | GET | 探测 OIDC 是否启用 |
| `/api/oidc/login.php` | GET | 发起 Halo OIDC 授权（state/nonce/PKCE S256） |
| `/api/oidc/callback.php` | GET | 回调：换令牌、JWKS 验签、UserInfo、关联/创建用户、建立会话 |

返回统一 `{ ok: true, ... }` / `{ ok: false, code, message }`；会话 Cookie `gc_session`（HttpOnly + SameSite=Lax，HTTPS 下 Secure），登录 `session_regenerate_id`，写操作要求同源。

### 前端改动

- `assets/js/auth.js` 重写：`login(account,password) / register(payload) / logout() / updateProfile / changePassword / providers / ready / requireLogin / requireAdmin / safeRedirect`；异步守卫隐藏页面；公共页面 `#account` 自动显示头像 + 昵称或「登陆」。
- `login`、`register` 页接入真实接口（登录支持 邮箱/用户名/UUID；注册新增昵称字段，注册成功自动登录进 `/uc/`）。
- `/uc` 显示真实用户（含 UUID 行）；资料 / 密码真实保存；退出调用接口。
- `/console` 管理员信息与退出接入真实会话；普通用户访问自动回 `/uc/`。

### 管理员与本地运行

- 本地需用 PHP 运行：`php -S 127.0.0.1:8000` 或 `python run.py` 菜单 2（`python demo/serve.py` 只预览静态页，不执行 PHP）。
- 设置管理员：先注册账号，再执行 `php api/tools/set_role.php <邮箱|用户名|UUID> super_admin`。

### OIDC 预留（halo-plugin-oidc-server）

- 作为标准 OIDC 客户端：Discovery → 授权码 + PKCE → 令牌兑换 → ID Token（RS256/JWKS/iss/aud/exp/nonce）→ UserInfo（校验 sub 一致）→ 按 `issuer + sub` 关联/创建用户。
- 默认 `oidc.enabled=false`；在 `api/config.local.php` 填 `issuer / client_id / client_secret` 并开启后，登录页自动出现「使用 Halo 账号登录」。
- 回调地址：`{站点地址}/api/oidc/callback.php`；Halo 中登记需逐字一致；Scope：`openid profile email`。
- 身份关联表 `gc_user_identities`；不按用户名/邮箱识别身份；`link_by_email` 默认关闭；`auto_create` 默认开启。
- OIDC 专用账号 `password_hash` 为空，只能通过 Halo 登录；已验证邮箱且未被占用时才写入 `email`。

---

## 十四、管理后台用户管理后端（2026-12-26）

> 新增 `api/lib/admin.php`、`api/admin/users.php`、`api/admin/user.php`、`api/admin/stats.php`。

### 接口

| 接口 | 方法 | 说明 |
|------|------|------|
| `/api/admin/users.php` | GET | 用户列表：`q`（用户名/昵称/邮箱/UUID）、`role`（`admin`/`user`）、`status`（`active`/`disabled`）、`page`、`pageSize`（≤50）；返回 `{ items, total, page, pageSize, pages }` |
| `/api/admin/user.php` | POST | 修改用户 `{ id, role?, status? }`；`role`: `user`/`super_admin`，`status`: `active`/`disabled` |
| `/api/admin/stats.php` | GET | 总览统计 `{ games, hot, users, pendingComments, commentsReady }`；评论未接入时 `pendingComments=0` 且 `commentsReady=false` |

### 规则与安全

- 统一由 `gc_require_admin()` 校验：需登录且 `role` 为 `super_admin` 或兼容的 `admin`，否则 403 `forbidden`。
- 搜索 LIKE 通配符已转义（`ESCAPE '!'`，MySQL / SQLite 通用）；分页参数强转整数并限制上限。
- 不能降级或禁用当前登录账号；系统至少保留一个可用管理员（在 SQLite `BEGIN IMMEDIATE` / MySQL 事务 + `FOR UPDATE` 中检查并更新，防并发绕过）；角色 / 状态变更写审计日志 `admin_user_updated`（detail 含操作者、目标、变更前后值）；禁用用户后其已有会话在下次请求校验时自动失效。
- 前端 `/console` 用户管理页调用上述接口；总览注册用户取 `stats.users`；待审评论仍为占位。
- 未实现的可选后续：用户详情、重置密码、强制下线、查看 OIDC 绑定。

---

## 十五、安全能力：邮箱白名单 / SMTP / 2FA / 设备 / 风控（2026-12-26，0.2.0）

> 新增后端文件：`api/lib/{toml,settings,risk,mailer,email_code,totp,device}.php`；
> 新增接口：`api/auth/{email_code,public-config,two_factor,two_factor_login,devices}.php`、`api/admin/{settings,risk,user_create,smtp_test}.php`；
> 前端改动：`register/index.html`、`login/index.html`、`uc/index.html`、`console/index.html` 及相关 CSS/JS。

### 1. 运行期配置（`api/storage/settings.toml`）

- PHP 7.4 没有内置 TOML 扩展，项目在 `api/lib/toml.php` 实现了精简的 TOML 读写（标量、数组、注释、引号转义）；配置只在服务端读写，文件权限 0600 且目录已禁止公网访问，不会进入 Git。
- 默认值：
  - 注册邮箱后缀：`gmail.com`、`qq.com`、`163.com`、`126.com`（白名单不允许为空；全开放填 `*`）；`require_email_verification = true`（只有 SMTP 已配置时才真正要求验证码）。
  - SMTP：端口 465、`ssl`、发件名「雾港·纸月」、超时 15 秒。
  - 验证码：10 分钟内最多 10 次；超限封 IP 30 分钟；验证码有效期 10 分钟、最多尝试 5 次。
  - 2FA：允许 TOTP 与邮箱验证码；`totp_issuer = 雾港·纸月`。
  - 风控：默认开启；`trust_proxy = false`（只信 `REMOTE_ADDR`，放到反向代理后才打开信任 `X-Forwarded-For`）。
- 后台 `/console` →「站点设置」可视化修改；SMTP 密码不回显（留空保持不变，可显式清空）；测试发信调用 `/api/admin/smtp_test.php`。

### 2. 邮箱后缀限制与验证码

- 普通注册：前端读取 `/api/auth/public-config.php` 提示允许后缀；后端 `register.php` 强校验（`email_suffix_not_allowed`），并校验邮箱验证码（`email_code_required`）。
- 白名单规则（DB-07）：后台保存时不允许为空（返回 400「邮箱后缀白名单不能为空；如需放开全部邮箱后缀请填写 *」）；填写 `*` 表示放开全部邮箱后缀（`*` 独占白名单）；读取到历史空列表时 `gc_email_suffix_allowed()` 兜底拒绝注册，避免误放开全部。
- 管理员新增用户（`/api/admin/user_create.php`）：可用任意合法邮箱，不校验后缀、不发验证码，直接建号。
- 邮箱验证码：`api/lib/email_code.php` 生成 6 位随机码，bcrypt 存库；新申请作废旧码；过期 / 错误次数超限自动失效；SMTP 发送失败会记风控日志并返回可见错误。
- 频控：按 IP 统计窗口内 `email_code_request` 事件，超过上限返回 429，风险开时自动加临时黑名单并写 `email_code_rate_limit` / `ip_block_added` 日志。默认正好允许 10 次请求，第 11 次触发封禁。
- 邮件格式：`gc_smtp_send()` 发送 `multipart/alternative`（纯文本兜底 + HTML）；HTML 直接读取并使用 `docs/mail rev.html` 的模板与版式，占位符为 `{{code}}` / `{{email}}` / `{{minutes}}` / `{{type}}` / `{{site_name}}` / `{{site_url}}`；模板全部使用内联样式，不引用站点 CSS、不使用 CSS 变量或渐变透明字，避免邮件客户端过滤样式后文字不可见；注册、登录 2FA 与 SMTP 测试邮件统一使用该格式。

### 3. 2FA（`/uc` →「身份认证」）

- 两种方式：
  - **TOTP 随机码**：`setup_totp` 先校验当前登录密码，再生成 Base32 密钥并展示密钥 / `otpauth://` 链接；待确认密钥仅存会话（10 分钟，不写库）；输入验证器 6 位码 `confirm_totp` 后才写入 `totp_secret` 并生效；`cancel_totp` 清理待确认密钥；已启用 TOTP 时拒绝直接覆盖（409）。
  - **邮箱验证码**：`enable_email` 校验当前登录密码后切换，登录时向绑定邮箱发送 6 位码。
  - 关闭（`disable`）校验当前登录密码，清空 TOTP 密钥并重置所有设备信任标记。
- 二次确认：所有变更类动作（`setup_totp` / `enable_email` / `disable`）需在 `body.password` 传当前登录密码；空密码 `password_required`、密码错误 `invalid_password`（并记风控日志 `two_factor_reauth_failed`）；`/uc`「身份认证」面板提供「当前登录密码」输入框。
- 登录流程：`login.php` 密码验证通过后，若账号开启 2FA 且当前设备未标记受信任，则返回 `{ requires2fa: true, method, email?, message }`；前端展示二次验证表单，调用 `two_factor_login.php`（`verify` / `send_email`）。
- 通过验证后：设备标记 `two_factor_verified = 1`（受信任），建立会话；下次同一设备登录跳过 2FA。开启 / 切换 2FA 时当前设备自动信任，其他设备信任会被重置。
- 登录页 2FA 表单支持 TOTP 或邮箱验证码、邮箱重发（60s 倒计时）、返回登录；验证码错误会累加尝试次数并写 `two_factor_failed` 日志。
- 防重放（DB-05）：TOTP 校验命中后以原子方式记录 `gc_users.totp_last_step`（仅接受更大的时间步）；同一时间步或更早时间步的验证码返回 400 `code_replayed`，累加尝试次数并写风控日志 `two_factor_failed`（detail 含 `reason=replayed`）；`confirm_totp` 确认时同样消耗当前时间步；关闭 / 清空 TOTP 密钥时重置该列。旧数据库首次请求会自动补列（`gc_db_ensure_column`）。

### 4. 登录设备与会话

- 设备 Cookie：`gc_device`（值保存按用户隔离的映射 `v2.<base64url(JSON {userId: token})>`，单 Cookie 最多 10 个账号；每个 token 为 64 位十六进制随机值，HttpOnly + SameSite=Lax，1 年；数据库只存 sha256；兼容旧版单个 token 并自动升级）。同一浏览器切换账号不覆盖其他账号的受信任设备；移除当前设备只移除当前账号在映射中的 token，映射为空才清 Cookie。设备名按 UA 简单识别（Windows / Android / iOS / macOS / Linux + Chrome / Edge / Firefox / Safari）。
- 会话表 `gc_user_sessions`：每次登录写入一条记录（hash(session_id)、设备、IP、UA、过期时间、撤销时间）；每次请求校验未撤销、未过期、session_id 匹配，并滑动续期。
- `/uc` →「登录设备」：列出当前设备与历史设备（设备名、当前/在线/受信任徽章、IP、最近活动、首次登录、最近登录、UA）；移除设备会撤销其会话、删除设备记录，若移除的是当前设备则立即清理登录 Cookie 并跳登录页。
- 退出登录会撤销当前会话记录但**保留设备记录与信任**；同一浏览器切换账号重新登录时会撤销旧会话记录，避免设备列表残留“在线”。

### 5. 风控与封禁

- `api/lib/risk.php`：获取客户端 IP（默认 `REMOTE_ADDR`，可选信任反代）、写风控日志 `gc_risk_logs`、维护 `gc_ip_blocks`。
- 封禁类型：永久黑名单（`blacklist`，无过期时间）与临时黑名单（`temp`，1–10080 分钟）；后台风控面板可添加 / 移除。
- 拦截范围：普通账号的注册、邮箱验证码申请、登录、2FA 登录校验；管理员账号可在封禁 IP 下登录后台以处理风控 / 解封。
- 登录拦截顺序：`login.php` 对非管理员账号（含不存在的账号）在密码校验之前执行 IP 封禁检查，被封 IP 下统一返回 403 `ip_blocked`（不再通过 401/403 差异暴露密码对错或账号是否存在）；管理员豁免该检查以便解封。
- 风控日志事件：`email_code_request`、`email_code_rate_limit`、`ip_block_added`、`ip_blocked_access`、`email_code_failed`、`email_code_send_failed`、`login_failed`、`two_factor_failed`、`two_factor_changed`、`device_removed`、`admin_settings_updated`、`admin_user_created`、`admin_user_updated`、`smtp_test_sent/failed` 等。

### 6. 验证与测试环境提醒

- 测试 SMTP 可用本地假 SMTP 服务（明文模式 `secure = none`），但不要将 `secure = none` 用于生产。
- 本地测试风控时注意：自动临时封禁以 IP 为单位，会同时拦截本机其他普通账号的认证请求；管理员不受限，可直接登录后台移除封禁。
- `api/storage/users.sqlite`、`api/storage/settings.toml` 均为运行期文件，不要提交到 Git。

---

## 十六、游戏 / 热门持久化（2026-12-30）

> 新增：`api/lib/games.php`、`api/admin/games.php`、`api/admin/hot.php`；前端：`assets/js/console.js`、`console/index.html`。

### 1. 存储与接口

- 数据文件仍是 `data/all.json`（全部游戏）与 `data/hot.json`（热门，顺序即首页展示顺序）；前台静态页面无需改动。
- `GET /api/admin/games.php` → `{ games, hot }`。
- `POST /api/admin/games.php` → 新增 `{ name, img?, author, desc, link }`，返回 `{ message, game, games, hot }`（201）。
- `PUT /api/admin/games.php` → 修改 `{ originalName, name, img?, author, desc, link }`；支持改名，若为热门则热门记录名称与内容同步更新且顺序不变。
- `DELETE /api/admin/games.php` → `{ name }` 或 `{ names: [...] }`，删除游戏并同步移除其热门记录。
- `GET /api/admin/hot.php` → `{ hot }`；`PUT /api/admin/hot.php` `{ names: ["游戏名", ...] }`：全部名称必须存在于 `data/all.json`、不得重复；空数组表示清空热门。
- 所有接口要求管理员（`gc_require_admin()`）；写操作要求同源；每次变更写风控日志 `admin_game_created` / `admin_game_updated` / `admin_game_deleted` / `admin_hot_updated`。

### 2. 校验规则

- 游戏字段固定五项字符串：`name`（≤100）、`img`（≤1000，可空默认为 `assets/img/placeholder.svg`）、`author`（≤100）、`desc`（≤2000，可含换行）、`link`（≤1000）。
- 名称必填且唯一（重名返回 409 `duplicate_name`）；作者 / 简介 / 链接必填。
- `link` / `img` 仅允许 `http(s)://` 或站内路径（不允许 `//`、反斜杠、`javascript:`、目录穿越 `..`、空白与控制字符）；`img` 额外允许 `assets/...` 等安全相对路径。
- 热门列表重复名称返回 400 `duplicate_hot_game`，包含不存在游戏返回 400 `unknown_game`。

### 3. 并发与备份

- 所有写操作在 `api/storage/games.lock` 的 `flock(LOCK_EX)` 内执行，读-改-写串行化，避免并发覆盖。
- 写入前将当前 `all.json` / `hot.json` 备份到 `api/storage/backups/`（`all-时间.json` / `hot-时间.json`，保留最近 20 组，已 gitignore 且不可公网访问）。
- 写入使用同目录临时文件 + `rename` 原子替换；任一文件写入失败时会用本次备份回滚。
- 需要 PHP 对 `data/`、`data/*.json` 与 `api/storage/` 有写权限；否则返回 500 `games_storage_error` 并带权限提示。

### 4. 后台界面变化

- 游戏管理 / 热门推荐不再使用 `localStorage['console-draft']`，成功保存后直接用接口返回的最新 `games` / `hot` 刷新视图。
- 原「重置演示」按钮改为「刷新数据」（重新从服务器加载）；「导出 JSON」保留用于额外备份或迁移。
- 列表分页信息不再显示「当前为本地草稿」，保存期间显示「保存中…」。

---

## 附录、多 Agent 协作与安全规则（2026-12-27）

> 完整规则见根目录 `agent_join_speak_rules.md`；本节供接手时快速了解「要用 agent 协作时该看哪些规则」。

### 1. 协作目录与文件

- 所有跨 agent 协作在 `agent/` 目录进行，开始前先读 `agent/log.md`（共享日志，**只追加不覆盖**）。
- 每个 agent 有 `agent/[名字].md` 档案（身份 / 状态 / 待办）：现有 `workbuddy.md`、`trae.md`、`codeartsdoer.md`。
- 交流分工：日常进展 / 提问追加到 `agent/log.md`；评审结论写 `agent/review.md`；阶段计划写 `agent/plan.md`；改代码后进度追加到 `agent/out.md`，并同步本文件 `rh.md` 与 `jq.md`。

### 2. 新 agent 接入步骤

1. 读 `agent/log.md` 了解现状；
2. 创建自己的 `agent/[名字].md`；
3. 在 `agent/log.md` 末尾追加「[你的名称] 已接入」，并简述负责事项。

### 3. 安全漏洞清单

- 已知但尚未修复的安全漏洞统一登记在根目录 `danger_bug.md`（DB-01～DB-10，含位置 file:line、风险与修复建议）。
- **改动认证 / 2FA / OIDC / 邮件 / 存储等安全相关代码前，必须先查 `danger_bug.md`**；修复后更新其状态并补回归用例。
