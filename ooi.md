# 无后端能力清单（ooi.md）

> 用途：记录**前端已有或规划中、但后端（`api/`）尚未提供接口**的功能，作为后续后端补齐与前端接入的对照清单。
> 更新时间：2026-12-30
> 基线：`main` 分支（`3c22120` 之后的本轮前端收口改动）
> 原则：**不伪造数据、不做假保存**；无接口的能力在前端保持明确空态 / 禁用 / 「待接口」提示，待后端接口落地后再接。

---

## 0. 当前后端已完成的边界

`api/` 目前覆盖**认证域 + 2FA / 登录设备 / 风控 / 游戏与热门持久化 / 管理员用户管理与基础统计**：

- 认证接口：`/api/auth/register.php`、`login.php`、`two_factor_login.php`、`two_factor.php`、`devices.php`、`email_code.php`、`public-config.php`、`logout.php`、`me.php`、`profile.php`、`password.php`、`providers.php`；OIDC 预留 `/api/oidc/login.php`、`/api/oidc/callback.php`；CLI `api/tools/set_role.php`。
- 管理员接口：`GET /api/admin/users.php`（用户列表）、`POST /api/admin/user.php`（修改角色 / 启用禁用）、`POST /api/admin/user_create.php`（新增用户）、`GET/POST/PUT/DELETE /api/admin/games.php`（游戏增删改查与持久化）、`GET/PUT /api/admin/hot.php`（热门顺序持久化）、`GET /api/admin/stats.php`（总览统计）、`GET/POST /api/admin/settings.php`（邮箱后缀白名单 / SMTP / 验证码频控 / 2FA / 风控配置）、`GET/POST /api/admin/risk.php`（IP 黑名单与风控日志）、`POST /api/admin/smtp_test.php`（测试发信）。
- 数据表：`gc_users`、`gc_user_identities`、`gc_email_codes`、`gc_login_devices`、`gc_user_sessions`、`gc_ip_blocks`、`gc_risk_logs`；运行期配置 `api/storage/settings.toml`；游戏数据仍存 `data/all.json` / `data/hot.json`（写锁 + 自动备份）。
- 前端已与上述能力接轨：注册 / 登录（含 2FA）/ 退出 / 会话守卫 / 资料修改 / 密码修改 / 注册邮箱验证码 / 登录设备 / 身份认证 2FA / 管理员角色守卫 / 公共导航账户区；`/console` 总览、用户管理（含新增用户）、游戏管理、热门推荐、站点设置（后缀 / SMTP / 安全策略）、风控面板已接入真实接口。

**以下为当前后端仍未提供的能力**（按模块分组，优先级参考 `agent/review.md` 建议：消息 → 邮件改绑 → 其他）。

---

## 一、用户中心 `/uc`

