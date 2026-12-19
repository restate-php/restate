# Test environment variables

| Variable | Effect |
| --- | --- |
| `RESTATE_PHP_EXTENSION_PATH` | The extension module a `PhpCliServer` loads when `withExtension()` is not called |
| `RESTATE_PHP_RESTATE_IMAGE` | The image of `RestateContainer::default()`, to run a suite against another Restate version |
| `RESTATE_PHP_TEST_BIND` | The address the endpoint listens on when `withBindAddress()` is not called |

`RESTATE_PHP_TEST_RESTATE=process` is a convention used by the [sample test](../../examples/testing/GreeterTest.php)
and this repository's test runner. The harness itself selects the backend from the object passed
to `start()` or returned by `restateContainer()`. [Native setup](../how-to/testing/native.md).
