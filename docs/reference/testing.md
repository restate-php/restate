# Test harness API

`Restate\Testing\RestateTestEnvironment` manages the test server, endpoint and ingress client.
[Setup](../how-to/testing/phpunit.md) · [Environment variables](testing-environment.md) · [PHP signatures](api.md)

## Environment

| Method | What it does |
| --- | --- |
| `RestateTestEnvironment::start($endpoint, $restate = null)` | Starts a new environment. `$restate` defaults to `RestateContainer::default()`. |
| `RestateTestEnvironment::shared($endpoint, $restate = null)` | One environment per configuration and PHP process, started on first use and stopped when the process exits. The PHPUnit trait uses it. A failed start is not retried: later calls throw again. |
| `ingressClient($httpClient = null, $requestFactory = null, $streamFactory = null, $headers = [], $serde = null)` | An ingress client connected to this Restate. Without arguments it uses Guzzle; otherwise pass a PSR-18 client and a PSR-17 request factory. |
| `ingressUrl()`, `adminUrl()` | Restate's ingress and admin API, as the test process reaches them (`http://127.0.0.1:<port>`) |
| `endpointUrl()` | The endpoint, including its path, as the test process reaches it |
| `registerEndpoint($path = '')` | Registers a part of the endpoint served under `$path` below its own path, and returns the deployment id. `start()` has already registered the endpoint itself. |
| `serverVersion()` | Restate's version as its admin API reports it, such as `1.8.1` |
| `endpointLog($offset = 0)`, `endpointLogSize()` | What the endpoint wrote to stdout and stderr, across restarts. Pass a size you read earlier to get only what follows. |
| `restateLog($lines = 100)` | The last lines of the Restate log |
| `dumpLogs($endpointLogOffset = 0)` | Writes the Restate and endpoint log tails to stderr. Pass an offset or (preview on main) the map returned by `endpointLogOffsets()` to read only later endpoint output. |
| `stop()` | Removes the containers, stops Restate and the endpoint, deletes the scratch directory. Safe to call twice. |

## Lifecycle and failure controls

Restate's ports are chosen by the harness and stay the same across restarts. Its storage (deployments, journals, state, timers) survives restarts too. The endpoint keeps its port across restarts, so Restate's registration stays valid.

| Method | What it does |
| --- | --- |
| `restartRestate(bool $graceful = true, int $stopTimeoutSeconds = 10, ?float $timeoutSeconds = null)` | Stops and starts Restate, then waits until it is ready. Graceful is SIGTERM, then SIGKILL after `$stopTimeoutSeconds`; otherwise SIGKILL. Attempts in flight fail and are retried once Restate is back. |
| `pauseRestate()` | Freezes Restate: the container is paused (rootless podman needs cgroup v2 with the freezer delegated), or the process gets SIGSTOP. Connections stay open, but nothing runs. |
| `unpauseRestate(?float $timeoutSeconds = null)` | Thaws it and waits until it is ready |
| `killEndpoint()` | SIGKILLs the endpoint: the `php -S` server and its workers, or the endpoint container. Requests in flight end without a response. |
| `startEndpoint(?float $timeoutSeconds = null)` | Starts the endpoint again on the same port and waits until it is healthy. Nothing is registered again. |
| `restartEndpoint(bool $graceful = false, int $stopTimeoutSeconds = 10, ?float $timeoutSeconds = null)` | Kills the endpoint (or with `$graceful`, stops it with SIGTERM or the container's stop signal, then SIGKILL), and starts it again |
| `signalEndpoint(int $signal)` | Sends a signal to the `php -S` server or to the container's main process, for example SIGQUIT or SIGUSR2 to a php-fpm master |
| `isEndpointRunning()` | Whether the endpoint runs, as far as the harness can tell |
| `waitUntilReady(?float $timeoutSeconds = null)` | Waits until Restate is ready and, while it runs, the endpoint is healthy. `start()` and the lifecycle methods above call it themselves. |
| `registerDeployment(string $uri, bool $http2 = false, bool $force = true)` | Registers any URI with Restate, such as a proxy in front of the endpoint, and returns the deployment id. `$force` replaces a deployment registered under the same URI. |
| `testHostForRestate()` | The test host as Restate reaches it, for `registerDeployment()` URIs: `host.docker.internal` from a container, `127.0.0.1` for a process |

To inspect invocations:

| Method | What it does |
| --- | --- |
| `query(string $sql)` | Runs a query on Restate's admin SQL API (tables such as `sys_invocation`, `sys_journal` and `state`) and returns the rows |
| `invocationRow(string $invocationId, string ...$columns)` | The invocation's `sys_invocation` row with the given columns (all without any), or `null` while Restate has none. Useful columns: `status`, `retry_count`, `last_failure`, `last_failure_error_code`, `journal_size`. |
| `waitForInvocationStatus(string $invocationId, string $status, float $timeoutSeconds = 10.0)` | Polls the row every 100 ms until the status matches, and returns it. The statuses are in `RestateTestEnvironment::INVOCATION_STATUSES`: `pending`, `scheduled`, `ready`, `running`, `backing-off`, `suspended`, `paused`, `completed`. |

Restate answers queries from storage, so a row can lag the invocation by a moment. Poll for a condition, as `waitForInvocationStatus()` does, rather than asserting on a single read.

For commands of your own (`docker exec`, `docker inspect`):

| Method | Returns |
| --- | --- |
| `endpointPort()` | The host port the endpoint listens on or is published on |
| `containerRuntime()` | The container CLI the harness runs. Throws when nothing runs in a container. |
| `restateContainerName()` | The Restate container's name. Throws when Restate runs as a process. |
| `endpointContainerName()` | The endpoint container's name, or `null` for a `PhpCliServer` |

Lifecycle controls require a managed process or container. [External test environments](../how-to/testing/external.md) have different ownership rules.
