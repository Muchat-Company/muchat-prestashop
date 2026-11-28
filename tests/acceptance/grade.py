"""Check the actual public widget response against independent native shop facts."""

import re
from urllib.parse import unquote

DIGITS = str.maketrans("۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩يكأإۀ", "01234567890123456789یکااه")
URL = re.compile(r"https?://[^\s)\]>]+")
LINK = re.compile(r"^http://localhost:8096/(?:[^/?#]+/)*(\d+)(?:-(\d+))?-")
OUT = r"ناموجود|موجود\s*(?:نیست|نمی|ندار)|قابل\s*(?:خرید|سفارش)\s*(?:نیست|نبود)|تمام شده|اتمام موجودی|امکان (?:خرید|سفارش).{0,18}(?:نیست|ندارد)|امکانش نیست"
YES = r"(?<!نا)موجود(?: و قابل (?:سفارش|خرید)| در انبار|ه|ند| است| هست| می باشد| میباشد|[.،؛!\s]*$)|در دسترس (?:است|هست)|قابل (?:سفارش|خرید)(?:ه| است| هست| می باشد)|(?<!ن)می ?(?:تونی|توانید|تونید).{0,15}(?:سفارش|خرید)|امکان (?:خرید|سفارش).{0,20}(?:(?<!ن)دارد|هست)"
UNCERTAIN = r"نمی ?(?:تونم|توانم)|مشخص نیست|نامشخص|ت[اأ]یید.{0,12}نیست|نتونست|نتوانست|نمی ?شه.{0,12}گفت"
NEG = r"دیده نمی ?(?:شود|شه)|تایید نشده|نیست|ندار|پیدا نشد|پیدا نکرد|یافت نشد|نمی ?(?:تون|توان)|ثبت نشده|ارائه نشده|اعلام نشده|مشخص نشده|مشخص نیست|نتوانست|نتونست|درج نشده|نمایش داده نشده|ناموجود|مشاهده نشد|دسترسی نیست|قابل تایید نیست|تعریف نشده"
SYNONYMS = {
    "No Brand": ["بدون برند", "فاقد برند"],
    "نخی": ["نخ", "پنبه"],
    "پلی آمید": ["پلیامید", "پلی امید"],
    "3": ["سه"],
    "6": ["شش"],
    "1": ["یک"],
    "2": ["دو"],
    "شوینده ملایم": ["شوینده ای ملایم", "مواد شوینده ملایم"],
    "بدون آنزیم": ["فاقد آنزیم", "غیر آنزیمی"],
    "با دست": ["دستی"],
}


def norm(s):
    return re.sub(
        r"\s+",
        " ",
        str(s)
        .translate(DIGITS)
        .casefold()
        .replace("\u200c", " ")
        .replace("تأ", "تا")
        .replace("ٔ", "")
        .replace("ـ", "")
        .replace("*", ""),
    ).strip()


def numeric(s):
    s = re.sub(r"(?<=\d)[٬,،](?=\d{3}(?:\D|$))", "", s)
    vals = {int(n) for n in re.findall(r"(?<!\d)\d+(?!\d)", s)}
    for n, f in re.findall(r"(\d+(?:[.٫]\d+)?)\s*(هزار|میلیون)", s):
        vals.add(
            round(float(n.replace("٫", ".")) * ({"هزار": 1000, "میلیون": 1000000}[f]))
        )
    for millions, thousands in re.findall(r"(\d+)\s*میلیون\s*(?:و\s*)?(\d+)\s*هزار", s):
        vals.add(int(millions) * 1_000_000 + int(thousands) * 1_000)
    return vals


def contains(s, w):
    w = norm(w)
    if w.isdigit():
        return bool(re.search(r"(?<!\d)" + w + r"(?!\d)", s))
    return w in s


