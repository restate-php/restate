# Docker quickstart

Start here for the [guided lessons](../../docs/tutorials/README.md):
[first handler](../../docs/tutorials/first-service.md) → [crash recovery](../../docs/tutorials/durable-execution.md)
→ [state](../../docs/tutorials/stateful-counter.md) → [signup](../../docs/tutorials/signup-workflow.md).

## Run

Use Docker Compose v2 and curl 7.82+ on Linux, macOS or WSL 2. Free ports 8080 and 9070.
From this directory:

```bash
docker compose up --build -d
docker compose ps --all
```

Wait for `restate` and `greeter` to be healthy and `register` to exit with code 0.
If registration fails, inspect `docker compose logs register`.

```bash
curl localhost:8080/Greeter/greet --json '{"name":"Sarah"}'
```

Expect `{"message":"You said hi to Sarah!"}` after five seconds. Inspect the journal in the
[UI](http://localhost:9070) and try the [PHP client](../ingress-client/README.md).

## Files and lifecycle

- [compose.yaml](compose.yaml) starts Restate and registers the [PHP endpoint](serve.php).
  [Dockerfile](Dockerfile) installs the released SDK and extension; [php.ini](php.ini) configures PHP.
- [Greeter](src/Greeter.php), [Counter](src/Counter.php) and [Signup](src/Signup.php) are the completed handlers.
  The provider and mailbox are simulations. [crash.sh](crash.sh) deliberately stops PHP during a greeting.
- After editing, `docker compose up --build -d` replaces the registration **for development only**.
  [Deploy production versions separately](../../docs/how-to/deployment/upgrade.md).
- `docker compose down -v` discards the stack and state. To run PHP locally instead, see
  [local PHP](../../docs/how-to/installation/local-php.md) and [registration](../../docs/serving.md#registering-the-deployment).

## Tests

With the stack stopped, in the repository [dev shell](../../CONTRIBUTING.md) run `just test quickstart local`
for [this checkout](compose.local.yaml) or `just test quickstart released` for PIE and Packagist.
See [handler contexts](../../docs/reference/contexts.md) and [replay](../../docs/explanation/journal-and-replay.md).
