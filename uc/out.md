# /uc 用户后台 — 制作进度

> 本文件仅记录「做 /uc 页面」这一次任务的进度。

## 步骤 1 · 需求与参考图分析 ✅
- 参考图：Halo 后台「我的」个人资料设置页——左侧固定侧边栏 + 右侧主内容区。
- 左侧栏：品牌字标、导航（我的 / 消息 → Webhook 通知 / 内容 → 文章、瞬间）、底部用户菜单（用户卡片：头像/名称/@用户名/角色标签；管理中心、外观三态切换、主题设置、退出登录）、底部用户条（头像/名称/角色/上下箭头/折叠图标）。
- 右侧：顶栏（头像/名称/@用户名/编辑按钮）、7 个标签页（详情、通知配置、应用授权、个人令牌、通行密钥、身份认证、登录设备）、详情信息表（显示名称/用户名/电子邮箱/角色/描述/注册时间）、页脚 Powered by。

## 步骤 2 · 方案与复用 ✅
- 沿用站点主题体系：`style.css` 结构基类 + `theme-dark.css`/`theme-light.css` 主题变量（米黄底 / 蓝紫强调 / 毛玻璃），页面级文件仅新增 `assets/css/uc.css`、`assets/js/uc.js`。
- 断点统一为项目规范的 768px：< 768px 侧边栏转抽屉 + 顶部汉堡栏。
- 主题切换复用 `theme.js` 的 localStorage key `site-theme`。
- 品牌与页脚使用本站名称（雾港·纸月），不照搬 Halo 品牌字样。

## 步骤 3 · 按截图改版：页面结构（uc/index.html） ✅
- 侧边栏：品牌字标「雾港·纸月」；导航「我的 / 消息（含 Webhook 通知子项）/ 内容（文章、瞬间）」；底部用户菜单（用户卡片 + 管理中心 + 外观三态切换 + 主题设置 + 退出登录）；底部用户条。
- 主区：顶栏（头像 / 名称 / @dison0331 / 编辑按钮）；7 个标签页（详情、通知配置、应用授权、个人令牌、通行密钥、身份认证、登录设备）；详情表 6 行（含邮箱已验证图标、角色徽章）；其余标签为占位空态，身份认证内含修改密码表单；编辑按钮打开编辑资料弹窗；页脚 Powered by 雾港·纸月。

## 步骤 4 · 按截图改版：页面样式（assets/css/uc.css） ✅
- 208px 侧边栏 + 右侧主区；侧边栏毛玻璃（`--nav-bg`）、卡片 / 弹窗 / 表单全部走主题变量，亮暗自动适配。
- 顶栏、标签页（当前项深色文字 + 底部指示条）、信息表分隔线、用户菜单卡片、弹窗、轻提示样式完成。
- 响应式断点改为 768px（原 900px）。

## 步骤 5 · 按截图改版：交互脚本（assets/js/uc.js） ✅
- 标签页切换、消息子菜单折叠、占位入口轻提示、底部用户菜单展开/收起（桌面默认展开对齐截图，窄屏默认收起）、移动端抽屉、主题三态切换、编辑资料弹窗（可回写页面显示）、修改密码前端校验、ESC 关闭弹窗/抽屉。

## 步骤 6 · 主题变量补充（theme-light.css / theme-dark.css 新增 --success） ✅
- 亮色 `--success: #16a34a`；暗色 `--success: #4ade80`，用于邮箱已验证图标与成功提示。

## 步骤 7 · 本地验证（静态检查 + 起服务器探测） ⏳ 待用户确认后执行
## 步骤 8 · 交接文档同步（README / jjwd） ✅
- `README.md`：目录树更新 `uc/index.html` 说明，新增 `assets/css/uc.css`、`assets/js/uc.js`。
- `jjwd/rh.md`：新增「十一、/uc 用户后台（2026-12-22 按截图改版）」章节，说明布局、交互与占位入口。
- `jjwd/jq.md`：目录树与 files 清单补充 uc 页面、uc.css、uc.js。
## 步骤 9 · 静态自检（无命令） ✅
- 逐文件核对：HTML 引用的 CSS/JS 路径存在；uc.js 中使用的 ID/选择器与 HTML 一致；uc.css 引用的变量均在 theme-*.css / style.css 中定义。

## 第二轮 · 按补充截图完善「编辑」交互

