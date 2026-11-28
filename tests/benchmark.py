"""Run a paired, interleaved benchmark only on the disposable 8.2 demo shop."""

import json
import math
import random
import subprocess
from pathlib import Path

root = Path(__file__).resolve().parent
container = "muchat-ps82"
subprocess.run(
    [
        "docker",
        "cp",
        str(root / "benchmark.php"),
        container + ":/tmp/muchat-benchmark.php",
    ],
    check=True,
)
rng = random.Random(92)
samples = {mode: [] for mode in ["off", "online", "offline"]}
for iteration in range(55):
    modes = list(samples)
    rng.shuffle(modes)
    for mode in modes:
        run = subprocess.run(
            [
                "docker",
                "exec",
                "-u",
                "www-data",
                "-e",
                "MUCHAT_BENCHMARK=demo-82",
                container,
                "php",
                "-d",
                "zend.exception_ignore_args=1",
                "/tmp/muchat-benchmark.php",
                mode,
            ],
            capture_output=True,
            check=True,
            text=True,
        )
        value = json.loads(run.stdout.strip().splitlines()[-1])
        if iteration >= 5:
            samples[mode].append(value)


def p95(rows, key):
    return round(sorted(x[key] for x in rows)[math.ceil(0.95 * len(rows)) - 1], 2)


print(
    json.dumps(
        {
            mode: {k: p95(vals, k) for k in ("save_ms", "checkout_ms")}
            for mode, vals in samples.items()
        },
        indent=2,
    )
)
