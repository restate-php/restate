# 2. Make a greeting survive a crash

Continue in `examples/quickstart` with [lesson 1](first-service.md) running. You'll put a timer in your
own handler, then interrupt the [finished version](../../examples/quickstart/src/Greeter.php).

## Put a step and timer in `preview`

Replace the body of `preview` with:

```php
$id = $ctx->uuid();
$ctx->run('notify', fn () => $this->notifications->send($id, $greeting->name));
$ctx->sleep(1_000);
return new GreetingResponse("Hello, {$greeting->name}!");
```

```bash
docker compose up --build -d
docker compose ps --all
```

After registration exits with code 0, repeat the call:

```bash
curl localhost:8080/Greeter/preview --json '{"name":"Sam"}'
docker compose logs greeter
```

The same response now takes about a second. Find the invocation in the [UI](http://localhost:9070).
Its journal shows `notify` and a sleep. In the logs, look for `Invocation suspended` and
`Replaying invocation` under the same invocation ID. PHP returned between attempts.
`uuid()` draws from a repeatable sequence; there is no separate UUID entry.

## Watch a step fail

`greet` also sends a reminder. The [provider stub](../../examples/quickstart/src/Notifications.php)
fails Alice's first reminder for each greeting.

```bash
curl localhost:8080/Greeter/greet --json '{"name": "Alice"}'
docker compose logs greeter | grep SIMULATED
```

The call returns `{"message":"You said hi to Alice!"}` despite a `Failed to send reminder` warning.
Match its ID to the `Notification sent` and `Reminder sent` lines. Each appears once for that invocation.

## Stop PHP between the steps

Run this in a POSIX shell. [crash.sh](../../examples/quickstart/crash.sh) submits Mary with `/send`,
waits for her notification checkpoint, then runs `docker compose kill greeter`. It prints the invocation ID.

```bash
id=$(sh crash.sh)
echo "$id"
```

Once the five-second timer expires, inspect the invocation. Repeat until you see `backing-off`:

```bash
docker compose exec restate restate invocations describe "$id"
```

Look for the completed notification and sleep. PHP is down, but the journal is still there.
Restart PHP and attach to **that ID**:

```bash
docker compose start greeter
curl "localhost:8080/restate/invocation/$id/attach"
docker compose logs greeter | grep "$id"
```

You should get `{"message":"You said hi to Mary!"}` and see one notification and one reminder with
the same greeting ID. A crash *inside* the callback can repeat the effect before the result is
recorded. [Why steps need idempotency](../explanation/determinism.md) explains the distinction.

Continue to [lesson 3](stateful-counter.md), or remove `preview` and run `docker compose down -v`.
