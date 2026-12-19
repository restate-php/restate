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

Have your webhook controller validate the provider's signature and extract the original ID. With
the [ingress client](../communication/ingress.md), call `$client->resolveAwakeable($id, true)` for
approval. Confirm that the waiting invocation completes in the UI. For a deadline, use
[an awakeable future](../../develop/external-events.md#awakeables). [Choosing the right primitive](../../explanation/external-events.md).
