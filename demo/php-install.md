# PHP 安装与运行指南（面向本项目 `api/` 后端）

> 适用对象：第一次在本机跑起 `/api/` 后端（注册、登录、`/uc` 资料、`/console` 权限）的开发者与部署者。
> 相关文件：`api/README.md`（后端部署与 OIDC 说明）、`api/config.php`（配置入口）、`demo/demo-user.md`（账号与登录策略）。
> 适用范围：本地开发（Windows / macOS / Linux）、宝塔面板生产部署。

---

## 1. 先搞清楚项目要求

- **版本**：PHP **7.4 及以上**。PHP 7.4 已停止官方维护，新装环境建议直接装 **8.2 / 8.3 / 8.4**；本项目代码按 7.4 兼容写法编写，8.x 通常可直接运行。
- **必须开启的扩展**：

| 扩展 | 用途 | 本地 SQLite 模式 | 生产 MySQL 模式 |
|---|---|---|---|
| `pdo_sqlite` | 本地默认数据库（`api/storage/users.sqlite`） | 必需 | 不需要 |
| `pdo_mysql` | 生产 MySQL | 不需要 | 必需 |
| `curl` | OIDC 请求 Halo、JWKS 拉取 | 建议 | 必需 |
| `openssl` | HTTPS、OIDC 验签 | 建议 | 必需 |
| `mbstring` | 字符串长度/编码处理 | 必需 | 必需 |
| `json` | 接口 JSON 编解码 | 必需（PHP 8 起内置常开） | 必需 |
| `session` | `gc_session` 会话 | 必需（默认内置） | 必需 |

- **不需要**：Composer、Node、Python。后端是纯 PHP + PDO，零第三方依赖。
- **注意**：`python demo/serve.py` **只预览静态页面，不执行 PHP**。用它访问 `/login`、`/register`、`/uc`、`/console` 时，认证接口会失败。要跑完整功能必须用 PHP 内置服务器或正式 Web 服务器（Nginx/Apache + PHP）。

---

## 2. 先检查本机是否已经装了 PHP

> **自动检测（推荐，Windows）**：无需手动逐条敲命令，可直接双击 `demo/check-php/check-php.bat`，或在项目根目录执行：
> ```powershell
> powershell -NoProfile -ExecutionPolicy Bypass -File .\demo\check-php\check-php.ps1
> # 机器可读输出（供其它脚本调用）
> powershell -NoProfile -ExecutionPolicy Bypass -File .\demo\check-php\check-php.ps1 -Json
> ```
> Linux（bash）使用同目录的 `demo/check-php/check-php.sh`，无需安装任何依赖（只用 bash 与 coreutils）：
> ```bash
> bash demo/check-php/check-php.sh
> bash demo/check-php/check-php.sh --json
> ```
> 两个脚本检测项一致、输出结构一致（`status / item / detail / advice`）；退出码 `0` 表示无 FAIL（允许 WARN），`1` 表示存在 FAIL。检测项：PHP 可执行文件是否在 PATH、版本是否 ≥ 7.4、`php.ini` 是否加载、必需扩展（按当前 SQLite/MySQL 驱动判断）、项目文件完整性、`api/storage` 可写性、8000 端口是否被占用。
> 也可在项目根目录运行 `python run.py`（跨平台开发助手）：菜单 1 检查 PHP、2 启动 PHP 服务端、3 启动前端预览、4 查看服务、5 终止全部、6 按 PID 停止指定服务端（2、3 支持自定义端口，默认 8000；状态与日志在 `demo/run/`）。

打开终端（Windows 用 PowerShell 或 Git Bash，macOS/Linux 用 Terminal）：

```bash
php -v
php -m
```

- `php -v` 输出 `PHP 8.x.x ...` → 已安装，跳到第 5 节验证扩展。
- 提示 `command not found` / `不是内部或外部命令` → 按第 3 节安装。

---

## 3. Windows 安装（三选一）

### 方式 A：官方压缩包手动安装（推荐，干净可控）

