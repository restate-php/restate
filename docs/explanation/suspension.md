# Why the PHP request ends

Consider the two-step [ChargeAndEmail handler](journal-and-replay.md). Here is what happens on the wire.

The PHP SDK serves Restate's **request/response** mode: each attempt is exactly one HTTP request. Restate sends the invocation's input and its journal so far; the endpoint replays, runs the handler until it finishes or has to wait, and answers with the new journal entries.

When the handler needs a result that Restate has not sent yet, the attempt ends there. This is a **suspension**. It happens when the handler waits for:

- a sleep or timer (`$ctx->sleep()`),
- the result of a call to another handler,
- an awakeable, a signal or a durable promise,
- the acknowledgement of a `$ctx->run()` result: Restate must record a step's result before the handler may continue, so **every `$ctx->run()` ends the attempt**.

Once the endpoint has answered, the request is over and no PHP code runs for this invocation. When the result exists (the timer fires, the callee returns, the step is recorded), Restate sends a new request, and the handler replays up to the point where it stopped and carries on.

```mermaid
sequenceDiagram
    participant C as Client
    participant R as Restate
    participant P as PHP endpoint
    C->>R: POST /ChargeAndEmail/process
    R->>P: attempt 1: input
    Note over P: runs "charge"
    P-->>R: charge result, suspended
    R->>P: attempt 2: input + charge
    Note over P: replays "charge", runs "receipt"
    P-->>R: receipt result, suspended
    R->>P: attempt 3: input + charge + receipt
    Note over P: replays both, returns
    P-->>R: output
    R-->>C: "pay_123"
```

What this means for you:

- **No PHP worker waits.** A handler that sleeps for a day or waits a week for an awakeable holds no php-fpm child, thread or connection in the meantime.
- **N steps take N + 1 requests.** The `ChargeAndEmail` handler in this example takes three requests (measured with Restate 1.8.1 and `php -S`).
- **Long journals cost quadratic replay.** Every attempt replays the whole journal so far, so the total replay work grows with the square of the number of steps. A few dozen steps cost little; thousands cost a lot. Batch work into fewer `$ctx->run()` steps or split long loops into child invocations ([Long journals](request-response-model.md#long-journals-cost-quadratic-replay)).
- **Suspension unwinds your handler.** To stop the handler mid-way, the SDK throws an internal `\Error`. `catch (\Exception)` and `catch (\Restate\Exception)` do not see it, but `catch (\Throwable)` and `catch (\Error)` do: do not use them around context calls ([Never catch Throwable around context calls](../develop/errors.md#never-catch-throwable-around-context-calls)). A suspension is not a failure: it is neither retried nor logged as an error.

Restate also has a bidirectional streaming mode, in which one attempt can run a whole invocation. It needs a server that hands PHP the request body while it is still arriving; php-fpm, FrankenPHP and `php -S` all buffer the body first, so the SDK does not offer it ([Request/response protocol mode](request-response-model.md)).
