#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ "${LP_PREVIEW:-}" != "1" || "${LP_DB_NAME:-}" != "laundrypro_preview" || "${LP_DB_HOST:-}" != "db" ]]; then
  echo "Refusing to serve outside the isolated preview container." >&2
  exit 1
fi
php .devcontainer/seed-preview.php
# Keep PHP in the foreground so Docker manages it. Never expose project files outside public/.
exec php -d display_errors=0 -S 0.0.0.0:8000 -t public
