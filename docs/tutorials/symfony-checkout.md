# 7. Keep checkout running during a payments outage

**Preview on main.** You'll run one Symfony application as a web process and two private workers.
Use Docker with Compose v2 and Buildx, curl 7.82+ and the [dev shell](../../CONTRIBUTING.md).
Free ports 8000, 8080 and 9070. Start with a fresh [Symfony project stack](../../examples/symfony/README.md).

## Find the workers

From the repository root:

```bash
just test symfony-images
cd examples/symfony
export COMPOSE_FILE=compose.yaml:compose.local.yaml
docker compose up --build -d
docker compose ps --all
```

Once `register` exits with code 0, inspect the service placement:

```bash
docker compose logs register
docker compose exec web php bin/console debug:restate
```

Compare the output with [restate.yaml](../../examples/symfony/config/packages/restate.yaml).
`Payments` has its own worker. `Checkout`, `Inventory` and `Notifications` share `default`.

## Buy two books

```bash
curl -i localhost:8000/checkout --json '{"orderId":"order-1","product":"book","quantity":2}'
curl localhost:8000/checkout/order-1
curl localhost:8000/reserved/book
```

Submission returns HTTP 202. Repeat the GETs until you see `paid`, `receipt-order-1` and `2`.
The [gateway](../../examples/symfony/src/Gateway.php) failed once. Find the retry in the
[Restate UI](http://localhost:9070).

## Interrupt a payment

```bash
docker compose stop payments
curl localhost:8000/checkout --json '{"orderId":"order-2","product":"book","quantity":1}'
```

Wait for `Payments/charge` to show `backing-off` in the UI. Now check:

```bash
curl localhost:8000/checkout/order-2
curl localhost:8000/reserved/book
```

Expect `pending` and `3`. The web application still answers and the other worker has reserved the book.

```bash
docker compose start payments
curl localhost:8000/checkout/order-2
curl localhost:8000/reserved/book
```

Repeat just the GETs until `receipt-order-2` appears. The count stays `3`: replay reused the
recorded reservation. You didn't resubmit the order.

```bash
docker compose down -v
unset COMPOSE_FILE
```

Next: [host services in your own Symfony application](../symfony.md) and
[test workers independently](../how-to/testing/multiple-endpoints.md).
