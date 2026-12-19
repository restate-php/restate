# The journal and replay

Restate records durable actions such as steps, calls, sends and timers in the invocation's **journal**.
It records their results as they become available. Deterministic helpers such as `$ctx->uuid()` can
reconstruct the same value on replay without adding a journal entry.

When an attempt fails, Restate runs the handler again, **from the top**. This is **replay**. Each time the handler reaches an action that is already in the journal, the SDK returns the recorded result instead of doing the work again: a `$ctx->run()` callback is not called, a call is not sent again.

```php
<?php

use Restate\Attributes as Restate;
use Restate\Context;

#[Restate\Service('ChargeAndEmail')]
final class ChargeAndEmail
{
    #[Restate\Handler]
    public function process(Context $ctx, string $orderId): string
    {
        // chargeCard() and sendReceipt() stand for your own code
        $paymentId = $ctx->run('charge', fn (): string => chargeCard($orderId));
        $ctx->run('receipt', fn () => sendReceipt($orderId, $paymentId));

        return $paymentId;
    }
}
```

If sending the receipt throws, Restate retries the invocation. On the retry the handler starts again, gets `$paymentId` from the journal without charging the card a second time, and tries the receipt again.

Code that is not a context action, such as plain PHP between the `$ctx->run()` calls, runs again on every attempt. `$ctx->isReplaying()` tells you whether the handler is still replaying recorded actions, and `$ctx->logger()` drops log records while it is, so each line is logged once per invocation ([Logging from handlers](../develop/logging-and-hooks.md#logging-from-handlers)).
