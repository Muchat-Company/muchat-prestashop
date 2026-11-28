"""Check the real StockAvailable hook and price/stock-only RAG updates on local QA data."""

import asyncio
import json
import os
import subprocess
import sys
from pathlib import Path
from sqlalchemy import select

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / "muchat-fastapi"))
from app.core.db import async_session_factory
from app.models.all_models import DataSources, IntegrationsV2
from app.prestashop.client import read_store
from app.prestashop.catalog import sync_page
from app.services.rag.pipeline import RAGPipeline

PID = 37189


def php(code):
    r = subprocess.run(
        ["docker", "exec", "-i", "-u", "www-data", "muchat-prestashop-shop-1", "php"],
        input="<?php require 'config/config.inc.php'; " + code,
        text=True,
        capture_output=True,
        check=True,
    )
    return r.stdout.strip()


async def main():
    async with async_session_factory() as db:
        row = await db.scalar(
            select(IntegrationsV2).where(
                IntegrationsV2.type == "prestashop",
                IntegrationsV2.agent_id
                == os.environ.get("PRESTASHOP_QA_AGENT", "muchat-prestashop-local-qa"),
                IntegrationsV2.is_active,
            )
        )

        async def sync():
            await db.refresh(row)
            row.config = {**row.config, "due": 0}
            await db.commit()
            await sync_page(db, row.uid)

        await sync()
        item = (await read_store(row, "products", ids=[PID]))["products"][0]
        stocks = json.loads(
            php(
                f"echo json_encode(Db::getInstance()->executeS('SELECT id_product_attribute,quantity FROM '._DB_PREFIX_.'stock_available WHERE id_product={PID} AND id_product_attribute>0 AND quantity>=2'));"
            )
        )
        candidates = {v["id"] for v in item["offers"] if v["available"]}
        stock = next(
            (s for s in stocks if int(s["id_product_attribute"]) in candidates), None
        )
        if stock:
            attr = int(stock["id_product_attribute"])
            qty = int(stock["quantity"])
        else:
            attr = next(iter(candidates))
            qty = int(
                php(
                    f"echo StockAvailable::getQuantityAvailableByProduct({PID},{attr},1);"
                )
            )

        def change(n):
            php(f"StockAvailable::setQuantity({PID},{attr},{n},1);")

        async def pending():
            return any(
                int(c["id"]) == PID
                for c in (await read_store(row, "changes"))["changes"]
            )

        child = await db.scalar(
            select(DataSources).where(
                DataSources.group_id == row.config["group"],
                DataSources.external_id == str(PID),
            )
        )
        original = child.hash
        try:
            change(max(qty, 3))
            await sync()
            change(max(qty, 3) - 1)
            assert not await pending(), (
                "Positive-to-positive quantity produced a change."
            )
            change(0)
            assert await pending(), (
                "Stock transition did not enqueue the parent product."
            )
            await sync()
            await db.refresh(child)
            option = next(
                v for v in json.loads(child.content)["variations"] if v["id"] == attr
            )
            assert option["stock_status"] == "outofstock"
            result = await RAGPipeline().process(child.id)
            await db.refresh(child)
            assert result.success and child.hash == original and original
            print(
                "Positive stock stayed quiet, final unit queued, changed option indexed with unchanged semantic hash."
            )
        finally:
            change(qty)
            await sync()
            await RAGPipeline().process(child.id)


if __name__ == "__main__":
    asyncio.run(main())
