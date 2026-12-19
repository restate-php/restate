# Durable futures

Futures belong to the context that created them. Combining handles from different contexts or duplicate handles is invalid. [Usage examples](../develop/concurrency.md) · [Complete signatures](api.md).

## Creation

| Method | Returns |
| --- | --- |
| `$ctx->callFuture(Target $target, mixed $payload, ?string $idempotencyKey = null, $inputSerde = null, $outputSerde = null, array $headers = [], ?string $limitKey = null)` | A future of a request-response call's result. It takes the same arguments as `$ctx->call()`. A runtime client's request does the same with `->callFuture(?CallOptions $options = null)`. |
| `$ctx->sleepFuture(int $delayMillis)` | A durable timer future, which completes with `null` ([Timers and scheduling](../develop/timers.md)). |
| `$ctx->awakeableFuture($serde = null)` | `['id' => string, 'future' => DurableFuture]` ([Awakeables](../develop/external-events.md#awakeables)). |
| `$ctx->signal(string $name, $serde = null)` | A future of the next delivery of a named signal to this invocation ([Signals](../develop/external-events.md#signals)). |
| `$ctx->promiseFuture(string $name, $serde = null)` | A future of a workflow durable promise's value, in the `run` handler and in shared workflow handlers (`WorkflowSharedContext`). |
| `$ctx->promise($name)->future($serde = null)` | The same future, from a `DurablePromise` object ([Workflow durable promises](../develop/external-events.md#workflow-durable-promises)). |

The blocking methods, such as `$ctx->call()`, `$ctx->sleep()` and `DurablePromise::value()`, start the same durable operation and wait for its result. The `$serde` arguments take a `Serde` instance or class name; without one, the context's default serializer applies ([Custom serializers](../develop/serialization.md#custom-serializers)).

A `DurableFuture` has two methods. `awaitResult()` waits for the operation and returns its result, or throws its failure (a `TerminalError` for a failed operation); a second call returns or throws the same result without waiting again. `isCompleted()` is explained under [Replay Semantics And Scope](../develop/concurrency.md#replay-semantics-and-scope).

## Combinators

| PHP API | Equivalent pattern | Result |
| --- | --- | --- |
| `$ctx->all($futures)` | TypeScript `RestatePromise.all`, Python `gather`, shared-core `AllSucceededOrFirstFailed` | Waits for every future to succeed and returns the values in the original PHP key order. The first failed future throws: the first to complete, or, among futures whose results were already in, the first by key. Empty input returns `[]`. |
| `$ctx->race($futures)` | TypeScript `RestatePromise.race`, Python `select`, shared-core `FirstCompleted` | Waits for the first completed future and returns or throws that future's result. Empty input throws `InvalidArgumentException`, because PHP has no useful pending return value. |
| `$ctx->any($futures)` | TypeScript `RestatePromise.any`, shared-core `FirstSucceededOrAllFailed` | Waits for the first successful future. Failed futures are skipped until one succeeds. If all fail, `DurableFutureAggregateException::failures()` lists the failures by original key, in the order the futures completed. Empty input throws that aggregate exception with no failures. |
| `$ctx->allSettled($futures)` | TypeScript `RestatePromise.allSettled`, shared-core `AllCompleted` | Waits for every future to settle and returns rows shaped like `['status' => 'fulfilled', 'value' => mixed]` or `['status' => 'rejected', 'reason' => Throwable]`. Empty input returns `[]`. |
| `$ctx->select($futures)` | Python `select`, Rust internal select-any | Waits for the first completed future and returns its original PHP array key, without taking its result. Use it when which future won matters more than a combined value. |

## Incremental completion

`$ctx->waitCompleted($futures)` returns `['completed' => array, 'pending' => array]` with
the original keys and futures. It leaves the results available to await. To consume results
one by one, use the [unordered collection](../develop/concurrency.md#incremental-completion):

| Method | What it does |
| --- | --- |
| `DurableFuturesUnordered::from($ctx, $futures)` / `new DurableFuturesUnordered($ctx)` | Creates a collection over futures of `$ctx`. |
| `push(DurableFuture $future): int` | Adds one future and returns its stable integer index. |
| `pushAll(array $futures): array` | Adds several futures and returns the assigned indexes, keyed like the input array. |
| `next(): ?array` | Selects, awaits, removes and returns one completed result as `['index' => int, 'value' => mixed]`, or throws its failure. Returns `null` when the collection is empty. |
| `isEmpty()`, `count()` | How many futures are left. |
