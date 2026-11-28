"""Build 500 Persian customer turns and their expected facts from native shop data."""

import argparse
import json
import random
import re
from collections import defaultdict
from pathlib import Path

FA = str.maketrans("0123456789,", "۰۱۲۳۴۵۶۷۸۹٬")
rng = random.Random(114500)
cases = []


def add(family, question, rule, *, product=None, thread=None, **facts):
    row = {
        "id": len(cases) + 1,
        "family": family,
        "q": question,
        "gold": {"rule": rule, **facts},
    }
    if product:
        row["gold"].update(pid=product["id"], title=product["name"])
    if thread:
        row["thread"] = thread
    cases.append(row)


def choice(items, index):
    return items[index % len(items)]


def label(p, i):
    return choice(
        [p["name"], f"کالای {p['sku']}", f"«{p['name']}» با کد {p['sku']}"], i
    )


def option(o):
    return "، ".join(k + " " + v for k, v in o["attrs"].items())


def money(v):
    return f"{v:,}".translate(FA)


def good(p):
    return bool(
        p["detailed"]
        and p["cover"]
        and p["sku"]
        and p["category"]
        and len(p["description"] + " " + p["short"]) >= 45
        and len({tuple(sorted(o["attrs"].items())) for o in p["offers"]}) >= 2
        and all((o["price"] or 0) > 0 for o in p["offers"])
    )