### 步骤 10 · 补充参考图分析 ✅
- 图 1：点击「编辑」弹出下拉菜单，两项：修改资料、修改密码。
- 图 2：「密码修改」弹窗——旧密码 * / 新密码 * / 确认密码 *，均带右侧小眼睛显隐切换；底部「提交 (Ctrl + ↵)」「取消」。
- 图 3：「编辑资料」弹窗——左侧分组标签「常规」，右侧字段：用户名（禁用）/ 显示名称 * / 电子邮箱 *（内嵌「修改」按钮）/ 描述；底部「提交 (Ctrl + ↵)」「取消」。
- 图 4：「修改电子邮箱」弹窗——新电子邮箱 * / 验证码 *（内嵌「发送验证码」按钮）/ 验证密码 *（带显隐切换 + 提示「当前账号的登录密码」）；底部「验证」「关闭 (Esc)」。

### 步骤 11 · 页面结构更新（uc/index.html） ✅
- 顶栏「编辑」改为下拉菜单：修改资料 / 修改密码。
- 三个弹窗：编辑资料（分组「常规」，用户名禁用、显示名称 *、电子邮箱 * 内嵌「修改」、描述，底部「提交 (Ctrl + ↵)」「取消」）；密码修改（旧密码/新密码/确认密码，均带小眼睛切换，底部「提交 (Ctrl + ↵)」「取消」）；修改电子邮箱（新电子邮箱 *、验证码 * 内嵌「发送验证码」、验证密码 * 带显隐切换 + 提示「当前账号的登录密码」，底部「验证」「关闭 (Esc)」）。
- 身份认证标签页改为占位空态（修改密码入口移至编辑下拉）。
### 步骤 12 · 样式更新（assets/css/uc.css） ✅
- 编辑下拉菜单（带顶部小箭头）、弹窗头部/分区字段/底部按钮栏、内嵌按钮输入框、密码显隐、两列「常规」布局、窄屏弹窗适配。
### 步骤 13 · 交互更新（assets/js/uc.js） ✅
- 下拉开关/点击外部关闭、弹窗开关与层级（邮箱弹窗在资料弹窗之上）、ESC 关闭最上层、Ctrl+Enter 提交当前弹窗、密码显隐切换、验证码 60s 倒计时、邮箱验证回写、资料保存回写显示。
### 步骤 14 · 文档同步（README / jjwd / out.md） ✅
- `jjwd/rh.md` / `jjwd/jq.md`：更新 `/uc` 章节，补充编辑下拉、三个弹窗、显隐切换、快捷键与邮箱验证说明。
### 步骤 15 · 本地验证 ⏳ 待确认后执行
### 步骤 16 · 静态自检（无命令） ✅
- 核对：旧 `#ucEditModal` 引用已全部移除；`data-open-modal` / `data-close-modal` / `data-toggle-pwd` 与 JS 选择器一一对应；三个弹窗表单 ID 互不重复；新增样式均使用已有主题变量。

## 第三轮 · 对照 Halo 源码校功能

### 步骤 17 · 拉取 Halo 官方实现（halo-dev/halo `ui/uc-src/modules/profile`） ✅
- 读取 Profile.vue、ProfileEditingModal.vue、PasswordChangeModal.vue、EmailVerifyModal.vue、Detail.vue、NotificationPreferences.vue、Authentication.vue 与 PASSWORD_REGEX。
- 结论：编辑下拉（修改资料 / 修改密码）、三个弹窗字段与按钮、邮箱只读+修改流程均与 Halo 一致；发现 5 处差异并已修正。

### 步骤 18 · 按 Halo 源码修正实现 ✅
- 密码校验：改为与 Halo 一致——新密码 5–257 位且匹配 `/^[A-Za-z0-9!@#$%^&*.?]+$/`；旧密码 trim 非空；确认密码必填且一致。
- 保存行为：修改资料 / 修改密码成功后关闭弹窗 + Toast 提示（Halo 分别为 close+toast、reload，静态站统一用 Toast）；修改资料成功回写页面。
- 弹窗初始化：每次打开编辑资料按当前用户信息回填；打开密码弹窗清空表单与显隐状态（等价 Halo v-if 重新挂载）。
- 邮箱流程：发送验证码前用 Toast 提示；验证码需为数字；邮箱验证成功后更新详情并把资料弹窗邮箱回填到最新值（资料弹窗不关闭）；详情邮箱图标补「邮箱已验证」提示。
- 字段长度：显示名称 ≤50、邮箱 ≤100、描述 ≤2048（对齐 Halo FormKit 校验）；编辑资料弹窗宽度改为 700。
- 标签页：当前标签同步到 URL `?tab=`，支持刷新保持与浏览器前进/后退（对齐 Halo `useRouteQuery`）。

