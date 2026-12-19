# Why the PHP runtime replays a journal

Every PHP entrypoint serves Restate's request/response protocol mode: the endpoint reads the whole request body, runs the attempt from that closed input, and returns its output as the response. The discovery manifest therefore declares `protocolMode: REQUEST_RESPONSE`, never `BIDI_STREAM`. [Request/response mode and suspension](suspension.md) explains what that means for a handler.

Bidirectional streaming needs a server that hands PHP request data before the request ends and sends response data before it ends. FrankenPHP, php-fpm and `php -S` all buffer the request body, so none of them can. `amphp/http-server` over h2c can, but the SDK has no entrypoint for it.

## Long Journals Cost Quadratic Replay

In request/response mode an attempt ends whenever the handler needs something Restate has not sent yet:

- every `$ctx->run()`, because its result must be journaled and acknowledged before the handler may continue;
- every await of a call, sleep, awakeable or promise result that is not in the journal yet.

The next attempt replays the journal from the start. A handler with N sequential steps therefore takes N + 1 attempts, and attempt k replays about 2k journal entries (each step is a command and its completion), each decoded once. The total replay work grows as O(N²): a few dozen steps cost little, a few thousand cost a lot.

Measured under `php -S` with the debug extension ([Scale tests](../../TESTING.md#scale-tests)):

| Sequential `$ctx->run()` steps | Attempts | Total time |
| --- | --- | --- |
| 1000 | 1001 | 62 s |
| 3000 | 3001 | 363 s |

Each attempt was about 0.07 ms slower per step already journaled, most of it outside the handler.

**The abort timeout bounds each attempt.** In this mode it is the only timer on an attempt: the inactivity timeout does not apply, and the abort timer is re-armed only when response bytes arrive, which a PHP endpoint sends at the end. The default is 600 s (`worker.invoker.abort-timeout`), and a service or handler can set its own with `InvocationConfiguration(abortTimeoutMillis: …)`.

An invocation whose replay alone takes longer than its abort timeout can never finish. Restate aborts every attempt (`RT0001`, "the invocation stream was closed after the 'abort timeout' fired") and retries it until its retry policy gives up. The endpoint does not notice the abort: it finishes the replay, executes the next step's `$ctx->run()` again, and writes a response nobody reads, so that side effect repeats once per aborted attempt.

Measured with Restate 1.8.1: Restate does not cut the attempt off when the timeout expires. It reports the timeout only once the late response arrives, discards that complete response (a run computed in it is not journaled), and only then starts the retry. So attempts never overlap, but any attempt slower than its abort timeout is wasted and its side effects repeat. A connection that never answers is held until it closes.

PHP's `max_execution_time` (30 s under `php -S`) is a second ceiling of the same kind: it counts the replay too, and the fatal error it ends an attempt with is retried like any other failure.

**Keep journals short:** batch work into fewer, coarser `$ctx->run()` steps, or split a long loop into child invocations. Bidirectional streaming would be the structural fix, since one attempt would run the whole invocation and no step would cost a replay.

## Wide Fan-out Costs Quadratic Time per Attempt

Combining many futures in one invocation costs more than linear time per attempt, replay included:

- `all()` and `allSettled()` await one combinator tree over every future. The extension's state machine reduces the whole tree again after each result it takes in, so resolving n futures is O(n²) work, with a small constant: about 70 ms for 2000 futures with a release build of the extension, about 1 s with a debug build.
- A `select()` loop, a `DurableFuturesUnordered` (which is one) and `any()` await one tree per result, over the futures left. Each step also costs the SDK and the extension a pass over those futures, so the loop is O(n²) per attempt with a larger constant: about 350 ms for 2000 futures with a release build.
- When the futures of such a loop complete one per attempt, each attempt replays every `select()` before it, so the invocation as a whole is O(n³). With a debug build under `php -S`, a `select()` loop over awakeables completed one by one spent 4.5 s in the handler for 200 of them, 57 s for 500 and 7.5 minutes for 1000, the slowest attempt 1.1 s. Doubling n multiplies the time by about 8.

What to do: keep the futures one invocation combines to a few hundred, and fan out wider through child invocations that each combine a part. When you need every result, prefer `all()` or `allSettled()` to a `select()` loop: one tree, and on Restate 1.8 a single resumption once everything is in ([Durable Futures](../develop/concurrency.md#combinators)). The benchmark and the scale tests behind these numbers are in [TESTING.md](../../TESTING.md#scale-tests).
