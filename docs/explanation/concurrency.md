# What runs concurrently?

In [Shipping/compare](../../examples/concurrency/index.php), PHP starts two calls and then waits.
The two `quote` invocations can overlap on different workers. A future is the caller's handle to
that work. It doesn't create a PHP thread, and the `all()` call doesn't run the callbacks itself.

The target still determines whether work can overlap. Two exclusive operations on the same
Virtual Object key queue, even if a caller started both with `callFuture()`. An exclusive handler
that calls another exclusive handler on its own key and waits for it cannot make progress.
Shared handlers can run concurrently but cannot change object state.

Submission order, completion order and result order differ. `all()` returns results in input key
order. `select()` identifies a completed handle and leaves its value available. A timer winning
`select()` says the caller stopped waiting; it says nothing about whether the other operation finished.

[Combinator semantics](../reference/futures.md#combinators) · [Bound a wait](../how-to/communication/concurrency.md) · [Fan-out costs](request-response-model.md#wide-fan-out-costs-quadratic-time-per-attempt)
