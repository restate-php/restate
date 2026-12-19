# Symfony

Use the [checkout application](../examples/symfony/README.md) to try two workers and a web application built from the same project. You can also use just the ingress client, or just host services. The bundle supports Symfony 7.4 LTS and 8.x on the [SDK's PHP versions](installation.md#requirements), subject to Symfony's own PHP constraints.

## Calling services

```shell
composer require restate/symfony-bundle
```

Add `Restate\SymfonyBundle\RestateBundle::class => ['all' => true]` to `config/bundles.php`. To call Restate from a controller, command or Messenger handler:

```yaml
# config/packages/restate.yaml
restate:
    ingress:
        url: '%env(RESTATE_INGRESS_URL)%'
        # headers:
        #     Authorization: 'Bearer %env(RESTATE_API_TOKEN)%'
```

Set `RESTATE_INGRESS_URL=http://localhost:8080` for a local server. Inject `Restate\Ingress\IngressClient $restate`, then call or send by service and handler name:

```php
$restate->serviceClient('Onboarding')->request('start', $email)->send();
```

The [ingress client](ingress-client.md) uses Guzzle by default. To replace it, set `ingress.http_client` to a PSR-18 service ID. `request_factory` and `stream_factory` accept PSR-17 service IDs; the request factory supplies both by default. Check that the selected transport sends a bodiless POST **without a Content-Type** for handlers with no input. Symfony's `Psr18Client` can add one, which Restate rejects.

## Hosting services

Install the [matching extension](installation.md#installing-the-extension) and `composer require restate/sdk`. The SDK requires `ext-restate` even when the process never creates an endpoint. If the web tier cannot load it, build a separate ingress-only Composer installation for that tier. Omit the `ingress` block entirely for hosting only.

Register your classes as ordinary Symfony services with autoconfiguration enabled. For example:

```php
namespace App\Restate;

use App\Mailer;
use Restate\Attributes\Handler;
use Restate\Attributes\Service;
use Restate\Context;

#[Service('Onboarding')]
final readonly class Onboarding
{
    public function __construct(private Mailer $mailer) {}

    #[Handler]
    public function start(Context $ctx, string $email): void
    {
        $ctx->run('welcome', fn () => $this->mailer->welcome($email));
        $ctx->sleep(86_400_000);
        $ctx->run('follow-up', fn () => $this->mailer->followUp($email));
    }
}
```

Inside handlers use the context's durable calls and sends. Keep external effects inside durable steps and make them idempotent. See [Services](develop/services.md) for `#[VirtualObject]`, `#[Workflow]` and shared handlers.

### A private listener

Leave `public/index.php` as the web entrypoint. Copy [bin/restate.php](../examples/symfony/bin/restate.php) outside the document root. With Symfony Runtime installed and its Composer plugin enabled, it is just:

```php
use App\Kernel;
use Restate\SymfonyBundle\WorkerApplication;

$_SERVER['SCRIPT_FILENAME'] = __FILE__;
require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return static fn (array $context) => new WorkerApplication(
    new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']),
    $context['RESTATE_WORKER'] ?? 'default',
);
```

This boots your kernel for dependency injection. The SDK handles `/health`, `/discover` and `/invoke/{service}/{handler}` directly, bypassing routing, sessions, firewalls and response listeners. The bundle publishes no web routes. Keep this listener on a private network.

```shell
php bin/console debug:restate
php -d display_errors=0 -d log_errors=1 -d enable_post_data_reading=0 -d post_max_size=0 \
    -S 127.0.0.1:9080 bin/restate.php
# In another terminal, with Restate running on the same host:
restate deployments register http://127.0.0.1:9080 --use-http1.1
```

### Named workers

Every service belongs to one worker. Unassigned services go to `default`, even if it is omitted below. Assign whole services by Symfony service ID (usually the class name):

```yaml
# config/packages/restate.yaml
restate:
    worker_defaults:
        identity_keys: ['%env(RESTATE_IDENTITY_KEY)%']
        logger: monolog.logger.restate
        core_log_level: info
        serialization: { adapter: builtin }
    workers:
        default: ~
        payments:
            services: [App\Restate\Payments, App\Restate\Refunds]
            interceptors: [App\AuditInterceptor]
            error_mapper: App\PaymentErrorMapper
        reports:
            services: [App\Restate\Reports]
            serialization:
                adapter: symfony
                normalization_context: { groups: [read] }
                denormalization_context: { groups: [write] }
```

Alternatively, tag services, including those outside autoconfiguration:

```yaml
# config/services.yaml
services:
    App\Restate\Payments\:
        resource: ../src/Restate/Payments/
        tags: [{ name: restate.service, worker: payments }]
```

An unqualified tag discovers the service without assigning it. Identical assignments agree; conflicts, unknown workers, missing services and duplicate Restate names fail compilation. Worker names start with a letter and may contain letters, digits, `_`, `.` and `-`. `php bin/console debug:restate --worker=payments` shows placement and PHP payload types without resolving keys or constructing handlers. Starting an unknown or empty worker fails.

- Worker settings override defaults. **Identity key lists replace the entire inherited list**. Omit keys only for unsigned traffic. Empty or malformed keys fail; use Symfony env or secrets for `publickeyv1_…` keys. The SDK verifies discovery and invocations, leaving health open. Ingress credentials are separate.
- The default logger is `Psr\Log\LoggerInterface` if available. The example assumes you configured a Monolog channel named `restate`. `core_log_level` controls native logs (`null` disables them). Use `$ctx->logger()` to suppress replayed records; a directly injected logger logs every attempt.
- Tag `HandlerInterceptor` or `RunInterceptor` services with `restate.interceptor`, optionally specifying `worker` and integer `priority`. Matching global and worker tags run first, highest priority outermost, in registration order for ties. Then come `worker_defaults.interceptors`, then the worker's list, in order. A repeated service runs once, even when it implements both interfaces. `error_mapper` names an `ErrorMapper` service. See [Logging and hooks](develop/logging-and-hooks.md).
- Installing [Symfony Serializer](develop/serialization.md#symfony-serializer) alone keeps built-in mapping. `adapter: symfony` uses the enabled `serializer` service and `SymfonyJsonPayloadAdapter`. Each context replaces its inherited context independently. DTO schemas are unknown unless [specified explicitly](develop/serialization.md#json-schema-for-discovery).

### Production

Build and warm the production cache once (`APP_ENV=prod php bin/console cache:warmup`). Run the same image with `RESTATE_WORKER=default` and `RESTATE_WORKER=payments` on separate listeners. A worker is a deployment group, independent of server threads. Selection happens in the front controller, never through an HTTP parameter.

- **FrankenPHP:** use the [example Caddyfile](../examples/symfony/Caddyfile) with a current Symfony Runtime supporting worker mode. Set `WORKER_THREADS` for concurrency. The runtime keeps one endpoint per thread, calls `terminate()` after each response and the application resets Symfony services, including after suspension and failure. Each attempt gets a new non-shared handler definition inheriting its original wiring; other consumers keep the original service. Factories must return fresh objects. Shared dependencies must clear request state via `ResetInterface` or `kernel.reset`. Never keep a handler context across requests.
- **PHP-FPM:** use a dedicated pool, pass `APP_ENV`, `RESTATE_WORKER` and secrets through the pool environment, and set `php_admin_flag[enable_post_data_reading] = off`. With nginx, point every request on the private listener at the same script:

```nginx
server {
    listen 9080;
    client_max_body_size 64m;
    location / {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /app/bin/restate.php;
        fastcgi_request_buffering on;
        fastcgi_read_timeout 610s;
        fastcgi_send_timeout 610s;
        fastcgi_pass 127.0.0.1:9000;
    }
}
```

Register the nginx address with `--use-http1.1`. Buffering gives FPM the length of chunked journals. Size limits for the largest journal, timeouts for the handler's abort timeout, and memory for concurrent attempts. Disable displayed errors, enable logging and avoid output during bootstrap. Load the matching PHP minor and thread safety build (ZTS on FrankenPHP; check FPM separately). See [Serving](serving.md).

**Register once per worker version**, after health checks, at a unique address backed by that version's replicas. Registration belongs to deployment, never boot, warmup or replica startup. When moving a service, register the new destination with it and the new source without it. New invocations use the latest deployment containing that service; omission does not retire the old deployment. Keep the old addresses and code available until pinned invocations, including suspended ones, drain. Then remove the old deployments. Reserve `--force` for local development. See [Deployments and versioning](concepts.md#deployments-and-versioning).
