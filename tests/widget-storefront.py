"""Check widget visibility on real storefront pages with native guest and customer sessions."""

import json
import re
import runpy
import secrets
import sys
from html.parser import HTMLParser
from http.cookiejar import CookieJar
from pathlib import Path
from urllib.parse import urlencode, urljoin, urlsplit
from urllib.request import HTTPCookieProcessor, build_opener

container, port = sys.argv[1:]
if not container.startswith("muchat-compat-"):
    raise SystemExit("Widget fixtures require a disposable compatibility shop")
php = runpy.run_path(str(Path(__file__).with_name("module-smoke.py")))["php"]
site = f"http://localhost:{port}/"
# PHP 7.2 appends SameSite to an empty Domain on localhost. Browsers treat
# that as a host-only cookie; Python's CookieJar treats it as a separate domain.
class StoreCookies(HTTPCookieProcessor):
    def http_response(self, request, response):
        cookies = response.headers.get_all("Set-Cookie", [])
        if any(re.search(r";\s*domain=\s*(?=;|$)", cookie, re.I) for cookie in cookies):
            del response.headers["Set-Cookie"]
            for cookie in cookies:
                response.headers.add_header("Set-Cookie", re.sub(r";\s*domain=\s*(?=;|$)", "", cookie, flags=re.I))
        return super().http_response(request, response)


client = build_opener(StoreCookies(CookieJar()))
bundles = {}


class Page(HTMLParser):
    def __init__(self):
        super().__init__()
        self.config = None
        self.loader = False
        self.scripts = []
        self.login_action = None
        self.login_inputs = {}
        self.in_login = False

    def handle_starttag(self, tag, attrs):
        a = dict(attrs)
        if tag == "meta" and a.get("name") == "muchat-widget-config":
            self.config = json.loads(a["content"])
        if tag == "script" and a.get("src"):
            self.scripts.append(a["src"])
        if tag == "form" and a.get("id") == "login-form":
            self.login_action = a["action"]
            self.in_login = True
        if self.in_login and tag == "input" and "name" in a:
            self.login_inputs[a["name"]] = a.get("value", "")

    def handle_endtag(self, tag):
        if tag == "form":
            self.in_login = False


def visit(path, visible, members=False):
    with client.open(urljoin(site, path), timeout=20) as response:
        page = Page()
        page.feed(response.read().decode())
        for src in page.scripts:
            url = urljoin(response.url, src)
            if urlsplit(url).netloc != urlsplit(site).netloc:
                continue
            if "/modules/muchat/views/js/widget.js" in url:
                page.loader = True
            elif "/assets/cache/" in url:
                if url not in bundles:
                    with client.open(url, timeout=20) as script:
                        bundles[url] = b"__muchatPrestaShop" in script.read()
                page.loader |= bundles[url]
        assert (page.config is not None) == page.loader == visible, (path, visible, page.loader)
        if visible:
            assert page.config["membersOnly"] == members
        if members:
            assert "no-store" in response.headers.get("Cache-Control", ""), path
            assert "cookie" in ",".join(response.headers.get_all("Vary", [])).lower(), path
        return page, response.url


def configure(audience, mode, pattern):
    php(container, f"MuchatStore::mergeSettings(1, ['widget_visibility'=>MuchatWidgetVisibility::fromForm('{audience}','{mode}',{pattern!r})],true);")


password = secrets.token_hex(18)
email = f"widget-{secrets.token_hex(5)}@example.test"
php(container, f"""
MuchatStore::ensure(1);
MuchatStore::mergeSettings(1, ['connection_id'=>'visibility-test','website_token'=>'visibility-test']);
$c=new Customer(); $c->email='{email}'; $c->passwd=Tools::hash('{password}');
$c->firstname='Widget'; $c->lastname='Tester'; $c->active=1;
$c->id_default_group=Configuration::get('PS_CUSTOMER_GROUP'); if (!$c->save()) exit(1);
""")
try:
    cart = "index.php?controller=cart&action=show"
    visit("", True)
    _, url = visit(cart, True)
    cart_path = urlsplit(url).path
    assert cart_path != "/", "Test shop must expose a separate cart path"
    configure("all", "except", cart_path)
    visit(cart, False)
    visit("", True)
    configure("all", "only", cart_path)
    visit(cart, True)
    visit("", False)
    configure("members", "only", "<front>")
    visit("", False, members=True)
    page, link = visit("index.php?controller=authentication", False)
    assert page.login_action
    page.login_inputs.update(email=email, password=password, submitLogin="1")
    with client.open(urljoin(link, page.login_action), urlencode(page.login_inputs).encode(), timeout=20) as response:
        response.read()
    visit("", True, members=True)
    visit(cart, False)
    with client.open(urljoin(site, "index.php?mylogout=1"), timeout=20) as response:
        response.read()
    visit("", False, members=True)
    print("Live storefront passed public, excluded, included, guest, signed-in, logout and cache-header checks.")
finally:
    php(container, "MuchatStore::save(1, 'settings', []);")
