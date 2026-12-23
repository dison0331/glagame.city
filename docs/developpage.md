# 部署站-静态部署页V1
请你编写一个PHP 7.4网站，作为免费的静态HTML GalGame部署网站
CSS STYLE HTML文件分离
网站部署于 p.galgame.city，以下是页面安排：

## 页面布局

### 主页 p.galgame.city
    顶部展示网站标题 {site_title}
    下方是一个输入框，用于输入部署路径；右侧是“进入”按钮（窄设备时按钮位于输入框下方）
    输入框与标题属于同一个板块，设置亚克力蒙版的背景图片
    向下滚动，下方开一个新的纯色背景板块，写“关于本站”与“自己注册、发布的方式”，
    下方携带按钮“注册/登录”，点击后跳转 ./in 来到注册/登录页面

### 登录页面 ./in
    登录继承主站点的统一登录系统（直接复用主站账号，不单独建账号）
    - 部署站不建用户表、不提供注册入口；注册 / 登录 / 改密 / 找回密码全部在主站 galgame.city 完成
    - ./in 只负责登录态检查与 ticket 回调：未登录跳主站登录页，已登录则进入后台
    - 用户角色（user / admin）以主站返回为准，同步到部署站用于后台权限判断

### 后台
    管理员与用户使用同一个后台，不做两套页面，仅通过角色权限区分可见/可用功能。

    用户视角（登录后）：
        - 我的部署：查看自己已发布的静态站点列表（名称 / 路径 / 状态 / 更新时间）
        - 新建部署：上传或填写静态 HTML 资源与部署路径
        - 编辑部署：修改名称、路径、简介、外链、更新资源
        - 删除部署：删除自己名下的部署记录
        - 审核记录：查看自己提交的部署审核状态与驳回原因
        - 账户设置：复用主站统一登录系统的账户信息

    管理员视角（同后台 + 额外权限）：
        - 审核：通过 / 驳回用户提交的部署（可填写驳回原因）
        - 修改：修改任意用户部署的信息（名称 / 路径 / 外链 /归属等）
        - 下架 / 删除：下架或删除任意部署
        - 上传新的页面并设置归属
        - 用户管理：查看用户（及其部署内容）、启用 / 禁用用户
        - 预设外链管理：设置部署路径对应的外链地址

#### 角色权限对照
|  功能  |  用户  |  管理员  |
|--------|--------|----------|
|  查看自己的部署  |  ✓  |  ✓  |
|  新建 / 编辑 / 删除自己的部署  |  ✓  |  ✓  |
|  查看自己的审核状态  |  ✓  |  ✓  |
|  审核（通过 / 驳回）  |  ✗  |  ✓  |
|  修改任意用户的部署  |  ✗  |  ✓  |
|  下架 / 删除任意部署  |  ✗  |  ✓  |
|  预设外链管理  |  ✗  |  ✓  |

#### 部署记录字段
|  字段  |  类型  |  说明  |
|--------|--------|--------|
| path   | string | 部署路径，对应 p.galgame.city/{PATH} |
| name   | string | 部署名称 |
| owner  | string | 所属用户（复用主站账号） |
| link   | string (URL) | 预设外链（可选，优先于本地路径跳转） |
| status | string | 审核状态：pending / approved / rejected |
| reason | string | 驳回原因（可选） |
| time   | string | 更新时间 |

## 逻辑规划

### 逻辑1：部署路径校验
    点击“进入”后，检查该地址是否存在：
    存在则跳转 p.galgame.city/{PATH} 或提前设置的外链；
    不存在则给出提示。

```javascript
    // 伪逻辑
    if (exists(path)) {
        // 有外链则优先跳转外链，否则跳转 p.galgame.city/{PATH}
    } else {
        // 提示“该地址不存在”
    }
```

### 逻辑2：自适应布局
    根据页面宽度自动切换输入框与按钮的排列方式（窄设备按钮在输入框下方）

    逻辑：
```javascript
    if (window.innerWidth < 768) {
        // 窄设备：按钮在输入框下面
    }
    else if (window.innerWidth >= 768) {
        // 桌面端：按钮在输入框右侧
    }
```

### 逻辑3：后台权限校验
    用户与管理员共用同一后台页面，进入后台时按角色渲染功能：
    - 普通用户：只能操作自己名下的部署
    - 管理员：额外显示审核、修改、下架、删除等操作入口
    - 后台操作需校验登录态与角色，越权请求直接拒绝

```javascript
    if (role === 'admin') {
        // 显示审核、修改、删除、用户管理等权限
    } else if (role === 'user') {
        // 仅显示我的部署、新建、编辑（仅本人）
    }
```

### 逻辑4：审核状态流转
```mermaid
stateDiagram-v2
    [*] --> pending: 用户新建 / 编辑提交
    pending --> approved: 管理员审核通过
    pending --> rejected: 管理员审核驳回
    rejected --> pending: 用户修改后重新提交
    approved --> pending: 用户再次修改
```
    只有 approved 的部署才会在 p.galgame.city/{PATH} 正常访问。

