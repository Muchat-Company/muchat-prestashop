"""End-to-end local shop handshake using a dedicated test tenant and the real PHP callback.

Run from muchat-fastapi with its virtualenv. Only the dashboard approval is driven
through its route function, with a synthetic local principal.
"""

import asyncio
import secrets
import sys
from datetime import UTC, datetime
from pathlib import Path
from uuid import uuid4
from urllib.parse import parse_qs, urljoin, urlsplit

import requests
from bs4 import BeautifulSoup
from sqlalchemy import select

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "muchat-fastapi"))
from app.core.db import async_session_factory
from app.core.config import settings
from app.billing.crud.entitlement import get_active_default_plan_version
from app.models.all_models import (
    BillingSubscriptions,
    Agents,
    Users,
    Organizations,
    ChannelsV2,
    IntegrationsV2,
)
from app.prestashop.api import authorize, Authorize
from app.schemas.auth import JWTPrincipal
from app.prestashop.catalog import sync_page
from app.prestashop.search import search_offers
from app.action.schema.search_products import SearchProductsArguments

ROOT = Path(__file__).resolve().parents[1]
AGENT = "muchat-prestashop-local-qa"
ORG = AGENT + "-org"
USER = AGENT + "-owner"


async def main():
    assert (
        settings.ENVIRONMENT == "local"
        and "127.0.0.1:5433/muchat-dev" in settings.psycopg_database_uri
    )
    async with async_session_factory() as db:
        if not await db.get(Agents, AGENT):
            now = datetime.now(UTC)
            db.add(
                Organizations(
                    id=ORG,
                    name="PrestaShop local QA",
                    updated_at=now.replace(tzinfo=None),
                )
            )
            db.add(Users(id=USER, updated_at=now.replace(tzinfo=None)))
            await db.flush()
            db.add(
                Agents(
                    id=AGENT,
                    organization_id=ORG,
                    owner_id=USER,
                    name="PrestaShop local QA",
                    description="Local module acceptance",
                )
            )
            await db.flush()
            db.add(
                ChannelsV2(
                    type="widget",
                    source_id=secrets.token_urlsafe(24),
                    uid=uuid4(),
                    name="PrestaShop QA widget",
                    is_active=True,
                    updated_at=now,
                    agent_id=AGENT,
                    organization_id=ORG,
                )
            )
            await db.commit()
        subscription = await db.scalar(
            select(BillingSubscriptions).where(
                BillingSubscriptions.organization_id == ORG
            )
        )
        if subscription is None:
            version = await get_active_default_plan_version(db)
            assert version is not None
            db.add(
                BillingSubscriptions(
                    uid=uuid4(),
                    organization_id=ORG,
                    updated_at=datetime.now(UTC),
                    status="active",
                    current_plan_version_id=version.id,
                    effective_limit_max_wordpress_items=4000,
                )
            )
            await db.commit()
    env = dict(
        i.split("=", 1) for i in (ROOT / ".env").read_text().splitlines() if "=" in i
    )
    with requests.Session() as browser:
        r = browser.get("http://localhost:8096/admin-muchat/", timeout=20)
        form = BeautifulSoup(r.content, "html.parser").select_one("#login_form")
        r = browser.post(
            urljoin(r.url, form.get("action") or r.url),
            data={
                "email": env["ADMIN_MAIL"],
                "passwd": env["ADMIN_PASSWD"],
                "_token": form.select_one("[name=_token]")["value"],
                "submitLogin": "1",
            },
            timeout=20,
        )

        def follow(response, needle):
            b = BeautifulSoup(response.content, "html.parser")
            a = next(
                a for a in b.select("a[href]") if needle in urlsplit(a["href"]).path
            )
            return browser.get(urljoin(response.url, a["href"]), timeout=30)

        r = follow(follow(r, "/modules/manage"), "/configure/muchat")
        form = BeautifulSoup(r.content, "html.parser").select_one(
            "input[name=muchat_token]"
        )
        assert form is not None, (
            r.status_code,
            BeautifulSoup(r.content, "html.parser").get_text(" ", strip=True)[-350:],
        )
        if 'value="connect"' in r.text or "--renew" in sys.argv:
            r = browser.post(
                r.url,
                data={"muchat_token": form["value"], "muchat_action": "connect"},
                allow_redirects=False,
                timeout=30,
            )
            assert "Location" in r.headers, (
                r.status_code,
                [
                    a.get_text(" ", strip=True)[:240]
                    for a in BeautifulSoup(r.content, "html.parser").select(".alert")
                ][:5],
            )
            redirect = urlsplit(r.headers["Location"])
            assert redirect.hostname == "localhost" and redirect.port == 3000
            async with async_session_factory() as db:
                callback = await authorize(
                    redirect.path.split("/")[-2],
                    Authorize(
                        agent_id=AGENT, state=parse_qs(redirect.query)["state"][0]
                    ),
                    db,
                    JWTPrincipal(method="jwt", organization_id=ORG, user_id=USER),
                )
            r = browser.get(callback["redirect_url"], allow_redirects=False, timeout=35)
            assert r.status_code in (301, 302, 303), (r.status_code, r.text[:100])
        async with async_session_factory() as db:
            row = await db.scalar(
                select(IntegrationsV2).where(
                    IntegrationsV2.agent_id == AGENT,
                    IntegrationsV2.is_active,
                    IntegrationsV2.type == "prestashop",
                )
            )
            assert row, "Test shop is connected to a different tenant."
            print("Back office connection passed", flush=True)
            if row.config.get("quota_limited"):
                row.config = {
                    **row.config,
                    "cursor": 0,
                    "due": 0,
                    "quota_limited": False,
                }
                await db.commit()
            await sync_page(db, row.uid)
            await db.refresh(row)
            result = await search_offers(db, row, SearchProductsArguments(limit=2))
            print(
                "First sync",
                row.config.get("cursor"),
                "catalog results",
                len(result.get("products", [])),
                "quota limited",
                row.config.get("quota_limited", False),
                flush=True,
            )
            assert (
                result.get("products")
                or row.config.get("quota_limited")
                or row.config.get("refreshing_context")
            )


if __name__ == "__main__":
    asyncio.run(main())
