# Testing

The `restate/testing` package runs your services against a real Restate server. It starts Restate, serves your endpoint, registers it, and gives you an [ingress client](../ingress-client.md) to call your handlers the way production code would. This page covers the PHPUnit integration, the plain-PHP API, every configuration option, and the controls for testing failures.

[`examples/testing/`](../../examples/testing/) is a complete example: an endpoint and a PHPUnit test case.

## Installing the harness

```bash
composer require --dev restate/testing guzzlehttp/guzzle
```

What the harness needs:

| Requirement | Why |
| --- | --- |
| Docker or podman | Restate runs in a container by default. Rootless podman works: the harness runs the `docker` or `podman` CLI, so it needs no API socket and no Testcontainers setup. Not needed when you [run Restate as a process](../how-to/testing/native.md). |
| The Restate PHP extension, for the PHP that serves the endpoint | Your endpoint needs it ([Configuring the endpoint](#configuring-the-endpoint) explains where the harness looks). The test process itself does not load it: `restate/testing` requires `restate/ingress`, not `restate/sdk`. |
| `guzzlehttp/guzzle` | The default HTTP client of `ingressClient()`. Any PSR-18 client works if you pass it yourself. |
| PHPUnit 10 or newer | Only for the `InteractsWithRestate` trait. The harness itself does not depend on PHPUnit. |
| `ext-pcntl` (optional) | Lets a run interrupted with Ctrl-C or SIGTERM remove what it started, unless your code installed its own handlers for those signals. |
| `ext-posix` (optional) | Lets `killEndpoint()` signal the `php -S` workers directly instead of running `kill`. |

## Testing with PHPUnit

Use the `InteractsWithRestate` trait in any test case. Implement `restateEndpoint()` to say what to serve, and call `self::restate()` to reach the environment:

```php
<?php

use PHPUnit\Framework\TestCase;
use Restate\Testing\PHPUnit\InteractsWithRestate;
use Restate\Testing\PhpCliServer;

final class GreeterTest extends TestCase
{
    use InteractsWithRestate;

    protected static function restateEndpoint(): PhpCliServer
    {
        // The script that calls Endpoint::serve(), as production serves it.
        return PhpCliServer::forScript(__DIR__ . '/../public/restate.php');
    }

    public function testGreets(): void
    {
        $greeter = self::restate()->ingressClient()->serviceClient('Hello');

        self::assertSame('Hello Mary', $greeter->request('greet', 'Mary')->call());
    }
}
```

`PhpCliServer` serves the script with PHP's built-in server (`php -S`) and the extension loaded.

All test classes with the same configuration share one environment per PHP process. It starts before the first test that uses it, in about a second once the Restate image is present, and is removed when PHPUnit exits, also after a fatal error, and after Ctrl-C when `ext-pcntl` is loaded.

When a test fails, the trait prints the Restate log and what each endpoint logged during that test, labelled by name.

Restate keeps state between tests, because the environment is shared. Give each test its own object keys, workflow ids and idempotency keys:

```php
<?php

use PHPUnit\Framework\TestCase;
use Restate\Testing\PHPUnit\InteractsWithRestate;
use Restate\Testing\PhpCliServer;

final class CounterTest extends TestCase
{
    use InteractsWithRestate;

    protected static function restateEndpoint(): PhpCliServer
    {
        return PhpCliServer::forScript(__DIR__ . '/../public/restate.php');
    }

    public function testCountsPerKey(): void
    {
        $key = 'counter-' . bin2hex(random_bytes(4));
        $counter = self::restate()->ingressClient()->objectClient('Counter', $key);

        self::assertSame(2, $counter->request('add', 2)->call());
        self::assertSame(5, $counter->request('add', 3)->call());
    }
}
```

`CounterTest` and `GreeterTest` have the same configuration, so they share one environment.

The trait has two methods you can override:

| Method | Default | Override it to |
| --- | --- | --- |
| `restateEndpoint(): PhpCliServer\|EndpointContainer\|ExternalEndpoint` | (abstract) | Say what to serve: a script under `php -S`, [your own image](#serving-from-your-own-image) or [a running endpoint](../how-to/testing/external.md). **Preview on main:** return an array for [several named endpoints](../how-to/testing/multiple-endpoints.md). |
| `restateContainer(): RestateContainer\|RestateProcess\|ExternalRestate` | `RestateContainer::default()` | Pin another Restate image, configure it, [run Restate as a process](../how-to/testing/native.md), or [connect to one that already runs](../how-to/testing/external.md) |

## Without PHPUnit

The same environment is a plain object. `RestateTestEnvironment::start()` starts Restate and the endpoint, registers the endpoint, and returns once Restate accepts invocations:

```php
<?php

use Restate\Testing\PhpCliServer;
use Restate\Testing\RestateContainer;
use Restate\Testing\RestateTestEnvironment;

$restate = RestateTestEnvironment::start(
    PhpCliServer::forScript(__DIR__ . '/endpoint.php')
        ->withExtension('/usr/lib/php/restate.so') // optional
        ->withEnvironment(['APP_ENV' => 'test']),
    RestateContainer::default()->withEnvironment(['RESTATE_LOG_FILTER' => 'restate=debug']), // optional
);

$greeting = $restate->ingressClient()->serviceClient('Hello')->request('greet', 'Mary')->call();

$restate->registerEndpoint('/v2'); // a second endpoint the same script serves under /v2
$restate->stop();                  // or let the process exit
```

Everything the environment starts is removed by `stop()`, or at the latest when the PHP process exits.

[Environment methods and results](../reference/testing.md#environment).

## Testing several endpoints

**Preview on main:** [test multiple endpoints](../how-to/testing/multiple-endpoints.md). The released
v0.1.0 harness manages a single endpoint.

## Configuring the endpoint

### Serving with `php -S`

`PhpCliServer::forScript($routerScript)` serves your endpoint entrypoint with the PHP that runs the tests. Every `with…()` method returns a new configuration.

| Method | Default | What it sets |
| --- | --- | --- |
| `withExtension(string $path)` | found automatically (see below) | The `restate.so` to load with `-d extension=…` |
| `withPhpBinary(string $binary)` | `PHP_BINARY`, the PHP running the tests | The PHP CLI binary. It must have the same version and thread safety (NTS or ZTS) as the extension. |
| `withIniSetting(string $name, string $value)` | `PhpCliServer::DEFAULT_INI_SETTINGS` | An ini setting (`-d name=value`). It replaces a default or an earlier value of the same name. |
| `withEnvironment(array $variables)` | the test process's environment | Variables added to the server's environment |
| `withWorkers(int $workers)` | 8 (`PhpCliServer::DEFAULT_WORKERS`) | Workers of the built-in server (`PHP_CLI_SERVER_WORKERS`). Each attempt holds a worker for its whole request, so with one worker a slow attempt would hold up every other invocation and the health checks. |
| `withPath(string $path)` | `''` | The path the endpoint is served and registered under, for an application that routes Restate requests below one, such as `/restate` |
| `withBindAddress(string $address)` | `0.0.0.0`, or `127.0.0.1` with a `RestateProcess` | The address the server listens on ([Network exposure](#network-exposure)) |
| `withDocumentRoot(string $directory)` | the router script's directory | `php -S -t` |
| `withWorkingDirectory(string $directory)` | the test process's | The server's working directory |

**Which extension it loads.** Without `withExtension()`, the harness takes the first of:

1. The file named by `RESTATE_PHP_EXTENSION_PATH`.
2. A module built from source in your project: `extension/target/debug/restate.so`, then `extension/target/release/restate.so`, under the directory that holds `vendor/`. A build from a checkout of this repository leaves it there.
3. Nothing: the PHP binary's own php.ini must load it, as installing it with PIE sets up.

Before serving, the harness builds an endpoint in a separate PHP process with the same binary, extension and ini settings. If the extension does not load, or does not match the installed SDK, the test fails right there with PHP's own error.

**Default ini settings.** The server starts with the settings a production server should have:

| Setting | Why |
| --- | --- |
| `display_errors=0`, `log_errors=1` | A warning or deprecation goes to the endpoint log instead of in front of the protocol frames. There it would corrupt the response, and Restate would retry the attempt for ever. `display_errors=stderr` does not help under `php -S`: it still writes into the response. |
| `enable_post_data_reading=0` | A journal larger than `post_max_size` raises no warning. The SDK reads only `php://input`, which still has the whole body. |

> [!WARNING]
> PHP 8.6's built-in server answers `413` to a body over `post_max_size` before your script runs, whatever `enable_post_data_reading` says. On PHP 8.6, raise it: `->withIniSetting('post_max_size', '0')` (no limit). See [Supported Platforms](../status.md#supported-platforms) and [PHP settings](../reference/php-settings.md).

### Serving from your own image

`EndpointContainer::forImage('my-app:test', 8080)` runs the endpoint in a container instead, for example your production FrankenPHP or PHP-FPM image. The image must exist locally or be pullable. It runs with the same container runtime as Restate (with a `RestateProcess`: `docker`, else `podman`, from `PATH`).

| Method | Default | What it sets |
| --- | --- | --- |
| `forImage(string $image, int $port = 8080)` | | The image, and the port the endpoint listens on inside the container |
| `withVolume(string $hostPath, string $containerPath, bool $readOnly = false)` | none | Bind-mounts a host file or directory, for example your code into a stock image |
| `withEnvironment(array $variables)` | none | Container environment variables |
| `withCommand(array $command)` | the image's command | Arguments after the image name |
| `withRunArguments(array $arguments)` | none | Extra `run` options, such as `['--cpus', '1', '--memory', '256m']`. The harness's own `--name`, `--rm`, `--detach` and `--publish` are refused. |
| `withHttp2(bool $http2 = true)` | HTTP/1.1 | Registers the endpoint for HTTP/2 (cleartext h2c with prior knowledge). The server in the image must accept it, as Caddy (FrankenPHP) and nginx with `http2 on` do. |
| `withPath(string $path)` | `''` | The path the endpoint is served and registered under |
| `withBindAddress(string $address)` | `0.0.0.0`, or `127.0.0.1` with a `RestateProcess` | The host address the port is published on |

## Configuring the Restate server

`RestateContainer::default()` runs `docker.restate.dev/restatedev/restate:1.8.1` (`RestateContainer::DEFAULT_IMAGE`, the version this SDK release is tested against), or the image in `RESTATE_PHP_RESTATE_IMAGE` if set. `RestateContainer::forImage($image)` pins another image and ignores the variable.

Restate's ingress and admin ports are published on `127.0.0.1` ports the harness picks.

| Method | Default | What it sets |
| --- | --- | --- |
| `withEnvironment(array $variables)` | one partition, compact logs without colors | Restate server configuration as `RESTATE_…` variables, such as `RESTATE_LOG_FILTER=restate=debug`. They replace the harness's defaults of the same name. |
| `withVolume(string $hostPath, string $containerPath, bool $readOnly = false)` | none | Mounts a file or directory that the configuration points to |
| `withContainerRuntime(string $command)` | `docker`, else `podman`, from `PATH` | The container CLI, as a name on `PATH` or a path |
| `withStartupTimeout(int $seconds)` | 60 | How long Restate and the endpoint may take to become ready. Pulling a missing image comes before it and does not count. |
| `withRunArguments(array $arguments)` | none | Extra `run` options, such as resource limits. The harness's own options are refused. |

For example, to test [request identity validation](../how-to/deployment/identity.md), mount the private key and point Restate at it:

```php
<?php

use Restate\Testing\RestateContainer;

// $pem is the path of an Ed25519 private key (PKCS#8 PEM) on the test host.
$restate = RestateContainer::default()
    ->withVolume($pem, '/key.pem', readOnly: true)
    ->withEnvironment(['RESTATE_WORKER__INVOKER__REQUEST_IDENTITY_PRIVATE_KEY_PEM_FILE' => '/key.pem']);
```

## Running Restate without containers

With `RestateProcess::default()` and `PhpCliServer`, the harness manages both processes on loopback.
[Select the native binary and configure PHPUnit](../how-to/testing/native.md).

## Testing against a running environment

For a development server or CI service you already manage, use `ExternalRestate` or `ExternalEndpoint`.
[Connect the harness and account for persistent state](../how-to/testing/external.md).

## Network exposure

> [!WARNING]
> Restate in a container reaches your endpoint through `host.docker.internal`. So by default the endpoint listens on `0.0.0.0`, which **exposes it on your network for as long as the tests run**.

Where that matters, set a narrower address that the container can still reach through `host.docker.internal`: call `withBindAddress()` on the `PhpCliServer` or `EndpointContainer`, or set `RESTATE_PHP_TEST_BIND` for every test.

With a `RestateProcess`, Restate reaches the endpoint on loopback, so the endpoint listens on `127.0.0.1` by default.

Restate's own ports always listen on `127.0.0.1` only.

## Failure testing

Stop or pause a managed component, wait for the invocation to back off and restart the component in a `finally` block. See [test recovery](../how-to/testing/phpunit.md#test-recovery) for a complete sequence and [lifecycle controls](../reference/testing.md#lifecycle-and-failure-controls) for the available methods.

## When the environment does not start

Anything that does not start throws `Restate\Testing\TestEnvironmentException`. An endpoint failure names the listener. The message includes the available Restate and endpoint log tails.

When Restate refuses a registration, `registerDeployment()` and `registerEndpoint()` throw `DeploymentRegistrationException`. During startup, get it from the startup exception's `getPrevious()`. Its `statusCode()` and `responseBody()` carry Restate's answer, and `deploymentUri()` the URI it was asked to reach.

The harness cleans up when the PHP process exits. A process killed with SIGKILL (`kill -9`), or interrupted with Ctrl-C without `ext-pcntl`, leaves things behind:

- Containers carry the label `restate-php-test-environment`. Remove them with:

  ```bash
  docker rm -f $(docker ps -aq --filter label=restate-php-test-environment)
  ```

- A `RestateProcess` is left running as `restate-server`, with its data in a `restate-php-test-…` directory of the system temporary directory. Stop it by hand.

## Environment variables

Set the extension path, image and bind address through the [test environment variables](../reference/testing-environment.md).

## Design notes

- [Test Harness](../decisions/0023-test-harness.md)
- [External Test Environments](../decisions/0039-external-test-environments.md)
