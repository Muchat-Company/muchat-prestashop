"""Build the downloadable ZIP with deterministic paths, permissions and timestamps."""

import argparse
import hashlib
import os
import re
import zipfile
from datetime import datetime, timezone
from pathlib import Path

root = Path(__file__).resolve().parents[1]
source = root / "module" / "muchat"
parser = argparse.ArgumentParser()
parser.add_argument(
    "--output",
    type=Path,
    default=root.parent / "muchat-dashboard/apps/dashboard/public/integrations",
)
directory = parser.parse_args().output
directory.mkdir(parents=True, exist_ok=True)
version = re.search(
    r"\$this->version = '([^']+)';", (source / "muchat.php").read_text()
).group(1)
out = directory / f"muchat-prestashop-{version}.zip"
# Use the release timestamp so PHP and Smarty see modified files after an upgrade.
release_time = datetime(2026, 11, 28, 20, 0, tzinfo=timezone.utc)
epoch = int(os.environ.get("SOURCE_DATE_EPOCH", release_time.timestamp()))
zip_time = datetime.fromtimestamp(epoch, timezone.utc).timetuple()[:6]
with zipfile.ZipFile(out, "w") as archive:
    for path in sorted(source.rglob("*")):
        # Skip editor and Finder metadata such as .DS_Store.
        if path.is_file() and not path.name.startswith("."):
            info = zipfile.ZipInfo(
                path.relative_to(source.parent).as_posix(), zip_time
            )
            info.external_attr = 0o100644 << 16
            archive.writestr(
                info, path.read_bytes(), compress_type=zipfile.ZIP_DEFLATED
            )
digest = hashlib.sha256(out.read_bytes()).hexdigest()
out.with_suffix(".zip.sha256").write_text(f"{digest}  {out.name}\n")
print(out.name, digest)