1. **下载**：打开 <https://windows.php.net/download/>，选择 **PHP 8.x → Non Thread Safe (NTS) → x64 → Zip**（不要选 TS 版本，内置服务器用不上）。
2. **解压**：解压到固定目录，例如 `C:\php`（路径不要带中文和空格），确认目录里有 `php.exe`、`php.ini-development`、`ext\` 文件夹。
3. **生成配置文件**：把 `C:\php\php.ini-development` 复制为 `C:\php\php.ini`。
4. **编辑 `C:\php\php.ini`**（记事本或 VS Code 均可），确认/取消以下行的注释：
   ```ini
   extension_dir = "ext"
   extension=pdo_sqlite
   extension=pdo_mysql
   extension=curl
   extension=mbstring
   extension=openssl
   extension=fileinfo
   date.timezone = Asia/Shanghai
   ```
   > Windows 下扩展基本都已随包提供，只需在 `php.ini` 里取消 `;extension=...` 前的分号（`pdo_sqlite`、`sqlite3` 在 `php.ini-development` 中通常默认已启用）。`json`、`session` 在 PHP 8 中内置，无需配置。
5. **加入 PATH**（方便任何目录直接执行 `php`）：
   - 图形界面：`Win + R` → `sysdm.cpl` → 高级 → 环境变量 → 系统变量 `Path` → 新建 `C:\php` → 确定。
   - 或 PowerShell（管理员，当前会话生效可直接用）：
     ```powershell
     setx PATH "$env:PATH;C:\php" /M
     ```
   - **重新打开终端** 后再执行 `php -v`。
6. **可能缺的运行库**：若启动报 `VCRUNTIME140.dll 找不到` 或 `api-ms-win-crt-*.dll 缺失`，安装微软 **Visual C++ 2015–2022 Redistributable (x64)**：<https://aka.ms/vs/17/release/vc_redist.x64.exe>。

### 方式 B：Laragon（Windows 一键集成环境，适合开发）

1. 下载安装 [Laragon](https://laragon.org/download/)（Full 版，自带 PHP 8.x、Nginx/Apache、MySQL）。
2. 安装后启动 Laragon，菜单 `PHP → Version` 可切换版本；确认 `php -v` 在 Laragon 终端中可用。
3. 把项目目录 `E:\gla` 放/链接到 Laragon 的 `www` 下，或直接用内置服务器方式运行项目（见第 5 节）。

> 优点：省去手动配 `php.ini` 和 PATH；缺点：装有多个 PHP 版本时注意终端里 `php` 指向的版本。

### 方式 C：XAMPP（经典集成包）

1. 下载 [XAMPP](https://www.apachefriends.org/)（PHP 8.x），安装到 `C:\xampp`（不要装到 `C:\Program Files`）。
2. PHP 位于 `C:\xampp\php`，可把该目录加入 PATH，或每次用完整路径 `C:\xampp\php\php.exe`。
3. 默认 `php.ini` 已启用 `pdo_sqlite`、`pdo_mysql`、`curl`、`mbstring`、`openssl`，通常无需改动。

---

## 4. macOS / Linux 安装

### macOS（Homebrew，推荐）

```bash
brew install php          # 安装最新稳定版 PHP（自带 pdo_sqlite / curl / openssl / mbstring）
php -v
```

> macOS 12 起系统不再自带 PHP，必须自行安装。若要用 MySQL：`brew install mysql`。

### Ubuntu / Debian

```bash
sudo apt update
sudo apt install -y php-cli php-mbstring php-curl php-sqlite3 php-mysql php-xml
php -v
# 生产 Web 服务再加：php-fpm nginx（或 apache2 + libapache2-mod-php）
```

### CentOS / Rocky / AlmaLinux（dnf）

```bash
sudo dnf install -y php-cli php-mbstring php-pdo php-curl php-mysqlnd php-sqlite3
# 或通过 Remi 源安装较新版本（8.2/8.3）
php -v
```

---

## 5. 验证扩展与运行项目

### 5.1 验证扩展

```bash
php -m | grep -Ei 'pdo_sqlite|pdo_mysql|curl|mbstring|openssl|session|json'
```

本地 SQLite 模式至少应看到：`pdo_sqlite`、`mbstring`、`session`、`json`（`openssl`/`curl` 在启用 OIDC 时必须）。

### 5.2 启动 PHP 内置服务器

在**项目根目录**执行（Windows Git Bash / PowerShell / macOS / Linux 均可）：

```bash
cd E:/gla        # macOS/Linux 用实际路径
php -S 127.0.0.1:8000
```

- 浏览器打开 <http://127.0.0.1:8000/> 验证静态首页可访问；
- 首次访问认证接口会自动在 `api/storage/users.sqlite` 建表（`gc_users`、`gc_user_identities`），无需手工建库；
- 换端口：`php -S 127.0.0.1:8010`；
- 同时保留 `python demo/serve.py` 热重载：两个端口并行（静态改动用 Python 预览，接口用 PHP 端口）。

> 说明：PHP 内置服务器是单进程开发服务器，够本地调试，**不要用于生产**。
> Windows 下不要用 `php -S 0.0.0.0:8000` 暴露到公网。

### 5.3 端到端自测路径

1. 打开 `http://127.0.0.1:8000/register/`，注册一个账号（用户名 3–32 位字母/数字/`_`/`-`，邮箱唯一，密码 5–257 位）→ 自动登录并进入 `/uc/`。
2. 在 `/uc/` 修改显示名称/描述、修改密码 → 刷新后仍生效（已落库）。
3. 提权管理员（在项目根目录另开终端）：
   ```bash
   php api/tools/set_role.php <注册用的邮箱或用户名> super_admin
   ```
