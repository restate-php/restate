# What makes execution durable?

An ordinary PHP request owns its local variables until it returns or crashes. That makes a long-lived
business process awkward: after a crash, which database writes, messages and timers happened already?

Restate owns the lifetime of an **invocation**. PHP runs short **attempts**. A successful response
from one attempt might mean “the first step finished; record it”, rather than “the order is complete”.
Restate records progress, schedules work and sends the next attempt the history it needs. PHP can
reconstruct local variables by replaying the same code. A worker need not remember the previous request.

In [the greeting exercise](../tutorials/durable-execution.md), the notification survives because
its result is recorded, the timer survives because Restate owns it, and the reminder is possible
because a fresh PHP request can reconstruct the greeting. None of that requires a sleeping PHP worker.

There is a boundary: an email provider doesn't participate in Restate's journal. If the provider
accepts an email just before PHP crashes, the next attempt may send it again. A stable provider
idempotency key closes that gap when the provider supports it.

[Read a journal](journal-and-replay.md) · [Why suspension happens](suspension.md) · [Make side effects durable](../how-to/services/side-effects.md)
