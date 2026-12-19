# Checkout in plain PHP

[Tutorial](../../docs/tutorials/checkout.md) · [Handle payment failures](../../docs/how-to/services/side-effects.md) · [Workflow reference](../../docs/reference/contexts.md)

Follow [native setup](../README.md#run-a-native-example) using `just example checkout/index.php`.
Register the endpoint, then:

```bash
curl localhost:8080/Checkout/order-1/run --json '{"product":"book","quantity":2}'
curl -X POST localhost:8080/Inventory/book/reserved
```

Expect `{"status":"paid","receipt":"receipt-order-1"}` and `2`. Order IDs beginning with `decline-`
trigger a simulated card decline and release the reservation. Use fresh keys for new orders.
Repeating `/run` returns 409. Use [attach to retrieve the original receipt](../../docs/tutorials/checkout.md#try-the-same-order-again).

[index.php](index.php) serves the four [handlers and input DTO](services.php). The gateway and
confirmation are stubs. `just test examples` verifies success, repeat submission and compensation.
Stop both servers and discard the temporary server directory after the exercise.