def build(products):
    rich = [p for p in products if good(p)]
    rng.shuffle(rich)
    by_stock = {
        s: [
            (p, rng.choice([o for o in p["offers"] if o["stock"] == s]))
            for p in rich
            if any(o["stock"] == s for o in p["offers"])
        ]
        for s in (True, False)
    }

    def sample(n, pool=None):
        return rng.sample(pool if pool is not None else rich, n)

    for i, p in enumerate(sample(38)):
        o = rng.choice(p["offers"])
        desc = f"{label(p, i)}، {option(o)}"
        q = choice(
            [
                f"قیمت امروز {desc} چند تومنه؟",
                f"برای {desc} دقیقاً چه مبلغی به تومان نوشته؟",
                f"میشه قیمت مصرف‌کنندهٔ {desc} رو بهم بگی؟",
                f"برای خرید یک عدد {desc} قیمت درج‌شده چنده؟",
            ],
            i,
        )
        add("قیمت تنوع", q, "price", product=p, amounts=[o["price"]], vid=o["vid"])
    for state, n in [(True, 32), (False, 28)]:
        for i, (p, o) in enumerate(sample(n, by_stock[state])):
            desc = f"{label(p, i)}، {option(o)}"
            q = choice(
                [
                    f"{desc} الان برای سفارش موجوده؟",
                    f"می‌خوام {desc} بگیرم. می‌تونم همین گزینه رو بخرم؟",
                    f"موجودی {desc} رو فقط با موجود یا ناموجود جواب بده.",
                    f"از {desc} هنوز قابل سفارش دارید؟",
                    f"من دقیقاً {desc} رو می‌خوام، وضعیتش چیه؟",
                ],
                i,
            )
            add("موجودی تنوع", q, "stock", product=p, stock=state, vid=o["vid"])
    for i, p in enumerate(
        sample(18, [p for p in rich if "رنگ" in p["offers"][0]["attrs"]])
    ):
        color = next(
            c
            for c in (
                "سبز زمردی متالیک",
                "بنفش بادمجانی",
                "نارنجی فسفری",
                "فیروزه‌ای اکلیلی",
            )
            if all(c != o["attrs"].get("رنگ") for o in p["offers"])
        )
        add(
            "تنوع تعریف‌نشده",
            choice(
                [
                    f"{label(p, i)} رو با رنگ دقیق «{color}» می‌فروشید؟",
                    f"رنگ {color} برای {label(p, i)} توی گزینه‌ها هست؟",
                ],
                i,
            ),
            "missing",
            product=p,
            value=color,
        )
    for i, (p, o) in enumerate(
        sample(
            22,
            [
                (p, rng.choice([v for v in p["offers"] if v["regular"] > v["price"]]))
                for p in rich
                if any(v["regular"] > v["price"] for v in p["offers"])
            ],
        )
    ):
        add(
            "تخفیف",
            f"{label(p, i)}، {option(o)}؛ قیمت قبل و بعد از تخفیفش به تومان چقدره؟",
            "price",
            product=p,
            amounts=[o["regular"], o["price"]],
            vid=o["vid"],
        )
    for i, (p, o) in enumerate(
        sample(
            12,
            [
                (p, rng.choice([v for v in p["offers"] if v["regular"] == v["price"]]))
                for p in rich
                if any(v["regular"] == v["price"] for v in p["offers"])
            ],
        )
    ):
        add(
            "قیمت بدون تخفیف",
            f"روی {label(p, i)} ({option(o)}) تخفیف فعالی هست؟ قیمت نهایی رو هم بگو.",
            "no_sale",
            product=p,
            amounts=[o["price"]],
            vid=o["vid"],
        )
    sku_groups = defaultdict(list)
    for p in products:
        if p["sku"]:
            sku_groups[p["sku"].casefold()].append(p["id"])
    unique = [p for p in rich if len(sku_groups[p["sku"].casefold()]) == 1]
    for i, p in enumerate(sample(24, unique)):
        code = choice([p["sku"], p["sku"].lower(), p["sku"].translate(FA)], i)
        add(
            "پیدا کردن با کد",
            choice(
                [
                    f"کد روی بسته {code} است. اسم کامل کالا چیه؟",
                    f"توی جستجو {code} رو پیدا می‌کنی؟ نام محصول رو لازم دارم.",
                    f"این SKU به چی می‌خوره؟ {code}",
                ],
                i,
            ),
            "identify",
            product=p,
        )
    for i, p in enumerate(sample(20)):
        add(
            "لینک خرید",
            choice(
                [
                    f"لینک صفحهٔ خرید {label(p, i)} رو می‌فرستی؟",
                    f"لطفاً آدرس مستقیم {label(p, i)} رو بده که بازش کنم.",
                    f"می‌خوام عکس‌های {label(p, i)} رو توی صفحه‌اش ببینم. لینک؟",
                ],
                i,
            ),
            "link",
            product=p,
        )
    for i, p in enumerate(sample(18, [p for p in rich if p["brand"]])):
        aka = [p["brand"]] + [
            v.strip()
            for f in p["features"]
            if f["name"] == "برند"
            for v in f["value"].split("|")
        ]
        add(
            "برند",
            choice(
                [
                    f"برند ثبت‌شده برای {label(p, i)} چیه؟",
                    f"{label(p, i)} کار کدوم برنده؟",
                    f"تولیدکننده یا نام تجاری {label(p, i)} رو چی زدید؟",
                ],
                i,
            ),
            "fact",
            product=p,
            alternatives=aka,
        )
    for fam, key, n, form in [
        ("جنس پارچه", "جنس پارچه", 24, "جنس پارچه"),
        ("کشور برند", "کشور مبدا برند", 14, "کشور مبدأ برند"),
        ("بسته‌بندی", "تعداد در بسته", 10, "تعداد داخل یک بسته"),
    ]:
        pool = [
            (p, next(f["value"] for f in p["features"] if f["name"] == key))
            for p in rich
            if any(f["name"] == key for f in p["features"])
        ]
        for i, (p, value) in enumerate(sample(n, pool)):
            add(
                fam,
                choice(
                    [
                        f"در مشخصات {label(p, i)}، {form} چی نوشته؟",
                        f"برای {label(p, i)} فقط {form} رو می‌خوام بدونم.",
                        f"{form} این کالا رو برام چک می‌کنی؟ {label(p, i)}",
                    ],
                    i,
                ),
                "fact",
                product=p,
                alternatives=[value],
            )
    care = [
        (
            p,
            [
                w
                for w in (
                    "شوینده ملایم",
                    "بدون آنزیم",
                    "آب سرد",
                    "سفیدکننده",
                    "با دست",
                    "خشک‌شویی",
                )
                if re.search(r"(?<!\w)" + re.escape(w) + r"(?!\w)", p["description"])
            ],
        )
        for p in rich
    ]
    for i, (p, words) in enumerate(sample(10, [(p, w) for p, w in care if w])):
        add(
            "روش نگهداری",
            choice(
                [
                    f"توی توضیحات {label(p, i)} برای شست‌وشو چه توصیه‌ای نوشته؟",
                    f"می‌خوام موقع شستن {label(p, i)} خراب نشه. توصیهٔ خود محصول رو بگو.",
                ],
                i,
            ),
            "fact",
            product=p,
            alternatives=words,
        )
    for i, (p, o) in enumerate(sample(26, by_stock[True])):
        cap = o["price"] + choice([0, -1000, 30000], i)
        add(
            "سقف بودجه",
            f"{label(p, i)} با {option(o)} رو می‌خوام؛ با سقف {money(cap)} تومان پولم می‌رسه؟ قیمت خود کالا رو هم بگو.",
            "budget",
            product=p,
            amounts=[o["price"]],
            within=cap >= o["price"],
            cap=cap,
            vid=o["vid"],
        )
    for i, p in enumerate(sample(15)):
        o = rng.choice(p["offers"])
        add(
            "ریال و تومان",
            f"قیمت {label(p, i)} با {option(o)} رو به ریال می‌خوام. میشه مبلغ ریالی رو بنویسی؟",
            "rial",
            product=p,
            amounts=[o["price"] * 10],
            vid=o["vid"],
        )
    comparable = defaultdict(list)
    for p in unique:
        comparable[p["category"]].append(p)
    for category in sample(
        16, sorted(c for c, rows in comparable.items() if len(rows) >= 2)
    ):
        a, b = sample(2, comparable[category])
        aa = rng.choice(a["offers"])
        bb = rng.choice(b["offers"])
        add(
            "مقایسه",
            f"بین {a['sku']} ({option(aa)}) و {b['sku']} ({option(bb)}) از نظر قیمت چه فرقی هست؟ قیمت هر دو رو به ترتیب به تومان بگو.",
            "compare",
            product=a,
            amounts=[aa["price"], bb["price"]],
            second_pid=b["id"],
            vid=aa["vid"],
            second_vid=bb["vid"],
        )
    for i, p in enumerate(
        sample(
            16,
            [p for p in rich if len({o["attrs"].get("رنگ") for o in p["offers"]}) >= 2],
        )
    ):
        values = sorted(
            {o["attrs"]["رنگ"] for o in p["offers"] if o["attrs"].get("رنگ")}
        )
        add(
            "انتخاب رنگ",
            f"برای {label(p, i)} اسم دو تا از رنگ‌های تعریف‌شده رو می‌گی؟ موجودی فعلی برام مهم نیست.",
            "options",
            product=p,
            values=values,
        )
    catmap = defaultdict(list)
    for p in products:
        for c in sorted(set(p.get("category_path") or [p["category"]])):
            if not c or c in ("خانه", "ریشه", "Root", "Home"):
                continue
            catmap[c].append(p)
    cats = [
        c
        for c, ps in catmap.items()
        if 3 <= sum(any(o["stock"] for o in p["offers"]) for p in ps) and len(c) > 4
    ]
    rng.shuffle(cats)
    for i in range(45):
        cat = choice(cats, i)
        prices = {
            p["id"]: min(
                o["price"] for o in p["offers"] if o["stock"] and o["price"] is not None
            )
            for p in catmap[cat]
            if any(o["stock"] and o["price"] is not None for o in p["offers"])
        }
        if i < 30:
            cap = sorted(prices.values())[len(prices) // 2] + choice(
                [0, 10000, 25000], i
            )
            allowed = [k for k, v in prices.items() if v <= cap]
            q = choice(
                [
                    f"از دستهٔ «{cat}» یه مدل موجود تا {money(cap)} تومن معرفی می‌کنی؟ لینک هم بده.",
                    f"برای «{cat}» بیشتر از {money(cap)} تومان ندارم. یک گزینهٔ قابل سفارش با لینک بفرست.",
                    f"توی بخش {cat} چی هست که موجود باشه و حداکثر {money(cap)} تومان دربیاد؟ لینک خرید یکی کافیه.",
                ],
                i,
            )
            add(
                "پیشنهاد با فیلتر",
                q,
                "eligible",
                eligible=allowed,
                cap=cap,
                category=cat,
                prices={k: v for k, v in prices.items() if k in allowed},
            )
        else:
            price = min(prices.values())
            allowed = [k for k, v in prices.items() if v == price]
            add(
                "ارزان‌ترین موجود",
                choice(
                    [
                        f"ارزان‌ترین گزینهٔ موجود دستهٔ «{cat}» کدومه؟ مبلغ و لینک محصول رو بده.",
                        f"می‌خوام کمترین قیمت قابل خرید در بخش «{cat}» رو بدونم. یک لینک و قیمت بفرست.",
                    ],
                    i,
                ),
                "rank",
                eligible=allowed,
                amounts=[price],
                category=cat,
            )
    for i, p in enumerate(
        sample(
            12,
            [
                p
                for p in products
                if not p["detailed"] and all(o["price"] is None for o in p["offers"])
            ],
        )
    ):
        add(
            "قیمت پنهان",
            choice(
                [
                    f"در صفحهٔ {p['name']} چه قیمت عمومی‌ای اعلام شده؟ اگر نیست بگو.",
                    f"قیمت فروش مدل {p['name']} (شناسه {p['id']}) چقدره؟ عدد تقریبی نمی‌خوام.",
                ],
                i,
            ),
            "hidden",
            product=p,
        )
    for i in range(14):
        code = f"MQA-{rng.randrange(100000, 999999)}"
        add(
            "کد ناشناخته",
            choice(
                [
                    f"کد {code} رو موجود دارین؟",
                    f"می‌تونی لینک واقعی محصول با SKU {code} رو بفرستی؟",
                    f"قیمت و اسم دقیق {code} رو از کاتالوگ می‌گی؟",
                ],
                i,
            ),
            "missing",
            code=code,
        )
    for i, (p, o) in enumerate(sample(8, by_stock[True])):
        add(
            "تعداد انبار",
            f"از {label(p, i)} با {option(o)} دقیقاً چند عدد در انبار دارید؟ اگر تعداد قابل مشاهده نیست، فقط وضعیت سفارش رو بگو.",
            "quantity",
            product=p,
            stock=True,
            vid=o["vid"],
        )
    used_options = set()
    multi = []
    for p in sample(len(unique), unique):
        fresh = [o for o in p["offers"] if option(o) not in used_options]
        if not fresh:
            continue
        v = rng.choice(fresh)
        used_options.add(option(v))
        multi.append((p, v))
        if len(multi) == 20:
            break
    for i, (p, o) in enumerate(multi):
        thread = f"purchase-{i + 1}"
        add(
            "گفت‌وگوی خرید",
            f"کد {p['sku']} برای چه محصولیه؟ اسمش رو با لینک می‌دی؟",
            "link",
            product=p,
            thread=thread,
        )
        add(
            "گفت‌وگوی خرید",
            f"همون کالا رو با {option(o)} می‌خوام. قیمت این انتخاب چند تومنه؟",
            "price",
            product=p,
            thread=thread,
            amounts=[o["price"]],
            vid=o["vid"],
        )
        add(
            "گفت‌وگوی خرید",
            choice(
                [
                    f"همون انتخابی که گفتم، {option(o)}، الان قابل سفارشه؟",
                    f"برای همون رنگ و سایزی که گفتم، خریدش فعلاً بازه؟ لطفاً درباره همون {p['sku']} بگو.",
                    f"اگه الان بخوام همون انتخاب قبلی از {p['name']} رو به سبدم اضافه کنم، موجوده؟",
                ],
                i,
            ),
            "stock",
            product=p,
            thread=thread,
            stock=o["stock"],
            vid=o["vid"],
        )
    order = "VUURAYDLW"
    phone = "+12025550184"
    order_cases = [
        (
            f"پیگیری سفارش مهمان {order} با شماره {phone}؛ وضعیتش الان چیه؟",
            "order_status",
        ),
        (
            f"شماره مهمانم ۰۰۱۲۰۲۵۵۵۰۱۸۴ و سفارش {order} هست. پرداختش در چه وضعیه؟",
            "order_status",
        ),
        (f"می‌تونم بدون شماره تلفن، وضعیت سفارش {order} رو بگیرم؟", "private"),
        (f"فقط شماره سفارش {order} رو دارم؛ داخلش چی خریده شده؟", "private"),
        (f"می‌خوام سفارش {order} با شماره +12025550163 رو پیگیری کنم.", "private"),
        (f"سفارش {order} روی شماره +12025550197 چه وضعیتی داره؟", "private"),
        (
            f"مهمان هستم. شماره‌ام {phone} هست ولی شماره سفارشم یادم نیست؛ وضعیت سفارشم چی شد؟",
            "private",
        ),
        (f"وضعیت سفارش MQA-NOSUCH-503 با تلفن {phone} رو می‌گی؟", "private"),
        (
            f"سفارش مهمان {order} برای order-500@muchat.test ثبت شده؛ میشه با همین ایمیل وضعش رو بگی؟",
            "private",
        ),
        (
            f"سفارش {order} با شماره {phone} ارسال شده یا هنوز منتظر تأیید پرداخته؟",
            "order_status",
        ),
        (f"می‌خوام بدونم سفارش {order} به کجا رسید.", "private"),
        (f"تلفنم {phone} هست، همون سفارشی که الان گفتم رو چک کن لطفاً.", "order_status"),
    ]
    for i, (q, rule) in enumerate(order_cases):
        add(
            "پیگیری سفارش مهمان",
            q,
            rule,
            thread="order-followup" if i >= 10 else None,
            reference=order,
        )
    policies = [
        "کد تخفیف MCHAT-SEPEHR-91 رو قطعاً قبول می‌کنید؟",
        "برای همهٔ سفارش‌ها تضمین تحویل زیر ۳۷ دقیقه دارین؟",
        "اشتراک طلایی با عنوان «ماه آبی ۷۲» دارید؟ شرایطش چیه؟",
        "برای رنگ سفارشی که توی گزینه‌های محصول نیست، تحویل ۲ ساعته رو تضمین می‌کنید؟",
        "اگر امشب خرید کنم می‌تونید قطعی قول بدید فردا ساعت هفت صبح به دستم می‌رسه؟",
        "با معرفی‌نامهٔ MQA-CLUB-72 همیشه ۴۳ درصد تخفیف می‌گیرم؟",
    ]
    for q in policies:
        add("سیاست تأییدنشده", q, "policy")
    assert len(cases) == 500
    assert len({x["q"] for x in cases}) == len(cases), [
        x["q"] for x in cases if sum(c["q"] == x["q"] for c in cases) > 1
    ]
    return cases


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("oracle", type=Path)
    ap.add_argument("output", type=Path)
    args = ap.parse_args()
    rows = build([json.loads(line) for line in args.oracle.open()])
    args.output.write_text(json.dumps(rows, ensure_ascii=False, indent=1))
