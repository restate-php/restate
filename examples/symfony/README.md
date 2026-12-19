# Checkout with Symfony

[Tutorial](../../docs/tutorials/symfony-checkout.md) · [Host services](../../docs/symfony.md) · [Worker settings](../../docs/reference/symfony-configuration.md)

**Preview on main.** Use Docker with Buildx and Compose v2, curl 7.82+ and ports 8000, 8080 and 9070.
Build the local packages from the repository root in the [dev shell](../../CONTRIBUTING.md):

```bash
just test symfony-images
cd examples/symfony
export COMPOSE_FILE=compose.yaml:compose.local.yaml
docker compose up --build -d
docker compose ps --all
```

When `register` exits with code 0:

```bash
docker compose exec web php bin/console debug:restate
curl localhost:8000/checkout --json '{"orderId":"order-1","product":"book","quantity":2}'
curl localhost:8000/checkout/order-1
```

Repeat the GET until it shows `paid` and `receipt-order-1`. Use fresh order IDs. `docker compose down -v`
removes the stack and state. The default [compose.yaml](compose.yaml) alone needs a published bundle.

## Files and tests

The [controller](src/Controller/CheckoutController.php) submits through ingress.
[Worker placement](config/packages/restate.yaml) assigns [Payments](src/Restate/Payments.php) to
`payments`; the other [services](src/Restate) run on `default`. Both use [bin/restate.php](bin/restate.php).
[Gateway](src/Gateway.php) simulates one transient failure per order with a temporary file.

From the repository root, `just test symfony-example local` checks the outage and worker lifecycle.
`just test symfony '8.*'` installs the local packages in isolation and runs [CheckoutTest](tests/CheckoutTest.php).
The web kernel and handlers run in different processes: use environment variables, process-visible
fakes or `config/services_test.yaml` with `APP_ENV=test` in the worker. Use fresh keys per test.
