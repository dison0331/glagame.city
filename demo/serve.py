#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""本地预览服务器（支持自动热重载）。

- 修改 html / css / js / json / 图片等文件后，浏览器自动刷新
- 仅用于本地开发；生产部署请直接托管静态文件（无需本脚本）

用法（在项目根目录执行）:
    python demo/serve.py                 # 127.0.0.1:8000，开启热重载
    python demo/serve.py 8080            # 指定端口
    python demo/serve.py --no-reload     # 关闭热重载
    python demo/serve.py 8080 --no-reload
"""
import os
import sys
import time
import queue
import threading
import functools
import http.server

DEFAULT_PORT = 8000
POLL_INTERVAL = 0.5          # 文件轮询间隔（秒）
WATCH_EXTS = {
    ".html", ".htm", ".css", ".js", ".mjs", ".json", ".svg",
    ".png", ".jpg", ".jpeg", ".gif", ".webp", ".ico", ".woff", ".woff2",
}
IGNORE_DIRS = {
    ".git", ".venv", "venv", "node_modules", "__pycache__",
    ".codeartsdoer", ".security", ".idea", ".vscode",
}
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))  # 项目根目录（demo/ 的上一级）
RELOAD_ENABLED = True

# 注入到 HTML 的客户端脚本：仅在本机地址下连接 SSE，收到 reload 即刷新
CLIENT_SNIPPET = """<script>
(function () {
  if (!/^(localhost|127\\.0\\.0\\.1|0\\.0\\.0\\.0)$/.test(location.hostname)) return;
  if (window.__autoReloadBound) return;
  window.__autoReloadBound = true;
  try {
    var es = new EventSource('/__reload');
    es.onmessage = function (e) { if (e.data === 'reload') location.reload(); };
    es.onerror = function () { /* 服务器重启后 EventSource 会自动重连 */ };
  } catch (err) { /* 忽略 */ }
})();
</script>"""


class ReloadHub:
    """维护 SSE 客户端连接，向所有客户端广播 reload 事件。"""

    def __init__(self):
        self._clients = []
        self._lock = threading.Lock()

    def subscribe(self):
        q = queue.Queue()
        with self._lock:
            self._clients.append(q)
        return q

    def unsubscribe(self, q):
        with self._lock:
            try:
                self._clients.remove(q)
            except ValueError:
                pass

    def broadcast(self):
        with self._lock:
            for q in self._clients:
                q.put("reload")


HUB = ReloadHub()


def _snapshot(root):
    """扫描被监听文件的 mtime 快照。"""
    mtimes = {}
    for base, dirs, files in os.walk(root):
        dirs[:] = [d for d in dirs if d not in IGNORE_DIRS]
        for name in files:
            if os.path.splitext(name)[1].lower() in WATCH_EXTS:
                path = os.path.join(base, name)
                try:
                    mtimes[path] = os.path.getmtime(path)
                except OSError:
                    pass
    return mtimes


def _watch_loop(stop_event):
    """轮询文件变化，有变化就广播刷新。"""
    prev = _snapshot(ROOT)
    while not stop_event.wait(POLL_INTERVAL):
        cur = _snapshot(ROOT)
        if cur != prev:
            prev = cur
            HUB.broadcast()


class Handler(http.server.SimpleHTTPRequestHandler):
    """静态文件处理器 + 热重载端点。"""

    def end_headers(self):
        self.send_header("Cache-Control", "no-store, no-cache, must-revalidate")
        super().end_headers()

    def log_message(self, fmt, *args):
        sys.stderr.write("[serve] %s\n" % (fmt % args))

    def do_GET(self):
        if RELOAD_ENABLED and self.path.split("?", 1)[0] == "/__reload":
            return self._serve_sse()

        if RELOAD_ENABLED:
            target = self.translate_path(self.path)
            if os.path.isdir(target):
                target = os.path.join(target, "index.html")
            if target.lower().endswith((".html", ".htm")) and os.path.isfile(target):
                return self._serve_html_injected(target)

        super().do_GET()

    def _serve_sse(self):
        self.send_response(200)
        self.send_header("Content-Type", "text/event-stream; charset=utf-8")
        self.send_header("Connection", "keep-alive")
        self.end_headers()

        q = HUB.subscribe()
        try:
            self.wfile.write(b": connected\n\n")
            self.wfile.flush()
            while True:
                try:
                    msg = q.get(timeout=15)
                except queue.Empty:
                    self.wfile.write(b": ping\n\n")  # 心跳，保持连接
                    self.wfile.flush()
                    continue
                if msg == "reload":
                    self.wfile.write(b"data: reload\n\n")
                    self.wfile.flush()
        except (BrokenPipeError, ConnectionResetError, OSError):
            pass
        finally:
            HUB.unsubscribe(q)

    def _serve_html_injected(self, target):
        try:
            with open(target, "rb") as f:
                raw = f.read()
            text = raw.decode("utf-8")
        except (OSError, UnicodeDecodeError):
            return super().do_GET()

        if "</body>" in text:
            text = text.replace("</body>", CLIENT_SNIPPET + "\n</body>", 1)
        else:
            text += "\n" + CLIENT_SNIPPET

        body = text.encode("utf-8")
        self.send_response(200)
        self.send_header("Content-Type", "text/html; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        if self.command != "HEAD":
            self.wfile.write(body)


def main():
    global RELOAD_ENABLED
    args = sys.argv[1:]
    if "--no-reload" in args:
        RELOAD_ENABLED = False
        args.remove("--no-reload")

    port = DEFAULT_PORT
    if args:
        try:
            port = int(args[0])
        except ValueError:
            sys.stderr.write("端口参数无效，使用默认端口 %d\n" % DEFAULT_PORT)

    handler = functools.partial(Handler, directory=ROOT)
    httpd = http.server.ThreadingHTTPServer(("127.0.0.1", port), handler)

    stop_event = threading.Event()
    if RELOAD_ENABLED:
        threading.Thread(target=_watch_loop, args=(stop_event,), daemon=True).start()
        tip = "自动热重载已开启"
    else:
        tip = "热重载已关闭"

    print("本地预览: http://127.0.0.1:%d/  (%s, Ctrl+C 停止)" % (port, tip))
    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        print("\n已停止。")
    finally:
        stop_event.set()
        httpd.server_close()


if __name__ == "__main__":
    main()
