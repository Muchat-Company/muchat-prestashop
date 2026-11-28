"""Upgrade the sitemap cover photos to the source's large product-page size."""

import concurrent.futures
import io
import json
import os
import shutil
from PIL import Image
from catalog import DATA, fetch
from media import image_id, photo_path
from thumbnails import SIZES


def upgrade(row):
    key = image_id(row["image"])
    original = photo_path(key)
    with Image.open(original) as current:
        previous = max(current.size)
    if previous > 320:
        return
    if shutil.disk_usage(DATA).free < 2 * 1024**3:
        raise OSError("Less than 2 GiB free")
    image = fetch(row["image"].replace("-home_default/", "-large_default/"))
    with Image.open(io.BytesIO(image)) as im:
        im.load()
        if max(im.size) <= previous:
            return
        tmp = original.with_suffix(".large-part")
        if im.format == "JPEG":
            tmp.write_bytes(image)
        else:
            im.convert("RGB").save(tmp, "JPEG", quality=90)
        tmp.replace(original)
        for label, size in SIZES.items():
            dst = original.with_stem(f"{key}-{label}")
            tmp = dst.with_suffix(".large-part")
            if max(im.size) <= size:
                os.link(original, tmp)
            else:
                resized = im.convert("RGB")
                resized.thumbnail((size, size), Image.Resampling.LANCZOS)
                resized.save(tmp, "JPEG", quality=85)
            tmp.replace(dst)


if __name__ == "__main__":
    rows = json.loads((DATA / "sitemap.json").read_text())
    errors = {}
    with concurrent.futures.ThreadPoolExecutor(max_workers=3) as pool:
        jobs = {pool.submit(upgrade, row): pid for pid, row in rows.items()}
        for n, job in enumerate(concurrent.futures.as_completed(jobs), 1):
            try:
                job.result()
            except Exception as e:
                errors[jobs[job]] = str(e)
            if n % 500 == 0:
                print(n, "/", len(rows), "errors", len(errors), flush=True)
    (DATA / "cover-errors.json").write_text(json.dumps(errors, ensure_ascii=False))
    print("Complete, errors", len(errors), flush=True)
