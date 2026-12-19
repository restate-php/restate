# Define a service and inject dependencies

Install [the SDK](../../installation.md) and load Composer's autoloader in your endpoint script.
Choose one definition for `Hello/greet` per endpoint.

## Use attributes

Put `#[\Restate\Attributes\Service('Hello')]` on the class and `#[\Restate\Attributes\Handler]` on
the public `greet` method. Pass the object to `Endpoint::serve()`. Use the
[complete class](../../../examples/attribute-greeter.php) if your handler needs constructor injection.

## Use a builder

For a closure, bind its name when defining the service:

```php
use Restate\Context;
use Restate\Endpoint;
use Restate\Service;

$hello = Service::new('Hello')
    ->handler('greet', static fn (Context $ctx, string $name): string => "Hello {$name}");
Endpoint::serve([$hello]);
```

## Inject dependencies

Pass long-lived, stateless clients to the constructor as in [the quickstart](../../../examples/quickstart/serve.php).
If a worker needs a fresh object per attempt, use a factory instead of a shared instance:

```php
$endpoint = Endpoint::builder()
    ->bind(MyService::class, static fn (\Restate\Request $request) => new MyService($clients->forRequest($request)))
    ->build();
$endpoint->handle($_SERVER, (string) file_get_contents('php://input'));
```

Here `MyService` is your attributed class and `$clients` is your factory. For a PSR-11 container, see
[service lifetimes](../../develop/services.md#service-instances-and-dependencies).

[Register either Hello example](../../../examples/README.md#run-a-native-example), then
`curl localhost:8080/Hello/greet --json '"Mary"'` should return `"Hello Mary"`.
[Handler signatures](../../reference/contexts.md) · [Builder methods](../../develop/services.md#defining-services-with-builders).
