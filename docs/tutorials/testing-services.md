# 6. Write an integration test

Use the [development shell](../../CONTRIBUTING.md) in the repository root. You'll run the
[test project](../../examples/testing/README.md) with native Restate and prove that keys isolate state.

```bash
composer install
just extension build
export RESTATE_PHP_TEST_RESTATE=process
vendor/bin/phpunit examples/testing
```

Expect three passing tests. Open [GreeterTest.php](../../examples/testing/GreeterTest.php).
`restateEndpoint()` tells PHPUnit which [PHP script](../../examples/testing/endpoint.php) to serve.
Find the greeting assertion: the test calls the service through ingress.

## Prove that keys are independent

Add a method inside `GreeterTest`:

```php
public function testTwoCustomers(): void
{
    $client = self::restate()->ingressClient();
    $prefix = bin2hex(random_bytes(6));
    $a = $client->objectClient('Counter', $prefix . '-a');
    $b = $client->objectClient('Counter', $prefix . '-b');
    self::assertSame(2, $a->request('add', 2)->call());
    self::assertSame(1, $b->request('add', 1)->call());
}
```

```bash
vendor/bin/phpunit examples/testing --filter testTwoCustomers
```

Expect one passing test and two assertions. Change `'-b'` to `'-a'` and repeat. PHPUnit now reports
`3` instead of `1`: both clients wrote to the same key. Restore `'-b'` and run the whole directory.
You should see four passing tests. The harness removed its processes and state after each run.

Remove the exercise method and `unset RESTATE_PHP_TEST_RESTATE`. [Use the harness in your app](../how-to/testing/phpunit.md)
or continue to [Symfony checkout](symfony-checkout.md).