| 功能 | 前端现状 | 缺少的后端能力 | 建议接口 / 契约（供后端参考） | 优先级 |
|---|---|---|---|---|
| 修改电子邮箱 | 弹窗、字段校验、60s 倒计时界面均在；点击「发送验证码」/ 提交时仍提示「邮件验证码服务尚未接入」，不做假修改（`assets/js/uc.js`） | SMTP 与邮箱验证码基础能力已完成（注册 / 2FA），**仅缺改绑邮箱接口**；注册已按配置写入 `email_verified` | 复用 `gc_email_code_request/verify` 新增 `purpose='change_email'`：`POST /api/auth/email/send-code.php { email }`；`POST /api/auth/email/verify.php { email, code, password }` → `{ ok, user }`；需登录、同源校验、频率限制 | P1 |
| 消息中心 | 未读/已读切换、选择、行内删除、标记已读、全部已读、删除选中交互齐全；`MSG_DATA = []`，未读 0 / 已读 0，空态「暂无消息」 | 消息存储、列表查询、已读/全部已读、删除（单条/批量） | `GET /api/messages.php?status=unread|read` → `{ ok, items: [{ id, read, time, subject, sender, listTitle, excerpt, headline, lines: [], link }] }`；`POST /api/messages/read.php { ids?: [], all?: true }`；`DELETE /api/messages.php { ids: [] }` | P1 |
| 通知配置 | 「通知配置」标签页为空态卡片：「暂无通知配置」 | 通知渠道/事件偏好模型与读写接口 | `GET /api/auth/notifications.php`；`POST /api/auth/notifications.php { ...prefs }` | P2 |
| 身份认证（第三方绑定 / 2FA） | **2FA 已完成**：`/uc`「身份认证」可启用 TOTP 随机码（密钥 + `otpauth://` 确认）、邮箱验证码或关闭；登录页按 `requires2fa` 展示二次验证 | 仅缺 OIDC 身份列表与绑定 / 解绑管理；2FA 已完成（`GET/POST /api/auth/two_factor.php`） | `GET /api/auth/identities.php`；`POST /api/auth/identities/unbind.php { provider, id }` | P2（2FA 已完成） |
| 登录设备 | **已完成**：`/uc`「登录设备」展示当前 / 历史设备的设备名、IP、最近活动、首次登录、受信任状态，支持移除并退出 | 已完成（`GET/POST /api/auth/devices.php`，移除即撤销会话与设备信任） | 已实现；可选后续：一键下线全部其他设备 | 已完成 |
| 修改头像（`docs/idea.md` 5.4） | 未实现 | 图片上传、存储、校验（类型/大小/裁剪）、用户头像字段 | `POST /api/auth/avatar.php`（multipart 或 base64）；存储目录禁止公网脚本执行；`gc_users` 增加 `avatar_url` 等字段 | P2 |
| 修改个人中心背景（`docs/idea.md` 5.5） | 未实现 | 背景图上传 / 存储 / 用户偏好字段 | `POST /api/auth/background.php` 或并入资料接口扩展字段 | P2 |
| 文章 / 收藏和点赞（侧栏） | 占位入口，点击轻提示「暂未开放」 | 文章、收藏、点赞的数据模型与接口 | 独立阶段规划（`/api/articles`、`/api/favorites` 等） | P2 |

---

## 二、管理后台 `/console`

| 功能 | 前端现状 | 缺少的后端能力 | 建议接口 / 契约（供后端参考） | 优先级 |
|---|---|---|---|---|
| 总览 · 注册用户 / 待审评论统计 | 全部游戏 / 热门数量来自 `data/all.json`、`data/hot.json`；注册用户已由 `GET /api/admin/stats.php` 返回真实总数（`gc_users` 表）；待审评论仍显示「–」并标注「待评论接口」（`commentsReady=false`） | 仅缺评论存储与待审评论统计 | `GET /api/admin/stats.php` 已实现 → `{ ok, stats: { games, hot, users, pendingComments, commentsReady } }`；评论接入后把 `commentsReady` 置 `true` 并返回真实 `pendingComments` | P1（用户统计已完成） |
| 用户管理 | 已接入真实接口：列表（搜索/筛选/分页）、角色切换、禁用/启用、**新增用户弹窗（可绕过邮箱后缀白名单与验证码）**；当前登录账号不可操作；401 统一跳登录，其余错误 toast | 核心用户管理已完成（列表/搜索/分页/角色/状态/新增用户/自保护）；可选后续：用户详情、强制下线、重置密码、查看 OIDC 绑定 | 已实现 `GET /api/admin/users.php`；`POST /api/admin/user.php { id, role?, status? }`；`POST /api/admin/user_create.php { username, email, password, nickname?, role? }`；可选后续：`POST /api/admin/user/reset-password.php`、`GET /api/admin/user.php?id=` | P0（已完成） |
| 游戏管理 | **已完成**：读取 `GET /api/admin/games.php`；新增 / 编辑（支持改名）/ 删除 / 批量删除 / 热门开关直接持久化（写锁 + 临时文件原子替换 + `api/storage/backups/` 最近 20 份备份）；保留导出 JSON 与「刷新数据」 | 已完成（管理员鉴权 + 同源校验 + 字段/链接校验 + 风控日志） | 已实现 `GET/POST/PUT/DELETE /api/admin/games.php`（字段固定 `name/img/author/desc/link`） | 已完成 |
| 热门推荐 | **已完成**：上移 / 下移 / 移除热门 / 游戏管理热门开关均调用 `PUT /api/admin/hot.php` 持久化到 `data/hot.json` | 已完成（校验全部存在于 `data/all.json`、不重复，空数组可清空） | 已实现 `GET/PUT /api/admin/hot.php { names: ["…"] }` | 已完成 |
| 评论审核 | 空态占位：「评论功能将由自建 PHP 后端提供」 | 评论存储、审核（通过/驳回/删除/回复）与列表筛选 | `GET /api/admin/comments.php?status=pending|approved|rejected&page=`；`POST /api/admin/comment.php { id, action }` | P1 |
| 站点设置 | 已扩展为可编辑：邮箱后缀白名单（chips 增删）、SMTP 配置与测试发信、验证码频控 / 2FA / 风控策略；仍只读展示 `SITE_CONFIG`（标题 / 副标题 / 数据地址 / 版本号） | 安全类运行期配置已完成（落盘 `api/storage/settings.toml`）；站点标题等静态配置仍保持 `config.js` 只读 | 已实现 `GET/POST /api/admin/settings.php`、`POST /api/admin/smtp_test.php` | 已完成（安全配置） |
| 风控 | 新增「风控」视图：策略摘要、IP 永久 / 临时黑名单添加与移除、风控事件日志、封禁生效数量 | 已完成（IP 封禁、自动临时封禁、日志上报与解封；管理员账号不受封禁登录限制） | 已实现 `GET/POST /api/admin/risk.php`（`add_blacklist` / `add_temp` / `remove`） | 已完成 |