### 步骤 19 · 与 Halo 的剩余差异（未接入后端，暂不做） ✅
- Halo 内置标签为 5 个（详情 / 通知配置 / 个人令牌 / 身份认证 / 登录设备），截图中的「应用授权」「通行密钥」不在 main 分支内置标签内（应为插件/其他版本）；当前按截图保留 7 个标签。
- 通知配置（通知矩阵开关）、个人令牌（列表/新建）、身份认证（第三方绑定 + 两步验证）、登录设备（列表/下线其他设备）在 Halo 有完整功能，本项目当前为空态占位。
- 详情页邮箱按 `emailVerified` 区分已验证/未验证/未设置三种状态，当前为静态已验证示例。
- 密码修改成功 Halo 原版执行 `location.reload()`，静态演示改为 Toast + 关闭弹窗。
### 步骤 20 · 本地验证 ⏳ 待确认后执行

## 第四轮 · 删减标签 + 消息中心

### 步骤 21 · 删去「应用授权 / 个人令牌 / 通行密钥」标签 ✅
- `uc/index.html`：移除 3 个标签按钮及对应面板；保留 4 个标签（详情 / 通知配置 / 身份认证 / 登录设备）。
- `assets/js/uc.js`：`TAB_IDS` 同步改为 `detail / notify / identity / devices`。

### 步骤 22 · 侧边栏「消息」改为消息中心（按两张消息页截图） ✅
- 侧边栏：移除「消息」折叠按钮与「Webhook 通知」子项；改为可点击的「消息」导航项（`data-view="messages"`），与「我的」切换主区视图。
- 新消息视图 `#ucMessagesView`：标题「消息」→ 分段标签「未读 0 / 已读 5」→ 左右分栏卡片。
  - 左列：工具栏（选中标已读 / 全部标已读 / 删除选中）+ 列表（标题/摘要/时间；悬停显示红色「删除」；选中项左侧强调色竖条）。
  - 右列：详情（主题/发件人/加粗标题/正文/外链）；静态示例 4 条新设备登录提醒 + 1 条评论提醒，初始 5 条已读。
  - 交互：切换未读/已读、点击选择、行内删除、工具栏标已读/全部已读/删除、计数实时更新、空态提示。
- 样式：`assets/css/uc.css` 新增消息中心样式与 <768px 上下堆叠适配；修复 `hidden` 与 flex 冲突的显式规则。

### 步骤 23 · 文档同步（jjwd / README / out.md） ✅
- 更新 `jjwd/rh.md`、`jjwd/jq.md` 中侧边栏、标签页、消息中心与脚本行为说明。

### 步骤 24 · 静态自检（无命令） ✅
- 核对：HTML 已无 `ucSubnav` / `data-submenu-toggle` / `oauth` / `tokens` / `passkeys` 残留；`uc.js` 无 `initSubmenu` 残留；消息中心所需 ID（`ucMessagesView`/`ucMsgList`/`ucMsgDetail`/`ucUnreadCount`/`ucReadCount`/工具栏三按钮）均与 HTML 一致；`TAB_IDS` 与 4 个标签及 4 个面板一一对应。

### 步骤 25 · 本地验证 ⏳ 待确认后执行

### 步骤 26 · 移除预置通知内容（按用户要求） ✅
- 删除 `uc.js` 中从参考截图带入的全部示例通知（4 条新设备登录提醒 + 1 条评论提醒，含 风铃吖 文案与 blog.yousb.top 外链）；`MSG_DATA` 改为空数组，不预置任何示例数据。
- 初始计数改为 未读 0 / 已读 0（`uc/index.html` 与 JS 渲染一致）；空数据时列表与详情均显示「暂无消息」，仍保留未读/已读切换、删除、标记已读等交互能力。
- 同步更新 `jjwd/rh.md`、`jjwd/jq.md` 中的消息中心说明。

## 第五轮 · 导航项 / 默认未读 / 路由格式

### 步骤 27 · 内容分组「瞬间」改为「收藏和点赞」 ✅
- `uc/index.html`：侧边栏「内容」下第二项改为「收藏和点赞」（心形图标，占位入口仍为轻提示）。

### 步骤 28 · 消息中心默认查看「未读」 ✅
- `uc/index.html`：未读标签默认 `is-active` + `aria-selected="true"`，已读默认非选中。
- `assets/js/uc.js`：`msgState.tab` 默认值改为 `'unread'`。

