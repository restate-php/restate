# Service and handler configuration

Restate reads per-service and per-handler settings from the endpoint during discovery: an invocation retry policy and invocation options. Set them on the service type attribute or `::new()`, and on `#[Handler]` or the handler method. A handler's setting wins over its service's.

```php
<?php

use Restate\Context;
use Restate\InvocationConfiguration;
use Restate\InvocationRetryPolicy;
use Restate\Service;

$greeter = Service::new(
    'Hello',
    invocationRetryPolicy: new InvocationRetryPolicy(initialIntervalMillis: 100, maxAttempts: 5),
    invocationConfiguration: new InvocationConfiguration(
        inactivityTimeoutMillis: 30_000,
        abortTimeoutMillis: 60_000,
        journalRetentionMillis: 86_400_000,
        idempotencyRetentionMillis: 86_400_000,
        ingressPrivate: true,
    ),
)->handler(
    'greet',
    static fn (Context $ctx, string $name): string => "Hello {$name}",
    invocationRetryPolicy: new InvocationRetryPolicy(maxAttempts: 3, onMaxAttempts: InvocationRetryPolicy::ON_MAX_ATTEMPTS_KILL),
    invocationConfiguration: new InvocationConfiguration(inactivityTimeoutMillis: 10_000),
);
```

With attributes: `#[Restate\Service('Hello', invocationRetryPolicy: new InvocationRetryPolicy(maxAttempts: 5))]`, and the same on `#[Handler]`. The builders also have `->invocationConfiguration($configuration)` to set it on the service after `::new()`.

## `InvocationRetryPolicy`

How Restate retries a failed handler attempt. Every option is optional; an unset one keeps Restate's default. This is not the retry policy of `$ctx->run()` (`RunRetryPolicy`, see [Retry policies](../develop/errors.md#retry-policies)).

| Parameter | Type | Meaning |
| --- | --- | --- |
| `initialIntervalMillis` | `?int` | Delay before the first retry. At least 0. |
| `exponentiationFactor` | `?float` | Factor the delay grows by after each retry. Finite, at least 1.0. |
| `maxIntervalMillis` | `?int` | Upper bound for the delay. At least 0. |
| `maxAttempts` | `?int` | Attempts before Restate gives up. At least 0. |
| `onMaxAttempts` | `?string` | What Restate does when it gives up: `InvocationRetryPolicy::ON_MAX_ATTEMPTS_PAUSE` (pause the invocation until someone resumes it, see [Pausing invocations](../develop/errors.md#pausing-invocations)) or `InvocationRetryPolicy::ON_MAX_ATTEMPTS_KILL` (kill it). |

## `InvocationConfiguration`

| Parameter | Type | Meaning | Where it is valid |
| --- | --- | --- | --- |
| `inactivityTimeoutMillis` | `?int` | How long an attempt may make no progress before Restate asks it to suspend | Anywhere |
| `abortTimeoutMillis` | `?int` | How long Restate then waits before it aborts the attempt and retries | Anywhere |
| `journalRetentionMillis` | `?int` | How long Restate keeps the journal of a completed invocation | Anywhere |
| `idempotencyRetentionMillis` | `?int` | How long Restate remembers the result of an invocation sent with an idempotency key | Not on a Workflow `run` handler |
| `workflowCompletionRetentionMillis` | `?int` | How long Restate keeps a completed workflow's result and state | Only on a Workflow `run` handler (not on the service) |
| `statePreload` | `bool\|list<string>\|null` | Which state Restate sends with each invocation: `true` all, `false` none, a list only those keys. See [Eager and lazy state](../develop/state.md#eager-and-lazy-state) | Virtual Objects and Workflows only |
| `ingressPrivate` | `?bool` | `true` hides the service or handler from the ingress, so only other handlers can call it | Anywhere |

Durations must be 0 or more. `null` keeps Restate's default. A `statePreload` on a Basic Service throws `\InvalidArgumentException` when you define the service. Misplaced `workflowCompletionRetentionMillis` or `idempotencyRetentionMillis` are only detected at discovery, where they fail the deployment registration with a message naming the handler.

## Interceptors, error mappers and serializers

The builders have three more service-level settings:

| Method | Purpose | See |
| --- | --- | --- |
| `->interceptor(...$interceptors)` | Code that runs around this service's handler attempts and `$ctx->run()` callbacks | [Interceptors](../develop/logging-and-hooks.md#interceptors) |
| `->errorMapper($mapper)` | Turns domain exceptions into terminal, retryable or pause errors | [Mapping exceptions with an error mapper](../develop/errors.md#mapping-exceptions-with-an-error-mapper) |
| `->defaultSerde($serde)` | The serializer for this service's payloads, state and journal values | [Custom serializers](../develop/serialization.md#custom-serializers) |

Attributes have no equivalent for interceptors and error mappers. Reflect the class and add them to the definition: `ServiceReflector::fromObject($greeter)->withInterceptors(...)` and `->withErrorMapper($mapper)`.
