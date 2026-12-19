# Serve an endpoint with FrankenPHP workers

Use a ZTS extension matching FrankenPHP, an autoloadable `Hello` class and
[a configured identity key](identity.md). Build the endpoint once and hand it every request:

```php
<?php
// worker.php
require __DIR__ . '/vendor/autoload.php';

use Restate\Endpoint;

$endpoint = Endpoint::builder()
    ->services([new Hello()]) // your services
    ->identityKeys([getenv('RESTATE_IDENTITY_KEY')])
    ->build();

$handler = static function () use ($endpoint): void {
    $endpoint->handle($_SERVER, (string) file_get_contents('php://input'));
};

$maxRequests = (int) ($_SERVER['MAX_REQUESTS'] ?? 0);
for ($served = 0; $maxRequests === 0 || $served < $maxRequests; ++$served) {
    $keepRunning = frankenphp_handle_request($handler);
    gc_collect_cycles();
    if (!$keepRunning) {
        break;
    }
}
```

```caddyfile
{
	frankenphp {
		php_ini display_errors 0
		php_ini log_errors 1
		php_ini enable_post_data_reading 0
		worker {
			file /app/worker.php
			num 4
		}
	}
}

:9080 {
	root * /app
	rewrite * /worker.php
	php
}
```

Start `frankenphp run --config /app/Caddyfile`. From the Restate network, check `/health` on port
9080, then [register the endpoint](../../serving.md#registering-the-deployment) with HTTP/1.1.
See the [tested worker configuration](../../../examples/serving/README.md).

`handle()` never throws and sends the response through the SAPI; `handleRequest()` returns it instead. `gc_collect_cycles()` after each request collects the context ↔ logger cycle a handler that calls `$ctx->logger()` leaves.

What to expect in worker mode, as tested with FrankenPHP 1.13.5 on PHP 8.4 ZTS ([TESTING.md](../../../TESTING.md#frankenphp-worker-mode)):

- **Service instances.** A service registered as an object is shared by every invocation the worker serves; one bound with a factory or a container gets a new instance per attempt ([Service instances and dependencies](../../develop/services.md#service-instances-and-dependencies)).
- **A context kept past its invocation** fails loudly: any operation on it throws a `Restate\Exception` ("Extension VM has already been freed"). Log records stay with their own invocation.
- **Per-request state.** FrankenPHP resets superglobals, headers and output between requests, `headers_sent()` included, so the endpoint's handling of stray output works per request.
- **`exit()` and fatal errors** end the worker script. FrankenPHP starts it again (`unexpected termination, restarting`), which builds the endpoint again, and Restate retries the attempt that died; requests that arrive meanwhile are queued and served. FrankenPHP's `max_consecutive_failures` (6 by default) counts only scripts that fail before they first reach `frankenphp_handle_request()`, so fatal errors in handlers, even many in a row, do not stop the worker.
- **PHP settings.** The `dunglas/frankenphp` images ship no php.ini, so `display_errors` is on (`STDOUT`), and `max_execution_time` is 30, applied per request (the worker script itself is never timed out). A request body over `post_max_size` makes `frankenphp_handle_request()` print a warning before the endpoint runs, which breaks the response as described under [PHP Settings](../../reference/php-settings.md); `display_errors=0` or `enable_post_data_reading=0` avoids it, as for any SAPI.
- **Memory.** The extension's Rust heap is not in `memory_get_usage()` or `memory_limit`. Neither it nor PHP's heap grows per request once the worker is warm, and the extension's state for an invocation never outlives its request (measured by the [soak suite](../../../TESTING.md#soak-suite)). A fatal error in the middle of a conversion in the extension leaks the Rust values being converted (at most the payload), because PHP unwinds past their destructors.
- **Threads.** Requests on different threads of one process share no invocation state, lock or log capture: the extension captures its log events per thread.

**Thread count, in classic and worker mode.** FrankenPHP 1.13 does not buffer request bodies: the PHP thread reads the body itself, so a body that stalls holds its thread until it completes or Caddy's `request_body_timeout` (60 s by default) cuts it off. By default `num_threads` is twice the CPU count and `max_threads` equals it, without autoscaling: on a 4-vCPU host, 8 stalled requests block every other request, `/health` included. Restate sends each body at once, so this only happens when the network between Restate and the endpoint stalls. Set `num_threads` and `max_threads` (or `max_threads auto`) above the number of attempts you expect in flight; in worker mode the worker `num` is the same limit.
