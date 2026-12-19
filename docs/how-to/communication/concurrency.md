# Run calls in parallel and bound the wait

Start each call with `callFuture()` before awaiting results. For independent shipping quotes:

```php
$shipping = $ctx->serviceClient('Shipping');
$quotes = [
    'express' => $shipping->request('quote', 1)->callFuture(),
    'standard' => $shipping->request('quote', 3)->callFuture(),
];
$prices = $ctx->all($quotes);
```

The [shipping example](../../../examples/concurrency/README.md) returns both named prices. Use
`allSettled()` instead if one failure should not hide the other results.

To enforce a deadline for one call, race the outstanding future against a durable timer **before** waiting:

```php
$call = $shipping->request('quote', 1)->callFuture();
if ($ctx->select(['quote' => $call, 'timeout' => $ctx->sleepFuture(2_000)]) === 'timeout') {
    throw new \Restate\TerminalError('Quote timed out', 504);
}
$price = $call->awaitResult();
```

A timeout ends only the wait. To [cancel the operation](calls.md#cancel-a-scheduled-invocation)
you need an invocation ID. [Combinator results and failures](../../reference/futures.md#combinators).
