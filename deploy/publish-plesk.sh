#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "$0")/.." && pwd)"
LOCAL_BOX_DIR="${LOCAL_BOX_DIR:-/home/tom/github/onitok-com/local-box}"
PLESK_HOST="${PLESK_HOST:-plesk}"
VHOST_ROOT="${VHOST_ROOT:-/var/www/vhosts/onitok.com}"
HTTPDOCS_DIR="${VHOST_ROOT}/get.onitok.com"
APP_LIB_DIR="${VHOST_ROOT}/onitok-get-app/lib"
PRIVATE_DIR="${VHOST_ROOT}/onitok-get-private"
RELEASES_DIR="${PRIVATE_DIR}/releases"
USER_OWNER="${USER_OWNER:-onitok.com_iph20yrpw5o:psacln}"
VHOST_OWNER="${VHOST_OWNER:-onitok.com_iph20yrpw5o:psaserv}"

RSYNC_OPTS=(-rlvz --no-owner --no-group --omit-dir-times --delete)

echo "=== 1. Building fresh onitok-infra .deb package ==="
bash "${LOCAL_BOX_DIR}/packaging/build-deb.sh"

echo "=== 2. Ensuring Plesk get.onitok.com directories exist ==="
ssh -o BatchMode=yes "${PLESK_HOST}" "mkdir -p ${APP_LIB_DIR} ${HTTPDOCS_DIR} ${RELEASES_DIR} && chown -R ${USER_OWNER} ${PRIVATE_DIR} && chmod 700 ${PRIVATE_DIR} ${RELEASES_DIR}"

echo "=== 3. Syncing .deb releases outside webroot -> ${RELEASES_DIR}/ ==="
rsync "${RSYNC_OPTS[@]}" "${LOCAL_BOX_DIR}/dist/" "${PLESK_HOST}:${RELEASES_DIR}/"

echo "=== 4. Syncing get portal libraries -> ${APP_LIB_DIR}/ ==="
rsync "${RSYNC_OPTS[@]}" "${ROOT_DIR}/app/lib/" "${PLESK_HOST}:${APP_LIB_DIR}/"

echo "=== 5. Syncing get public controllers -> ${HTTPDOCS_DIR}/ ==="
rsync "${RSYNC_OPTS[@]}" --exclude='.php-ini' --exclude='.php-version' --exclude='index.html' "${ROOT_DIR}/app/public/" "${PLESK_HOST}:${HTTPDOCS_DIR}/"

echo "=== 6. Removing placeholder index.html & enforcing Plesk ownership ==="
ssh -o BatchMode=yes "${PLESK_HOST}" "
  rm -f ${HTTPDOCS_DIR}/index.html
  chown ${VHOST_OWNER} ${HTTPDOCS_DIR}
  chmod 750 ${HTTPDOCS_DIR}
  chown -R ${USER_OWNER} ${VHOST_ROOT}/onitok-get-app ${RELEASES_DIR} ${HTTPDOCS_DIR}/index.php ${HTTPDOCS_DIR}/auth-callback.php ${HTTPDOCS_DIR}/api.php
  find ${VHOST_ROOT}/onitok-get-app ${HTTPDOCS_DIR} -type f ! -name '.php-*' -exec chmod 644 {} +
  find ${VHOST_ROOT}/onitok-get-app ${HTTPDOCS_DIR} -mindepth 1 -type d -exec chmod 755 {} +
  chmod 640 ${RELEASES_DIR}/*
  /opt/plesk/php/8.3/bin/php -l ${APP_LIB_DIR}/GetConfig.php
  /opt/plesk/php/8.3/bin/php -l ${APP_LIB_DIR}/GetAuth.php
  /opt/plesk/php/8.3/bin/php -l ${APP_LIB_DIR}/GetStore.php
  /opt/plesk/php/8.3/bin/php -l ${APP_LIB_DIR}/GetReleases.php
  /opt/plesk/php/8.3/bin/php -l ${APP_LIB_DIR}/GetRenderer.php
  /opt/plesk/php/8.3/bin/php -l ${HTTPDOCS_DIR}/index.php
  /opt/plesk/php/8.3/bin/php -l ${HTTPDOCS_DIR}/auth-callback.php
  /opt/plesk/php/8.3/bin/php -l ${HTTPDOCS_DIR}/api.php
"

echo "=== 7. Verifying live HTTPS https://get.onitok.com/ ==="
curl -4 --max-time 10 -sfI https://get.onitok.com/ | head -n 6
curl -4 --max-time 10 -sf https://get.onitok.com/api.php?op=healthz
echo ""
UNAUTH_DL="$(curl -4 --max-time 10 -so /dev/null -w '%{http_code}' 'https://get.onitok.com/api.php?op=download&file=onitok-infra_0.2.0_all.deb')"
test "${UNAUTH_DL}" = "401"
echo "unauth /api.php?op=download -> HTTP ${UNAUTH_DL}"
UNAUTH_REL="$(curl -4 --max-time 10 -so /dev/null -w '%{http_code}' 'https://get.onitok.com/api.php?op=releases')"
test "${UNAUTH_REL}" = "401"
echo "unauth /api.php?op=releases -> HTTP ${UNAUTH_REL}"
AUTH_LOC="$(curl -4 --max-time 10 -s -o /dev/null -D - 'https://get.onitok.com/api.php?op=auth/login' | awk '/^[Ll]ocation:/{print $2}' | tr -d '\r')"
echo "auth redirect -> ${AUTH_LOC}"
AUTH_CODE="$(curl -4 --max-time 10 -so /dev/null -w '%{http_code}' "${AUTH_LOC}")"
test "${AUTH_CODE}" = "200"
echo "personauth authorize -> HTTP ${AUTH_CODE}"
echo "=== Published https://get.onitok.com/ successfully ==="
