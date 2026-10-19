# shellcheck shell=bash
# Shared helpers for scripts/*. Source it: . "$(dirname "$0")/../lib.sh"
set -euo pipefail
DIRS_REPO="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="${DIRS_ENV:-$DIRS_REPO/scripts/dirs.env}"
if [ -f "$ENV_FILE" ]; then
  # shellcheck disable=SC1090
  set -a; . "$ENV_FILE"; set +a
else
  echo "No settings file: $ENV_FILE (copy scripts/dirs.env.example to scripts/dirs.env, or set DIRS_ENV=...)" >&2
  exit 1
fi
: "${SITE_URL:?}" "${WP_PATH:?}" "${DB_NAME:?}"
WP="sudo -u www-data HOME=/tmp wp --path=$WP_PATH"
# WP-CLI with a time limit (a loaded box can make it hang; fall back to mysql when it does)
# HOME=/tmp: www-data has no writable home on a rebuilt box (WP-CLI cache/config)
wpt() { timeout "${WP_TIMEOUT:-180}" sudo -u www-data HOME=/tmp wp --path="$WP_PATH" "$@"; }
log() { printf '[%s] %s\n' "$(date +%H:%M:%S)" "$*"; }
