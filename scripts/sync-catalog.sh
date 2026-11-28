#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
python_bin=${PYTHON:-.venv/bin/python}
if [ ! -x "$python_bin" ]; then python_bin="../muchat-fastapi/.venv/bin/python"; fi
test -x "$python_bin"
# Freeze the set of saved pages while the downloader continues in another process.
snapshot=$(mktemp)
trap 'rm -f "$snapshot"' EXIT
export MUCHAT_CATALOG_SNAPSHOT="$snapshot"
"$python_bin" -c 'from pathlib import Path; print(*(p.name for p in sorted(Path("data/products").glob("*.json.gz"))), sep="\n")' > "$snapshot"
"$python_bin" scripts/media.py
"$python_bin" scripts/thumbnails.py
"$python_bin" scripts/prepare.py
docker compose exec -T -u www-data shop php /opt/muchat/scripts/import.php
docker compose exec -T -u www-data shop php /opt/muchat/scripts/taxonomy.php
docker compose exec -T -u www-data shop php -d memory_limit=768M /opt/muchat/scripts/shop.php --index-only
