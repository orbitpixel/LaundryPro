#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ "${LP_PREVIEW:-}" != "1" || "${LP_DB_NAME:-}" != "laundrypro_preview" || "${LP_DB_HOST:-}" != "db" ]]; then
  echo "Refusing to start outside the isolated preview container." >&2
  exit 1
fi
if [[ "${LP_PREVIEW_MANAGED_SERVER:-}" != "1" ]]; then
  # Compatibility with existing Codespaces created before the managed server change.
  php .devcontainer/seed-preview.php
  if ! curl --fail --silent --max-time 2 'http://127.0.0.1:8000/index.php?r=login' >/dev/null; then
    nohup php -d display_errors=0 -S 0.0.0.0:8000 -t public >"${HOME}/.laundrypro-preview-server.log" 2>&1 </dev/null &
  fi
fi
for attempt in $(seq 1 60); do
  if curl --fail --silent --max-time 2 'http://127.0.0.1:8000/index.php?r=login' >/dev/null; then
    echo "LaundryPro preview ready on port 8000."
    if [[ -n "${CODESPACE_NAME:-}" && -n "${GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN:-}" ]]; then
      printf 'Testing URL: https://%s-8000.%s\n' "$CODESPACE_NAME" "$GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN"
    fi
    exit 0
  fi
  sleep 1
done
echo "Preview startup failed. In a fresh Codespace, check the creation/container logs. In an older Codespace, check ~/.laundrypro-preview-server.log." >&2
exit 1
