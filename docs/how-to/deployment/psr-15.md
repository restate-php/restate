# Serve a PSR-15 endpoint

Use a private listener. Supply a PSR-17 response factory and let the framework emit the response.
Route discovery, invocation and health paths to the same handler without parsing or rewriting the body.

```php
$handler = \Restate\Endpoint::psr($services, $responseFactory);
```

In Slim, register a catch-all on the dedicated application:

```php
$app->any('/{path:.*}', static fn (\Psr\Http\Message\ServerRequestInterface $request) => $handler->handle($request));
```

In Mezzio with FastRoute, register the handler directly (adapt the wildcard to your router):

```php
$app->any('/{path:.*}', $handler, 'restate.endpoint');
```

Set the [PHP options](../../reference/php-settings.md), check `/health` from Restate's network and
[register the private URL](../../serving.md#registering-the-deployment). If registration succeeds but calls fail,
check that middleware hasn't consumed the request stream or changed the protocol content type.
The [runnable PSR-7 example](../../../examples/serving/README.md) includes the response emitter.
Run `just test examples-install` from the repository root to verify both routes with separate
Composer installations of Slim and Mezzio.
