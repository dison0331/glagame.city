# Demo 用户与登录态策略说明

> 适用项目：E:\gla（雾港·纸月 — Galgame 收录展示站）
> 更新时间：2026-12-24
> 状态：**前端演示阶段**，PHP 7.4 统一登录后端尚未接入；以下仅用于本地演示与联调，不具备真实安全性。

---

## 一、一句话概括

当前登录态完全由浏览器 `localStorage['site-auth']` 模拟：登录页不校验真实密码，用户名决定角色（`admin` / `administrator` 为超级管理员，其余为普通用户）；`/uc` 要求已登录，`/console` 要求超级管理员。

---

## 二、涉及文件

| 文件 | 作用 |
|---|---|
| `assets/js/auth.js` | 登录态读写与守卫：`window.Auth`（`KEY='site-auth'`、`get / isLoggedIn / isAdmin / login / logout / loginUrl / requireLogin / requireAdmin / safeRedirect`） |
| `login/index.html` | 演示登录入口：非空校验通过后调用 `Auth.login()` 并按角色跳转 |
| `uc/index.html` | 用户后台 `/uc`：`<head>` 调用 `Auth.requireLogin()` |
| `console/index.html` | 管理后台 `/console`：`<head>` 调用 `Auth.requireAdmin()` |
| `assets/js/uc.js` | `/uc` 交互；`initLogout` 清除登录态后跳 `/login`；`initAdminInfo` 不适用（uc 显示静态资料） |
| `assets/js/console.js` | `/console` 交互；`initAdminInfo` 用 `Auth.get()` 填充侧栏管理员名称与 @用户名 |

---

## 三、登录与角色规则（`login/index.html`）

1. 表单校验：账号、密码非空（邮箱格式按输入类型校验），不校验真实密码。
2. 角色判定（用户名转小写后）：

| 输入用户名 | `role` | `displayName` | 默认跳转 |
|---|---|---|---|
| `admin` / `administrator` | `super_admin` | `风铃` | `/console/`（自动规范为 `/console/?view=dashboard`） |
| 其他任意非空用户名 | `user` | 输入的用户名 | `/uc/`（自动规范为 `/uc/?view=profile&tab=detail`） |

