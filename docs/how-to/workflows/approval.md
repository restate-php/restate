# Collect an approval or receive a webhook

## Resolve a decision by workflow key

Use the [Review workflow](../../../examples/external-events/index.php) when a caller knows the document key.
Wait on `$ctx->promise('decision')->value()` in `run`. Expose a shared `decide` handler that
validates the decision and resolves that same promise. Authorise the caller before accepting a decision.
Submit with `/send`, then [call `decide` and attach](../../../examples/external-events/README.md).
Use a new key for a second review: the decision can only be resolved once.

## Accept a callback by token

For a provider that echoes an opaque ID, create an awakeable instead:

```php
$callback = $ctx->awakeable();
$id = $callback->id();
$ctx->run('submit review', fn () => $provider->submit($document, $id));
$decision = $callback->value();
```

In a separate webhook controller, use the [ingress client](../communication/ingress.md) as
`$client`. Follow the provider's verification protocol before resolving the ID. For example,
suppose the provider signs the raw JSON body with a hex HMAC-SHA256 in `X-Signature` and
you've loaded its non-empty shared secret into `$secret`:

```php
$body = (string) file_get_contents('php://input');
if (!hash_equals(hash_hmac('sha256', $body, $secret), $_SERVER['HTTP_X_SIGNATURE'] ?? '')) {
    http_response_code(401);
    return;
}
$event = json_decode($body, true);
if (!is_string($event['id'] ?? null) || $event['id'] === '' || !is_bool($event['approved'] ?? null)) {
    http_response_code(400);
    return;
}
$client->resolveAwakeable($event['id'], $event['approved']);
http_response_code(204);
```

Confirm that the waiting invocation completes with the submitted decision. For a deadline, use
[an awakeable future](../../develop/external-events.md#awakeables). [Choosing the right primitive](../../explanation/external-events.md).
