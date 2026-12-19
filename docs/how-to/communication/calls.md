# Call, send or schedule from a handler

Use the supplied context inside a handler. Choose by what the caller needs next:

```php
// Wait for the reservation before charging.
$ctx->objectClient('Inventory', $product)->request('reserve', $quantity)->call();
$receipt = $ctx->serviceClient('Payments')->request('charge', $orderId)->call();

// Return without waiting for confirmation.
$ctx->serviceClient('Notifications')->request('confirm', $receipt)->send();
```

These are the calls in [Checkout](../../../examples/checkout/services.php). Inspect the invocation in
the UI to check the targets and keys. To schedule the confirmation instead, replace the final send with:

```php
$scheduled = $ctx->serviceClient('Notifications')->request('confirm', $receipt)->sendAfter(60_000);
$id = $scheduled->id();
```

## Cancel a scheduled invocation

Save the returned ID in durable state or pass it to the handler responsible for cancellation.
Before the scheduled work runs, call `$ctx->invocation($id)->cancel()` there. Cancellation cannot
undo effects that already happened. Check that the scheduled entry disappears and no
confirmation arrives. On Restate 1.8.1, attaching after cancellation of this scheduled send
can return 404. Waiting on an already running invocation that gets cancelled raises a terminal 409.
[Recurring job with stop](../services/recurring-work.md) · [Handle API](../../develop/communication.md#invocation-handles).
