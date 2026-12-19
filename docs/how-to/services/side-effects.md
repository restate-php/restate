# Make an external operation durable

Inside a handler, put each external call that must survive retries in a named step.
Return a serializable result. Do not call context methods from the callback.

## Avoid duplicate charges

1. Pick a stable business ID for one logical payment. The [checkout workflow](../../../examples/checkout/services.php) uses its order key.
2. Pass the ID to the provider as its idempotency key. A crash between a charge and recording the
   result can repeat the callback. A Restate call key alone cannot deduplicate a payment at the provider.
3. Configure the retry policy on the step. For a gateway with `charge($orderId, idempotencyKey: …)`:

```php
$receipt = $ctx->run(
    'charge',
    fn () => $gateway->charge($orderId, idempotencyKey: $orderId),
    \Restate\RunRetryPolicy::exponential(maxAttempts: 5, onMaxAttempts: \Restate\OnMaxAttempts::Pause),
);
```

Use `Pause` for an ambiguous outcome that needs reconciliation. Verify the provider's state before resuming.
[Step policy defaults](../../develop/durable-steps.md#retry-policies) differ from
[invocation policy defaults](../../reference/service-configuration.md#invocationretrypolicy).

## Handle a decline

For a definite decline, throw `new \Restate\TerminalError('Card declined', 402)` in the payment
handler. Catch `TerminalError` around the workflow's call, compensate the earlier reservation
with a durable `release` call and rethrow. Leave transient errors retryable. Avoid catching
`Throwable` around context calls because suspension also unwinds the stack.

Verify with the [declined order exercise](../../tutorials/checkout.md#compensate-a-failed-payment):
the reservation count before and after the failed order must match.
