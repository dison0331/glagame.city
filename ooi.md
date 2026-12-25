# 无后端能力清单（ooi.md）

> 用途：记录**前端已有或规划中、但后端（`api/`）尚未提供接口**的功能，作为后续后端补齐与前端接入的对照清单。
> 更新时间：2026-12-26
> 基线：`main` 分支（`3c22120` 之后的本轮前端收口改动）
> 原则：**不伪造数据、不做假保存**；无接口的能力在前端保持明确空态 / 禁用 / 「待接口」提示，待后端接口落地后再接。

---

## 0. 当前后端已完成的边界

`api/` 目前只覆盖**认证域**：

- 接口：`/api/auth/register.php`、`login.php`、`logout.php`、`me.php`、`profile.php`、`password.php`、`providers.php`；OIDC 预留 `/api/oidc/login.php`、`/api/oidc/callback.php`；CLI `api/tools/set_role.php`。
- 数据表：`gc_users`、`gc_user_identities`。
- 前端已与上述能力接轨：注册 / 登录 / 退出 / 会话守卫 / 资料修改 / 密码修改 / 管理员角色守卫 / 公共导航账户区 / 登录页 OIDC 按钮显隐。

**以下均为当前后端没有的能力**（按模块分组，优先级参考 `agent/review.md` 建议：管理员用户/统计 → 游戏/热门持久化 → 消息 → 邮件改绑 → 其他）。

---

## 一、用户中心 `/uc`

| 功能 | 前端现状 | 缺少的后端能力 | 建议接口 / 契约（供后端参考） | 优先级 |
|---|---|---|---|---|
| 修改电子邮箱 | 弹窗、字段校验、60s 倒计时界面均在；点击「发送验证码」/ 提交时明确提示「邮件验证码服务尚未接入，暂未开放」，不做假修改（`assets/js/uc.js`） | 邮件验证码发送与校验、改绑邮箱、密码确认、发送限流 / 过期时间；注册目前 `email_verified` 恒为 0（仅 OIDC 已验证邮箱可能为 1） | `POST /api/auth/email/send-code.php { email }`；`POST /api/auth/email/verify.php { email, code, password }` → `{ ok, user }`；需登录、同源校验、验证码有效期（如 10 分钟）与频率限制 | P1 |
| 消息中心 | 未读/已读切换、选择、行内删除、标记已读、全部已读、删除选中交互齐全；`MSG_DATA = []`，未读 0 / 已读 0，空态「暂无消息」 | 消息存储、列表查询、已读/全部已读、删除（单条/批量） | `GET /api/messages.php?status=unread|read` → `{ ok, items: [{ id, read, time, subject, sender, listTitle, excerpt, headline, lines: [], link }] }`；`POST /api/messages/read.php { ids?: [], all?: true }`；`DELETE /api/messages.php { ids: [] }` | P1 |
| 通知配置 | 「通知配置」标签页为空态卡片：「暂无通知配置」 | 通知渠道/事件偏好模型与读写接口 | `GET /api/auth/notifications.php`；`POST /api/auth/notifications.php { ...prefs }` | P2 |
| 身份认证（第三方绑定 / 2FA） | 「身份认证」标签页为空态卡片；登录页 OIDC 按钮仅按 `providers.php` 显隐，无绑定管理 | OIDC 身份列表、绑定 / 解绑；两步验证（如后续需要） | `GET /api/auth/identities.php`；`POST /api/auth/identities/unbind.php { provider, id }`；两步验证另行规划 | P2 |
| 登录设备 | 「登录设备」标签页为空态卡片：「当前设备：本机浏览器」 | 会话/设备列表（设备名、IP、时间、当前设备标记）、下线其他设备 | `GET /api/auth/sessions.php` → `{ ok, sessions: [...] }`；`DELETE /api/auth/sessions.php?id=`；需服务端记录会话元数据 | P2 |
| 修改头像（`docs/idea.md` 5.4） | 未实现 | 图片上传、存储、校验（类型/大小/裁剪）、用户头像字段 | `POST /api/auth/avatar.php`（multipart 或 base64）；存储目录禁止公网脚本执行；`gc_users` 增加 `avatar_url` 等字段 | P2 |
| 修改个人中心背景（`docs/idea.md` 5.5） | 未实现 | 背景图上传 / 存储 / 用户偏好字段 | `POST /api/auth/background.php` 或并入资料接口扩展字段 | P2 |
| 文章 / 收藏和点赞（侧栏） | 占位入口，点击轻提示「暂未开放」 | 文章、收藏、点赞的数据模型与接口 | 独立阶段规划（`/api/articles`、`/api/favorites` 等） | P2 |

---

## 二、管理后台 `/console`

