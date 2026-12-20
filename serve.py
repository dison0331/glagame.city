#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""本地预览服务器（Python 3.12）。

页面通过 fetch 读取 data/*.json，file:// 下会被浏览器拦截，故需用 HTTP 服务访问。

用法:
    python serve.py            # 默认 127.0.0.1:8000
    python serve.py 8080       # 指定端口
"""
import sys
import functools
import http.server
import socketserver

DEFAULT_PORT = 8000


class Handler(http.server.SimpleHTTPRequestHandler):
    """禁用缓存，避免调试时读到旧文件。"""

    def end_headers(self):
        self.send_header("Cache-Control", "no-store, no-cache, must-revalidate")
        super().end_headers()

    def log_message(self, fmt, *args):
        sys.stderr.write("[serve] %s\n" % (fmt % args))


def main() -> None:
    port = DEFAULT_PORT
    if len(sys.argv) > 1:
        try:
            port = int(sys.argv[1])
        except ValueError:
            sys.stderr.write("端口参数无效，使用默认端口 %d\n" % DEFAULT_PORT)

    handler = functools.partial(Handler, directory=".")
    with socketserver.TCPServer(("127.0.0.1", port), handler) as httpd:
        print("本地预览: http://127.0.0.1:%d/  (Ctrl+C 停止)" % port)
        try:
            httpd.serve_forever()
        except KeyboardInterrupt:
            print("\n已停止。")


if __name__ == "__main__":
    main()