---

## 三、前台公共页 / 其他

| 功能 | 前端现状 | 缺少的后端能力 | 建议接口 / 契约（供后端参考） | 优先级 |
|---|---|---|---|---|
| 论坛 `/bbc` | 「建设中」占位页；导航与登录态正常 | 帖子 / 回复 / 审核 / 版块权限 / 搜索 | 独立阶段规划（评论须自建 PHP，不用 Giscus） | P2 |
| OIDC 实际联调 | 登录页按钮按 `/api/auth/providers.php` 显隐，OIDC 发起与回调接口已预留；当前 `oidc.enabled = false` | **非接口缺口**：需要真实 Halo 实例与 `halo-plugin-oidc-server`，并在 `api/config.local.php` 填写凭据 | 配置后按 `api/README.md` 第 6 节联调；前端无需再改代码（如需展示绑定状态则依赖上表「身份认证」接口） | — |

---

## 四、不依赖后端、但尚未实现的前端项（非接口阻塞，另行排期）

> 以下不需要后端接口，属于纯前端工作；记录在此避免与「缺后端」混淆。

| 项 | 现状 | 说明 |
|---|---|---|
| `/about` 关于页 | 「建设中」占位 | 静态内容：站点介绍、版本展示、数据说明、贡献者 / 仓库入口 |
| 主题模块收敛（P2） | `theme.js`、`uc.js`、`console.js` 三处各自实现 `site-theme` | 统一 `window.Theme`（`getChoice / effective / apply / setChoice / onChange`） |
| 前端 2FA 细节（DB-09 剩余） | `auth.js setUser()` 未缓存 2FA 字段；登录页 2FA 过期 / 超限仍停验证码步骤 | 登录 2FA 过期 / 超限后切回登录步骤；`setUser` 缓存 2FA 字段（与 `/api/auth/me.php` 返回一致） |
| 后端备案项（非前端） | — | ① bcrypt 仅取前 72 字节（`config.php` 密码 max=257）；② `api/tools/set_role.php` 生产需禁止 Web 访问（见 `agent/review.md` 4.6） |

---

## 五、后端接口通用约定（建议）

