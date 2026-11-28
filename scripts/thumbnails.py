"""Build the current theme's native JPEG sizes from the saved source photo."""

import os
from PIL import Image
from media import sources

SIZES = {
    "cart_default": 125,
    "small_default": 98,
    "medium_default": 452,
    "large_default": 800,
    "home_default": 250,
    "default_xs": 160,
    "default_sm": 216,
    "default_md": 261,
    "default_lg": 336,
    "default_xl": 400,
    "product_main": 720,
    "product_main_2x": 1440,
}

if __name__ == "__main__":
    for src in sources():
        if not src.is_file() or src.suffix != ".jpg":
            continue
        with Image.open(src) as im:
            for label, size in SIZES.items():
                dst = src.with_stem(f"{src.stem}-{label}")
                if dst.exists():
                    continue
                if size >= max(im.size):
                    os.link(src, dst)
                else:
                    thumb = im.convert("RGB")
                    thumb.thumbnail((size, size), Image.Resampling.LANCZOS)
                    thumb.save(dst, "JPEG", quality=85)
