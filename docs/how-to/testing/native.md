# Run Restate tests without containers

`RestateProcess::default()` runs `restate-server` from `PATH` as a process of the harness instead of a container. With a `PhpCliServer` endpoint nothing needs Docker, so your tests run where containers don't, such as macOS CI runners. Try the [native PHPUnit example](../../../examples/testing/README.md).

Get the binary from [nix-restate](https://github.com/sagikazarmark/nix-restate) (`restate-bin`, in a Nix or devenv shell) or a [release](https://github.com/restatedev/restate/releases). Ideally use the version of `RestateContainer::DEFAULT_IMAGE`, which the harness's defaults are tested with.

| Method | Default | What it sets |
| --- | --- | --- |
| `withBinary(string $binary)` | `restate-server` | The binary, as a name on `PATH` or a path |
| `withEnvironment(array $variables)` | one partition, compact logs without colors | Restate configuration, as for a container. A file a setting points to is a path on your machine: no volume needed. The variables the harness sets itself (`RestateProcess::HARNESS_VARIABLES`: the data directory, node name, listen mode and addresses) are refused. |
| `withStartupTimeout(int $seconds)` | 60 | How long Restate and the endpoint may take to become ready. Pulling a missing image comes before it and does not count. |

The process gets a fresh data directory and its own loopback ports. It sees none of your shell's `RESTATE_…` variables, as a container would not.

Return it from `restateContainer()` in the PHPUnit trait, or pass it to `start()`:

```php
<?php

use PHPUnit\Framework\TestCase;
use Restate\Testing\PHPUnit\InteractsWithRestate;
use Restate\Testing\PhpCliServer;
use Restate\Testing\RestateContainer;
use Restate\Testing\RestateProcess;

final class GreeterTest extends TestCase
{
    use InteractsWithRestate;

    protected static function restateEndpoint(): PhpCliServer
    {
        return PhpCliServer::forScript(__DIR__ . '/../public/restate.php');
    }

    protected static function restateContainer(): RestateContainer|RestateProcess
    {
        return RestateProcess::default();
    }
}
```

Every [failure-testing control](../../reference/testing.md#lifecycle-and-failure-controls) works with a process too: a restart is SIGTERM (or SIGKILL) followed by a start on the same data directory and ports, and a pause is SIGSTOP.