4. 重新登录 → 访问 `/console/` 应可进入；用普通账号访问 `/console/` 应被送回 `/uc/`。
5. 退出登录后再访问 `/uc/` → 应跳转 `/login/?redirect=...`。

### 5.4 可选：本地用 MySQL 调试

1. 建库（如 `galgame_city`，字符集 `utf8mb4`）。
2. 复制 `api/config.php` 为 `api/config.local.php`（已被 `.gitignore` 忽略），配置 `db.driver = 'mysql'` 与连接信息：
   ```php
   <?php
   return [
       'db' => [
           'driver' => 'mysql',
           'mysql' => [
               'host' => '127.0.0.1', 'port' => '3306',
               'database' => 'galgame_city',
               'username' => 'your_db_user', 'password' => 'your_db_password',
               'charset' => 'utf8mb4',
           ],
       ],
   ];
   ```
3. 导入 `api/sql/schema.mysql.sql`（或用环境变量 `GC_DB_DRIVER=mysql GC_DB_HOST=...` 临时覆盖）。

---

## 6. 生产部署（宝塔面板 / Nginx + PHP-FPM）

### 6.1 宝塔面板步骤

1. 「软件商店」安装 **Nginx**、**PHP 8.2**（或 8.3）、**MySQL 8.0**（或 5.7）。
2. 在 PHP 设置 →「安装扩展」或 `php.ini` 中确认启用：`pdo_mysql`、`curl`、`openssl`、`mbstring`、`fileinfo`；`session`、`json` 默认开启。
3. 新建站点：
   - 域名：`galgame.city`（按实际）；
   - 根目录：指向**项目根目录**（不是 `api/`），这样 `/assets/`、`/data/`、`/uc/`、`/console/` 等静态页与 `/api/` 接口在同一站点下；
   - PHP 版本选择已装的 8.x。
4. 新建 MySQL 数据库，记录库名/用户名/密码，导入 `api/sql/schema.mysql.sql`（或让后端首次访问自动建表，SQLite 模式才自动建；MySQL 请用 `schema.mysql.sql` 手动导入）。
5. 在站点根目录创建 `api/config.local.php`（不入库）：
   ```php
   <?php
   return [
       'site' => ['base_url' => 'https://galgame.city'],
       'db' => [
           'driver' => 'mysql',
           'mysql' => [
               'host' => '127.0.0.1', 'port' => '3306',
               'database' => 'galgame_city',
               'username' => 'your_db_user', 'password' => 'your_db_password',
               'charset' => 'utf8mb4',
           ],
       ],
   ];
   ```
6. 伪静态 / 安全规则（Nginx 配置）：

   ```nginx
   # 拒绝公网访问数据库文件、本地配置与 OIDC 缓存
   location ^~ /api/storage/ { deny all; }
   location ~ ^/api/(config\.local\.php|sql/) { deny all; }
   ```

   Apache 已有 `api/storage/.htaccess` 拒绝规则，无需额外配置。
7. 开启 **HTTPS**（宝塔「SSL」申请证书并强制跳转）；生产环境 `gc_session` 会在 HTTPS 下自动加 `Secure`。
8. 访问 `https://你的域名/login` 验证登录接口可用；再用 `php api/tools/set_role.php`（服务器终端）给首个账号提权。

### 6.2 权限与目录

