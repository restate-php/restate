# Schedule recurring work

Restate has no cron trigger. To repeat work, let a handler do its work and then schedule its next run with `$ctx->sendAfter()`. A Virtual Object is a good home for this: one key per job, and its state tracks the next scheduled run.

```php
use Restate\Endpoint;
use Restate\ObjectContext;
use Restate\Target;
use Restate\VirtualObject;

const POLL_INTERVAL_MILLIS = 60_000;

$poller = VirtualObject::new('FeedPoller')
    ->handler('start', static function (ObjectContext $ctx): string {
        if ($ctx->get('nextTick') !== null) {
            return 'already running';
        }

        $next = $ctx->sendAfter(Target::object('FeedPoller', $ctx->key(), 'tick'), null, POLL_INTERVAL_MILLIS);
        $ctx->set('nextTick', $next->id());

        return 'started';
    })
    ->handler('tick', static function (ObjectContext $ctx): void {
        // Only the tick that was scheduled last may continue the chain.
        if ($ctx->get('nextTick') !== $ctx->request()->id) {
            return;
        }

        $feedUrl = $ctx->key();
        $ctx->run('poll', static function () use ($feedUrl): void {
            // Fetch and process the feed here.
        });

        $next = $ctx->sendAfter(Target::object('FeedPoller', $ctx->key(), 'tick'), null, POLL_INTERVAL_MILLIS);
        $ctx->set('nextTick', $next->id());
    })
    ->handler('stop', static function (ObjectContext $ctx): string {
        $next = $ctx->get('nextTick');
        if ($next !== null) {
            $ctx->invocation($next)->cancel();
            $ctx->clear('nextTick');
        }

        return 'stopped';
    });

Endpoint::serve([$poller]);
```

Why the `nextTick` checks? The `sendAfter()` call is journaled, so a retry or replay of `tick` never schedules a second message. But a second `start` would start a second chain, and a tick that was already queued when `stop` ran would continue a chain you stopped. Storing the invocation id of the one scheduled tick, and letting only that tick continue, keeps exactly one chain per key. All three handlers are exclusive, so they never run at the same time for the same key.

Keep each tick short. The next tick is scheduled when the current one finishes, so the interval is the delay plus the tick's own run time, not a fixed rate.

Register the endpoint and POST to `/FeedPoller/news/start` twice. Expect `"started"` then `"already running"`. POST to `/FeedPoller/news/stop` to end the chain. [Delayed messages](../../develop/timers.md#scheduling-with-delayed-messages).
