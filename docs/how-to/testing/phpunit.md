# Test a service with PHPUnit

1. Install `composer require --dev restate/testing guzzlehttp/guzzle phpunit/phpunit` in the project
   serving your SDK endpoint. Use Docker or Podman, or [native Restate](native.md).
2. Copy [GreeterTest](../../../examples/testing/GreeterTest.php) into your test directory. Point
   `PhpCliServer::forScript()` at your endpoint and replace the example service names, inputs and assertions.
3. Generate fresh keys in each test. The trait shares a server across identical configurations.
4. Run `vendor/bin/phpunit --bootstrap vendor/autoload.php tests`. Check that the call returns the
   expected value through ingress. For this repository, [run the focused example](../../../examples/testing/README.md).

## Test recovery

Use a managed endpoint. Stop it, send work and wait for an observable failure before restarting it:

```php
$env = self::restate();
$env->killEndpoint();
try {
    $sent = $env->ingressClient()->serviceClient('Hello')->request('greet', 'Mary')->send();
    $env->waitForInvocationStatus($sent->invocationId(), 'backing-off');
} finally {
    $env->startEndpoint();
}
self::assertSame('Hello Mary', $sent->attach());
```

Attaching proves the original invocation completed. For an interruption after a committed step,
see the [recovery test](../../../tests/Examples/ExamplesTest.php). [Lifecycle controls](../../reference/testing.md#lifecycle-and-failure-controls).
