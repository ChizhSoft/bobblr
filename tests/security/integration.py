"""Run from the repo root with PHP 8.3, Composer dependencies and Docker."""
from contextlib import ExitStack
from http.client import HTTPConnection
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.parse import urlencode
import json
import os
import re
import shutil
import socket
import subprocess
import time


def sql(statement):
    return subprocess.check_output(
        ["docker", "exec", "-i", container, "mariadb", "-BN", "fixture"],
        input=statement, text=True,
    ).strip()


def prepare():
    # Import table definitions only. Never import the dump's accounts.
    schema = re.findall(r"CREATE TABLE .*?;", Path("zhabbler-dump.sql").read_text(), re.S)
    sql("\n".join(schema))
    for path in sorted(Path("sql").glob("zhabbler-*.sql")):
        sql(path.read_text())
    sql("INSERT INTO sessions(sessionToken,sessionIP,sessionUA,sessionIdent) "
        "VALUES ('legacy','192.0.2.2','fixture','old')")
    sql(Path("sql/security-core-3-2.sql").read_text())
    assert sql("SELECT sessionExpires FROM sessions") == "0"
    address = "2001:0db8:0000:0000:0000:0000:0000:0001"
    sql(Path("sql/security-core-3-2-ipv6.sql").read_text())
    assert sql(f"UPDATE sessions SET sessionIP='{address}'; SELECT sessionIP FROM sessions") == address
    password = subprocess.check_output(
        ["php", "-r", "echo password_hash('fixture-only', PASSWORD_DEFAULT);"], text=True)
    for name in ("alice", "bob", "mod", "pending", "blocked"):
        sql(f"""
            INSERT INTO users(nickname,email,token,activated,admin,reason,password,joined,
                name,profileImage,profileCover,biography,verifed,rateLimitCounter,hideLiked,
                hideFollowing,askQuestions,whoCanWriteMsgs,accentColor,backgroundColor)
            VALUES('{name}','{name}@example.invalid','fake-{name}',{int(name != 'pending')},
                {int(name == 'mod')},'{'blocked' if name == 'blocked' else ''}','{password}',
                '2026-01-01','{name}','','','',0,0,0,0,0,0,'#123456','#123456');
            INSERT INTO personalization(personalizationTo,personalizationNavbarStyle,personalizationPallete)
            VALUES (LAST_INSERT_ID(),0,'');
        """)


def state():
    return sql("CHECKSUM TABLE messages, conversations, notifications, sessions, users")


def req(path, code=200, cookie="", data=None):
    global checks
    client = HTTPConnection("127.0.0.1", port, timeout=10)
    client.request("GET" if data is None else "POST", path,
                   None if data is None else urlencode(data),
                   {"User-Agent": "fixture", "Cookie": cookie,
                    "Content-Type": "application/x-www-form-urlencoded"})
    response = client.getresponse()
    body = response.read().decode()
    assert response.status == code, (path, code, response.status)
    assert "Request failed" not in body and "Fatal error" not in body
    checks += 1
    return body, (response.getheader("Set-Cookie") or "").split(";")[0]


def login(name, code=200):
    return req("/api/Account/login", code, data={
        "email": name + "@example.invalid", "password": "fixture-only"})[1]


def post(path, cookie, code=200, **fields):
    return req("/api/" + path, code, cookie, fields)[0]


