"""Cache catalogue photos and embedded care/size charts at native local paths."""

import concurrent.futures
import gzip
import hashlib
import io
import json
import re
from urllib.parse import urljoin, urlsplit
from PIL import Image
from lxml import html
from catalog import DATA, fetch, product_files

MEDIA = DATA / "media"


def image_id(url):
    return re.search(r"/(\d+)-[\w-]+/", url)[1]


def photo_path(key):
    return MEDIA.joinpath(*key, f"{key}.jpg")


def embedded_path(url):
    return MEDIA / "details" / (hashlib.sha256(url.encode()).hexdigest()[:20] + ".png")


def sources():
    rows = json.loads((DATA / "sitemap.json").read_text())
    files = {photo_path(image_id(r["image"])): r["image"] for r in rows.values()}
    for source in product_files():
        p = json.load(gzip.open(source))
        for key, pic in p["images"].items():
            files.setdefault(photo_path(key), pic["url"])
        for field in ("description", "description_short"):
            doc = html.fragment_fromstring(p[field] or "", create_parent="div")
            for src in doc.xpath(".//img/@src"):
                url = urljoin(p["url"], src)
                if urlsplit(url).hostname == "gruccia.ir":
                    files.setdefault(embedded_path(url), url)
    return files


def cache(item):
    dest, url = item
    if dest.is_file():
        return
    data = fetch(url)
    with Image.open(io.BytesIO(data)) as img:
        img.load()
        dest.parent.mkdir(parents=True, exist_ok=True)
        temp = dest.with_suffix(".part")
        if dest.suffix == ".png":
            img.save(temp, "PNG", optimize=True)
        elif img.format == "JPEG":
            temp.write_bytes(data)
        else:
            img.convert("RGB").save(temp, "JPEG", quality=90)
        temp.replace(dest)


if __name__ == "__main__":
    files = sources()
    print("Files", len(files), flush=True)
    errors = {}
    with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
        jobs = {pool.submit(cache, item): item[1] for item in files.items()}
        for i, job in enumerate(concurrent.futures.as_completed(jobs), 1):
            try:
                job.result()
            except Exception as e:
                errors[jobs[job]] = str(e)
            if i % 250 == 0:
                print(i, "/", len(files), "errors", len(errors), flush=True)
    (DATA / "media-errors.json").write_text(
        json.dumps(errors, ensure_ascii=False, indent=2)
    )
    print("Finished, errors", len(errors), flush=True)
