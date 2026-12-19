# Test a PHP endpoint

[Tutorial](../../docs/tutorials/testing-services.md) · [Use PHPUnit](../../docs/how-to/testing/phpunit.md) · [Harness reference](../../docs/develop/testing.md)

From the repository root in the [dev shell](../../CONTRIBUTING.md), with Docker or Podman:

```bash
composer install
just extension build
vendor/bin/phpunit examples/testing
```

Alternatively, `RESTATE_PHP_TEST_RESTATE=process vendor/bin/phpunit examples/testing` uses the shell's
`restate-server`. Expect three passing tests. [GreeterTest.php](GreeterTest.php) calls `Hello/greet`,
increments an isolated counter and checks an unknown handler. [endpoint.php](endpoint.php) is the actual
service under test. The harness stops the processes and deletes the state at exit.
