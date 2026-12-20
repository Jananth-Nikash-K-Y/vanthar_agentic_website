"""Preview the site at http://localhost:8411 with clean addresses (/services shows services.html)."""
import functools, http.server, pathlib, sys

SITE = pathlib.Path(__file__).resolve().parent.parent / "site"

class Handler(http.server.SimpleHTTPRequestHandler):
    def translate_path(self, path):
        file = super().translate_path(path)
        page = pathlib.Path(file + ".html")
        return str(page) if not pathlib.Path(file).exists() and page.exists() else file

port = int(sys.argv[1]) if len(sys.argv) > 1 else 8411
http.server.ThreadingHTTPServer.request_queue_size = 128  # a page asks for many files at once
http.server.ThreadingHTTPServer(("127.0.0.1", port), functools.partial(Handler, directory=str(SITE))).serve_forever()