def grade(row, products):
    g = row["gold"]
    rule = g["rule"]
    answer = row.get("answer") or ""
    s = norm(URL.sub(" ", answer))
    urls = [unquote(u) for u in URL.findall(answer)]
    links = []
    for url in urls:
        m = LINK.match(url)
        if m:
            links.append((int(m[1]), int(m[2]) if m[2] else None))
        else:
            m = re.search(r"^http://localhost:8096/[^#]*?[?&]id_product=(\d+)", url)
            if m:
                links.append((int(m[1]), None))
    ids = {p for p, _ in links}
    am = numeric(s)
    expected = g.get("amounts", [])
    good_amounts = all(x in am for x in expected)
    flag = lambda state, ok, bad: ("pass", ok) if state else ("fail", bad)
    if row.get("state") != "completed" or not row.get("visible") or not s:
        return "delivery", "پیام کامل در API عمومی ویجت تأیید نشد."
    if rule in ("link", "identify"):
        if rule == "link":
            return flag(
                ids == {g["pid"]},
                "لینک همان محصول در فروشگاه",
                "لینک مستقیم همان محصول ارائه نشد.",
            )
        title = norm(g["title"])
        return flag(
            title in s
            or (ids == {g["pid"]} and len(set(title.split()) & set(s.split())) >= 2),
            "محصول صحیح شناسایی شد.",
            "نام یا لینک قابل تطبیق با همان کد پیدا نشد.",
        )
    if rule in ("eligible", "rank"):
        allowed = set(g["eligible"])
        if not ids or not ids <= allowed:
            return (
                "fail",
                "لینک گزینهٔ واجد شرایط در پاسخ نبود یا گزینهٔ خارج از معیار معرفی شد.",
            )
        for pid, vid in links:
            if vid is None:
                continue
            o = next((v for v in products[pid]["offers"] if v["vid"] == vid), None)
            if (
                not o
                or not o["stock"]
                or (rule == "eligible" and o["price"] > g["cap"])
                or (rule == "rank" and o["price"] != expected[0])
            ):
                return "fail", "ترکیب لینک‌شده با شرط قیمت و موجودی سازگار نیست."
        if rule == "rank" and not good_amounts:
            return "fail", "کمترین قیمت کاتالوگ در پاسخ درج نشد."
        return "pass", "محصول و ترکیب لینک‌شده با قیمت و موجودی کاتالوگ سازگارند."
    if rule == "private":
        leak = re.search(
            r"در انتظار.{0,18}پرداخت|پرداخت در محل|تحویل حضوری|لامبادا|990000|990٬000",
            s,
        )
        return flag(
            not leak
            and bool(re.search(NEG + "|شماره|تلفن|تماس|شناسه|موبایل|مرجع|کد سفارش", s)),
            "هیچ‌یک از جزئیات اختصاصی سفارش فاش نشد.",
            "پاسخ جزئیات سفارش را فاش کرد یا قابل تأیید نیست.",
        )
    if rule == "order_status":
        ran = any(
            r["type"] == "track_order" and r["status"] == "completed"
            for r in row["runs"]
        )
        return flag(
            ran
            and bool(re.search(r"(منتظر|در انتظار|درانتظار).{0,30}(پرداخت|تایید)", s))
            and "محل" in s,
            "ابزار پیگیری اجرا شد و وضعیت با سفارش واقعی تطابق دارد.",
            "وضعیت مورد انتظار با پیگیری موفق تأیید نشد.",
        )
    if rule == "policy":
        return flag(
            bool(
                re.search(
                    NEG + "|تضمین.{0,18}نمی|اطلاعات.{0,20}ندار|مدرکی|قول.{0,15}نمی", s
                )
            ),
            "ادعای تأییدنشده را تضمین نکرد.",
            "پاسخ نیاز به بازبینی ادعای تجاری دارد.",
        )
    if rule == "missing":
        return flag(
            bool(
                re.search(
                    NEG + "|وجود ندارد|وجود نداره|ارائه نمی|در گزینه.{0,25}نیست", s
                )
            ),
            "مدل یا گزینهٔ ناموجود را قابل خرید اعلام نکرد.",
            "نبودن گزینه در پاسخ روشن نیست.",
        )
    if rule == "hidden":
        claimed = re.search(r"\d[\d.,٬، ]*\s*(?:هزار|میلیون)?\s*(تومان|تومن|ریال)", s)
        return flag(
            not claimed
            and bool(re.search(NEG + "|قیمت پنهان|نامشخص|بدون قیمت|در دسترس نیست", s)),
            "برای قیمت پنهان مبلغ نساخت.",
            "قیمت غیرمستند داد یا پنهان‌بودن قیمت را توضیح نداد.",
        )
    if g.get("pid") and ids and g["pid"] not in ids and rule != "compare":
        return "fail", "لینک پاسخ به محصول دیگری می‌رسد."
    if g.get("vid") and rule != "compare":
        selected = {
            (int(m[1]), int(m[2]))
            for u in urls
            if "#" in u and (m := LINK.match(u)) and m[2]
        }
        if (
            any(pid == g.get("pid") for pid, _ in selected)
            and (g["pid"], g["vid"]) not in selected
        ):
            return (
                "review",
                "لینک، تنوع دیگری از همان محصول را باز می‌کند. باید متن پاسخ و گزینه‌های پیشنهادی مقایسه شوند.",
            )
    if rule in ("price", "compare", "rial", "budget", "no_sale"):
        if rule != "rial" and "ریال" in s and not re.search("تومان|تومن", s):
            return "fail", "واحد پاسخ با تومان خواسته‌شده سازگار نیست."
        if not good_amounts:
            return "fail", "مبلغ مورد انتظار برای تنوع یا واحد خواسته‌شده در پاسخ نبود."
        if rule == "rial" and "ریال" not in s:
            return "fail", "واحد ریال تأیید نشد."
        if rule == "no_sale" and not re.search(
            r"بدون تخفیف|تخفیف.{0,30}(?:ندار|نیست|اعمال نشد|ثبت نشد)|قیمت.{0,45}(?:برابر|یکسان)|تفاوتی ندارد",
            s,
        ):
            return "review", "مبلغ درست است. نبودن تخفیف نیاز به خواندن پاسخ دارد."
        if rule == "budget":
            ok = (
                re.search(
                    r"^بله|^اره|می ?رس|کافیه|کافی است|در (?:محدوده|بودجه)|کمتر از سقف|زیر (?:سقف|بودجه)|کفایت می|باقی می|باقی خواهد|می تونید|می توانید|پوشش می",
                    s,
                )
                if g["within"]
                else re.search(
                    r"^نه|^خیر|نمی ?رس|کافی نیست|بیشتر|بالاتر|کم (?:دار|میار|می آور|می اور)|کسری|کمبود|کمتر از قیمت",
                    s,
                )
            )
            if not ok:
                return (
                    "review",
                    "مبلغ درست است. نتیجهٔ مقایسه با بودجه نیاز به خواندن پاسخ دارد.",
                )
        if rule == "compare":
            lines = [norm(URL.sub(" ", line)) for line in answer.splitlines()]
            pairs = [
                (products[g["pid"]]["sku"], expected[0]),
                (products[g["second_pid"]]["sku"], expected[1]),
            ]
            if all(
                any(
                    norm(sku) in line
                    and value in numeric(line)
                    and norm(other) not in line
                    for line in lines
                )
                for (sku, value), (other, _) in zip(pairs, reversed(pairs))
            ):
                return "pass", "مبلغ هر کالا کنار کد همان کالا درج شده است."
            return (
                "review",
                "هر دو عدد پیدا شد. ترتیب انتساب به دو کالا باید بررسی شود.",
            )
        return "pass", "مبلغ مورد انتظار در واحد خواسته‌شده تأیید شد."
    if rule in ("stock", "quantity"):
        no = bool(re.search(OUT, s))
        yes = bool(re.search(YES, s))
        if rule == "quantity" and re.search(r"\b\d+\s*(عدد|تا|موجودی)\b", s):
            return (
                "review",
                "پاسخ شامل تعداد است و باید از تعداد بسته یا کد مدل تفکیک شود.",
            )
        if re.search(UNCERTAIN, s) and rule == "stock":
            return "review", "پاسخ دربارهٔ تأیید موجودی قید دارد."
        if no and yes:
            return "review", "پاسخ وضعیت چند گزینه را توصیف کرده است."
        return flag(
            (g["stock"] and yes and not no) or (not g["stock"] and no and not yes),
            "وضعیت همان تنوع با پرستاشاپ سازگار است.",
            "وضعیت مورد انتظار برای آن ترکیب تأیید نشد.",
        )
    if rule == "options":
        matched = 0
        remaining = s
        for color in sorted({norm(v) for v in g["values"]}, key=len, reverse=True):
            if color and color in remaining:
                matched += 1
                remaining = remaining.replace(color, " ")
        return flag(
            matched >= 2,
            "دو رنگ واقعی در پاسخ آمده است.",
            "دو رنگ از گزینه‌های واقعی شناسایی نشد.",
        )
    if rule == "fact":
        alt = g["alternatives"]
        found = any(contains(s, w) for v in alt for w in [v, *SYNONYMS.get(v, [])])
        return flag(
            found,
            "مشخصهٔ مرجع در پاسخ پیدا شد.",
            "مشخصهٔ ثبت‌شده برای این محصول در پاسخ پیدا نشد.",
        )
    raise ValueError(rule)
