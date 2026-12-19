# Choose an example

## Tutorial projects

| Project | Entry point | Learn by doing |
| --- | --- | --- |
| [Quickstart](quickstart/README.md) | Docker Compose, no local PHP | [Build a handler](../docs/tutorials/first-service.md), [recover a greeting](../docs/tutorials/durable-execution.md), [change state](../docs/tutorials/stateful-counter.md), [verify an email](../docs/tutorials/signup-workflow.md) |
| [Checkout](checkout/README.md) | Native PHP in this checkout | [Charge an order and compensate a decline](../docs/tutorials/checkout.md) |
| [Testing](testing/README.md) | PHPUnit in this checkout | [Write an integration test](../docs/tutorials/testing-services.md) |
| [Symfony](symfony/README.md) | Docker Compose, source preview | [Interrupt a payments worker](../docs/tutorials/symfony-checkout.md) |

## Task examples

| Example | Related guide |
| --- | --- |
| [Standalone ingress client](ingress-client/README.md) | [Call the quickstart from PHP](../docs/how-to/communication/ingress.md) |
| [Review workflow](external-events/README.md) | [Collect an approval or a webhook](../docs/how-to/workflows/approval.md) |
| [Shipping quotes](concurrency/README.md) | [Run calls in parallel](../docs/how-to/communication/concurrency.md) |
| [Symfony Serializer and Valinor](serialization/README.md) | [Map DTOs and publish schemas](../docs/how-to/serialization/payloads.md) |
| [PHP-FPM, FrankenPHP and PSR-15](serving/README.md) | [Choose a server](../docs/serving.md#entrypoint-decision-table) |
| [Builder](greeter.php) and [attributes](attribute-greeter.php) | [Define `Hello/greet`](../docs/how-to/services/define.md) |

**Contracts:** `Hello/greet` takes `"Mary"` and returns `"Hello Mary"`. `Greeter/greet` takes
`{"name":"Mary"}` and returns `{"message":"You said hi to Mary!"}`. `Signup/{key}/click` takes a token
string. Both checkout projects use `Checkout/{orderId}/run` with `{"product":"book","quantity":2}`
and `Payments/charge` with a string order ID. [Ingress reference](../docs/ingress-client.md).

## Run a native example

Use the [development shell](../CONTRIBUTING.md) on Linux or macOS with Git, curl 7.82+ and free
ports 8080, 9070 and 9080. Run `composer install` from the repository root. Start a fresh Restate
server for each example, in its own temporary directory:

```bash
data=$(mktemp -d)
(cd "$data" && restate-server)
```

In another dev shell at the repository root, run the example's `just example` command, e.g.:

```bash
just example greeter.php
```

In a third terminal register the running endpoint once. Confirm its service names in the response:

```bash
curl -fsS localhost:9070/deployments --json '{"uri":"http://127.0.0.1:9080","use_http_11":true}'
```

For `greeter.php` or `attribute-greeter.php`, check the response:

```bash
curl localhost:8080/Hello/greet --json '"Mary"'   # "Hello Mary"
```

For other examples use the calls in their README. Stop both servers with Ctrl-C and remove the temporary data
directory when done. `just test examples` runs the native examples with isolated servers and automatic cleanup.

## Snippets

The [Slim and Mezzio route snippets](../docs/how-to/deployment/psr-15.md) require the host framework.
The [PSR-15 endpoint](psr-endpoint-handler.php) itself is runnable.