- `api/storage/` 需要 Web 用户可写（宝塔默认 `www` 用户）：`chown -R www:www api/storage`，权限 `755`；
- `api/config.local.php` 权限建议 `640`，属主为 Web 用户，确保能被 PHP 读取但不被公网下载；
- 不要把 `api/storage/*.sqlite`、`api/config.local.php` 提交到 Git（已在 `.gitignore`）。

### 6.3 PHP 版本选择建议

| 场景 | 建议 |
|---|---|
| 新装环境 / 生产 | PHP 8.2 或 8.3（稳定、仍在维护） |
| 老环境只有 7.4 | 可运行；但需注意 7.4 已停止安全更新，尽量升级 |
| 使用 Halo OIDC | 需要 `curl` + `openssl`，确保开启且 CA 证书有效 |

---

## 7. 常见问题排查

| 现象 | 原因 / 处理 |
|---|---|
| `php` 命令找不到 | PATH 未配置或终端未重开；Windows 检查 `C:\php` 是否在 Path；Laragon 用其终端；macOS 用 `brew` 装的需 `brew link php`（或检查 `/opt/homebrew/bin` 是否在 PATH） |
| 用 `python demo/serve.py` 打开登录页提示无法连接认证服务 | 正常：Python 预览服务器不执行 PHP。改用 `php -S 127.0.0.1:8000` |
| 注册/登录直接报 500，日志提示 `could not find driver` | 未启用 `pdo_sqlite`（或 `pdo_mysql`）。检查 `php.ini` 并重启服务 |
| `Class "PDO" not found` | `pdo` 扩展未启用（Windows `extension=pdo`，Linux 装 `php-mysqlnd`/`php-sqlite3`） |
| `SQLSTATE[HY000] [14] unable to open database file` | `api/storage/` 不可写或不存在。Linux 检查属主/权限；Windows 检查目录不被只读或杀毒软件拦截 |
| 页面打不开提示 404（`/uc/`、`/console/`） | 站点根目录必须指向项目根目录（含 `index.html` 与 `api/`），而不是 `api/` 子目录；`php -S` 需在项目根目录执行 |
| 登录成功但刷新又变未登录 | 会话 Cookie 未保存：本地用 `127.0.0.1` 访问而不是 `localhost` 与 IP 混用；检查浏览器是否禁用 Cookie；HTTPS 站点确认证书有效 |
| 登录后访问 `/console` 被送回 `/uc/` | 当前账号不是 `super_admin`。执行 `php api/tools/set_role.php <账号> super_admin` 后重新登录 |
| `php -S` 启动报端口占用 | 换端口 `php -S 127.0.0.1:8010`，或结束占用 8000 的进程（Windows：`netstat -ano | findstr :8000` 找 PID 后结束） |
| 首次启动报 VCRUNTIME 缺失（Windows） | 安装 VC++ 2015–2022 x64 运行库（见 3-A 第 6 步） |
| 改完 `php.ini` 不生效 | 修改后需重启 PHP 服务（内置服务器 Ctrl+C 后重开；宝塔 PHP-FPM 重载） |
| OIDC 回调提示签名校验失败 | 检查 `curl`/`openssl` 扩展、服务器时间、Halo 可达性；删 `api/storage/oidc-jwks-*.json` 重试（详见 `api/README.md` 第 6 节） |

---

## 8. 安全提示（务必遵守）

1. 本文的 PHP 内置服务器仅用于本地开发，**禁止对公网监听**。
2. 前端 `localStorage['site-auth']` 只是首屏缓存，权限以服务端 `gc_session` 会话与 `gc_users.role` 为准；不要在任何前端代码中做权限判断的最终依据。
3. `api/storage/`、`api/config.local.php`、`api/sql/` 必须禁止公网访问（见 6.1 第 6 步）。
4. 生产环境启用 HTTPS；`api/tools/set_role.php` 只在服务器终端用，不放到 Web 目录保护的接口里。
5. 账号初始管理员通过命令行提权，不要在代码或文档里硬编码默认管理员密码。

---

## 9. 一句话速查

```bash
# 本地：装好 PHP 7.4+（建议 8.2+），根目录运行
php -S 127.0.0.1:8000

# 注册账号后提权管理员
php api/tools/set_role.php <邮箱或用户名> super_admin

# 检查扩展
php -m | grep -Ei 'pdo_sqlite|pdo_mysql|curl|mbstring|openssl'
```