def verify():
    assert "/api/Account/login" in req("/login")[0]
    for lang in ("ru", "en", "eo", "ua", "jp", "es", "pl"):
        strings = json.loads(post("Localization/get_string", "zhabbler_language=" + lang))
        for key in ("login", "credentials", "login_denied", "denied", "recipient"):
            assert strings["access_" + key]
    a, b, mod = login("alice"), login("bob"), login("mod")
    assert a.startswith("zhabbler_session=")
    page = req("/settings/account", cookie=a)[0]
    assert "alice@example.invalid" in page and a.split("=")[1] not in page
    sid = re.findall(r"removeSession\((\d+)\)", page)[-1]
    assert "bob" in req("/admin/users", cookie=mod)[0]
    assert "bob" in req("/etc/im", cookie=a, data={"nickname": "bob"})[0]
    assert json.loads(post("Messages/send_message", a, to="bob", message="fixture"))["error"] is None
    assert "fixture" in post("Messages/get_messages", b, to="alice")
    before = state()
    login("blocked", 403)
    login("pending", 403)
    login("missing", 401)
    req("/admin/users", 403, a)
    req("/admin/users", 403, b)
    for name in ("missing", "blocked", "pending"):
        for action in ("send_message", "send_image", "get_messages", "check_is_there_an_unread_msgs"):
            body = post("Messages/" + action, a, 403, to=name, message="test")
            assert json.loads(body) == {"error": "Forbidden"}
        req("/etc/im", 403, a, {"nickname": name})
        post("User/get_user_by_nickname", a, 403, nickname=name)
    post("Sessions/removeSession", mod, 403, ident=sid)
    assert state() == before
    second = login("alice")
    sid = sql("SELECT MAX(sessionID) FROM sessions WHERE sessionToken='fake-alice'")
    post("Sessions/removeSession", a, ident=sid)
    post("User/get_user_details", second, 401)
    post("User/get_user_details", a)
    post("Sessions/destroy", a)
    post("User/get_user_details", a, 401)
    a, second = login("alice"), login("alice")
    post("Sessions/removeSessions", a)
    for cookie in (a, second):
        post("User/get_user_details", cookie, 401)
    post("User/get_user_details", b)
    post("Sessions/destroy", b)
    post("Sessions/destroy", mod)


if __name__ == "__main__":
    if not __debug__:
        raise RuntimeError("Enable Python assertions for this test")
    checks = 0
    with ExitStack() as stack:
        root = Path(stack.enter_context(TemporaryDirectory(dir="/tmp")))
        for folder in ("Web", "Utilities", "ZhabblerAPI", "locales"):
            shutil.copytree(folder, root / folder, ignore=shutil.ignore_patterns("node_modules", "uploads"))
        shutil.copy("bootstrap.php", root)
        (root / "temp").mkdir()
        (root / "vendor").symlink_to(Path(os.environ.get("BOBBLR_TEST_VENDOR", "vendor")).resolve(strict=True))
        (root / "socket").mkdir()
        # No database network or host credentials. Only a fresh private Unix socket.
        container = subprocess.check_output([
            "docker", "run", "--rm", "-d", "--network", "none",
            "-v", f"{root}/socket:/run/mysqld", "-e", "MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1",
            "-e", "MARIADB_DATABASE=fixture", "mariadb:10.11"
        ], text=True).strip()
        stack.callback(subprocess.run, ["docker", "stop", container], stdout=subprocess.DEVNULL)
        for _ in range(90):
            if subprocess.run(["docker", "exec", container, "healthcheck.sh", "--connect", "--innodb_initialized"],
                              capture_output=True).returncode == 0:
                break
            time.sleep(1)
        else:
            raise RuntimeError("MariaDB startup timed out")
        subprocess.run(["docker", "exec", container, "chmod", "755", "/run/mysqld"], check=True)
        version = sql("SELECT VERSION()")
        assert version.startswith("10.11.")
        prepare()
        with socket.socket() as listener:
            listener.bind(("127.0.0.1", 0))
            port = listener.getsockname()[1]
        host = f"127.0.0.1:{port}"
        (root / "config.neon").write_text(f"""mysql:
    dsn: 'mysql:unix_socket={root}/socket/mysqld.sock;dbname=fixture;charset=utf8mb4'
    user: root
    password: ''
application:
    default_language: ru
    base_url: 'http://{host}/'
    encryption_key: 'synthetic-for-test-only'
    default_time_zone: UTC
    subdomain_support: 0
    registration_opened: 0
    unlogged_posts_view: 0
    debug: 0
""")
        server = stack.enter_context(subprocess.Popen(
            ["php", "-S", host, "-t", "Web/public", "Web/public/index.php"],
            cwd=root, stderr=subprocess.DEVNULL))
        stack.callback(server.terminate)
        for _ in range(100):
            if server.poll() is not None:
                raise RuntimeError("PHP server failed to start")
            try:
                with socket.create_connection(("127.0.0.1", port)):
                    break
            except ConnectionRefusedError:
                time.sleep(0.05)
        verify()
        print(f"{version}: migrations and {checks} HTTP requests passed")
