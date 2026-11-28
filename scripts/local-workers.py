"""Run a local scheduler and workers for the PrestaShop sandbox only."""

import argparse
import os
import subprocess
import sys
from pathlib import Path

root = Path(__file__).resolve().parents[1]
backend = root.parent / "muchat-fastapi"
runtime = root / "data" / "workers"
python = backend / ".venv" / "bin" / "python"
roles = ("scheduler", "catalog", "products", "products2")
parser = argparse.ArgumentParser(description=__doc__)
parser.add_argument("action", choices=("start", *roles))
role = parser.parse_args().action
runtime.mkdir(parents=True, exist_ok=True)
os.chdir(backend)

if role == "start":
    # Celery owns each pidfile and rejects a second instance of the same role.
    for name in roles:
        pidfile = runtime / f"{name}.pid"
        if pidfile.exists():
            try:
                os.kill(int(pidfile.read_text().strip()), 0)
                continue
            except (ProcessLookupError, FileNotFoundError, ValueError):
                pass
        with (runtime / f"{name}.log").open("ab") as log:
            subprocess.Popen(
                [str(python), str(Path(__file__).resolve()), name],
                stdin=subprocess.DEVNULL,
                stdout=log,
                stderr=log,
                start_new_session=True,
            )
else:
    sys.path.insert(0, str(backend))
    from app.core.celery_app import celery_app
    from app.core.config import settings

    if settings.ENVIRONMENT != "local":
        raise SystemExit("The sandbox requires ENVIRONMENT=local")
    flags = ["--loglevel=INFO", f"--pidfile={runtime / (role + '.pid')}"]
    if role == "scheduler":
        celery_app.conf.beat_schedule = {
            "prestashop-catalog": celery_app.conf.beat_schedule["prestashop-catalog"]
        }
        celery_app.start(
            [
                "beat",
                "--scheduler=celery.beat:PersistentScheduler",
                f"--schedule={runtime / 'schedule'}",
                *flags,
            ]
        )
    else:
        queue = (
            "datasource_prestashop_tasks"
            if role == "catalog"
            else "datasource_prestashop_product_tasks"
        )
        celery_app.worker_main(
            [
                "worker",
                "--pool=solo",
                "--concurrency=1",
                "-Q",
                queue,
                "-n",
                f"prestashop-{role}@%h",
                *flags,
            ]
        )
