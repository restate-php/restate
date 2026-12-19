# Serving

How to serve a PHP endpoint and register it with Restate: which entrypoint to use, running it under `php -S`, PHP-FPM or FrankenPHP, deploying it, the extension it needs, request identity, the PHP settings every server needs, and what Restate's request/response mode costs.

Every endpoint needs the Restate PHP extension: there is no other backend and no pure-PHP fallback ([Installing the extension](installation.md#installing-the-extension)). [How Restate runs PHP handlers](concepts.md) explains what Restate sends the endpoint and why a handler runs several times.

## Entrypoint Decision Table

| Entrypoint | Use when |
| --- | --- |
| `Endpoint::serve($services)` | A plain PHP entrypoint that answers the current request: the built-in server, PHP-FPM behind nginx, Caddy or Apache ([PHP-FPM and FastCGI](how-to/deployment/php-fpm.md) has the front-door settings), FrankenPHP in classic mode |
| `Endpoint::psr($services, $responseFactory)` | A PSR-7/PSR-15 framework or runtime provides requests and a response factory ([PSR-15 Handler](#psr-15-handler)) |
| `WorkerApplication` (preview) | A dedicated [Symfony listener](symfony.md#a-private-listener) uses your application's kernel and serves one group of services |
| `Endpoint::builder()->…->build()` | You need payload, serializer, codec, interceptor, logger or identity options |
| `build()` once, then `->handle($_SERVER, file_get_contents('php://input'))` per request | A long-lived worker: FrankenPHP worker mode ([FrankenPHP Worker Mode](how-to/deployment/frankenphp.md)) |

`Endpoint::serve()` and `Endpoint::psr()` build the endpoint on every call: they reflect the services, check the extension and build the identity verifier. That suits PHP's one-request-per-script model. In a long-lived worker, `serve()` would build it again for every request, so build it once instead.

Where the services live matters in a worker. A service registered as an object is shared by every invocation the worker serves; bind a class with a factory or a container to get a new instance per attempt ([Service instances and dependencies](develop/services.md#service-instances-and-dependencies)).

## Running with php -S

PHP's built-in server is the quickest way to run an endpoint during development. With the endpoint in `index.php`:

```bash
PHP_CLI_SERVER_WORKERS=4 php -d display_errors=0 -d enable_post_data_reading=0 -S 0.0.0.0:9080 index.php
```

| Part | Why |
| --- | --- |
| `PHP_CLI_SERVER_WORKERS=4` | Without it the built-in server handles one request at a time, so one slow attempt holds up every other invocation and `/health`, while Restate sends attempts of different invocations at once. Each worker is a separate process; the variable is not supported on Windows |
| `-d display_errors=0` | PHP's default without a php.ini prints warnings into the response, which Restate rejects ([PHP Settings](reference/php-settings.md)) |
| `-d enable_post_data_reading=0` | Stops PHP from checking Restate's request body against `post_max_size` (8M by default), which would print a warning once a journal grows past it ([PHP Settings](reference/php-settings.md)) |
| `-S 0.0.0.0:9080` | Listens on every interface, so Restate in a container can reach it. This also exposes the endpoint to your network; use `127.0.0.1:9080` when Restate runs directly on the same host |
| `index.php` | The router script: every request, whatever its path, runs it |

On **PHP 8.6**, the built-in server checks `post_max_size` itself and answers `413` before the script runs, even with `enable_post_data_reading=0`. Add `-d post_max_size=0` (no limit) there.

The built-in server speaks **HTTP/1.1 only**, so register it with `use_http_11` ([Registering the deployment](#registering-the-deployment)). Its `max_execution_time` is 30 s, which also bounds each attempt ([Long Journals](explanation/request-response-model.md#long-journals-cost-quadratic-replay)).

`php -S` is for development. For production, serve with PHP-FPM behind a front door ([PHP-FPM and FastCGI](how-to/deployment/php-fpm.md)) or with FrankenPHP ([FrankenPHP Worker Mode](how-to/deployment/frankenphp.md), [Deploying](#deploying)).

## Registering the deployment

Restate only calls handlers of endpoints it knows. Register the endpoint's URL as a deployment through Restate's admin API (port 9070). Restate then calls the endpoint's `/discover` path to learn its services and handlers:

```bash
curl localhost:9070/deployments --json '{"uri": "http://host.docker.internal:9080", "use_http_11": true}'
```

(`--json` needs curl 7.82 or newer; with an older curl, pass `-H 'content-type: application/json' -d '…'`.) The answer lists the deployment's id and the services Restate discovered. Call a handler through the ingress (port 8080) to check:

```bash
curl localhost:8080/Hello/greet --json '"Mary"'
# "Hello Mary"
```

The `restate` CLI does the same:

```bash
restate deployments register http://host.docker.internal:9080 --use-http1.1
```

| Request field | CLI flag | Use |
| --- | --- | --- |
| `uri` | the argument | The URL **as Restate reaches it**, not as you reach it |
| `use_http_11` | `--use-http1.1` | The server speaks HTTP/1.1 only, as `php -S` does. Without it, registration fails with `META0014` ("server possibly supports only HTTP1.1"). PHP-FPM behind nginx or Caddy can serve HTTP/2 ([PHP-FPM and FastCGI](how-to/deployment/php-fpm.md)) |
| `force` | `--force` | Replace the deployment already registered at this URL. Development only (see below) |

The URI depends on where Restate and PHP run:

| Restate runs | PHP runs | URI |
| --- | --- | --- |
| On the host | On the host | `http://localhost:9080` |
| In Docker | On the host | `http://host.docker.internal:9080`. PHP must listen on `0.0.0.0`, not `127.0.0.1`. On Linux, start the container with `--add-host=host.docker.internal:host-gateway`; Docker Desktop defines the name itself |
| In Docker Compose | In another service of the same file | `http://<service name>:9080`, for example `http://php:9080` |

For example, Restate in Docker with the endpoint on the host:

```bash
docker run --rm -p 8080:8080 -p 9070:9070 --add-host=host.docker.internal:host-gateway \
    docker.restate.dev/restatedev/restate:1.8.1
```

`127.0.0.1` and `localhost` always mean Restate's own host: inside a container that is the container, so registering `http://127.0.0.1:9080` fails with `META0003` ("unable to reach the remote endpoint … Connection refused"). Check that the endpoint answers `GET /health` from where Restate runs.

Registering a URL that is already registered changes nothing: Restate keeps the services it discovered first. After you add or rename handlers in development, register again with `"force": true` (`--force`), which replaces the deployment in place. Do not use it in production: in-flight invocations would continue on the new code. Deploy each new version at a new URL instead ([Deployments and versioning](explanation/deployment-versioning.md)).

An endpoint with identity keys refuses unsigned discovery, so registration fails with `META0003 got status code '401 Unauthorized'` until Restate signs its requests ([Request Identity Validation](how-to/deployment/identity.md)).

## Deploying

A production deployment combines the sections of this page. For example, an image that serves `index.php` (which calls `Endpoint::serve()`) with FrankenPHP in classic mode; the [Docker quickstart's `Dockerfile`](../examples/quickstart/Dockerfile) is the same for `php -S`:

```dockerfile
FROM dunglas/frankenphp:1.13.5-php8.4-bookworm

# The extension: PIE installs the prebuilt ZTS build for this PHP.
RUN --mount=type=bind,from=ghcr.io/php/pie:bin,source=/pie,target=/usr/local/bin/pie \
    pie install restate/ext-restate:~0.1.0

# Composer, and unzip for the package archives it downloads.
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip && rm -rf /var/lib/apt/lists/*

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-autoloader
COPY . .
RUN composer dump-autoload --optimize --no-dev

COPY Caddyfile /etc/frankenphp/Caddyfile
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
```

```caddyfile
{
	admin off
	auto_https off
	frankenphp {
		php_ini display_errors 0
		php_ini log_errors 1
		php_ini enable_post_data_reading 0
	}
}

:9080 {
	root * /app
	rewrite * /index.php
	php
}
```

Then:

1. **PHP settings.** The Caddyfile sets the ones every endpoint needs; size `memory_limit` and `max_execution_time` for your largest journal and slowest attempt ([PHP Settings](reference/php-settings.md)). Set FrankenPHP's `num_threads` above the attempts you expect in flight (see the thread count under [FrankenPHP Worker Mode](how-to/deployment/frankenphp.md)). For many requests per second, build the endpoint once in worker mode. With PHP-FPM instead, configure the front door as in [PHP-FPM and FastCGI](how-to/deployment/php-fpm.md).
2. **Request identity.** Pass the endpoint its identity key (`identityKeys`, for example from `RESTATE_IDENTITY_KEY`) and give Restate the private key, so that only Restate can call it ([Request Identity Validation](how-to/deployment/identity.md)).
3. **Registration.** Register each version of the code at a URL of its own, as Restate reaches it, and keep the previous version running until its invocations finish; never `--force` in production ([Deployments and versioning](explanation/deployment-versioning.md)). This setup serves HTTP/1.1:

   ```bash
   restate deployments register http://greeter-v2:9080 --use-http1.1
   ```

## PHP Extension

The module is named `restate` and its file is `restate.so`. [Installing the extension](installation.md#installing-the-extension) covers PIE, Docker images and building from source. To load a module file by hand for one command, pass `-d extension=<path to restate.so>` to `php`.

Check that it loads in the PHP that serves: `php -m` (with the same `-d` options) lists the module as `restate`, and `php --ri restate` and `phpversion('restate')` report its version. php-fpm and the CLI can read different php.ini files.

A module loads only into the PHP minor version and thread-safety mode (NTS or ZTS) it was built for, so a threaded runtime such as FrankenPHP needs a ZTS build; PIE picks the right one for the PHP it installs into. Serve with a release build (about 3 MB, as PIE installs it). A debug build (about 42 MB, with debug assertions) is for developing the extension.

The extension and the SDK are installed separately, so the SDK checks that they match before it uses the extension. The extension reports a contract version, and building the endpoint fails unless it equals the version the installed `restate/sdk` requires.

When the extension is not loaded, or its contract version differs, `Endpoint::serve()`, `Endpoint::psr()` and `Endpoint::builder()->build()` throw `BackendUnavailableException`. The message names the module, the extension version, both contract versions and the package version, and says which side to upgrade and how to install the extension ([Troubleshooting](troubleshooting.md)). [Compatibility](compatibility.md) lists each extension version with its contract version.

## PHP Settings

Log errors rather than displaying them, and let the SDK read the raw body.
See [PHP settings and sizing limits](reference/php-settings.md).

## Request Identity Validation

With identity verification configured, discovery and invocations require a valid signature.
[Configure the signing keys](how-to/deployment/identity.md).

## FrankenPHP Worker Mode

Build once per worker, then handle each request separately. [Worker loop and Caddyfile](how-to/deployment/frankenphp.md).

## PHP-FPM and FastCGI

Buffer the request at the front door so FPM receives the journal's length.
[Configure nginx or Caddy](how-to/deployment/php-fpm.md).

## PSR-15 Handler

Frameworks and runtimes that speak PSR-7/PSR-15 can use `Endpoint::psr($services, $responseFactory)` to create a PSR-15 request handler.

```php
<?php

use Restate\Endpoint;

// $services is the list of your service objects, $responseFactory your PSR-17 response factory,
// and $serverRequest the PSR-7 request your framework received.
$handler = Endpoint::psr($services, $responseFactory);
$response = $handler->handle($serverRequest);
```

The SDK depends only on the PSR interfaces. Your application provides the concrete PSR-7 request/response implementation and a PSR-17 response factory. [Run the example](../examples/serving/README.md) or inspect [the response emitter](../examples/psr-endpoint-handler.php).

## PSR-Native Framework Examples

See [Route Slim and Mezzio requests to a PSR-15 endpoint](how-to/deployment/psr-15.md).

## Request/Response Protocol Mode

Each attempt reads the complete input before emitting a response.
[How the protocol affects PHP](explanation/request-response-model.md).

### Long Journals Cost Quadratic Replay

Each new attempt replays all preceding steps. [Measurements and timeout implications](explanation/request-response-model.md#long-journals-cost-quadratic-replay).

### Wide Fan-out Costs Quadratic Time per Attempt

Large sets of futures also affect replay time. [Fan-out costs and batching](explanation/request-response-model.md#wide-fan-out-costs-quadratic-time-per-attempt).

## Error Responses

`Endpoint::handleRequest()` (and so `handle()`, `serve()` and the PSR-15 handler) never throws. What it answers when something goes wrong:

| Situation | Response |
| --- | --- |
| An invocation without a `content-type` header | `415`, before the invocation starts |
| A discovery request whose `Accept` header names no manifest version the SDK serves | `415` |
| A failure once the invocation has started, outside the handler: an incomplete or invalid request body, a failure while writing the output | A regular invocation response that reports a retryable error for the attempt, with whatever the attempt journaled before it; Restate retries the attempt |
| Anything else, including a request the extension cannot start an invocation from, and a failure while building the discovery manifest | `500` |

Error responses are `application/json` `{"error": "<message>"}`, like the `401` for a request without a valid identity.

## Tested Runtimes

The integration suite runs, unchanged, under PHP's built-in server, under FrankenPHP with the ZTS build in classic and in worker mode, and against php-fpm behind nginx (HTTP/1.1 and h2c) and Caddy (h2c), with the settings above. The SDK conformance suite runs against `php -S` behind a Caddy h2c front door and against php-fpm behind nginx. `php -S` is a test fixture there, not a deployment recommendation. [Status](status.md#supported-platforms) lists the PHP and Restate versions, [TESTING.md](../TESTING.md) how each suite runs.

## Runtime Limitations

- Request/response mode only: manifests declare `REQUEST_RESPONSE`, not `BIDI_STREAM` ([Request/Response Protocol Mode](explanation/request-response-model.md)).
- Every `$ctx->run()` and every await of a result not yet journaled costs a new attempt and a full replay: O(N²) replay work for N steps, bounded per attempt by the abort timeout ([Long Journals](explanation/request-response-model.md#long-journals-cost-quadratic-replay)).
- PHP-FPM's front doors need settings for Restate's length-less bodies and long attempts; at their defaults they fail every attempt above 4 KiB (Caddy), 16 KiB (Apache) or 1 MiB (nginx) ([PHP-FPM and FastCGI](how-to/deployment/php-fpm.md)).
- No bundled PSR-7 implementation. A [Symfony integration](symfony.md) is available as a preview on main.
- The SDK conformance suite passes (see [Conformance](internals/conformance.md)); that is not an official conformance claim.

## Design notes

Background for contributors:

- [Single Native Backend](decisions/0012-single-native-backend.md#why-not-a-pure-php-implementation): why there is no pure-PHP fallback; [Backend architecture](internals/architecture.md) shows how the pieces fit.
- [Bidirectional Streaming](decisions/0007-bidirectional-streaming.md): what was found about streaming PHP servers, and what an entrypoint on `amphp/http-server` would take.
- [Request Identity Through sdk-shared-core](decisions/0028-request-identity-shared-core.md): the verifier is sdk-shared-core's `IdentityVerifier` ([`src/request_identity.rs`](https://github.com/restatedev/sdk-shared-core/blob/v8.7.2/src/request_identity.rs), jsonwebtoken with zero leeway), the one the official TypeScript and Python SDKs use. Restate builds the signed path `/invoke/{service}/{handler}` in [`service_protocol_runner_v4.rs`](https://github.com/restatedev/restate/blob/20efb1b83a39b8227451e531c366e067588ae9ee/crates/invoker-impl/src/invocation_task/service_protocol_runner_v4.rs#L176-L182) and signs `parts.path` in [`service-client/src/lib.rs`](https://github.com/restatedev/restate/blob/20efb1b83a39b8227451e531c366e067588ae9ee/crates/service-client/src/lib.rs#L145-L150) (both v1.8.1); it signs discovery with audience `/discover` ([`discovery.rs`](https://github.com/restatedev/restate/blob/12adfb14c497b1577b1bba117f769e5eba941ee6/crates/service-protocol-v4/src/discovery.rs#L70), [`service-client/src/lib.rs`](https://github.com/restatedev/restate/blob/12adfb14c497b1577b1bba117f769e5eba941ee6/crates/service-client/src/lib.rs#L163-L177)). The routing order (`/health`, then `404` for unknown paths, then identity, then discovery or the invocation) follows TypeScript ([`endpoint/handlers/generic.ts`](https://github.com/restatedev/sdk-typescript/blob/492920de40602f7cdf6a0d56c363151309ebcb24/packages/libs/restate-sdk/src/endpoint/handlers/generic.ts#L162-L183)); Python ([`server.py`](https://github.com/restatedev/sdk-python/blob/377d6345505a481c07ba537a498f5b86d694aa66/python/restate/server.py#L369-L388)) and Java ([`EndpointRequestHandler.java`](https://github.com/restatedev/sdk-java/blob/6b0a96cd5ee4f1b241a929ce1dafc44db4bc4c9f/sdk-core/src/main/java/dev/restate/sdk/core/EndpointRequestHandler.java#L148-L163)) check identity before answering `404`.
- Error responses follow TypeScript ([`generic.ts`](https://github.com/restatedev/sdk-typescript/blob/492920de40602f7cdf6a0d56c363151309ebcb24/packages/libs/restate-sdk/src/endpoint/handlers/generic.ts#L120-L142): `handle` does not throw, a missing `content-type` is `415` ([L232-L238](https://github.com/restatedev/sdk-typescript/blob/492920de40602f7cdf6a0d56c363151309ebcb24/packages/libs/restate-sdk/src/endpoint/handlers/generic.ts#L232-L238)), other failures before the VM are `500`, a failure after it is `notify_error` followed by flushing the VM's output). The SDK serves discovery manifest versions v2 to v5. Java answers a VM creation error with the core's code (for example `415` for an unsupported protocol version); PHP answers `500`.
- [Stray Output](decisions/0032-stray-output.md): how the endpoint discards and logs what PHP prints during a request.
- [PHP-FPM Serving](decisions/0034-php-fpm-serving.md): the PHP-FPM test setup behind the measurements above.
- [Tree Awaits Report Their Completed Handles](decisions/0036-tree-await-completed-handles.md): the SDK's share of fan-out cost is one extension call per await. The quadratic re-reduction is shared-core's (`AsyncResultsState::try_resolve_future`, unchanged in restate-sdk-shared-core 8.7.2); an upstream fix, [restatedev/sdk-shared-core#122](https://github.com/restatedev/sdk-shared-core/pull/122) ("Resolve a future in linear time over its queued notifications"), is open and not in 8.7.2.
