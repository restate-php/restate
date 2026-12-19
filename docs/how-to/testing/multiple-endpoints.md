# Test multiple endpoints

> **Preview on main.** Named listeners, `EndpointHandle`, `endpointLogOffsets()` and array returns from `restateEndpoint()` require a source checkout. On v0.1.0 use one endpoint.

To try the working version, run `just test symfony '8.*'` in the [dev shell](../../../CONTRIBUTING.md).
The [checkout test](../../../examples/symfony/tests/CheckoutTest.php) starts two workers and checks both
the receipt and the reservation through the web tier.

Use `startWithEndpoints()` when you need separate listeners. For example, `orders.php` serves the `Orders` workflow and `payments.php` serves the `Payments` service. This test takes down Payments, checks that Orders can still answer a query, then brings Payments back and attaches to the original charge:

```php
<?php

use Restate\Testing\PhpCliServer;
use Restate\Testing\RestateTestEnvironment;

$env = RestateTestEnvironment::startWithEndpoints([
    'orders' => PhpCliServer::forScript(__DIR__ . '/orders.php'),
    'payments' => PhpCliServer::forScript(__DIR__ . '/payments.php'),
]);

try {
    $client = $env->ingressClient();
    $order = 'order-' . bin2hex(random_bytes(8));
    $payments = $env->endpoint('payments');
    $payments->kill();
    try {
        $sent = $client->serviceClient('Payments')->request('charge', $order)->send();
        $env->waitForInvocationStatus($sent->invocationId(), 'backing-off');
        $status = $client->workflowClient('Orders', $order)->request('status')->call();
    } finally {
        $payments->start(); // same port, no new registration
    }

    $receipt = $sent->attach();
} finally {
    $env->stop();
}
```

For a workflow that makes the charge itself, see [NamedEndpointsTest](../../../tests/Integration/NamedEndpointsTest.php). It waits for the child invocation to back off and checks that replay skips a reservation the workflow already journaled.

Pass at least one listener. Use string keys such as `orders` or `payments-v2` (ASCII letters, digits, `_`, `.` and `-`, starting with a letter, digit or `_`). Avoid keys like `'42'` that PHP converts to integers. These names select listeners in your test. Restate routes calls by the services each listener advertises. Give them distinct services; the names neither rename services nor load balance replicas.

You can mix `PhpCliServer`, `EndpointContainer` and `ExternalEndpoint`, or use the same script twice with different `withEnvironment()` values. Each listener has its own address, path, transport and log. The optional second argument selects one Restate server, just as for `start()`. The environment waits for every listener and registers each deployment before returning.

- Use `$env->endpoint('orders')` for `url()`, `port()`, `containerName()`, `isRunning()`, `logSize()`, `log($offset = 0)` and `register('/v2')`. With multiple listeners, unqualified calls such as `$env->endpointUrl()` and `$env->killEndpoint()` throw and list the available names. With one listener they work as before.
- `kill()`, `start()`, `restart()` and `signal()` affect only that listener and take the same arguments as the [single-endpoint controls](../../reference/testing.md#lifecycle-and-failure-controls). An external listener refuses them. Ingress, admin queries and Restate lifecycle controls belong to `$env`.
- For PHPUnit, return the same named array from `restateEndpoint(): array`. The trait uses `RestateTestEnvironment::sharedWithEndpoints()` to share one environment per configuration and PHP process. **All listeners share Restate state across tests.** Use fresh object keys, workflow ids and idempotency keys per test, and restore any listener you stop.

`stop()` and failed starts clean up every listener the harness started. With `ExternalRestate`, successful registrations persist on the server, even if a later registration fails or the harness stops the listener.

See the [two-worker checkout test](../../../examples/symfony/tests/CheckoutTest.php) and the [test environment reference](../../develop/testing.md).
