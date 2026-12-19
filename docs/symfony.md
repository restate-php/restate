# Symfony

> **Preview on main.** The bundle is not in v0.1.0. [Run the checkout from source](tutorials/symfony-checkout.md) or install the preview locally as described below.

Use the [checkout application](../examples/symfony/README.md) to try two workers and a web application built from the same project. You can also use just the ingress client, or just host services. The bundle supports Symfony 7.4 LTS and 8.x on the [SDK's PHP versions](installation.md#requirements), subject to Symfony's own PHP constraints.

## Calling services

For a local trial in an existing Symfony project, start with a clean Composer install. Set `sdk`
to the absolute path of this source checkout. In a subshell, use the same local package repository
as the [isolated installation test](../tests/Symfony/install.sh):

```bash
sdk=/absolute/path/to/restate
(
    COMPOSER_HOME=$(mktemp -d) || exit 1
    export COMPOSER_HOME
    trap 'rm -rf "$COMPOSER_HOME"' EXIT
    php "$sdk/tests/Symfony/composer-local.php" "$sdk/packages" 0.1.0 || exit 1
    composer require 'restate/symfony-bundle:^0.1'
)
```

The helper gives all five source packages the same version for Composer's `self.version` constraints.
The lock file refers to local paths, so keep this trial local. For a released client without the
bundle, use [the ingress package](how-to/communication/ingress.md).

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

Assign whole services to worker names in `config/packages/restate.yaml`. Run `php bin/console debug:restate`
to check placement before registering the listeners. [Worker settings and defaults](reference/symfony-configuration.md).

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

**Register once per worker version**, after health checks, at a unique address backed by that version's replicas. Registration belongs to deployment, never boot, warmup or replica startup. When moving a service, register the new destination with it and the new source without it. New invocations use the latest deployment containing that service; omission does not retire the old deployment. Keep the old addresses and code available until pinned invocations, including suspended ones, drain. Then remove the old deployments. Reserve `--force` for local development. See [Deployments and versioning](explanation/deployment-versioning.md).
