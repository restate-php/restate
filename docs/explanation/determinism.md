# Why replay requires deterministic handlers

Because the handler re-runs from the top on every attempt, the code outside `$ctx->run()` must take the **same path** each time: the same context actions, in the same order, with the same arguments. The SDK can reproduce some values from a seed. Others need a journal entry.

| Instead of | Use | Why |
| --- | --- | --- |
| `time()`, `microtime()`, `new DateTimeImmutable()` | `$ctx->now()` | Records the time (epoch milliseconds) as a durable step, so replay sees the same value |
| `random_int()`, `mt_rand()`, `random_bytes()` | `$ctx->randInt($min, $max)`, `$ctx->randBytes($length)` | Seeded from the invocation id: the same values on every attempt, with no journal entry |
| `uniqid()`, a UUID library | `$ctx->uuid()` | A version 4 UUID from the same seed |
| An HTTP request, a database query, reading a file | `$ctx->run('name', fn () => …)` | The result is recorded once and replayed after |

Seeded values are predictable. For a secret such as [Signup's verification token](../../examples/quickstart/src/Signup.php),
generate random bytes **inside** a durable step and return a JSON-safe string such as `bin2hex(random_bytes(16))`.
Replay then uses the token already sent to the user.

```php
<?php

use Restate\Context;
use Restate\Target;

// Inside a handler that takes Context $ctx.

// Wrong: on a retry the handler may take the other branch.
if (random_int(0, 1) === 1) {
    $ctx->send(Target::service('Audit', 'sample'), 'checkout');
}

// Right: the same value on every attempt.
if ($ctx->randInt(0, 1) === 1) {
    $ctx->send(Target::service('Audit', 'sample'), 'checkout');
}
```

If replay issues an action that does not match what the journal recorded at that position (another kind of action, or different arguments), the attempt fails with a **journal mismatch** (Restate error [RT0016](https://docs.restate.dev/references/errors#rt0016)). Retrying does not help, because the code takes the same wrong path every time. The usual causes are non-deterministic code and code changed behind a deployment that still has invocations in flight (see [Deployments and versioning](deployment-versioning.md)). The endpoint's logger receives the full description of the mismatch at debug level ([Logs from the extension](../develop/logging-and-hooks.md#logs-from-the-extension)).

The callback of a `$ctx->run()` runs **at least once**: if the attempt dies after the callback ran but before Restate recorded its result, the next attempt runs it again. Make side effects idempotent where you can, for example by passing an idempotency key to the API you call ([Durable steps](../develop/durable-steps.md)).
