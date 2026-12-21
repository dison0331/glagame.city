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
python serve.py            # 推荐，默认 http://127.0.0.1:8000（带自动热重载）
# 或
python -m http.server 8000  # 无热重载
```

然后浏览器打开 <http://127.0.0.1:8000/>。想要别的端口：`python serve.py 8080`。修改文件保存后浏览器会自动刷新（自动热重载），不想用时加 `--no-reload`。

判断成功的标志：主板块有标题和「开始探索」按钮；往下滚能看到「热门游戏」的 6 个卡片；点卡片会放大弹出详情，右上角 X 或按 ESC 关闭；把窗口缩到 768px 以下，右上角出现「☰」伸缩按钮。

---

## 三、目录里都是啥（逐个文件说明）

```
index.html                    页面结构（骨架，样式全靠外部 CSS）
about/index.html              关于页（/about）
bbc/index.html                论坛页（/bbc）
hot/index.html                热门游戏页（/hot）
login/index.html              登录页（/login）
register/index.html           注册页（/register）
uc/index.html                 用户后台（/uc，占位）
console/index.html            管理后台（/console，占位）
VERSION                       版本号（当前 0.1.0）
README.md                     使用说明（给人看的简版）
CHANGELOG.md                  更新日志
serve.py                      本地预览服务器（Python 3.12，带自动热重载）
assets/
  css/style.css               结构样式（布局/尺寸/动效/排版，含 768px 断点）
  css/theme-dark.css          暗色主题变量（兼 :root 兜底）
  css/theme-light.css         亮色主题变量（暖米黄底 + 蓝紫主色）
  js/config.js                站点配置（改标题/背景/数据地址都在这里）
  js/menu.js                  顶部菜单：自适应折叠 + 滚动收起/滑出
  js/hotgames.js              热门游戏：读 JSON、渲染卡片、点击放大
  js/theme.js                 主题切换（亮 / 暗 / 系统）
  js/main.js                  入口：设置标题、背景轮换、启动上面两个模块
  img/placeholder.svg         封面占位图（还没有真实封面时用它）
data/
  hot.json                    热门游戏数据（首页展示的就是它）
  all.json                    全部游戏数据（先备着，将来「全部游戏」用）
docs/                         需求文档（main-index.md 等，只读参考）
jjwd/                         交接文档（就是本目录）
  rh.md                       人话交接（本文件）
  jq.md                       机器交接（结构化 JSON）
```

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

- **登录态**：现在右上角账户区是写死的「登陆」文字。将来要接入主站**统一登录**，登录后显示头像 + 用户名、未登录显示「登陆」。
  - 位置：`index.html` 里 `#account` 那个 `div`，把里面的静态链接替换成真实登录态即可。
- **真实封面**：把 `placeholder.svg` 换成真图，或把 JSON 里的 `img` 指向真实图片。
- **全部游戏板块**：`data/all.json` 已经准备好，将来加一个「全部游戏」板块读取它；可以复用 `hotgames.js` 的卡片逻辑。
- **详情页/评论/个人中心**：按 `docs/idea.md` 的规划，主站还要有「单个游戏 / 单个用户 / 评论(Review) / 注册 / 个人中心」等页面，这些需要接 **PHP 7.4 后端**，属于后续工程。
- **部署站**：`p.galgame.city`（PHP 7.4 部署站）是独立项目，见 `docs/developpage.md`，单独搭。
- **评论选型**：评论功能用自建 PHP 实现（不采用 Giscus）。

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

改动完成后自检：起 `python serve.py`，浏览器看控制台无报错 → 热门游戏正常渲染 → 缩放窗口测断点 → 上下滚动测菜单动效 → 点卡片测弹窗开关。

---

## 十、边界与注意

- 项目定位是**主站 V1 前端**，只管展示与交互，不包含后端逻辑。
- `docs/` 是需求来源，一般不要改；除非需求本身变了，再同步更新需求文档、`README.md`、`jq.md`。
- 代码是 ES5 兼容写的原生 JS，用到了 `fetch / classList / dataset / closest / requestAnimationFrame`，**不支持 IE**，现代浏览器都正常。
- 目前版本：**0.1.0**（框架初版）。
