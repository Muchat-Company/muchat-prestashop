import asyncio
import json
import os
import random
import time
import uuid
from collections import defaultdict
from pathlib import Path
import httpx
from sqlalchemy import text
from app.core.config import settings
from app.core.db import async_engine

t = Path(os.environ["QA_PRIVATE_DIR"]).resolve()
os.umask(0o077)
out = t / "answers"
out.mkdir(exist_ok=True)
agent = os.environ["QA_AGENT"]
site = "http://localhost:8096"
cases = json.loads(Path(os.environ["QA_QUESTIONS"]).read_text())


async def sql(q, **v):
    async with async_engine.connect() as db:
        return (await db.execute(text(q), v)).mappings().all()


async def run():
    assert (
        settings.ENVIRONMENT == "local"
        and async_engine.url.host in ("localhost", "127.0.0.1")
        and async_engine.url.database == "muchat-dev"
    )
    ch = (
        await sql(
            "select source_id from channels_v2 where agent_id=:a and type='widget' and is_active and deleted_at is null",
            a=agent,
        )
    )[0]["source_id"]
    base = "http://127.0.0.1:8000/v2/widget/" + ch
    groups = defaultdict(list)
    for x in cases:
        groups[("t", x["thread"]) if "thread" in x else ("q", x["id"])].append(x)
    tasks = list(groups.values())
    random.Random(7190).shuffle(tasks)

    sem = asyncio.Semaphore(int(os.environ.get("QA_CONCURRENCY", "8")))
    throttle = asyncio.Lock()
    async with httpx.AsyncClient(timeout=55, trust_env=False) as http:

        async def req(method, path, h, payload=None):
            for k in range(5):
                r = await http.request(method, base + path, headers=h, json=payload)
                if r.status_code == 429:
                    await asyncio.sleep(
                        max(4, min(90, int(r.headers.get("retry-after", "20"))))
                    )
                    continue
                if not r.is_success:
                    raise RuntimeError(
                        (path.split("/")[1], r.status_code, r.text[:150])
                    )
                return r.json()
            raise RuntimeError("rate limit")

        async def conversation(qs):
            if all((out / f"{c['id']:03}.json").exists() for c in qs):
                return
            session = t / ("session-" + str(qs[0]["id"]) + ".json")
            async with sem:
                try:
                    if session.exists():
                        state = json.loads(session.read_text())
                    else:
                        async with throttle:
                            await asyncio.sleep(0.65)
                        boot = await req(
                            "POST",
                            "/bootstrap/new",
                            {"Origin": site, "Referer": site + "/"},
                        )
                        state = {
                            "token": boot["session"]["auth_token"],
                            "bootstrap": boot["chat"]["bootstrap_id"],
                            "turns": {},
                        }
                        session.write_text(json.dumps(state))
                    for case in qs:
                        n = case["id"]
                        key = str(n)
                        file = out / f"{n:03}.json"
                        if file.exists():
                            continue
                        h = {
                            "Origin": site,
                            "Referer": site + "/",
                            "x-auth-token": state["token"],
                        }
                        if key not in state["turns"]:
                            payload = {
                                "client_message_id": str(
                                    uuid.uuid5(
                                        uuid.NAMESPACE_URL,
                                        agent
                                        + "-"
                                        + os.environ.get("QA_SERIES", "acceptance")
                                        + "-"
                                        + key,
                                    )
                                ),
                                "content": case["q"],
                                "page_context": {"url": site + "/"},
                            }
                            if state.get("bootstrap"):
                                payload["bootstrap_id"] = state["bootstrap"]
                            res = await req("POST", "/messages/new", h, payload)
                            state["token"] = (
                                res["session"].get("auth_token") or state["token"]
                            )
                            h["x-auth-token"] = state["token"]
                            state["turns"][key] = [
                                res["operation"]["inbound_message_id"],
                                res["chat"]["active_thread_id"],
                                time.time(),
                            ]
                            state.pop("bootstrap", None)
                            session.write_text(json.dumps(state))
                        inbound, thread, start = state["turns"][key]
                        for _ in range(150):
                            rows = await sql(
                                "select a.uid, a.model_name, a.content_text, a.generation_status, a.generation_error, extract(epoch from a.updated_at-m.created_at) as elapsed from messages_v2 m join messages_v2 a on a.id=m.response_message_id where m.uid=:u",
                                u=uuid.UUID(inbound),
                            )
                            if rows and rows[0]["generation_status"] in (
                                "completed",
                                "failed",
                                "cancelled",
                            ):
                                break
                            await asyncio.sleep(2.5)
                        else:
                            raise RuntimeError("generation timed out " + key)
                        row = rows[0]
                        visible = await req(
                            "GET", "/threads/" + thread + "/messages", h
                        )
                        message = next(
                            (
                                item
                                for item in visible["messages"]
                                if str(item.get("id")).replace("-", "")
                                == row["uid"].hex
                            ),
                            None,
                        )
                        calls = await sql(
                            "select r.action_snapshot->>'action_type' as type,r.status,r.error_code,r.input,r.final_result->>'status' as outcome,r.final_result#>>'{catalog,status}' as catalog_status from action_runs_v2 r where r.agent_id=:a and r.run_group_id=:u and r.parent_run_id is null order by r.id",
                            a=agent,
                            u=row["uid"],
                        )
                        answer = row["content_text"] or ""
                        result = {
                            **case,
                            "answer": answer,
                            "model": row["model_name"],
                            "state": row["generation_status"],
                            "generation_error": (
                                str(row["generation_error"])[:150]
                                if row["generation_error"]
                                else ""
                            ),
                            "assistant_id": str(row["uid"]),
                            "inbound_id": inbound,
                            "thread_id": thread,
                            "seconds": round(float(row["elapsed"]), 2),
                            "visible": bool(
                                message
                                and not message.get("private")
                                and message.get("content_text") == answer
                                and answer
                            ),
                            "runs": [dict(r) for r in calls],
                        }
                        file.write_text(
                            json.dumps(result, ensure_ascii=False, default=str)
                        )
                        if not message and len(list(out.iterdir())) < 10:
                            print(
                                "projection keys",
                                [
                                    (list(m.keys()), str(m.get("uid"))[:15])
                                    for m in visible["messages"]
                                ][:4],
                                flush=True,
                            )
                        print(
                            n,
                            row["generation_status"],
                            result["seconds"],
                            result["visible"],
                            flush=True,
                        )
                except Exception as exc:
                    print("ERROR", qs[0]["id"], str(exc)[:250], flush=True)

        await asyncio.gather(*(conversation(qs) for qs in tasks))


if __name__ == "__main__":
    asyncio.run(run())
    if not all((out / f"{case['id']:03}.json").exists() for case in cases):
        raise SystemExit(
            "Some questions are still pending. Rerun with the same state directory."
        )