| 功能 | 前端现状 | 缺少的后端能力 | 建议接口 / 契约（供后端参考） | 优先级 |
|---|---|---|---|---|
| 总览 · 注册用户 / 待审评论统计 | 全部游戏 / 热门数量来自 `data/all.json`、`data/hot.json`；注册用户、待审评论显示「–」并标注「待用户统计接口 / 待评论接口」（已移除写死的演示值） | 管理员统计接口 | `GET /api/admin/stats.php` → `{ ok, stats: { games, hot, users, pendingComments } }` | P0 |
| 用户管理 | 已移除静态演示行，改为空态占位：「用户列表、角色与账号状态管理需要后端管理员接口支持」；接口接入前提权请用 `php api/tools/set_role.php <账号> super_admin` | 管理员用户列表（搜索/分页）、角色修改、禁用/启用；服务端管理员鉴权 | `GET /api/admin/users.php?q=&page=&pageSize=` → `{ ok, items: [{ id, uuid, username, email, displayName, role, status, createdAt, lastLoginAt }], total }`；`POST /api/admin/user.php { id, role?, status? }`；禁止自降/自禁，仅 `super_admin` | P0 |
| 游戏管理 | 读取 `data/all.json` + `data/hot.json`；新增/编辑/删除/热门开关写入浏览器 `localStorage['console-draft']`，可导出 JSON / 重置演示；不改服务器文件 | 游戏数据持久化（写数据库或受控写入 `data/*.json`）、并发/备份、管理员鉴权 | `GET/POST/PUT/DELETE /api/admin/games.php`（字段仍为 `name/img/author/desc/link` 五项字符串）；或由产品确认「导出 JSON 后人工替换」为最终流程 | P1 |
| 热门推荐 | 上移 / 下移 / 移除热门仅改本地草稿，导出 `hot.json` | 热门顺序持久化 | `PUT /api/admin/hot.php { names: ["…"] }`（需校验全部存在于 `all.json` 且不重复） | P1 |
| 评论审核 | 空态占位：「评论功能将由自建 PHP 后端提供」 | 评论存储、审核（通过/驳回/删除/回复）与列表筛选 | `GET /api/admin/comments.php?status=pending|approved|rejected&page=`；`POST /api/admin/comment.php { id, action }` | P1 |
| 站点设置 | 只读展示 `SITE_CONFIG`（标题 / 副标题 / 数据地址 / 版本号） | 站点配置保存接口（或明确保持 `config.js` 静态只读） | `GET/POST /api/admin/settings.php`，字段白名单、长度/格式校验、防注入 | P2 |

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
| `/hot` 全部游戏列表页 | 「建设中」占位 | 可读 `data/all.json` 纯前端实现（卡片、搜索、弹窗）；对应 `agent/plan.md` M2 |
| `/about` 关于页 | 「建设中」占位 | 静态内容，对应 M2 |
| 全站导航搜索框 | `onsubmit="return false;"` 未接线 | 可跳 `/hot/?q=…`，对应 M2 |
| 主题模块收敛（P2） | `theme.js`、`uc.js`、`console.js` 三处各自实现 `site-theme` | 统一 `window.Theme`，M3 单独一轮（`agent/review.md` 建议） |
| 无障碍优化（P3） | 编辑下拉无方向键；占位入口使用 `<a href="#">` 等 | M3 单独一轮 |
| 后端备案项（非前端） | — | ① bcrypt 仅取前 72 字节（`config.php` 密码 max=257）；② `api/tools/set_role.php` 生产需禁止 Web 访问（见 `agent/review.md` 4.6） |

---

## 五、后端接口通用约定（建议）

- 响应：成功 `{ "ok": true, ... }`；失败 `{ "ok": false, "code": "...", "message": "..." }`；HTTP 状态语义与现有一致（400 参数 / 401 未登录 / 403 无权限 / 404 / 409 冲突 / 500）。
- 鉴权：所有写接口必须校验会话与角色（管理员接口要求 `role === 'super_admin'`）；沿用 `gc_require_same_origin()`；前端守卫不作为权限依据。
- 防滥用：验证码 / 登录类接口限流；上传限制 MIME、体积、文件名随机化，存储目录禁止脚本执行。
- 前端渲染：动态内容一律 `textContent`；`link` / `img` URL 仅允许 `http(s)://` 或站内相对路径；`?q=` 回填用 `.value`（已在 `agent/review.md` 列为硬性要求）。
- 数据契约：游戏记录仍保持 `name / img / author / desc / link` 五个字符串字段；新增字段需先更新 `docs/` 与本文件。

---

## 六、变更记录

- **2026-12-26**：创建本文件；同日完成「现有认证后端 ↔ 前端」收口（登录/注册 redirect 保留与已登录跳转、退出失败处理、401 统一跳转、`/uc` 管理员入口按角色显示、`/console` 移除演示用户与写死用户数），除此之外的能力均在本文件登记。
