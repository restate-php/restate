# 1. Build your first PHP handler

In about ten minutes you'll add a handler and call it through Restate. You'll need Git, Docker with
Compose v2, curl 7.82+ and a terminal on Linux, macOS or WSL 2. Leave ports 8080 and 9070 free.
The [project](../../examples/quickstart/README.md) provides PHP and the extension.

## Start the project

```bash
git clone https://github.com/restate-php/restate.git
cd restate/examples/quickstart
docker compose up --build -d
docker compose ps --all
```

Wait for `restate` and `greeter` to be healthy and `register` to exit with code 0. Check the registration:

```bash
docker compose logs register
```

Find `Greeter`, `Counter` and `Signup` in the response. The registration container gave Restate the
address of the [PHP endpoint](../../examples/quickstart/serve.php). Restate discovered its handlers.

## Make a call

```bash
curl localhost:8080/Greeter/greet --json '{"name": "Sarah"}'
```

After about five seconds you should see:

```json
{"message":"You said hi to Sarah!"}
```

Open [Greeter.php](../../examples/quickstart/src/Greeter.php). Find `greet` and match its `Greeting`
parameter and `GreetingResponse` return type to the two JSON objects above. The request went to
Restate's ingress on port 8080. Restate called PHP for you.

## Add your own handler

Inside `Greeter`, just before the class's closing brace, add:

```php
#[Restate\Handler]
public function preview(Context $ctx, Greeting $greeting): GreetingResponse
{
    return new GreetingResponse("Hello, {$greeting->name}!");
}
```

Build the edited image and let `register` refresh the local deployment:

```bash
docker compose up --build -d
docker compose ps --all
```

Once `register` has exited successfully, open **Services → Greeter** in the [UI](http://localhost:9070).
You should now see both handlers. Call the new one:

```bash
curl localhost:8080/Greeter/preview --json '{"name":"Sam"}'
```

You should get `{"message":"Hello, Sam!"}` immediately. You've added a handler without adding a route.
The project replaces its registration in place for local development; [production deployments](../how-to/deployment/upgrade.md) use distinct addresses.

Keep the stack running for [lesson 2](durable-execution.md). If stopping here, remove the `preview`
method and run `docker compose down -v` to discard this exercise's state.