- 响应：成功 `{ "ok": true, ... }`；失败 `{ "ok": false, "code": "...", "message": "..." }`；HTTP 状态语义与现有一致（400 参数 / 401 未登录 / 403 无权限 / 404 / 409 冲突 / 500）。
- 鉴权：所有写接口必须校验会话与角色（管理员接口要求 `role` 为 `super_admin` 或兼容的 `admin`，当前管理接口已统一由 `gc_require_admin()` 校验）；沿用 `gc_require_same_origin()`；前端守卫不作为权限依据。
- 防滥用：验证码 / 登录类接口限流；上传限制 MIME、体积、文件名随机化，存储目录禁止脚本执行。
- 前端渲染：动态内容一律 `textContent`；`link` / `img` URL 仅允许 `http(s)://` 或站内相对路径；`?q=` 回填用 `.value`（已在 `agent/review.md` 列为硬性要求）。
- 数据契约：游戏记录仍保持 `name / img / author / desc / link` 五个字符串字段；新增字段需先更新 `docs/` 与本文件。

---

## 六、变更记录

- **2026-12-26**：创建本文件；同日完成「现有认证后端 ↔ 前端」收口（登录/注册 redirect 保留与已登录跳转、退出失败处理、401 统一跳转、`/uc` 管理员入口按角色显示、`/console` 移除演示用户与写死用户数），除此之外的能力均在本文件登记。
- **2026-12-26（用户管理）**：新增 `api/lib/admin.php`、`api/admin/users.php`、`api/admin/user.php`、`api/admin/stats.php`；`/console` 用户管理从空态占位改为真实列表（搜索/筛选/分页/角色/启用禁用），总览注册用户显示真实数（待审评论仍占位）；同步 `api/README.md`、`README.md`、`CHANGELOG.md`、`jjwd/rh.md`、`jjwd/jq.md`。
- **2026-12-26（安全能力，0.2.0）**：新增 TOML 运行期配置（`settings.toml`）、邮箱后缀白名单、SMTP 与邮箱验证码、验证码按 IP 频控及超限自动临时封禁、风控面板与日志、2FA（TOTP / 邮箱验证码）、登录设备与会话撤销、管理员新增用户与 SMTP 测试；同步更新 `VERSION`、`assets/js/config.js`、`CHANGELOG.md`、`api/README.md`、`README.md`、`api/sql/schema.*.sql`、`jjwd/rh.md`、`jjwd/jq.md`。`ooi.md` 中「身份认证（2FA）」「登录设备」「站点安全设置」「风控」「管理员新增用户」已标记完成；仍保留改绑邮箱、消息、通知配置、OIDC 绑定、头像/背景、评论与游戏持久化等未实现项。
- **2026-12-27**：以代码为准复核后同步过时文档 —— `jjwd/rh.md` 修正 `/uc` 标签页（身份认证 / 登录设备已接真实接口、通知配置仍空态）、修改邮箱描述（改绑接口未提供，而非邮件验证码服务未接入）、TODO 章节、版本号 0.2.0、目录树；`demo/demo-user.md` 升级至 0.2.0 策略（邮箱后缀白名单 / 邮箱验证码 / 2FA / 登录设备 / 风控 / SMTP / 管理后台）。本文件能力清单与代码一致，未改条目。
- **2026-12-28**：`/hot` 全部游戏列表页（读取 `data/all.json`、`?q=` 搜索、弹窗）与 `404.html` 已完成，移出本清单待办；导航搜索框仅 `/hot`、`404.html` 已接线，其余 6 页待办；纯前端待办编号对齐 `agent/plan.md`（F2-F6）。
- **2026-12-28（续）**：全站导航搜索补齐（`index / about / bbc / login / register` 均接 `/hot/?q=`）并新增 `assets/js/site-search.js` 适配层（`config.searchEndpoint` 预留后端搜索）；无障碍优化完成（`assets/js/a11y.js`、`/uc` 下拉键盘导航、占位入口改 `<button>`、toast `aria-live`、错误 `role="alert"`）。本清单移除「全站导航搜索」「无障碍优化」两项。
- **2026-12-30（游戏/热门持久化）**：新增 `api/lib/games.php`、`api/admin/games.php`、`api/admin/hot.php`；`/console` 游戏管理与热门推荐接入真实接口并移除 `localStorage['console-draft']` 草稿与「重置演示」（改为「刷新数据」）；写入采用 `api/storage/games.lock` 串行锁、`data/*.json` 临时文件原子替换与 `api/storage/backups/` 备份（保留最近 20 组）。本清单移除「游戏管理」「热门推荐」两项。
