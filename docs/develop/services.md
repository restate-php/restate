# Services

This page shows how to write Restate services in PHP: the three service types, the two ways to define them (attributes and builders), what a handler may look like, the context it receives, and how to put services on an endpoint.

## Service types

A Restate application is made of services, and each service has handlers that Restate invokes. Restate has three service types ([Services](https://docs.restate.dev/foundations/services) explains them in depth):

| Type | Use it for | Handlers | State |
| --- | --- | --- | --- |
| Basic Service | Stateless work: calling APIs, orchestrating other services, sagas | Any number; invocations run in parallel | None |
| Virtual Object | An entity addressed by a key, such as a user, a cart or a counter | Exclusive handlers (one at a time per key) and shared handlers (concurrent, read-only) | Key-value state per key |
| Workflow | A process that runs exactly once per key, such as a signup or an order | One `run` handler, executed once per key, plus shared handlers to query or signal it | Key-value state per key, durable promises |

Pick a Basic Service unless you need state or one-at-a-time access per key (Virtual Object), or a run-once process that other handlers interact with while it runs (Workflow).

In PHP each type has an attribute (`#[Service]`, `#[VirtualObject]`, `#[Workflow]` in `Restate\Attributes`) and a builder (`Restate\Service`, `Restate\VirtualObject`, `Restate\Workflow`). Both produce the same `Restate\ServiceDefinition`, and an endpoint accepts either style.

## Defining services with attributes

Mark a class with exactly one service type attribute, and each handler method with `#[Handler]`. Only public methods with `#[Handler]` become handlers. The handler name defaults to the method name; pass a name to override it.

A Basic Service:

```php
<?php

use Restate\Attributes as Restate;
use Restate\Context;

#[Restate\Service('Hello')]
final class Hello
{
    #[Restate\Handler]
    public function greet(Context $ctx, string $name): string
    {
        return "Hello {$name}";
    }
}
```

A Virtual Object. Handlers are exclusive by default; add `#[Shared]` for a shared handler:

```php
<?php

use Restate\Attributes as Restate;
use Restate\ObjectContext;
use Restate\ObjectSharedContext;

#[Restate\VirtualObject('Counter')]
final class Counter
{
    #[Restate\Handler]
    public function add(ObjectContext $ctx, int $amount): int
    {
        $value = $ctx->get('value'); // decoded JSON, or null for a key without a value
        $value = (is_int($value) ? $value : 0) + $amount;
        $ctx->set('value', $value);

        return $value;
    }

    #[Restate\Handler]
    #[Restate\Shared]
    public function get(ObjectSharedContext $ctx): int
    {
        $value = $ctx->get('value');

        return is_int($value) ? $value : 0;
    }
}
```

A Workflow. The handler named `run` is the workflow itself; every other handler must be `#[Shared]`:

```php
<?php

use Restate\Attributes as Restate;
use Restate\WorkflowContext;
use Restate\WorkflowSharedContext;

#[Restate\Workflow('EmailStatus')]
final class EmailStatus
{
    #[Restate\Handler]
    public function run(WorkflowContext $ctx, string $email): bool
    {
        $ctx->set('status', 'waiting for verification');
        $verified = $ctx->promise('email-verified')->value();
        $ctx->set('status', 'done');

        return $verified === true;
    }

    #[Restate\Handler]
    #[Restate\Shared]
    public function verify(WorkflowSharedContext $ctx, bool $verified): void
    {
        $ctx->promise('email-verified')->resolve($verified);
    }

    #[Restate\Handler]
    #[Restate\Shared]
    public function status(WorkflowSharedContext $ctx): ?string
    {
        return $ctx->get('status');
    }
}
```

`#[Shared]` has no effect on a Basic Service handler. A class with no service type attribute, or with more than one, is rejected, as is a method with two `#[Handler]` attributes.

To get the `ServiceDefinition` of an attributed object yourself (for example to add interceptors, see [Service configuration](../reference/service-configuration.md)), call `Restate\Reflection\ServiceReflector::fromObject(new Hello())`. You do not need it to serve the object: endpoints reflect attributed objects for you. [`examples/attribute-greeter.php`](../../examples/attribute-greeter.php) is a complete endpoint in this style, [`examples/greeter.php`](../../examples/greeter.php) one with a builder.

## Defining services with builders

Builders define the same services with closures, without a class. Each builder is immutable: every method returns a new builder.

```php
<?php

use Restate\Context;
use Restate\ObjectContext;
use Restate\ObjectSharedContext;
use Restate\Service;
use Restate\VirtualObject;
use Restate\Workflow;
use Restate\WorkflowContext;
use Restate\WorkflowSharedContext;

$greeter = Service::new('Hello')
    ->handler('greet', static fn (Context $ctx, string $name): string => "Hello {$name}");

$counter = VirtualObject::new('Counter')
    ->handler('add', static function (ObjectContext $ctx, int $amount): int {
        $value = $ctx->get('value'); // decoded JSON, or null for a key without a value
        $value = (is_int($value) ? $value : 0) + $amount;
        $ctx->set('value', $value);

        return $value;
    })
    ->sharedHandler('get', static function (ObjectSharedContext $ctx): int {
        $value = $ctx->get('value');

        return is_int($value) ? $value : 0;
    });

$signup = Workflow::new('EmailStatus')
    ->run(static function (WorkflowContext $ctx, string $email): bool {
        $ctx->set('status', 'waiting for verification');
        $verified = $ctx->promise('email-verified')->value();
        $ctx->set('status', 'done');

        return $verified === true;
    })
    ->sharedHandler('verify', static function (WorkflowSharedContext $ctx, bool $verified): void {
        $ctx->promise('email-verified')->resolve($verified);
    })
    ->sharedHandler('status', static fn (WorkflowSharedContext $ctx): ?string => $ctx->get('status'));
```

| Builder | Handler methods |
| --- | --- |
| `Service::new($name)` | `handler($name, $callback)` |
| `VirtualObject::new($name)` | `handler($name, $callback)` (exclusive), `sharedHandler($name, $callback)` |
| `Workflow::new($name)` | `run($callback)`, `sharedHandler($name, $callback)` |

Every handler method also takes `$input` and `$output` (a `Restate\Payload`, see [Content types](serialization.md#content-types)), `$documentation`, `$metadata`, `$invocationRetryPolicy` and `$invocationConfiguration` as named arguments. `->definition()` returns the `ServiceDefinition`; endpoints accept the builder itself, so you rarely need it.

Names are checked when you define them:

- Service names start with a letter (or `_` and a letter or digit) and may contain letters, digits, `_`, `.` and `-`. Handler names are the same without `.` and `-`.
- A handler name may appear once per service.
- A Workflow must have a `run` handler, and may not use the names `workflowSubmit`, `workflowAttach` or `workflowOutput`, which Restate reserves.

Invalid definitions throw `\InvalidArgumentException` when you define the service (for an attributed class, when it is reflected, at the latest in the endpoint's `build()`), not when Restate first invokes it.

## Handler signatures

Handlers accept a context and at most one input. [Signature rules and wire types](../reference/contexts.md).

## Handler contexts

The [context matrix](../reference/contexts.md#handler-contexts) lists the capabilities available to each handler kind.

## The invocation request

`$ctx->request()` returns the request that started the invocation, as a read-only `Restate\Request`:

```php
$request = $ctx->request();

$request->id;              // invocation id ("inv_…"), the same across retries and suspensions
$request->target;          // Restate\Target: serviceName(), handlerName(), key()
$request->headers;         // the caller's headers, lowercase names; $request->header('X-Tenant') ignores case
$request->attemptHeaders;  // HTTP headers of this attempt's request from Restate; they change between attempts
$request->body;            // raw input bytes, before the input serializer and any journal value codec
$request->idempotencyKey;  // the idempotency key the invocation was submitted with, or null
$request->scope;           // the scope it was submitted with, or null
$request->limitKey;        // the limit key it was submitted with, or null
```

Everything except `attemptHeaders` is the same on every attempt. Because the attempt headers change, do not base handler logic on them; they are meant for things like tracing ([Tracing](logging-and-hooks.md#tracing)).

## Documentation and metadata

Services and handlers can carry documentation and metadata. Restate shows both in its UI and admin API after you register the deployment, and generates OpenAPI from them; the SDK itself only publishes them during discovery.

- `documentation` is free text.
- `metadata` is a map of string keys to string values. Anything else throws `\InvalidArgumentException`.

```php
<?php

use Restate\Attributes as Restate;
use Restate\Context;

#[Restate\Service('Hello', documentation: 'Hello service.', metadata: ['domain' => 'examples'])]
final class Hello
{
    #[Restate\Handler('greet', documentation: 'Greets a person.', metadata: ['owner' => 'sdk'])]
    public function greet(Context $ctx, string $name): string
    {
        return "Hello {$name}";
    }
}
```

The builders take the same named arguments:

```php
<?php

use Restate\Context;
use Restate\Service;

$greeter = Service::new('Hello', documentation: 'Hello service.', metadata: ['domain' => 'examples'])
    ->handler(
        'greet',
        static fn (Context $ctx, string $name): string => "Hello {$name}",
        documentation: 'Greets a person.',
        metadata: ['owner' => 'sdk'],
    );
```

Handler input and output schemas and content types can be set explicitly with `#[Input]` and `#[Output]` (or `Payload` arguments on the builders); when you don't, the SDK infers JSON Schema from the parameter and return types. See [JSON Schema for discovery](serialization.md#json-schema-for-discovery) and [Content types](serialization.md#content-types).

## Service configuration

Restate reads settings during discovery. Handler settings override service defaults.
[Configuration example](../reference/service-configuration.md).

### `InvocationRetryPolicy`

Controls retries of a failed attempt. [Intervals, limits and exhaustion](../reference/service-configuration.md#invocationretrypolicy).

### `InvocationConfiguration`

Controls timeouts, retention, preload and ingress access. [Option types and constraints](../reference/service-configuration.md#invocationconfiguration).

### Interceptors, error mappers and serializers

Use a service builder or a reflected definition to override endpoint-wide behaviour for one service.
[Service-level hooks and defaults](../reference/service-configuration.md#interceptors-error-mappers-and-serializers).

## Service instances and dependencies

`Endpoint::serve([new Hello($repository)])` binds the handlers to one object for the endpoint's lifetime. Under `php -S` or PHP-FPM that is one request. Under a long-lived worker such as FrankenPHP worker mode it is many, so dependencies like database connections or tenant-scoped clients would leak from one invocation to the next.

Bind the class instead, with a factory or a PSR-11 container. The endpoint then creates a new instance for every attempt:

```php
<?php

use Restate\Endpoint;
use Restate\Request;

// $clients: your tenant-aware client registry; $container: any PSR-11 container
$endpoint = Endpoint::builder()
    // A factory gets the invocation's request (target, headers, id).
    ->bind(Hello::class, static fn (Request $request): Hello => new Hello($clients->forTenant($request->header('x-tenant'))))
    // Classes bound without a factory come from the container: get(Checkout::class) per attempt.
    ->container($container)
    ->bind(Checkout::class)
    ->services([Payments::class, new Counter()])
    ->build();
```

- **One instance per attempt, not per invocation.** Each attempt is one HTTP request from Restate, so a retried or resumed invocation gets a fresh instance. The instance is created right before the handler runs, inside the [interceptors](logging-and-hooks.md#interceptors).
- **Failures.** A factory or container that throws fails the attempt like a handler exception, and goes through the error mapper.
- **The container decides.** Whether `get()` returns a new object each time is the container's configuration (a non-shared service, or a container reset between requests).
- **No instance for discovery.** Building the endpoint and answering discovery never instantiate the class: names, handler kinds, payloads and schemas come from its attributes and method signatures.
- **Checked at build time.** `build()` rejects a class bound without a factory when no container is configured, or one the container does not have.

`ServiceReflector::fromClass(Hello::class, $factoryOrContainer)` returns the `ServiceDefinition` directly, as `fromObject()` does for an instance.

## Putting services on an endpoint

An endpoint is the HTTP entry point Restate sends invocations to. It accepts builders, `ServiceDefinition`s, attributed objects and (through the builder) attributed classes.

For a plain PHP entrypoint (`php -S`, PHP-FPM, FrankenPHP without worker mode), `Endpoint::serve()` builds the endpoint and answers the current request:

```php
<?php

use Restate\Endpoint;

require __DIR__ . '/vendor/autoload.php';

Endpoint::serve([new Hello(), new Counter(), new EmailStatus()]);
```

For more options, use the builder. `Endpoint::builder()` is immutable like the service builders; `build()` returns the endpoint:

```php
<?php

use Restate\Endpoint;

require __DIR__ . '/vendor/autoload.php';

// $counter and $signup: the builders from "Defining services with builders"; $logger: any PSR-3 logger
$endpoint = Endpoint::builder()
    ->services([new Hello(), $counter])
    ->bind($signup)
    ->logger($logger)
    ->build();

$endpoint->handle($_SERVER, (string) file_get_contents('php://input'));
```

| Builder method | Purpose |
| --- | --- |
| `bind($service, $factory = null)` | Adds one service; a class name may get a factory |
| `services($services)` | Adds several services |
| `container($container)` | PSR-11 container for classes bound without a factory |
| `identityKeys($keys)` | Accept only requests signed by your Restate server ([Request identity validation](../how-to/deployment/identity.md)) |
| `logger($logger, $coreLogLevel)` | PSR-3 logger ([Logging](logging-and-hooks.md#logging)) |
| `interceptor(...$interceptors)` | Interceptors for every service ([Interceptors](logging-and-hooks.md#interceptors)) |
| `errorMapper($mapper)` | Error mapper for every service ([Error mapper](errors.md#mapping-exceptions-with-an-error-mapper)) |
| `defaultSerde($serde)`, `journalValueCodec($codec)`, `jsonPayloads($options)` | Serialization ([Serialization](serialization.md)) |

`build()` throws `\InvalidArgumentException` for an invalid configuration and `Restate\BackendUnavailableException` when the Restate PHP extension is not loaded or does not match the SDK.

For frameworks that speak PSR-7, `Endpoint::psr($services, $responseFactory)` returns a PSR-15 request handler. `Endpoint::serve()` and `Endpoint::psr()` also take `identityKeys:` and `logger:` named arguments.

The [serving guide](../serving.md) covers the rest: PHP-FPM, FrankenPHP worker mode, PSR-15, and the PHP settings an endpoint needs.

## Design notes

- [Public API Boundary](../decisions/0016-public-api-boundary.md)
- [Handler Instantiation](../decisions/0018-handler-instantiation.md)
