# Checkout with Symfony and Restate

One Symfony application, three processes: `web` accepts orders through the ingress client, `worker` runs the Checkout Workflow, Inventory Virtual Object and Notifications Basic Service, and `payments` runs the Payments Basic Service. Both private listeners use FrankenPHP and the same warmed image. Restate keeps the journal and inventory state. The simulated gateway fails once per order using a temporary file; no database or credentials needed.

## Walkthrough

The default image installs published packages and the extension from Packagist and PIE. Before the bundle's first release, or to test a checkout, run `just test symfony-example local` from the repository root in the dev shell. It builds the local base image, uses `compose.local.yaml`, runs this walkthrough and checks the single-thread worker lifecycle.

To run the published version with Docker Compose and curl, in this directory:

```shell
docker compose up --build -d
docker compose logs register
docker compose exec web php bin/console debug:restate
```

Wait for `register` to exit successfully. It registers both healthy endpoints once. Open the [Restate UI](http://localhost:9070) to inspect the services and invocations.

```shell
curl localhost:8000/checkout --json '{"orderId":"order-1","product":"book","quantity":2}'
curl localhost:8000/checkout/order-1
curl localhost:8000/reserved/book
```

Submission returns HTTP 202 with the order and invocation IDs. Repeat the status GET until it shows `paid` and `receipt-order-1`. The reservation count is `2`. Now take just payments down:

```shell
docker compose stop payments
curl localhost:8000/checkout --json '{"orderId":"order-2","product":"book","quantity":1}'
curl localhost:8000/checkout/order-2
curl localhost:8000/reserved/book
```

The order stays `pending`. Wait for `Payments/charge` to retry in the UI. Inventory is still available and now shows `3`.

```shell
docker compose start payments
curl localhost:8000/checkout/order-2
curl localhost:8000/reserved/book
```

Repeat the GETs until the original order is paid. There was no resubmission: replay reuses the recorded reservation and the count stays `3`. Use fresh order IDs for further runs; `docker compose down -v` removes the stack and its state.

## Tests

With PHP, the [extension](../../docs/installation.md) and Docker or Podman, run `composer install` and `vendor/bin/phpunit --bootstrap vendor/autoload.php tests`. Set `RESTATE_PHP_TEST_RESTATE=process` to use a local `restate-server` instead. The [test](tests/CheckoutTest.php) serves `bin/restate.php` in two separate processes. Replacing a service in PHPUnit's kernel only changes the web application. Use process-visible fakes, environment variables or `config/services_test.yaml` with `APP_ENV=test` in the worker for handler tests. Use fresh workflow, object and idempotency keys per test.

See the [Symfony guide](../../docs/symfony.md) for configuration, production serving and draining old deployments.
