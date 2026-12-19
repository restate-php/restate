#!/usr/bin/env bash
set -euo pipefail
cd examples/symfony
export COMPOSE_PROJECT_NAME=restate-symfony-test
export WEB_PORT=18000 INGRESS_PORT=18080 ADMIN_PORT=19070
export COMPOSE_FILE=compose.yaml
if [[ $1 == local ]]; then
    COMPOSE_FILE+=:compose.local.yaml
fi
COMPOSE_FILE+=:../../tests/Symfony/compose.test.yaml

cleanup() {
    if [[ $? != 0 ]]; then docker compose logs --no-color || true; fi
    docker compose down -v --remove-orphans
}
trap cleanup EXIT

http() { curl -fsS --max-time 10 "$@"; }
wait_for() {
    local deadline=$((SECONDS + 60))
    until "$@"; do
        if (( SECONDS >= deadline )); then echo "Timed out: $*" >&2; return 1; fi
        sleep 0.5
    done
}
worker_http() { docker compose exec -T web curl -fsS --max-time 5 "$@"; }
check_services() {
    local worker=$1 host=$2 expected=$3 names
    names=$(awk -v worker="$worker" '$1 == worker { print $2 }' <<<"$placement" | sort -u | paste -sd, -)
    [[ $names == "$expected" ]]
    worker_http -H 'Accept: application/vnd.restate.endpointmanifest.v5+json' "http://$host:9080/discover" |
        jq -e --arg names "$names" '([.services[].name] | sort | join(",")) == $names'
}
registered() {
    http "$admin/services" | jq -e '[.services[].name] | contains(["Checkout","Inventory","Notifications","Payments"])' >/dev/null
}
web=127.0.0.1:$WEB_PORT
admin=127.0.0.1:$ADMIN_PORT
paid() {
    http "$web/checkout/$1" | jq -e --arg id "$1" '.status == "paid" and .receipt == ("receipt-" + $id)'
}
invocation_exists() {
    local sql="SELECT id FROM sys_invocation WHERE $1"
    http "$admin/query" --json "$(jq -nc --arg query "$sql" '{query:$query}')" | jq -e '.rows | length == 1' >/dev/null
}

timeout 600 docker compose up --build -d
wait_for registered
placement=$(docker compose exec -T web php bin/console debug:restate --no-ansi)
echo "$placement"
check_services default worker Checkout,Inventory,Notifications
check_services payments payments Payments
[[ $(curl -sS --max-time 5 -o /dev/null -w '%{http_code}' "$web/discover") == 404 ]]
http "$web/checkout" --json '{"orderId":"order-1","product":"book","quantity":2}' | jq -e '.orderId == "order-1"'
wait_for paid order-1
[[ $(http "$web/reserved/book") == 2 ]]

docker compose stop payments
accepted=$(http "$web/checkout" --json '{"orderId":"order-2","product":"book","quantity":1}')
parent=$(jq -er 'select(.orderId == "order-2") | .invocationId' <<<"$accepted")
wait_for invocation_exists "invoked_by_id = '$parent' AND target_service_name = 'Payments' AND status = 'backing-off'"
http "$web/checkout/order-2" | jq -e '.status == "pending"'
[[ $(http "$web/reserved/book") == 3 ]]
docker compose start payments
wait_for paid order-2
wait_for invocation_exists "id = '$parent' AND status = 'completed'"
[[ $(http "$web/reserved/book") == 3 ]]

# A separate test-only listener with exactly one worker thread.
wait_for worker_http http://probe:9080/health
http "$admin/deployments" --json '{"uri":"http://probe:9080","use_http_11":true}'
probe=127.0.0.1:$INGRESS_PORT/LifecycleProbe/check
http "$probe" --json '"first"' | jq -e '. == "ok"'
http "$probe" --json '"sleep"' | jq -e '. == "ok"'
[[ $(curl -sS --max-time 10 -o /dev/null -w '%{http_code}' "$probe" --json '"fail"') == 422 ]]
http "$probe" --json '"last"' | jq -e '. == "ok"'
docker compose exec -T probe cat /tmp/attempts.jsonl | jq -se '
    [.[] | select(.event == "attempt")] as $attempts |
    ([.[] | select(.event == "step")] | length == 1) and
    ([$attempts[] | select(.mode == "sleep")] | length >= 2) and
    ($attempts | all(.clean and .frankenphp)) and
    ($attempts | map(.worker) | unique | length == 1) and
    ($attempts | map(.handler) | unique | length == ($attempts | length))'
