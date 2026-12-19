# Service builders

Namespace: `Restate` (`restate/sdk`). `Service::new()`, `VirtualObject::new()` and `Workflow::new()`
accept the name, documentation, metadata, invocation retry policy and invocation configuration.

| Builder | Ordinary handler | Shared handler |
| --- | --- | --- |
| `Service` | `handler($name, $callback)` | — |
| `VirtualObject` | `handler($name, $callback)` | `sharedHandler($name, $callback)` |
| `Workflow` | `run($callback)` | `sharedHandler($name, $callback)` |

Callbacks follow the same [signature rules](contexts.md) as attributed methods. Handlers accept
optional `input` and `output` payloads. `definition()` returns the `ServiceDefinition`; endpoints
accept a builder directly. [Full signatures](api.md) · [Definition constraints](../develop/services.md#defining-services-with-builders) · [Example](../../examples/greeter.php).
