# 4. Complete a signup from a second request

In the running [quickstart](../../examples/quickstart/README.md), you'll act as both the signup form
and the person opening a verification link. Use a fresh workflow key `mary` in `examples/quickstart`.

```bash
curl localhost:8080/Signup/mary/run/send --json '"mary@example.com"'
docker compose logs -f greeter
```

The send returns an invocation ID. When `Verification secret for mary@example.com` appears,
copy the 32 hex characters after the colon and press Ctrl-C to leave the logs. The log is a local
stand-in for a mailbox. A real application would deliver the token privately.

Open **Invocations** in the [UI](http://localhost:9070). Find the suspended `Signup/mary/run`.
In [Signup.php](../../examples/quickstart/src/Signup.php) find the `email-link` promise.
Try an invalid link:

```bash
curl -i localhost:8080/Signup/mary/click --json '"wrong"'
```

The click fails with HTTP 400. The original invocation is still waiting. Paste your token when prompted:

```bash
read -r token
curl localhost:8080/Signup/mary/click --json "\"$token\""
curl localhost:8080/restate/workflow/Signup/mary/attach
```

The click returns no body. Attach returns `"Welcome, mary@example.com!"`. The shared handler resolved
the promise and the original workflow finished. Submit again with the same key and compare invocation IDs:

```bash
curl localhost:8080/Signup/mary/run/send --json '"mary@example.com"'
```

You get `PreviouslyAccepted` and the same invocation ID. [How external events work](../explanation/external-events.md).
Remove the methods you added in lessons 1–3, then discard the exercise state:

```bash
docker compose down -v
```

Next: [build an order checkout](checkout.md).
