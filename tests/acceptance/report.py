"""Write auditable UTF-8 evidence and a readable Persian report after a widget run."""

import argparse
import html
import json
import math
import statistics
from collections import Counter
from pathlib import Path
from grade import grade
from questions import good

FA = str.maketrans("0123456789,", "۰۱۲۳۴۵۶۷۸۹٬")


def fa(n):
    return str(n).translate(FA)


def dump(x):
    return json.dumps(x, ensure_ascii=False)


def readlines(f):
    return [json.loads(line) for line in f.open()]


def h(x):
    return html.escape(str(x), quote=True)


def main(w, out):
    products = {x["id"]: x for x in readlines(w / "oracle.jsonl")}
    cases = json.loads((w / "questions.json").read_text())
    manual = (
        json.loads((w / "review.json").read_text())
        if (w / "review.json").is_file()
        else {}
    )
    retests = {}
    answers = []
    for case in cases:
        f = w / "widget/answers" / f"{case['id']:03}.json"
        if not f.exists():
            continue
        row = json.loads(f.read_text())
        assert row["q"] == case["q"] and row["gold"] == case["gold"]
        status, reason = grade(row, products)
        row["automatic_grade"] = status
        if rv := manual.get(str(row["id"])):
            assert rv["grade"] in ("pass", "fail", "review") and rv["reason"]
            status, reason = rv["grade"], rv["reason"]
            if "corrected_expectation" in rv:
                row["initial_gold"] = row["gold"]
                row["gold"] = rv["corrected_expectation"]
        row.update(grade=status, reason=reason)
        for r in row["runs"]:
            r.pop("input", None)
        paired = w / "retests/answers" / f"{case['id']:03}.json"
        if paired.exists():
            again = json.loads(paired.read_text())
            assert again["q"] == row["q"] and again["gold"] == row["gold"]
            again["grade"], again["reason"] = grade(again, products)
            if edit := manual.get("retest-" + str(row["id"])):
                again.update(grade=edit["grade"], reason=edit["reason"])
            for r in again["runs"]:
                r.pop("input", None)
            retests[row["id"]] = again
        row["final_grade"] = retests.get(row["id"], row)["grade"]
        answers.append(row)
    counts = Counter(x["grade"] for x in answers)
    groups = {}
    for x in answers:
        groups.setdefault(x["family"], Counter())[x["grade"]] += 1
    total = len(answers)
    rich = [
        p
        for p in products.values()
        if p["detailed"]
        and p["cover"]
        and p["sku"]
        and p["category"]
        and len(p["description"] + " " + p["short"]) >= 45
        and all((o["price"] or 0) > 0 for o in p["offers"])
    ]
    strict = [
        p
        for p in rich
        if len(p["short"] + " " + p["description"]) >= 100 and p["features"]
    ]
    times = sorted(x["seconds"] for x in answers if x["visible"] and x["state"] == "completed")
    audit = json.loads((w / "audit-final.json").read_text())
    complete = sum(x["state"] == "completed" and x["visible"] for x in answers)
    stat = dict(
        delivered=complete,
        questions=total,
        distinct_questions=len({r["q"] for r in answers}),
        conversation_count=len({r["thread_id"] for r in answers}),
        multi_turn_count=sum(
            v > 1 for v in Counter(r["thread_id"] for r in answers).values()
        ),
        grades=counts,
        catalog={
            **audit["counts"],
            "qualified": len(rich),
            "strict_products": len(strict),
            "strict_multi_option": sum(good(p) for p in strict),
            "strict_categories": len({p["category"] for p in strict}),
            "strict_with_stock": sum(
                any(v["stock"] for v in p["offers"]) for p in strict
            ),
            "strict_mixed_stock": sum(
                len({v["stock"] for v in p["offers"]}) > 1 for p in strict
            ),
            "qualified_multivariant": sum(good(p) for p in rich),
            "qualified_categories": len({p["category"] for p in rich}),
            "qualified_brands": len({p["brand"] for p in rich if p["brand"]}),
            "in_stock_qualified": sum(
                any(o["stock"] for o in p["offers"]) for p in rich
            ),
        },
        p50=statistics.median(times) if times else None,
        p95=times[math.ceil(len(times) * 0.95) - 1] if times else None,
        models=Counter(r["model"] for r in answers),
        family_grades=groups,
        final_grades=Counter(x["final_grade"] for x in answers),
        unique_delivered_after_retest=sum(
            bool(x["visible"] or retests.get(x["id"], {}).get("visible"))
            for x in answers
        ),
        retests=len(retests),
        paired_grades=Counter(x["grade"] for x in retests.values()),
        first_delivery_errors=Counter(
            (
                "provider_flagged"
                if "flagged" in x["generation_error"]
                else "cancelled_during_reload"
                if "task was cancelled" in x["generation_error"]
                else "other"
            )
            for x in answers
            if not x["visible"]
        ),
    )
    if (w / "link-checks.json").exists():
        verified = json.loads((w / "link-checks.json").read_text())
        stat["storefront_links"] = {
            "checked": len(verified),
            "matched": sum(v["passed"] for v in verified.values()),
            "failures": [
                {"url": u, **v} for u, v in verified.items() if not v["passed"]
            ],
        }
    for name, filename in (
        ("merchant_connection", "connection.json"),
        ("native_checkout", "checkout-check.json"),
        ("customer_identity", "member-check.json"),
        ("semantic_update", "semantic-evidence.json"),
        ("sync_before_questions", "ready-to-test.json"),
    ):
        if (w / filename).is_file():
            stat[name] = json.loads((w / filename).read_text())
    out.mkdir(exist_ok=True)
    (out / "retests.jsonl").write_text(
        "".join(dump(x) + "\n" for x in retests.values())
    )
    extra = []
    for file in sorted((w / "extra/answers").glob("*.json")):
        x = json.loads(file.read_text())
        for run in x["runs"]:
            run.pop("input", None)
        extra.append(x)
    stat["supplementary_unique_answers"] = sum(x["visible"] for x in extra)
    if extra:
        (out / "additional.jsonl").write_text("".join(dump(x) + "\n" for x in extra))
    (out / "results.jsonl").write_text("".join(dump(x) + "\n" for x in answers))
    (out / "measurements.json").write_text(
        json.dumps(stat, ensure_ascii=False, indent=2)
    )
    names = {
        "pass": "قبول",
        "fail": "رد",
        "review": "نیاز به بررسی",
        "delivery": "خطای تحویل",
    }
    body = []
    for row in answers:
        g = row["gold"]
        summary = []
        if "pid" in g:
            summary.append("محصول " + str(g["pid"]))
        if "vid" in g:
            summary.append("تنوع " + str(g["vid"]))
        if "amounts" in g:
            summary.append(
                "مبلغ مرجع " + " و ".join(fa(f"{n:,}") for n in g["amounts"])
            )
        if "stock" in g:
            summary.append("موجود" if g["stock"] else "ناموجود")
        for key in ("alternatives", "values"):
            if key in g:
                summary.append(" / ".join(map(str, g[key])))
        if "eligible" in g:
            summary.append(f"{fa(len(g['eligible']))} محصول واجد شرایط")
        paired_text = ""
        if again := retests.get(row["id"]):
            paired_text = f"<h3>آزمون مجدد · {names[again['grade']]}</h3><p>{h(again['answer'])}</p><p>{h(again['reason'])}</p>"
        body.append(
            f'<article data-verdict="{row["final_grade"]}"><details><summary><b>{fa(row["id"])}. {h(row["q"])}</b><small>{h(row["family"])} · آخرین نتیجه {names[row["final_grade"]]} · آزمون اول {names[row["grade"]]}</small></summary><h3>پاسخ موچت</h3><p>{h(row["answer"])}</p><h3>سنجش</h3><p>{h(row["reason"])} {h(" · ".join(summary))}</p><small>{fa(row["seconds"])} ثانیه · {h(row["model"])} · {h(", ".join(dict.fromkeys(r["type"] or "" for r in row["runs"])))}</small>{paired_text}</details></article>'
        )
    doc = (
        """<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>نتایج آزمون فروشگاه پرستاشاپ موچت</title><style>
body{font:16px/1.85 system-ui,sans-serif;color:#172b35;background:#f4f7f6;margin:0 auto;max-width:930px;padding:22px}h1{font-size:clamp(24px,4vw,37px);line-height:1.5}header{border-bottom:2px solid #35836f}input,select{font:inherit;padding:9px 12px;border:1px solid #9eb8af;border-radius:8px;background:white;margin:4px 0;max-width:100%}input{width:min(400px,75%)}article{border-bottom:1px solid #d2dfd9;padding:12px;background:white}summary{cursor:pointer}small{display:block;color:#48605c}p{white-space:pre-wrap;overflow-wrap:anywhere}h3{font-size:15px;color:#236b58;margin-bottom:0}details[open] summary{border-bottom:1px solid #d2dfd9;padding-bottom:8px}label{display:block}nav{margin:14px 0}article[data-verdict=fail]{border-right:4px solid #b14c3e}article[data-verdict=pass]{border-right:4px solid #47866e}
</style><header><h1>پاسخ‌های ویجت فروشگاه پرستاشاپ</h1><p>"""
        + f"{fa(total)} سؤال · آخرین نتیجه پس از {fa(len(retests))} تکرار · {fa(stat['final_grades'].get('pass', 0))} قبول · {fa(stat['final_grades'].get('fail', 0))} رد · {fa(stat['final_grades'].get('delivery', 0))} بدون پاسخ"
        + """</p></header><nav><label>جست‌وجو در سؤال و پاسخ <input id="q" type="search"></label><label>آخرین نتیجه <select id="v"><option value="">همه</option><option value="pass">قبول</option><option value="fail">رد</option><option value="review">نیاز به بررسی</option><option value="delivery">خطای تحویل</option></select></label></nav>"""
        + "".join(body)
        + """<script>const rows=document.querySelectorAll('article');function filter(){for(const row of rows)row.hidden=(v.value&&row.dataset.verdict!==v.value)||!row.textContent.toLowerCase().includes(q.value.trim().toLowerCase());}q.oninput=filter;v.onchange=filter;</script></html>"""
    )
    (out / "responses.fa.html").write_text(doc)
    return stat


if __name__ == "__main__":
    ap = argparse.ArgumentParser()
    ap.add_argument("work", type=Path)
    ap.add_argument("out", type=Path)
    a = ap.parse_args()
    print(dump(main(a.work, a.out)["grades"]))
