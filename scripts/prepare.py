"""Normalize a saved catalogue for a single Persian PrestaShop shop."""

import gzip
import json
import re
from urllib.parse import urljoin, urlsplit, unquote
from xml.etree import ElementTree
from lxml import html
from catalog import product_files
from media import DATA, MEDIA, embedded_path, image_id, photo_path

ENGLISH = dict(
    zip(
        "adult-protective-diaper air-freshener back-pack bedside-lamp bedspread blankets-throw-blankets cover-bedspread cross-body-bag delay-gel fitness-shaping-tools heating-pad lubricant-gel mens-sports-leggings mens-sports-shorts mens-sports-tshirts micro-bedspread minimal-bedding-set minimizer-bras muscle-joint-pain-relief perfume pillowcase self-care sheet-pillowcase shoulder-bag sleep-products sports-equipment travel-bag velvet-bedspread women-laser-cut-panties womens-sports-tops".split(),
        "پوشک بزرگسال|خوشبوکننده|کوله پشتی|چراغ خواب|روتختی|پتو و شال مبل|کاور روتختی|کیف کراس بادی|ژل تأخیری|لوازم تناسب اندام|پد گرم‌کننده|ژل روان‌کننده|لگ ورزشی مردانه|شلوارک ورزشی مردانه|تیشرت ورزشی مردانه|روتختی میکرو|سرویس خواب مینیمال|سوتین مینی مایزر|تسکین درد عضلانی و مفصلی|عطر و ادکلن|روبالشی|مراقبت فردی|ملحفه و روبالشی|کیف دوشی|کالای خواب|لوازم ورزشی|کیف سفری|روتختی مخمل|شورت لیزری زنانه|تاپ ورزشی زنانه".split(
            "|"
        ),
        strict=True,
    )
)
SECTIONS = [
    "پوشاک زنانه",
    "پوشاک مردانه",
    "بهداشت و سلامت",
    "خانه و آشپزخانه",
    "کیف و کوله",
    "ورزش و اکسسوری",
]


def section(name):
    if "مردانه" in name:
        return 1
    if any(w in name for w in ("کیف", "کوله", "بگ", "چمدان")):
        return 4
    if any(
        w in name
        for w in (
            "روتختی",
            "ملحفه",
            "روبالشی",
            "کالای خواب",
            "سرویس خواب",
            "نظم دهنده",
            "نظم‌دهنده",
            "باکس",
            "پتو",
            "خوشبوکننده",
            "کاور",
            "چراغ خواب",
        )
    ):
        return 3
    if any(
        w in name
        for w in (
            "بهداشت",
            "قاعدگی",
            "کاپ قاعدگی",
            "پد ",
            "ژل",
            "اسپری",
            "کاندوم",
            "ضد تعریق",
            "عطر",
            "پوشک",
            "فوم",
            "مراقبت",
            "شوینده",
            "استریل",
            "ادرار",
            "تأخیری",
            "مرطوب",
            "عضلانی",
        )
    ):
        return 2
    if any(w in name for w in ("ورزشی", "تناسب اندام")) and "زنانه" not in name:
        return 5
    return 0


def clean_markup(content, base_url):
    doc = html.fragment_fromstring(content or "", create_parent="div")
    allowed = set(
        "p br div span ul ol li strong em b i h2 h3 h4 h5 table tbody tr td th thead img a hr sup sub".split()
    )
    for node in list(doc.iterdescendants()):
        if not isinstance(node.tag, str):
            continue
        if node.tag in {"script", "style", "iframe", "object", "embed", "form"}:
            node.drop_tree()
        elif node.tag not in allowed:
            node.drop_tag()
        else:
            attrs = dict(node.attrib)
            node.attrib.clear()
            if node.tag == "img":
                u = urljoin(base_url, attrs.get("src", ""))
                dest = embedded_path(u)
                if not dest.is_file():
                    node.tail = (attrs.get("alt") or "") + (node.tail or "")
                    node.drop_tree()
                else:
                    node.set("src", "/img/p/" + str(dest.relative_to(MEDIA)))
                    node.set("alt", attrs.get("alt", ""))
            if node.tag == "a":
                u = urlsplit(urljoin(base_url, attrs.get("href", "")))
                m = re.search(r"/(\d+)-[^/]*\.html$", unquote(u.path))
                if u.hostname == "gruccia.ir" and m and m[1] in rows:
                    node.set("href", "/index.php?controller=product&id_product=" + m[1])
                else:
                    node.drop_tag()
    markup = html.tostring(doc, encoding="unicode", method="html")
    return markup[5:-6]


if __name__ == "__main__":
    rows = json.loads((DATA / "sitemap.json").read_text())
    pages = {f.name.partition(".")[0]: json.load(gzip.open(f)) for f in product_files()}
    categories = {}
    for el in ElementTree.parse(DATA / "categories.xml").getroot():
        key, slug = unquote(urlsplit(el[0].text).path).lstrip("/").split("-", 1)
        categories[slug] = int(key) + 1000
    menu = DATA / "menu-labels.json"
    labels = ENGLISH | (json.loads(menu.read_text()) if menu.is_file() else {})
    paths = {}
    for product in pages.values():
        path = []
        for label, url in product.get("categories", []):
            match = re.fullmatch(r"/(\d+)-(.+)", unquote(urlsplit(url).path))
            if not match:
                continue
            category_slug = match[2]
            category_id = int(match[1]) + 1000
            if not path and label in SECTIONS:
                category_id = 500 + SECTIONS.index(label)
            path.append({"id": category_id, "name": label, "slug": category_slug})
            paths[category_slug] = path.copy()
    owners = {image_id(r["image"]): pid for pid, r in rows.items()}
    for p in pages.values():
        slug = unquote(urlsplit(p["url"]).path).split("/")[-2]
        labels[slug] = p["category_name"]
    groupnames = {
        k: v["group"]
        for p in pages.values()
        for k, v in (p["attributes"] or {}).items()
    }
    temporary = DATA / "catalog.ndjson.tmp"
    with temporary.open("w") as fp:
        for rank, (pid, row) in enumerate(rows.items()):
            p = pages.get(pid, {})
            slug = unquote(urlsplit(row["url"]).path).split("/")[-2]
            if slug not in categories:
                categories[slug] = 1 + max(categories.values())
            catname = labels.get(slug) or slug.removeprefix("خرید-").replace("-", " ")
            bucket = section(catname)
            cover = image_id(row["image"])
            photos = {cover: {"legend": row["name"]}, **p.get("images", {})}
            good = {}
            for key, photo in photos.items():
                if owners.setdefault(key, pid) == pid and photo_path(key).is_file():
                    good[key] = photo["legend"]
            p.update(
                id=int(pid),
                url=row["url"],
                name=p.get("name") or row["name"],
                detail=bool(p),
                category_id=categories[slug],
                category_title=catname,
                category_slug=slug,
                section_id=500 + bucket,
                section_name=SECTIONS[bucket],
                photos=good,
                featured=rank < 30,
                category_path=paths.get(slug, []),
                group_names=groupnames,
            )
            for field in ("description", "description_short"):
                p[field] = clean_markup(p.get(field), row["url"])
            fp.write(json.dumps(p, ensure_ascii=False) + "\n")
    temporary.replace(DATA / "catalog.ndjson")