### 步骤 29 · 路由改为 /uc/{uuid}?tab= ✅
- `uc/index.html`：`<body data-user-uuid="7f3c2a1e-9b4d-4c6f-8a2e-5d1b0c9e3f47">`（静态示例 uuid，后续由后端模板注入）。
- `assets/js/uc.js`：从路径读取 uuid（`/uc/{uuid}`，兼容 `/uc/index.html`），标签切换 `pushState` 到 `/uc/{uuid}?tab={tab}`；直接访问 `/uc`、`/uc/` 自动 `replaceState` 规范化为 `/uc/{uuid}?tab=detail`；`popstate` 按地址栏 `tab` 回退。
- `serve.py`：`do_GET` 增加前端路由回退，`/uc/{uuid}` 内部重写到 `/uc/index.html`（保留 query）；生产 Nginx/宝塔伪静态规则已写入 `jjwd/rh.md`。
- 文档同步：`jjwd/rh.md`、`jjwd/jq.md` 更新导航项、默认未读与路由说明。

### 步骤 30 · 回退 uuid 路由（按用户要求） ✅
- `uc/index.html`：移除 `body[data-user-uuid]`；`assets/js/uc.js`：移除 uuid 路径解析与 `/uc/{uuid}?tab=` 构造，恢复为原 `/uc?tab={tab}`（当前标签写入 URL `?tab=`，支持刷新保持与前进/后退）。
- `serve.py`：移除 `/uc/{uuid}` 重写规则与 `import re`，恢复原样。
- `jjwd/rh.md`、`jjwd/jq.md`：移除 uuid 路由及伪静态相关说明；保留「收藏和点赞」与消息中心默认未读的改动。

### 步骤 31 · 消息页视图持久化 ✅
- `assets/js/uc.js`：新增视图与 URL 同步——进入消息中心时 `pushState` 写入 `?view=messages`；切回「我的」时移除 `view` 并写入 `?tab={当前标签}`；启动时按 `view` 参数还原视图，`popstate` 同步视图与标签。
- 刷新 `?view=messages` 后仍停留在消息页，侧边栏「消息」保持高亮；文档同步 `jjwd/rh.md`、`jjwd/jq.md`。

### 步骤 32 · 统一 URL 规范为 view + tab ✅
- 规范：我的 = `/uc/?view=profile&tab={detail|notify|identity|devices}`；消息 = `/uc/?view=notifications`（不带 `tab`）。
- `assets/js/uc.js`：`viewFromUrl()` 以 `notifications` 判定消息视图；标签切换与视图切换均用 `pushState` 写入规范参数；启动时 `normalizeViewUrl()` 用 `replaceState` 规范化地址（含把 `/uc/index.html` 归一为 `/uc/`、直接访问 `/uc/` 补全 `view=profile&tab=detail`）；`popstate` 同步视图与标签。
- 校验：查询串只含一个 `?`、多参数用 `&` 连接，符合 RFC 3986。
- 文档同步：`jjwd/rh.md`、`jjwd/jq.md` 更新 URL 规范说明。

### 步骤 33 · 修复 `/uc` 无尾斜杠未补全 ✅
- `assets/js/uc.js` `normalizeViewUrl()`：路径为 `/uc` 或 `/uc/index.html` 时统一 `replaceState` 归一为 `/uc/`，再写入规范查询串（如 `/uc/?view=profile&tab=detail`）。
- 说明：本地 `serve.py` 开启热重载时会对 `/uc` 直接内部返回页面（不走目录 301 跳转），因此由前端统一补全尾斜杠。

## 第六轮 · 检查现在的进度（本地验证）

### 步骤 34 · 静态结构核查 ✅
- 用脚本核对 `uc/index.html` / `uc.css` / `uc.js`：
  - HTML 标签闭合：全部正常，无未闭合 / 错配。
  - JS 静态引用的 DOM id 在 HTML 中均存在（唯一动态 id `ucToast` 由 JS 运行时创建，属正常）。
  - `uc.css` 使用的 CSS 变量在 `style.css` + 两个主题文件中均已定义（含 `--success`，暗色 #4ade80 / 亮色 #16a34a）。
  - 标签页与面板一一对应：`detail / notify / identity / devices`（共 4 个）。
  - HTML 引用的 css/js（style、theme-dark、theme-light、uc.css、theme.js、config.js、uc.js）全部存在。

### 步骤 35 · 本地服务器探测 ✅
- 起本地 HTTP 服务探测：`/uc/`、`/uc/index.html`、`assets/css/uc.css`、`assets/js/uc.js`、`assets/css/theme-light.css` 均返回 200。

### 结论
- `/uc` 页面结构、裁剪、脚本接线、主题变量、资源引用均一致无误；此前各轮标记「本地验证 ⏳ 待确认」的项目，现已完成静态核查与 200 探测并通过。
- 范围说明：图形 / 交互的运行期表现（标签切换、编辑弹窗、消息中心、亮暗切换等）需在浏览器目视确认，非本次无头验证能覆盖。
