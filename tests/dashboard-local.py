"""Verify seller consent, the mobile dashboard and storefront widget on the local QA tenant."""

import asyncio, sys
from datetime import UTC, datetime
from pathlib import Path
from urllib.parse import urlsplit, urljoin
from bs4 import BeautifulSoup
from starlette.requests import Request
from sqlalchemy import select, delete
from playwright.async_api import async_playwright

root = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(root.parent / "muchat-fastapi"))
from app.core.config import settings
from app.core.db import async_session_factory
from app.models.all_models import Users, Memberships, Sessions
from app.auth.service.session_service import create_dashboard_session
import jwt

AGENT = "muchat-prestashop-local-qa"


async def run():
    assert (
        settings.ENVIRONMENT == "local"
        and "127.0.0.1:5433/muchat-dev" in settings.psycopg_database_uri
    )
    async with async_session_factory() as db:
        user = await db.get(Users, AGENT + "-owner")
        user.name = "PrestaShop QA"
        user.email = "prestashop-dashboard-qa@example.test"
        user.phone_number = "+12025550156"
        user.phone_number_verified = datetime.now(UTC).replace(tzinfo=None)
        member = await db.scalar(
            select(Memberships).where(
                Memberships.organization_id == AGENT + "-org",
                Memberships.userId == user.id,
            )
        )
        if not member:
            member = Memberships(
                id=AGENT + "-membership",
                organization_id=AGENT + "-org",
                userId=user.id,
                role="OWNER",
                is_confirmed=True,
            )
            db.add(member)
        tokens = await create_dashboard_session(
            db,
            user=user,
            membership=member,
            request=Request({"type": "http", "headers": []}),
        )
        await db.commit()
        sid = jwt.decode(tokens["access_token"], options={"verify_signature": False})[
            "jti"
        ]
    try:
        async with async_playwright() as p:
            browser = await p.chromium.launch(channel="chrome", headless=True)
            ctx = await browser.new_context(viewport={"width": 390, "height": 844})
            await ctx.add_cookies(
                [
                    {
                        "name": "v2_" + name,
                        "value": tokens[name],
                        "url": "http://localhost:3000",
                        "httpOnly": True,
                        "sameSite": "Lax",
                    }
                    for name in ("access_token", "refresh_token")
                ]
            )
            page = await ctx.new_page()

            await page.goto(
                "http://localhost:3000/agents/" + AGENT + "/deploy/prestashop",
                wait_until="domcontentloaded",
                timeout=100000,
            )
            try:
                await page.locator('a[download][href*="prestashop"]').wait_for(
                    timeout=50000
                )
                await page.get_by_role(
                    "heading", name="http://localhost:8096/"
                ).wait_for(timeout=25000)
            except:
                print("Dashboard failed to display the connected QA shop", flush=True)
                raise
            width = await page.evaluate("document.documentElement.scrollWidth")
            print(
                "public ZIP link, connected shop and mobile layout", width, flush=True
            )
            assert width <= 390
            # Begin with the actual back-office form in the same browser that approves consent.
            shop = "http://localhost:8096/"
            env = dict(
                line.split("=", 1)
                for line in (root / ".env").read_text().splitlines()
                if "=" in line
            )
            response = await ctx.request.get(urljoin(shop, "admin-muchat/"))
            login = BeautifulSoup(await response.text(), "html.parser").select_one(
                "#login_form"
            )
            response = await ctx.request.post(
                urljoin(response.url, login.get("action") or response.url),
                form={
                    "email": env["ADMIN_MAIL"],
                    "passwd": env["ADMIN_PASSWD"],
                    "_token": login.select_one("[name=_token]")["value"],
                    "submitLogin": "1",
                },
            )
            for part in ["/modules/manage", "/configure/muchat"]:
                links = BeautifulSoup(await response.text(), "html.parser").select(
                    "a[href]"
                )
                target = next(
                    link["href"]
                    for link in links
                    if part in urlsplit(link["href"]).path
                )
                response = await ctx.request.get(urljoin(response.url, target))
            token = BeautifulSoup(await response.text(), "html.parser").select_one(
                "input[name=muchat_token]"
            )["value"]
            response = await ctx.request.post(
                response.url,
                form={"muchat_token": token, "muchat_action": "connect"},
                max_redirects=0,
            )
            target = response.headers["location"]
            assert urlsplit(target).netloc == "localhost:3000"
            await page.goto(target, wait_until="domcontentloaded")
            await page.get_by_role("combobox").click()
            await page.get_by_role("option", name="PrestaShop local QA").click()
            await page.locator("button[type=submit]").click()
            await page.wait_for_url("**/configure/muchat**", timeout=45000)
            await page.locator("[name=muchat_action][value=disconnect]").first.wait_for(
                state="attached"
            )
            print(
                "Seller approved the agent and returned to the connected module",
                flush=True,
            )
            storefront = await ctx.new_page()
            await storefront.goto(
                "http://localhost:8096/index.php?controller=product&id_product=37189",
                wait_until="domcontentloaded",
                timeout=60000,
            )
            await storefront.wait_for_function(
                "typeof window.muchatSDK?.run === 'function' && !!window.$muchat",
                timeout=45000,
            )
            print("widget loaded on real product page", flush=True)
            await browser.close()
    finally:
        async with async_session_factory() as db:
            await db.execute(
                delete(Sessions).where(
                    Sessions.id == sid, Sessions.user_id == AGENT + "-owner"
                )
            )
            await db.commit()


asyncio.run(run())
