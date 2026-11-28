"""Resume public product-page imports until the local multi-option catalog is populated."""

import argparse
import gzip
import json
import time
from collections import defaultdict
from urllib.parse import unquote, urlsplit

from lxml import html
from catalog import DATA, PRODUCTS, parse
from media import photo_path, image_id


def qualified(product):
    markup = (
        (product.get("description") or "")
        + " "
        + (product.get("description_short") or "")
    )
    description = (
        html.fragment_fromstring(markup, create_parent="div").text_content().strip()
    )
    return bool(
        len(description) >= 45
        and product["name"]
        and product["categories"]
        and product["reference"]
        and float(product["price_amount"] or 0) > 0
        and product["images"]
        and len(product["combinations"]) >= 2
    )


def main(target):
    pending = defaultdict(list)
    seen = defaultdict(int)
    valid = defaultdict(int)
    for key, row in json.loads((DATA / "sitemap.json").read_text()).items():
        category = unquote(urlsplit(row["url"]).path).split("/")[-2]
        path = PRODUCTS / (key + ".json.gz")
        if path.is_file():
            seen[category] += 1
            with gzip.open(path) as stream:
                valid[category] += qualified(json.load(stream))
        elif row["image"] and photo_path(image_id(row["image"])).is_file():
            pending[category].append(row)
    total = sum(valid.values())
    hits = 0
    while pending and total < target:
        # Keep several departments represented, then favor those with actual selectable options.
        priority = sorted(
            pending, key=lambda c: (valid[c] + 2) / (seen[c] + 4), reverse=True
        )
        for category in priority[:24]:
            row = pending[category].pop()
            if not pending[category]:
                del pending[category]
            try:
                parse(row)
            except Exception as exc:
                response = getattr(exc, "response", None)
                if response is None or response.status_code not in (404, 410):
                    raise
                continue
            with gzip.open(PRODUCTS / f"{row['id']}.json.gz") as stream:
                ok = qualified(json.load(stream))
            valid[category] += ok
            seen[category] += 1
            total += ok
            hits += 1
            if hits % 20 == 0:
                print("visited", hits, "qualified", total, flush=True)
            if total >= target:
                break
            time.sleep(0.35)
    print("final clean multi-option source products", total, flush=True)


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--target", type=int, default=1030)
    main(parser.parse_args().target)
