#!/usr/bin/env bash
#
# Deploy makedrupaleasy.com on the production server.
#
# Usage (from anywhere, as root or as the site user):
#   /home/deasy/scripts/deploy.sh
#
# Pulls the current branch, installs Composer packages without dev
# dependencies and runs "drush deploy": database updates, configuration
# import from config/, deploy hooks and cache rebuilds. When started as root,
# it re-runs itself as the site user, so no file ends up owned by root.
#
# It stops before pulling if the active configuration already differs from
# config/ (for example after a change in the admin UI), because the import
# would overwrite that change. Export it and commit it first, or set
# ALLOW_CONFIG_OVERWRITE=1 to discard it on purpose.

set -euo pipefail

SITE_USER="deasy"
APP_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
COMPOSER_BIN="$(command -v composer || echo /usr/local/bin/composer)"

if [ "$(id -un)" != "${SITE_USER}" ]; then
  if [ "$(id -u)" -ne 0 ]; then
    echo "Run this script as root or as ${SITE_USER}." >&2
    exit 1
  fi
  # Start from the app root: root's working directory (/root) is not readable
  # by the site user.
  cd "${APP_ROOT}"
  exec runuser -u "${SITE_USER}" -- env HOME="/home/${SITE_USER}" \
    ALLOW_CONFIG_OVERWRITE="${ALLOW_CONFIG_OVERWRITE:-0}" \
    "${APP_ROOT}/scripts/deploy.sh" "$@"
fi

cd "${APP_ROOT}"
drush() { "${APP_ROOT}/vendor/bin/drush" "$@"; }
log() { echo "[$(date '+%F %T')] $*"; }

if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
  echo "Tracked files have local changes; commit or revert them first:" >&2
  git status --short --untracked-files=no >&2
  exit 1
fi

changed_config="$(drush config:status --format=list 2>/dev/null)"
if [ -n "${changed_config}" ] && [ "${ALLOW_CONFIG_OVERWRITE:-0}" != "1" ]; then
  echo "The active configuration differs from config/; the import would overwrite it:" >&2
  echo "${changed_config}" >&2
  echo "Export and commit it first, or rerun with ALLOW_CONFIG_OVERWRITE=1." >&2
  exit 1
fi

log "git pull ($(git rev-parse --short HEAD))"
git pull --ff-only
log "now at $(git log -1 --oneline)"

log "composer install --no-dev"
"${COMPOSER_BIN}" install --no-dev --optimize-autoloader --no-interaction --no-progress

log "drush deploy (database updates, config import, deploy hooks, cache rebuild)"
drush deploy -y

log "done"
