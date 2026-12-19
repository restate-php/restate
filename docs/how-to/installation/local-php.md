# Run a service with local PHP

You need PHP 8.4, 8.5 or 8.6 with the Restate extension ([Installation](../../installation.md)), Composer, and a
Restate server ([`restate-server`](https://docs.restate.dev/installation), or the Docker image).

```bash
mkdir greeter && cd greeter
composer require restate/sdk
```

Write the endpoint, `index.php`:

```php
<?php

require __DIR__ . '/vendor/autoload.php';

use Restate\Attributes as Restate;
use Restate\Context;
use Restate\Endpoint;

#[Restate\Service('Hello')]
final class Hello
{
    #[Restate\Handler]
    public function greet(Context $ctx, string $name): string
    {
        $ctx->sleep(1_000);

        return "Hello {$name}";
    }
}

Endpoint::serve([new Hello()]);
```

Serve it with PHP's built-in server. The [serving guide](../../serving.md#running-with-php--s) explains the flags:

```bash
PHP_CLI_SERVER_WORKERS=4 php -d display_errors=0 -d enable_post_data_reading=0 -d post_max_size=0 -S 127.0.0.1:9080 index.php
```

In a second terminal, start Restate, register the endpoint, and call the handler through Restate:

```bash
restate-server
```

```bash
# In a third terminal. PHP's built-in server speaks HTTP/1.1 only, hence use_http_11.
curl localhost:9070/deployments --json '{"uri": "http://localhost:9080", "use_http_11": true}'
curl localhost:8080/Hello/greet --json '"Mary"'    # "Hello Mary"
```

If Restate runs in Docker instead, start it with
`docker run --rm -p 8080:8080 -p 9070:9070 --add-host=host.docker.internal:host-gateway docker.restate.dev/restatedev/restate:1.8.1`,
bind PHP to `0.0.0.0:9080` instead, and register `http://host.docker.internal:9080`: inside the container, `localhost` is the container itself.

Stop both processes with Ctrl-C. [Builder equivalent](../../../examples/greeter.php) · [Register an endpoint](../../serving.md#registering-the-deployment).