### 逻辑5：统一登录（复用主站账号）
    部署站与主站共用 galgame.city 同一套账号体系，不单独建账号、不单独存密码。
    登录、注册、找回密码、退出登录均由主站负责，部署站只负责校验并保持登录态。

#### 方案选择
|  方案  |  适用条件  |  说明  |
|--------|------------|--------|
|  一次性 ticket 回调（推荐）  |  主站与部署站分项目、分目录部署  |  主站签发短时 ticket，部署站服务端校验后建立本地会话  |
|  同域 Cookie 共享会话  |  两端在同一服务器、同一 PHP 会话存储  |  session.cookie_domain=.galgame.city，统一 session.name / save_path（或 Redis / DB），部署站直接 session_start() 读取  |
|  跨域 JWT Cookie  |  同主域名  |  主站签发 HS256 JWT 写入 .galgame.city Cookie，部署站用同一密钥验签  |

    本项目采用“一次性 ticket 回调”方案：主站与部署站只通过 HTTPS 接口交换 ticket，
    不共享 Cookie，也不共享数据库连接。

#### 登录流程
```mermaid
sequenceDiagram
    participant U as 用户浏览器
    participant P as 部署站 p.galgame.city
    participant M as 主站 galgame.city
    U->>P: 访问 ./in 或后台
    P->>P: 检查本地会话
    alt 未登录
        P-->>U: 302 跳转 https://galgame.city/login?redirect=https://p.galgame.city/in
        U->>M: 输入主站账号密码登录
        M->>M: 校验 redirect 白名单，生成一次性 ticket（60s）
        M-->>U: 302 跳回 https://p.galgame.city/in?ticket=xxx
        U->>P: 携带 ticket 访问 ./in
        P->>M: 服务端 POST /api/sso/verify（ticket + app_secret 签名）
        M-->>P: 返回 uid / username / email / role / status，并作废 ticket
        P->>P: 建立本地会话 p_sid（HttpOnly Cookie）
        P-->>U: 302 进入后台
    else 已登录
        P-->>U: 直接进入后台
    end
```

#### 接口规划
|  接口  |  方法  |  所属  |  说明  |
|--------|--------|--------|--------|
|  /login?redirect=  |  GET / POST  |  主站  |  现有统一登录入口，redirect 扩展支持白名单内的子域地址  |
|  /api/sso/verify  |  POST  |  主站  |  用 ticket + 签名换取用户信息，ticket 一次性有效  |
|  /api/sso/logout  |  POST  |  主站  |  可选：校验用户是否已在主站退出 / 通知部署站清理会话  |
|  ./in  |  GET  |  部署站  |  登录入口：检查会话 / 接收 ticket / 跳转主站登录  |
|  /api/session.php  |  GET  |  部署站  |  返回当前登录用户（uid、username、role），未登录返回 401  |
|  /api/logout.php  |  POST  |  部署站  |  清理部署站本地会话，再跳主站退出  |

#### 会话与角色同步
    - 部署站本地会话只存 uid、username、role、login_at 等必要字段，不存密码、不存主站 token
    - 角色 role 以主站返回为准：admin 拥有审核 / 修改 / 删除等权限，user 只能管理自己名下的部署
    - 用户在主站被禁用（status != active）时，verify 失败并拒绝登录
    - 会话有效期与主站保持一致（如 7 天）；主站退出时，部署站提供“退出登录”同步跳回主站 /logout
    - 后台每次敏感操作由 PHP 服务端重新校验会话与角色，不信任前端隐藏按钮

#### 前端对接（沿用主站 auth.js 约定）
    主站现有 auth.js 用 localStorage 演示登录态，loginUrl() 生成 /login?redirect=，
    safeRedirect() 只放行站内路径；后端接入后改为读取服务端会话，部署站复用同样约定：

```javascript
    // 部署站前端（概念）
    fetch('/api/session.php', { credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (user) {
            if (!user) {
                // 未登录 → ./in → 主站 /login?redirect=https://p.galgame.city/in
                location.href = './in';
                return;
            }
            // user.role === 'admin' 时显示审核 / 修改 / 删除入口
        });
```

#### 安全要求
    - 全链路 HTTPS；ticket 使用 random_bytes 生成，60 秒内有效、用后即删、一次性
    - verify 接口使用 app_secret 签名（HMAC）校验来源，app_secret 仅保存在两端服务端配置
    - redirect 白名单只允许 galgame.city 与 *.galgame.city，拒绝 //host 与外域地址，防开放重定向
    - 会话 Cookie 设置 HttpOnly、Secure、SameSite=Lax；登录成功后 session_regenerate_id
    - 部署站不存密码、不复制主站用户表；改密码 / 改资料跳转主站 /uc 处理，部署站只读展示
