#!/usr/bin/env bash
# Starts a separate copy of the production stack with throwaway secrets, checks the
# containers, runs the browser tests against it and removes it again.
#
#   scripts/test-stack.sh            build the images and test them
#   SKIP_BUILD=1 scripts/test-stack.sh   use the images of the last run
#   EXTRA_COMPOSE_FILE=file          one more Compose file, for example for a build proxy
set -euo pipefail
cd "$(dirname "$0")/.."

PORT=${E2E_PORT:-18080}
ENV_FILE=$(mktemp)
COMPOSE=(docker compose -p nexora-test --env-file "$ENV_FILE" -f docker-compose.prod.yml)
[ -z "${EXTRA_COMPOSE_FILE:-}" ] || COMPOSE+=(-f "$EXTRA_COMPOSE_FILE")

step() { printf '\n== %s\n' "$*"; }
fail() { echo "FAILED: $*" >&2; exit 1; }
finish() {
  local status=$?
  [ "$status" = 0 ] || "${COMPOSE[@]}" logs --tail 40 || true
  "${COMPOSE[@]}" down -v --remove-orphans >/dev/null 2>&1 || true
  rm -f "$ENV_FILE" "${BACKUP:-}"
  exit "$status"
}
trap finish EXIT

step "Compose refuses to start without secrets"
if env -u APP_KEY -u DB_PASSWORD -u REDIS_PASSWORD -u RABBITMQ_PASSWORD \
  docker compose --env-file /dev/null -f docker-compose.prod.yml config -q 2>/dev/null; then
  fail "a stack without secrets was accepted"
fi

cat > "$ENV_FILE" <<EOF
APP_URL=http://localhost:$PORT
APP_KEY=base64:$(openssl rand -base64 32)
DB_PASSWORD=$(openssl rand -hex 32)
REDIS_PASSWORD=$(openssl rand -hex 32)
RABBITMQ_PASSWORD=$(openssl rand -hex 32)
HTTP_BIND=127.0.0.1:$PORT
NEXORA_VERSION=test
EOF

if [ -z "${SKIP_BUILD:-}" ]; then
  step "Build"
  "${COMPOSE[@]}" build
fi

step "Start"
"${COMPOSE[@]}" up -d --no-build --wait --wait-timeout 180 web worker scheduler

step "Containers"
for service in app worker scheduler; do
  id=$("${COMPOSE[@]}" ps -q "$service")
  [ "$(docker inspect -f '{{.HostConfig.CapDrop}}' "$id")" = "[ALL]" ] || fail "$service keeps capabilities"
  [ "$(docker exec "$id" id -u)" != 0 ] || fail "$service runs as root"
  [ "$(docker exec "$id" php -r 'echo ini_get("display_errors");')" != 1 ] || fail "$service displays errors"
done
published=$("${COMPOSE[@]}" ps -q | xargs docker inspect -f '{{range $port, $to := .HostConfig.PortBindings}}{{(index $to 0).HostIp}}:{{(index $to 0).HostPort}} {{end}}' | xargs)
[ "$published" = "127.0.0.1:$PORT" ] || fail "published ports: $published"
"${COMPOSE[@]}" exec -T app php artisan about --json | grep -q '"debug_mode":false' || fail "debug mode is on"
"${COMPOSE[@]}" exec -T app php artisan migrate:status --pending 2>&1 | grep -qi 'no pending' || fail "migrations are pending"

step "Browser tests"
export E2E_BASE_URL="http://localhost:$PORT"
npx playwright test "$@"

step "A backup can be restored"
BACKUP=$(mktemp)
rows() { "${COMPOSE[@]}" exec -T postgres psql -U nexora -tAc 'select (select count(*) from users), (select count(*) from audit_logs), (select count(*) from analytics_reports)'; }
before=$(rows)
[ "${before%%|*}" -gt 0 ] || fail "there is nothing to back up"
"${COMPOSE[@]}" exec -T postgres pg_dump -U nexora -Fc nexora > "$BACKUP"
"${COMPOSE[@]}" exec -T postgres pg_restore -U nexora -d nexora --clean --if-exists --single-transaction < "$BACKUP"
[ "$(rows)" = "$before" ] || fail "rows before the backup: $before, after the restore: $(rows)"

step "The worker survives a restart of its services"
"${COMPOSE[@]}" restart postgres redis rabbitmq
"${COMPOSE[@]}" up -d --no-build --wait --wait-timeout 180 web worker scheduler
npx playwright test analytics -g "Excel"

step "All checks passed"
