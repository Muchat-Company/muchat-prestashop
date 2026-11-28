"""Save the public product sitemap and resumable product snapshots locally."""

import os
import gzip
import json
import re
import sys
import threading
import time
from pathlib import Path
from urllib.parse import unquote, urlsplit
from xml.etree import ElementTree

import requests
from lxml import html

ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / "data"
PRODUCTS = DATA / "products"
PRODUCTS.mkdir(parents=True, exist_ok=True)
SITEMAP = "https://gruccia.ir/sitemap.xml"
local = threading.local()


def fetch(url):
    if urlsplit(url).hostname != "gruccia.ir":
        raise ValueError(f"Unexpected source {url}")
    if not hasattr(local, "session"):
        local.session = requests.Session()
        local.session.headers["User-Agent"] = "MuChat-LocalCatalog/1.0"
    for attempt in range(4):
        try:
            r = local.session.get(url, timeout=(10, 35))
            if r.status_code in (401, 403, 404, 410):
                r.raise_for_status()
            if r.status_code in (429, 503):
                time.sleep(min(60, int(r.headers.get("Retry-After", "5"))))
            r.raise_for_status()
            return r.content
        except requests.RequestException as e:
            if attempt == 3 or (
                e.response is not None
                and e.response.status_code in (401, 403, 404, 410)
            ):
                raise
            time.sleep(2**attempt)


def product_files():
    snapshot = os.environ.get("MUCHAT_CATALOG_SNAPSHOT")
    if snapshot:
        return [PRODUCTS / name for name in Path(snapshot).read_text().splitlines()]
    return sorted(PRODUCTS.glob("*.json.gz"))


def manifest():
    ns = {
        "s": "http://www.sitemaps.org/schemas/sitemap/0.9",
        "i": "http://www.google.com/schemas/sitemap-image/1.1",
    }
    parts = [
        e.text
        for e in ElementTree.fromstring(fetch(SITEMAP)).findall("s:sitemap/s:loc", ns)
        if "/product/" in e.text
    ]
    out = {}
    (DATA / "categories.xml").write_bytes(
        fetch("https://gruccia.ir/sitemap/category.xml")
    )
    for part in parts:
        for el in ElementTree.fromstring(fetch(part)).findall("s:url", ns):
            url = el.findtext("s:loc", namespaces=ns)
            key = re.search(r"/(\d+)-[^/]+\.html$", unquote(urlsplit(url).path))[1]
            out[key] = {
                "id": int(key),
                "url": url,
                "image": el.findtext("i:image/i:loc", namespaces=ns),
                "name": el.findtext("i:image/i:title", namespaces=ns),
            }
    (DATA / "sitemap.json").write_text(json.dumps(out, ensure_ascii=False))
    return out


def parse(row):
    pid = row["id"]
    dest = PRODUCTS / f"{pid}.json.gz"
    if dest.exists():
        return
    body = fetch(row["url"]).decode("utf-8")
    doc = html.fromstring(body)
    nodes = doc.xpath('//*[@id="product-details"]/@data-product')
    if not nodes:
        raise ValueError("no product data")
    p = json.loads(nodes[0])
    if int(p["id_product"]) != pid:
        raise ValueError(f"redirected to product {p['id_product']}")
    fields = (
        "id_product",
        "name",
        "reference",
        "description",
        "description_short",
        "date_add",
        "date_upd",
        "link_rewrite",
        "manufacturer_name",
        "features",
        "quantity",
        "quantity_all_versions",
        "price_amount",
        "price_without_reduction",
        "attribute_price",
        "specific_prices",
        "id_product_attribute",
        "meta_title",
        "meta_description",
        "category_name",
        "available_for_order",
        "minimal_quantity",
        "attributes",
        "condition",
        "ean13",
        "upc",
        "isbn",
        "mpn",
    )
    out = {k: p.get(k) for k in fields}
    out["url"] = row["url"]
    out["categories"] = [
        (e.text_content().strip(), unquote(e.get("href", "")))
        for e in doc.xpath('//*[contains(@class,"breadcrumb") or @id="breadcrumb"]//a')
        if re.search(r"/\d+-", unquote(e.get("href", "")))
    ]
    out["images"] = {}
    slug = p["link_rewrite"]

    def add_image(url, legend=""):
        m = re.search(r"/(\d+)-[\w-]+/", url or "")
        if m and urlsplit(url).hostname == "gruccia.ir":
            out["images"].setdefault(
                m[1],
                {
                    "url": re.sub(
                        r"/(\d+)-[\w-]+/", r"/\1-home_default/", url, count=1
                    ),
                    "legend": legend or p["name"],
                },
            )

    add_image(
        (p.get("cover") or {}).get("bySize", {}).get("home_default", {}).get("url")
        or row.get("image")
    )
    for im in p["images"]:
        add_image(im["bySize"]["home_default"]["url"], im.get("legend"))
    for im in doc.xpath(
        '//*[contains(@class,"images-container") or contains(@class,"product-variants")]//img'
    ):
        add_image(im.get("data-src") or im.get("src"), im.get("alt"))
    m = re.search(r"\bcombinations\s*=\s*(?=\{)", body)
    combos = json.JSONDecoder().raw_decode(body[m.end() :])[0] if m else {}
    out["combinations"] = {
        k: {
            f: v.get(f)
            for f in (
                "attributes_values",
                "price",
                "quantity",
                "reference",
                "minimal_quantity",
                "id_image",
                "specific_price",
                "weight",
            )
        }
        for k, v in combos.items()
    }
    for v in combos.values():
        if v.get("id_image"):
            add_image(f"https://gruccia.ir/{v['id_image']}-home_default/{slug}.jpg")
    dest.with_suffix(".tmp").write_bytes(
        gzip.compress(json.dumps(out, ensure_ascii=False).encode(), compresslevel=3)
    )
    dest.with_suffix(".tmp").replace(dest)


if __name__ == "__main__":
    rows = (
        manifest()
        if "--refresh-sitemap" in sys.argv or not (DATA / "sitemap.json").exists()
        else json.loads((DATA / "sitemap.json").read_text())
    )
    print("Sitemap products", len(rows), flush=True)
    errors = {}
    pending = [
        r for r in rows.values() if not (PRODUCTS / f"{r['id']}.json.gz").exists()
    ]
    # Stop the page crawl when the publisher requests human verification.
    for i, row in enumerate(pending, 1):
        try:
            parse(row)
        except requests.HTTPError as e:
            errors[row["id"]] = str(e)
            if e.response.status_code in (401, 403):
                print("Source requests authorization. Stopping page crawl.", flush=True)
                break
        except Exception as e:
            errors[row["id"]] = str(e)
        if i % 100 == 0:
            print(i, "/", len(pending), "errors", len(errors), flush=True)
        time.sleep(1.5)
    (DATA / "fetch-errors.json").write_text(
        json.dumps(errors, ensure_ascii=False, indent=2)
    )
    print("Saved product pages", len(list(PRODUCTS.glob("*.json.gz"))), flush=True)
