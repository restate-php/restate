# 5. Build an order checkout

You'll connect a workflow to an inventory object and a payment service. A successful order should
reserve stock once. A declined one should leave the stock unchanged.

Use the [native setup](../../examples/README.md#run-a-native-example) with
`just example checkout/index.php` and register the endpoint. Use a fresh server, with the earlier
Compose stack stopped. Open [services.php](../../examples/checkout/services.php) next to your terminal.

## Follow an order

```bash
curl localhost:8080/Checkout/order-1/run --json '{"product":"book","quantity":2}'
curl -X POST localhost:8080/Inventory/book/reserved
```

Expect `{"status":"paid","receipt":"receipt-order-1"}` and `2`. Open `Checkout/order-1` in the
[UI](http://localhost:9070). Match the calls to `Inventory` and `Payments` to the two `call()`s in
`Checkout::run()`. Which operation doesn't make the buyer wait? Look for `Notifications/confirm`.

## Try the same order again

Imagine the buyer lost the response. Try a second synchronous call, then a background submission:

```bash
curl -i localhost:8080/Checkout/order-1/run --json '{"product":"book","quantity":2}'
curl localhost:8080/Checkout/order-1/run/send --json '{"product":"book","quantity":2}'
curl localhost:8080/restate/workflow/Checkout/order-1/attach
curl -X POST localhost:8080/Inventory/book/reserved
```

The second call returns HTTP 409: this workflow already ran. The send reports `PreviouslyAccepted`.
Attaching retrieves the original receipt. The count is still `2`, because neither request started
another checkout. Use a new order ID for a new purchase.

## Compensate a failed payment

The fake gateway declines order IDs beginning with `decline-`. In `Checkout::run()`, find the
`catch (TerminalError …)` block. It calls `release` before propagating the decline.

```bash
curl -i localhost:8080/Checkout/decline-2/run --json '{"product":"book","quantity":1}'
curl -X POST localhost:8080/Inventory/book/reserved
```

Look for HTTP 402 and `2`. In the journal, find `reserve`, the rejected `charge`, and `release`.
The original order is still reserved. This is a new operation that compensates the first one.

## Add a rule

Stop PHP with Ctrl-C. At the top of `Checkout::run()`, above the first call, add:

```php
if ($order->quantity > 5) {
    throw new TerminalError('At most five per order', 400);
}
```

After both orders have finished, restart `just example checkout/index.php` on the same local port.
The handler signature is unchanged. Use a fresh order ID:

```bash
curl -i localhost:8080/Checkout/order-3/run --json '{"product":"book","quantity":6}'
curl -X POST localhost:8080/Inventory/book/reserved
```

Expect HTTP 400 and `2`. This time no reservation needed releasing. Remove the added rule and
stop both processes. [Payment retry guide](../how-to/services/side-effects.md) · [Next: test a service](testing-services.md).
