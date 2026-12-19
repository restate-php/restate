# Retry policies

| Scope | Policy | When omitted | Exhaustion |
| --- | --- | --- | --- |
| Handler attempt | `InvocationRetryPolicy` on a service or handler | Server defaults | Configured `PAUSE` or `KILL` |
| Durable step | `RunRetryPolicy` on `run()` | No independent limit; invocation policy applies | `OnMaxAttempts::Fail` (default) or `Pause` |

Step factories: `none()` makes the first failure terminal, `infinite()` delegates to invocation retries,
`fixedDelay()` uses a constant delay and `exponential()` defaults to 100 ms, factor 2, 2 s cap and
50 s maximum duration. Attempt counts include the first execution. Negative durations are invalid.
`TerminalError` bypasses retries. A paused step has no recorded result and runs again on resume.

[Step arguments and defaults](../develop/durable-steps.md#retry-policies) · [Invocation fields](service-configuration.md#invocationretrypolicy) · [Failure mapping](../develop/errors.md#mapping-exceptions-with-an-error-mapper).
