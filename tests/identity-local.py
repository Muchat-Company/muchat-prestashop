"""Verify signed-in, guest and signed-out identities on the dedicated local shop."""

import asyncio
import json
import os
import secrets
import subprocess
import sys
from pathlib import Path
from urllib.parse import urljoin

import requests
from bs4 import BeautifulSoup
from sqlalchemy import select

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "muchat-fastapi"))
from app.chat.channels.widget.service.user_identity import verify_widget_user
from app.core.db import async_session_factory
from app.models.all_models import ChannelsV2

url = "http://localhost:8096/"
email = "module-qa@muchat.test"
password = secrets.token_hex(20)
fixture = """<?php require 'config/config.inc.php';
$id=Customer::customerExists('%s', true);
$c=$id?new Customer($id):new Customer();
$c->email='%s';$c->passwd=Tools::hash('%s');$c->firstname='Module';$c->lastname='Test';$c->active=1;$c->id_default_group=Configuration::get('PS_CUSTOMER_GROUP');
if (!$c->save()) exit(1);echo $c->id;
""" % (email, email, password)
customer = subprocess.run(
    ["docker", "exec", "-i", "-u", "www-data", "muchat-prestashop-shop-1", "php"],
    input=fixture,
    text=True,
    capture_output=True,
    check=True,
).stdout.strip()
with requests.Session() as client:

    def identify():
        r = client.post(
            url + "index.php?fc=module&module=muchat&controller=identity",
            headers={"X-Muchat-Widget": "1"},
            timeout=15,
        )
        assert "no-store" in r.headers.get("Cache-Control", "")
        r.raise_for_status()
        return r.json()

    assert not identify()
    r = client.get(url + "index.php?controller=authentication")
    form = BeautifulSoup(r.content, "html.parser").select_one("#login-form")
    assert form
    data = {i["name"]: i.get("value", "") for i in form.select("input[name]")}
    data.update(email=email, password=password, submitLogin=1)
    r = client.post(urljoin(r.url, form["action"]), data=data)
    member = identify()
    assert member.get("user_jwt"), "Customer login did not provide an identity"

    async def verify():
        async with async_session_factory() as db:
            channel = await db.scalar(
                select(ChannelsV2).where(
                    ChannelsV2.agent_id == os.environ.get("PRESTASHOP_QA_AGENT", "muchat-prestashop-local-qa"),
                    ChannelsV2.type == "widget",
                )
            )
            claims = await verify_widget_user(
                db=db, channel=channel, token=member["user_jwt"]
            )
            assert (
                claims.sub == customer
                and claims.iss.startswith("prestashop:")
                and claims.aud == channel.agent_id
            )

    asyncio.run(verify())
    client.get(url + "index.php?mylogout=1")
    assert not identify()
    print("Guest, signed-in customer, widget signature and logout passed.")
