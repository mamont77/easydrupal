#!/usr/bin/env bash
#
# Deploy makedrupaleasy.com on the production server.
#
# Usage (from anywhere, as root or as the site user):
#   /home/deasy/scripts/deploy.sh
#
# Pulls the current branch, installs Composer packages without dev
# dependencies, runs database updates and rebuilds caches. When started as
# root, it re-runs itself as the site user, so no file ends up owned by root.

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

log "git pull ($(git rev-parse --short HEAD))"
git pull --ff-only
log "now at $(git log -1 --oneline)"

log "composer install --no-dev"
"${COMPOSER_BIN}" install --no-dev --optimize-autoloader --no-interaction --no-progress

log "database updates"
drush updatedb -y

log "cache rebuild"
drush cache:rebuild

log "done"
