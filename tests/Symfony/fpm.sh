#!/usr/bin/env bash
# From the installed standalone application, exercise the same script and cache behind nginx.
set -euo pipefail
id=$(docker run -d -p 127.0.0.1::8080 -v "$PWD:/app:ro" \
    -e APP_ENV=prod -e RESTATE_WORKER=payments -e RESTATE_PHP_FPM_SCRIPT=/app/bin/restate.php \
    "$RESTATE_PHP_TEST_FPM_IMAGE")
trap 'docker logs "$id"; docker rm -f "$id"' EXIT
url=http://$(docker port "$id" 8080/tcp)
curl -fsS --retry 10 --retry-all-errors --retry-delay 1 --max-time 5 \
    -H 'Accept: application/vnd.restate.endpointmanifest.v5+json' "$url/discover" |
    jq -e '[.services[].name] == ["Payments"]'
