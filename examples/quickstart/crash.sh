#!/bin/sh
# Print only the invocation ID on stdout so the lesson can reuse it for attach.
set -eu
response=$(curl -fsS --max-time 10 localhost:8080/Greeter/greet/send --json '{"name":"Mary"}')
id=$(printf '%s\n' "$response" | sed -n 's/.*"invocationId" *: *"\(inv_[[:alnum:]_-]*\)".*/\1/p')
if [ -z "$id" ]; then
    echo "Expected an invocation ID, got: $response" >&2
    exit 1
fi

i=0
while [ "$i" -lt 30 ]; do
    i=$((i + 1))
    lines=$(docker compose logs --no-color greeter | grep -F "$id" || true)
    case "$lines" in
        *"Reminder sent"*) break ;;
        *"Notification sent"*)
            docker compose kill greeter >&2
            echo "$id"
            exit 0
            ;;
    esac
    sleep 0.2
done
echo "Missed the checkpoint for $id. Check 'docker compose logs greeter' and retry." >&2
exit 1
