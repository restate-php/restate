# Handler signatures and contexts

The context is supplied by the SDK. It is valid for one attempt. [Public signatures](api.md).

A handler is a method or closure with:

1. **A context as its first parameter**, typed as one of the context interfaces (see [Handler contexts](#handler-contexts)).
2. **At most one input parameter.** Restate passes the request body, decoded from JSON into the declared type. Without an input parameter, the handler takes no input. To accept several values, take an array or a DTO ([DTOs and enums](../develop/serialization.md#dtos-and-enums)).
3. **An optional return value**, the handler's output, encoded to JSON. A `void` or `never` return type means no output.

| Signature | Input | Output |
| --- | --- | --- |
| `greet(Context $ctx, Person $person): Greeting` | JSON mapped to the `Person` DTO | the `Greeting` DTO as JSON |
| `ping(Context $ctx): void` | none | none |
| `echo(Context $ctx, mixed $value): mixed` | any JSON value | any JSON value |

The declared input and output types also produce the JSON Schema Restate shows for the handler ([JSON Schema for discovery](../develop/serialization.md#json-schema-for-discovery)). A handler without a context parameter, or with two input parameters, is rejected when you define it.

## Handler contexts

Every handler takes a context as its first parameter. The contexts are interfaces; the SDK creates the context for each attempt, and there is no implementation for you to construct. Each kind of handler receives a different one:

| Handler | Context | Adds |
| --- | --- | --- |
| Basic Service handler | `Context` | calls, sends, `run`, sleeps, awakeables, signals, deterministic random values |
| Virtual Object shared handler | `ObjectSharedContext` (extends `Context`) | `key()`, `get()`, `stateKeys()` |
| Virtual Object exclusive handler | `ObjectContext` (extends `ObjectSharedContext`) | `set()`, `clear()`, `clearAll()` |
| Workflow shared handler | `WorkflowSharedContext` (extends `ObjectSharedContext`) | `promise()`, `promiseFuture()` |
| Workflow `run` handler | `WorkflowContext` (extends `WorkflowSharedContext` and `ObjectContext`) | |

A handler may declare any context that its own context extends, for example `Context` for an exclusive handler that only calls other services. A handler that declares a context with more capabilities than its kind receives, such as `ObjectContext` on a shared handler, is rejected when the service is defined, instead of failing every invocation with a `TypeError`.

What a context hands out is an interface too: `DurableFuture`, `Awakeable`, `DurablePromise`, `InvocationHandle` and `SignalHandle`. The future combinators are context methods (`$ctx->all()`, `$ctx->race()`, `$ctx->any()`, `$ctx->allSettled()`, `$ctx->waitCompleted()`, `$ctx->select()`, see [Durable Futures](../develop/concurrency.md)), so a test double of a context controls them as well.

Everything under the `Restate\Internal` namespace is internal and may change in any release. Use only the public classes and interfaces.
