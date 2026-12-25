#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""雾港·纸月 —— 本地开发助手(自动识别 Windows / Linux / macOS)。

在项目根目录运行：
    python run.py

菜单：
    1. 检查 PHP 环境(调用 demo/check-php/ 下的平台脚本)
    2. 启动 PHP 服务端(php -S,含 /api/ 后端；默认端口 8000,可自定义)
    3. 启动前端预览(demo/serve.py,仅静态预览 + 热重载,不执行 PHP;默认端口 8000,可自定义)
    4. 查看运行中的服务端
    5. 终止所有运行中的服务端
    6. 停止指定服务端(按 PID)
    0. 退出

运行状态(PID 记录、日志)存放在 demo/run/(已被 demo/.gitignore 的 run/** 忽略)。
仅使用 Python 标准库,要求 Python 3.8+。
"""
import glob
import json
import os
import platform
import re
import shutil
import signal
import socket
import subprocess
import sys
import time
from datetime import datetime
from pathlib import Path

ROOT = Path(__file__).resolve().parent
DEMO_DIR = ROOT / "demo"
SERVE_PY = DEMO_DIR / "serve.py"
CHECK_DIR = DEMO_DIR / "check-php"
RUN_DIR = ROOT / "demo" / "run"
LOG_DIR = RUN_DIR / "logs"

HOST = "127.0.0.1"
DEFAULT_PORT = 8000
SYSTEM = platform.system()
IS_WIN = SYSTEM == "Windows"
IS_MAC = SYSTEM == "Darwin"


# --------------------------------------------------------------------------
# 基础工具
# --------------------------------------------------------------------------
def os_label():
    machine = platform.machine() or ""
    if IS_WIN:
        return "Windows %s (%s)" % (platform.release(), machine)
    if IS_MAC:
        return "macOS %s (%s)" % (platform.mac_ver()[0] or platform.release(), machine)
    if SYSTEM == "Linux":
        return "Linux %s (%s)" % (platform.release(), machine)
    return "%s %s (%s)" % (SYSTEM or "未知系统", platform.release(), machine)


def find_php():
    """查找 php 可执行文件：PATH 优先,其次常见安装位置。"""
    exe = shutil.which("php")
    if exe:
        return exe

    candidates = []
    if IS_WIN:
        home = Path.home()
        candidates.extend([
            home / "php" / "php.exe",
            Path("C:/php/php.exe"),
            Path("C:/xampp/php/php.exe"),
        ])
        candidates.extend(Path(p) for p in sorted(glob.glob("C:/laragon/bin/php/*/php.exe")))
    else:
        home = Path.home()
        candidates.extend([
            Path("/usr/bin/php"),
            Path("/usr/local/bin/php"),
            Path("/usr/local/php/bin/php"),
            Path("/opt/php/bin/php"),
            Path("/opt/homebrew/bin/php"),
            Path("/opt/homebrew/opt/php/bin/php"),
            Path("/usr/local/opt/php/bin/php"),
            home / "php" / "php",
        ])

    for p in candidates:
        try:
            if p.is_file() and os.access(str(p), os.X_OK):
                return str(p)
        except OSError:
            continue
    return None


def port_in_use(port):
    """检测 127.0.0.1:port 是否已有服务在监听。"""
    with socket.socket(socket.AF_INET, socket.SOCK_STREAM) as s:
        s.settimeout(0.5)
        try:
            return s.connect_ex((HOST, port)) == 0
        except OSError:
            return False


def ask_port(default=DEFAULT_PORT):
    """询问端口；直接回车使用默认值；无效输入循环重问。"""
    while True:
        raw = input("请输入端口号 [默认 %d]: " % default).strip()
        if raw == "":
            return default
        if raw.isdigit():
            port = int(raw)
            if 1 <= port <= 65535:
                return port
        print("端口无效,请输入 1-65535 之间的整数。")


def is_pid_alive(pid):
    """跨平台判断 PID 是否存活。"""
    if not isinstance(pid, int) or pid <= 0:
        return False
    if IS_WIN:
        try:
            import ctypes
            kernel32 = ctypes.windll.kernel32
            PROCESS_QUERY_LIMITED_INFORMATION = 0x1000
            handle = kernel32.OpenProcess(PROCESS_QUERY_LIMITED_INFORMATION, False, pid)
            if not handle:
                return False
            try:
                code = ctypes.c_ulong()
                if kernel32.GetExitCodeProcess(handle, ctypes.byref(code)):
                    return code.value == 259  # STILL_ACTIVE
                return False
            finally:
                kernel32.CloseHandle(handle)
        except Exception:
            return True
    try:
        os.kill(pid, 0)
        return True
    except ProcessLookupError:
        return False
    except PermissionError:
        return True
    except OSError:
        return False


# --------------------------------------------------------------------------
# 运行状态 / 进程扫描
# --------------------------------------------------------------------------
def state_path(pid):
    return RUN_DIR / ("srv-%d.json" % pid)


def load_active_states():
    """读取 PID 状态文件,清理已退出进程的残留。"""
    states = []
    if not RUN_DIR.is_dir():
        return states
    for p in sorted(RUN_DIR.glob("srv-*.json")):
        try:
            data = json.loads(p.read_text(encoding="utf-8"))
        except Exception:
            try:
                p.unlink()
            except OSError:
                pass
            continue
        pid = data.get("pid")
        if isinstance(pid, int) and is_pid_alive(pid):
            states.append(data)
        else:
            try:
                p.unlink()
            except OSError:
                pass
    return states


def remove_state(pid):
    try:
        p = state_path(pid)
        if p.exists():
            p.unlink()
    except OSError:
        pass


def log_tail(path, lines=12):
    try:
        text = Path(path).read_text(encoding="utf-8", errors="replace")
    except OSError:
        return ""
    rows = text.splitlines()
    return "\n".join(rows[-lines:])


def classify_cmdline(cmdline):
    """识别命令行是否属于开发服务：返回 'php' / 'preview' / None。"""
    if not cmdline:
        return None
    low = cmdline.lower()
    if re.search(r'(?:^|[\\/\s"])php(?:\.exe)?"?\s', low) and re.search(r'\s-s(?:\s|$)', " " + low + " "):
        return "php"
    if "serve.py" in low:
        return "preview"
    return None


def extract_port(cmdline, kind):
    if not cmdline:
        return None
    if kind == "php":
        m = re.search(r'(?i)(?:^|\s)-s\s+([^\s]+)', cmdline)
        if m:
            hostport = m.group(1)
            m2 = re.search(r':(\d+)$', hostport)
            if m2:
                return int(m2.group(1))
            if hostport.isdigit():
                return int(hostport)
    else:
        m = re.search(r'(?i)serve\.py["\']?\s+(\d{1,5})', cmdline)
        if m:
            return int(m.group(1))
    return None


def scan_dev_processes():
    """扫描本机运行中的 php -S / serve.py 进程(含非本启动器启动的)。"""
    results = []
    if IS_WIN:
        ps = shutil.which("powershell") or shutil.which("powershell.exe")
        if not ps:
            return results
        # 提示放到扫描前,避免用户把这段时间当成“卡死”
        print("正在扫描运行中的进程...", end="", flush=True)
        try:
            # 用 -Filter 在 CIM 层先按进程名过滤,避免“全量取再 Where-Object”的开销
            script = (
                "[Console]::OutputEncoding=[System.Text.Encoding]::UTF8; "
                "Get-CimInstance Win32_Process -Filter "
                "\"Name='php.exe' OR Name='python.exe' OR Name='pythonw.exe' OR Name='py.exe'\" | "
                "Select-Object ProcessId,Name,CommandLine | ConvertTo-Json -Compress"
            )
            try:
                cp = subprocess.run(
                    [ps, "-NoProfile", "-NonInteractive", "-Command", script],
                    capture_output=True, text=True, encoding="utf-8", errors="replace",
                    timeout=5,
                )
            except Exception:
                return results
            raw = (cp.stdout or "").strip()
            if not raw:
                return results
            try:
                data = json.loads(raw)
            except Exception:
                return results
            if isinstance(data, dict):
                data = [data]
            for row in data:
                if not isinstance(row, dict):
                    continue
                pid = row.get("ProcessId")
                cmdline = row.get("CommandLine") or ""
                kind = classify_cmdline(cmdline)
                if not kind or not isinstance(pid, int) or pid == os.getpid():
                    continue
                results.append({
                    "pid": pid,
                    "kind": kind,
                    "port": extract_port(cmdline, kind),
                    "cmdline": cmdline,
                    "source": "scan",
                })
            return results
        finally:
            print("", flush=True)  # 结束“正在扫描...”提示行

    # POSIX: Linux / macOS
    try:
        if IS_MAC:
            cp = subprocess.run(["ps", "-axo", "pid=,command="], capture_output=True, text=True)
        else:
            cp = subprocess.run(["ps", "-eo", "pid=,args="], capture_output=True, text=True)
    except Exception:
        return results
    for line in (cp.stdout or "").splitlines():
        line = line.strip()
        if not line:
            continue
        parts = line.split(None, 1)
        if len(parts) < 2 or not parts[0].isdigit():
            continue
        pid = int(parts[0])
        cmdline = parts[1]
        if pid == os.getpid():
            continue
        kind = classify_cmdline(cmdline)
        if not kind:
            continue
        results.append({
            "pid": pid,
            "kind": kind,
            "port": extract_port(cmdline, kind),
            "cmdline": cmdline,
            "source": "scan",
        })
    return results


def all_servers():
    """合并已跟踪服务(含停止权限标记)与扫描发现的服务,按 PID 去重。"""
    targets = []
    seen = set()
    for st in load_active_states():
        pid = st.get("pid")
        if pid in seen:
            continue
        seen.add(pid)
        targets.append({
            "pid": pid,
            "kind": st.get("kind", "unknown"),
            "port": st.get("port"),
            "url": st.get("url"),
            "source": "tracked",
            "startedAt": st.get("startedAt", ""),
            "log": st.get("log", ""),
            "cmdline": " ".join(st.get("cmd", [])) if isinstance(st.get("cmd"), list) else str(st.get("cmd", "")),
        })
    for row in scan_dev_processes():
        if row["pid"] in seen:
            continue
        seen.add(row["pid"])
        row["source"] = "scan"
        targets.append(row)
    return targets


# --------------------------------------------------------------------------
# 启动 / 终止
# --------------------------------------------------------------------------
def start_background(kind, cmd, port):
    """后台启动服务并写入 PID 状态文件。成功返回 state dict,失败返回 None。"""
    LOG_DIR.mkdir(parents=True, exist_ok=True)
    log_path = LOG_DIR / ("%s-%d.log" % (kind, port))
    log_file = open(str(log_path), "wb")
    kwargs = {}
    if IS_WIN:
        flags = 0
        flags |= getattr(subprocess, "CREATE_NEW_PROCESS_GROUP", 0)
        flags |= getattr(subprocess, "CREATE_NO_WINDOW", 0)
        kwargs["creationflags"] = flags
    else:
        kwargs["start_new_session"] = True
    try:
        proc = subprocess.Popen(
            cmd,
            cwd=str(ROOT),
            stdin=subprocess.DEVNULL,
            stdout=log_file,
            stderr=subprocess.STDOUT,
            **kwargs
        )
    except Exception as exc:
        log_file.close()
        print("启动失败：%s" % exc)
        return None
    finally:
        try:
            log_file.close()
        except OSError:
            pass

    time.sleep(0.8)
    if proc.poll() is not None:
        print("启动失败：进程立即退出(退出码 %s)。" % proc.returncode)
        tail = log_tail(log_path)
        if tail:
            print("--- 日志末尾 ---")
            print(tail)
            print("----------------")
        return None

    state = {
        "pid": proc.pid,
        "kind": kind,
        "port": port,
        "url": "http://%s:%d/" % (HOST, port),
        "cmd": cmd,
        "cwd": str(ROOT),
        "log": str(log_path),
        "startedAt": datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
        "os": SYSTEM,
    }
    try:
        RUN_DIR.mkdir(parents=True, exist_ok=True)
        state_path(proc.pid).write_text(json.dumps(state, ensure_ascii=False, indent=2), encoding="utf-8")
    except OSError as exc:
        print("警告：状态文件写入失败(%s),服务仍在运行,可用“查看运行中的服务端”识别。" % exc)
    return state


def kill_pid(pid, process_group=False):
    """终止单个进程；Windows 用 taskkill /T /F,POSIX 先 TERM 再 KILL。"""
    if not is_pid_alive(pid):
        return True
    if IS_WIN:
        try:
            subprocess.run(
                ["taskkill", "/PID", str(pid), "/T", "/F"],
                capture_output=True, text=True, timeout=15,
            )
        except Exception:
            pass
        deadline = time.time() + 2.5
        while time.time() < deadline:
            if not is_pid_alive(pid):
                return True
            time.sleep(0.1)
        return not is_pid_alive(pid)

    def send(sig):
        try:
            if process_group:
                # getattr 兼容：os.killpg 仅 POSIX 存在,避免 Windows 静态检查报错
                killpg = getattr(os, "killpg", None)
                if killpg is not None:
                    killpg(pid, sig)
                else:
                    os.kill(pid, sig)
            else:
                os.kill(pid, sig)
            return True
        except ProcessLookupError:
            return True
        except OSError:
            return False

    send(signal.SIGTERM)
    deadline = time.time() + 2.5
    while time.time() < deadline:
        if not is_pid_alive(pid):
            return True
        time.sleep(0.1)
    # SIGKILL 仅 POSIX 存在；取不到时退回 SIGTERM
    kill_sig = getattr(signal, "SIGKILL", None) or signal.SIGTERM
    send(kill_sig)
    deadline = time.time() + 1.0
    while time.time() < deadline:
        if not is_pid_alive(pid):
            return True
        time.sleep(0.1)
    return not is_pid_alive(pid)


# --------------------------------------------------------------------------
# 菜单功能
# --------------------------------------------------------------------------
def kind_label(kind):
    return {"php": "PHP 服务端", "preview": "前端预览"}.get(kind, "未知服务")


def action_check_php():
    print("\n>>> 检查 PHP 环境")
    if IS_WIN:
        script = CHECK_DIR / "check-php.ps1"
        if not script.is_file():
            print("未找到检测脚本：%s" % script)
            return
        ps = shutil.which("powershell") or shutil.which("powershell.exe")
        if not ps:
            print("未找到 PowerShell,无法自动执行。可手动双击：%s" % (CHECK_DIR / "check-php.bat"))
            return
        cmd = [ps, "-NoProfile", "-ExecutionPolicy", "Bypass", "-File", str(script)]
    else:
        script = CHECK_DIR / "check-php.sh"
        if not script.is_file():
            print("未找到检测脚本：%s" % script)
            return
        bash = shutil.which("bash")
        if not bash:
            print("未找到 bash,无法执行：%s" % script)
            return
        cmd = [bash, str(script)]

    try:
        cp = subprocess.run(cmd, cwd=str(ROOT))
    except Exception as exc:
        print("执行检测脚本失败：%s" % exc)
        return
    print("")
    if cp.returncode == 0:
        print("检测完成：PHP 环境可用(退出码 0)。")
    elif cp.returncode == 1:
        print("检测完成：存在未通过项,请按上方提示修复后重试(退出码 1)。")
    else:
        print("检测脚本异常结束(退出码 %s)。" % cp.returncode)


def action_start_php():
    print("\n>>> 启动 PHP 服务端(含 /api/ 后端)")
    php = find_php()
    if not php:
        print("未找到 php 可执行文件。")
        print("请先执行菜单 1 检查环境,或参考 demo/php-install.md 安装 PHP 7.4+。")
        return
    print("PHP：%s" % php)
    port = ask_port(DEFAULT_PORT)
    if port_in_use(port):
        print("端口 %d 已被占用,请换一个端口(可用菜单 4 查看已有服务端)。" % port)
        return
    cmd = [php, "-S", "%s:%d" % (HOST, port), "-t", str(ROOT)]
    print("正在启动：%s" % " ".join(cmd))
    state = start_background("php", cmd, port)
    if not state:
        return
    print("")
    print("PHP 服务端已启动")
    print("  PID      : %d" % state["pid"])
    print("  地址     : %s" % state["url"])
    print("  API 探测 : %sapi/auth/providers.php" % state["url"])
    print("  日志     : %s" % state["log"])
    print("  停止方式 : 菜单 5(终止所有服务端)")


def action_start_preview():
    print("\n>>> 启动前端预览(demo/serve.py,无后端服务)")
    if not SERVE_PY.is_file():
        print("未找到 %s" % SERVE_PY)
        return
    port = ask_port(DEFAULT_PORT)
    if port_in_use(port):
        print("端口 %d 已被占用,请换一个端口(可用菜单 4 查看已有服务端)。" % port)
        return
    cmd = [sys.executable, str(SERVE_PY), str(port)]
    print("正在启动：%s" % " ".join(cmd))
    state = start_background("preview", cmd, port)
    if not state:
        return
    print("")
    print("前端预览已启动")
    print("  PID      : %d" % state["pid"])
    print("  地址     : %s" % state["url"])
    print("  日志     : %s" % state["log"])
    print("  说明     : 仅静态预览 + 自动热重载,不执行 PHP；注册/登录等后端接口不可用")
    print("  停止方式 : 菜单 5(终止所有服务端)")


def action_list_servers():
    print("\n>>> 运行中的服务端")
    servers = all_servers()
    if not servers:
        print("当前没有运行中的 PHP 服务端或前端预览。")
        return
    for i, s in enumerate(servers, 1):
        port = s.get("port")
        url = s.get("url") or ("http://%s:%d/" % (HOST, port) if port else "未知")
        if s.get("source") == "tracked":
            src = "由本助手启动"
        else:
            src = "扫描发现(可能是手动启动)"
        alive = is_pid_alive(s["pid"])
        listen = "端口监听中" if (port and port_in_use(port)) else "端口未监听"
        print("")
        print("  [%d] %s / PID %s / %s" % (i, kind_label(s.get("kind")), s["pid"], alive and "运行中" or "已退出"))
        print("      地址 : %s" % url)
        print("      %s,%s" % (src, listen))
        if s.get("startedAt"):
            print("      启动 : %s" % s["startedAt"])
        if s.get("log"):
            print("      日志 : %s" % s["log"])
        elif s.get("cmdline"):
            cmdline = s["cmdline"]
            if len(cmdline) > 110:
                cmdline = cmdline[:107] + "..."
            print("      命令 : %s" % cmdline)
    print("")


def action_stop_all():
    print("\n>>> 终止所有运行中的服务端")
    servers = all_servers()
    if not servers:
        print("当前没有需要终止的服务端。")
        return
    print("将终止以下 %d 个进程：" % len(servers))
    for s in servers:
        port_info = ("端口 %s" % s.get("port")) if s.get("port") else "端口未知"
        print("  - PID %s | %s | %s | %s" % (s["pid"], kind_label(s.get("kind")), port_info, s.get("source")))
    try:
        answer = input("确认终止?[y/N](默认:N): ").strip().lower()
    except (EOFError, KeyboardInterrupt):
        print("\n已取消。")
        return
    if answer not in ("y", "yes"):
        print("已取消。")
        return

    failed = []
    for s in servers:
        pid = s["pid"]
        ok = kill_pid(pid, process_group=(s.get("source") == "tracked" and not IS_WIN))
        if ok:
            print("  [已终止] PID %s (%s)" % (pid, kind_label(s.get("kind"))))
        else:
            print("  [失败]   PID %s (%s) 无法终止,可能权限不足或进程已变化" % (pid, kind_label(s.get("kind"))))
            failed.append(pid)
        if not is_pid_alive(pid):
            remove_state(pid)

    print("")
    if failed:
        print("有 %d 个进程未能终止：%s" % (len(failed), ", ".join(str(x) for x in failed)))
    else:
        print("已终止全部 %d 个服务端。" % len(servers))


def action_stop_pid():
    print("\n>>> 停止指定服务端(按 PID)")
    servers = all_servers()
    if not servers:
        print("当前没有运行中的服务端。")
        return
    print("当前运行中的服务端：")
    for s in servers:
        port_info = ("端口 %s" % s.get("port")) if s.get("port") else "端口未知"
        print("  - PID %s | %s | %s | %s" % (s["pid"], kind_label(s.get("kind")), port_info, s.get("source")))
    try:
        raw = input("请输入要停止的 PID(直接回车取消): ").strip()
    except (EOFError, KeyboardInterrupt):
        print("\n已取消。")
        return
    if not raw:
        print("已取消。")
        return
    if not raw.isdigit():
        print("PID 无效,请输入数字。")
        return
    pid = int(raw)
    target = None
    for s in servers:
        if s["pid"] == pid:
            target = s
            break
    if not target:
        print("未找到 PID %d 对应的运行中服务端(可用菜单 4 查看列表)。" % pid)
        return
    port_info = ("端口 %s" % target.get("port")) if target.get("port") else "端口未知"
    try:
        prompt = "确认停止 PID %d(%s,%s) ?[y/N](默认:N): " % (
            pid, kind_label(target.get("kind")), port_info)
        answer = input(prompt).strip().lower()
    except (EOFError, KeyboardInterrupt):
        print("\n已取消。")
        return
    if answer not in ("y", "yes"):
        print("已取消。")
        return
    ok = kill_pid(pid, process_group=(target.get("source") == "tracked" and not IS_WIN))
    if ok:
        remove_state(pid)
        print("  [已终止] PID %d (%s)" % (pid, kind_label(target.get("kind"))))
    else:
        print("  [失败]   PID %d (%s) 无法终止,可能权限不足或进程已变化" % (pid, kind_label(target.get("kind"))))


# --------------------------------------------------------------------------
# 入口
# --------------------------------------------------------------------------
def print_banner():
    print("=" * 60)
    print("  雾港·纸月 — 本地开发助手")
    print("  系统 : %s" % os_label())
    print("  Python: %s" % platform.python_version())
    print("  项目 : %s" % ROOT)
    php = find_php()
    print("  PHP  : %s" % (php if php else "未检测到(菜单 1 可检查环境)"))
    print("=" * 60)


def print_menu():
    print("")
    print("请选择操作：")
    print("  1. 检查 PHP 环境")
    print("  2. 启动 PHP 服务端(含后端 API,可自定义端口)")
    print("  3. 启动前端预览(demo/serve.py,无后端服务,可自定义端口)")
    print("  4. 查看运行中的服务端")
    print("  5. 终止所有运行中的服务端")
    print("  6. 停止指定服务端(按 PID)")
    print("  0. 退出")


def run_action(choice):
    if choice == "1":
        action_check_php()
    elif choice == "2":
        action_start_php()
    elif choice == "3":
        action_start_preview()
    elif choice == "4":
        action_list_servers()
    elif choice == "5":
        action_stop_all()
    elif choice == "6":
        action_stop_pid()


# 各操作“将要发生什么”的一句话说明,用于连续操作时的执行前确认
ACTION_DESC = {
    "1": "检查 PHP 环境(运行 demo/check-php 下的平台检测脚本)",
    "2": "启动 PHP 服务端(php -S,含 /api/ 后端,会先询问端口)",
    "3": "启动前端预览(demo/serve.py,仅静态预览+自动热重载,不执行 PHP,会先询问端口)",
    "4": "查看运行中的服务端(列出 PHP 服务端/前端预览进程及其端口)",
    "5": "终止所有运行中的服务端(执行时还会再要一次 y/N 确认)",
    "6": "停止指定服务端(先列出进程,再让你输入要停止的 PID)",
}


def confirm_action(choice):
    """连续操作时,先说明将执行的内容,再让用户确认(默认执行)。"""
    print("  即将执行：%s" % ACTION_DESC.get(choice, "未知操作"))
    try:
        answer = input("  确认执行?[Y/n](默认:Y): ").strip().lower()
    except (EOFError, KeyboardInterrupt):
        print("\n已取消。")
        return False
    return answer in ("", "y", "yes")


def parse_cli(argv):
    """解析命令行参数，返回 (codes, err)。err 为 None 表示成功，'HELP' 表示求助。"""
    codes = []
    for arg in argv:
        if arg in ("-h", "--help"):
            return None, "HELP"
        token = arg[1:] if arg.startswith("-") else arg
        if not token.isdigit():
            return None, "无法识别的参数：%s" % arg
        num = int(token)
        if not (0 <= num <= 6):
            return None, "操作编号超出范围(0-6)：%s" % arg
        codes.append(str(num))
    return codes, None


def print_usage():
    print("用法：")
    print("  python run.py               进入交互菜单")
    print("  python run.py -1 -4 ...     按顺序直接执行指定操作(编号 1-6，0 结束)")
    print("  加 -m / --menu              执行完指定操作后进入交互菜单(否则执行完退出)")


def run_cli(codes):
    """按顺序直接执行给定的操作编号，返回执行状态码(banner 由调用方打印)。"""
    rc = 0
    for code in codes:
        if code == "0":
            break
        print("")
        try:
            run_action(code)
        except KeyboardInterrupt:
            print("\n操作已取消，已停止后续操作。")
            return 130
        except Exception as exc:
            print("操作异常：%s" % exc)
            rc = 1
    return rc


def main():
    argv = sys.argv[1:]
    want_menu = False
    ops = []
    for arg in argv:
        if arg in ("-m", "--menu"):
            want_menu = True
        else:
            ops.append(arg)

    codes = None
    if ops:
        codes, err = parse_cli(ops)
        if err == "HELP":
            print_usage()
            return 0
        if err:
            print(err)
            print_usage()
            return 2

    if codes:
        print_banner()
        rc = run_cli(codes)
        if not want_menu:
            return rc
    else:
        print_banner()
    while True:
        print_menu()
        try:
            choice = input("输入编号后回车: ").strip()
        except (EOFError, KeyboardInterrupt):
            print("\n已退出。")
            return 0

        # 首次菜单选择直接执行；之后“输入下一个操作编号”得到的操作,先说明内容并确认
        need_confirm = False
        while True:
            if choice == "0" or choice.lower() == "q":
                print("已退出。")
                return 0
            if choice not in ("1", "2", "3", "4", "5", "6"):
                print("无效编号,请输入 0-6。")
                break
            if need_confirm and not confirm_action(choice):
                print("已取消,返回菜单。")
                break
            try:
                run_action(choice)
            except KeyboardInterrupt:
                print("\n操作已取消,返回菜单。")
                break
            except Exception as exc:
                print("操作异常：%s" % exc)
            next_input = None
            while True:
                try:
                    nxt = input("\n输入下一个操作编号: ").strip()
                except EOFError:
                    print("\n已退出。")
                    return 0
                except KeyboardInterrupt:
                    print("\n已返回菜单。")
                    next_input = ""
                    break
                if nxt == "0":
                    print("此处不允许输入 0;如需退出,请直接回车返回菜单后再选择 0。")
                    continue
                next_input = nxt
                break
            if next_input == "":
                break
            choice = next_input
            need_confirm = True


if __name__ == "__main__":
    try:
        sys.exit(main())
    except KeyboardInterrupt:
        print("\n已退出。")
        sys.exit(0)