3. `redirect` 参数：若登录地址带 `?redirect=`，校验通过后优先跳回该站内路径（`Auth.safeRedirect(fallback)` 仅允许以 `/` 开头且非 `//`、`/\` 的站内地址）；否则使用上表默认跳转。
4. 每次登录都会覆盖旧的 `site-auth`。

---

## 四、本地存储结构与重置

- Key：`localStorage['site-auth']`
- JSON 结构：

```json
{
  "loggedIn": true,
  "username": "admin",
  "email": "",
  "role": "super_admin",
  "displayName": "风铃",
  "loginAt": 1766500000000
}
```

- 判定逻辑：
  - `Auth.isLoggedIn()` ⇔ `loggedIn === true`；
  - `Auth.isAdmin()` ⇔ `role === 'super_admin'`；
  - `Auth.logout()` 直接 `localStorage.removeItem('site-auth')`。
- 手动重置（浏览器控制台或 DevTools → Application → Local Storage）：
  - 退出登录：删掉 `site-auth` 即可；或清空站点 localStorage（也会清掉主题选择 `site-theme`）。
- 相关本地存储：
  - `site-theme`：主题选择 `light | dark | system`（全站共用）；
  - `console-draft`：管理后台游戏数据草稿（见第六节）。

---

## 五、页面守卫

| 页面 | 调用 | 未满足条件时的行为 |
|---|---|---|
| `/uc` | `Auth.requireLogin()` | 未登录：`location.replace('/login?redirect=' + encodeURIComponent(pathname + search))` |
| `/console` | `Auth.requireAdmin()` | 未登录：同上跳 `/login?redirect=…`；已登录但 `role !== 'super_admin'`：`location.replace('/uc/?view=profile&tab=detail')` |
| 退出登录 | 侧栏「退出登录」 | `Auth.logout()` 后跳 `/login` |

说明：守卫在页面 `<head>` 中同步执行（`auth.js` 同步加载），未通过时立即整页跳转，不渲染受保护内容。

---

## 六、演示数据与登录态的关系（目前是分离的）

| 位置 | 展示内容 | 是否随登录用户变化 |
|---|---|---|
| `/uc` 页面资料（侧栏、顶栏、详情表、弹窗默认值） | 固定演示资料：显示名称 `风铃`、用户名 `demouser`、邮箱 `demouse@example.com`、角色 `超级管理员` | 否（无论谁登录都显示这套） |
| `/uc` 资料修改 / 改密 / 改邮箱 | 仅前端校验 + 回写当前页面 DOM；刷新后还原（不落库） | — |
| `/uc` 消息中心 | `uc.js` 中 `MSG_DATA = []`，空数据，不预置示例通知 | — |
| `/console` 侧栏管理员信息 | `Auth.get()` 的 `displayName`（缺省 `username`）与 `@username` | 是 |
| `/console` 用户管理列表 | 静态演示 1 条：风铃 / demouser / demouse@example.com / 超级管理员 / 2026-11-28 03:01 | 否 |
| `/console` 游戏与热门管理 | 读取 `data/all.json` + `data/hot.json`，改动写入 `localStorage['console-draft']`（`{ all, hot }`）；可「导出 JSON」或「重置演示」 | 否 |

---

## 七、典型测试路径

1. **未登录访问 `/console/`** → 应跳到 `/login/?redirect=%2Fconsole%2F`（或 `/login?redirect=…`）。
2. **用用户名 `admin` + 任意非空密码登录** → 进入 `/console/?view=dashboard`；侧栏显示 风铃 / `@admin`。
3. **在 `/console/` 点击「退出登录」** → 清除 `site-auth`，跳 `/login`；再访问 `/console/` 应被拦截。
4. **用普通用户名（如 `tester`）登录** → 进入 `/uc/?view=profile&tab=detail`；此时直接访问 `/console/` 应被送回 `/uc/`。
5. **未登录访问 `/uc/`** → 跳 `/login?redirect=…`；登录后跳回原地址。
6. **登录页带 `?redirect=/console/?view=games`**：普通用户登录会跳往 `/console/…`，随即被 `requireAdmin` 送回 `/uc/`；`admin` 登录则直达。

---

## 八、安全边界（务必注意）

- 登录标记保存在浏览器 localStorage，**用户可自行伪造/修改**；`admin` 判定只是命名约定，不是安全机制。
- 不要在生产环境依赖前端守卫或 localStorage 中的 `role` 做权限控制。
- 守卫仅用于演示阶段的页面跳转体验。

---

## 九、后端接入迁移清单（PHP 7.4）

1. 登录页改为提交 `POST /login`（邮箱/用户名 + 密码），后端校验密码（加盐哈希存储）、建立服务端 Session。
2. `/uc`、`/console` 的访问控制改由服务端 Session + 角色（RBAC）判定；未登录由后端 302 到 `/login`，非管理员 302 到 `/uc/`。
3. `assets/js/auth.js`：`get() / isLoggedIn() / isAdmin()` 改为读取服务端登录态（接口或模板注入）；`login/logout` 改为调用后端接口；`requireLogin/requireAdmin` 可保留为前端兜底或移除。
4. 移除演示规则：用户名 `admin` 自动成为超级管理员、登录不校验密码。
5. `/uc` 的资料/密码/邮箱、`/console` 的游戏数据、用户管理、站点设置全部改为后端持久化；`console-draft` 与导出 JSON 仅作为过渡演示。
6. 统一登录口径（见 `docs/idea.md`）：主站独立注册/登录，邮箱作为账号，密码加盐加密存储；不与「风铃的博客」登录系统绑定（可选绑定，默认不绑定）。

---

## 十、常见问题

- **为什么用 `admin` 登录后 `/uc` 显示的还是 demouser？**
  `/uc` 资料页目前是静态演示资料，未与登录账号联动；仅 `/console` 侧栏读取 `site-auth` 的名称。
- **为什么普通用户直接打不开 `/console`？**
  `console/index.html` 的 `Auth.requireAdmin()` 会把非 `super_admin` 送回 `/uc/`。
- **如何切换角色？**
  退出登录后换用户名重新登录（`admin` / `administrator` = 管理员，其余 = 普通用户）。
- **修改资料/密码/邮箱、游戏变更为什么刷新就没了？**
  后端未接入；`/uc` 表单只做前端回写，`/console` 游戏改动在 `console-draft`（可用导出 JSON 保留，或手动替换 `data/*.json`）。
