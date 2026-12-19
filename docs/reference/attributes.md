# Attributes

Namespace: `Restate\Attributes` (`restate/sdk`). [Constructor signatures](api.md).

| Attribute | Target | Effect |
| --- | --- | --- |
| `Service` | Class | Stateless Basic Service |
| `VirtualObject` | Class | Keyed state, exclusive handlers by default |
| `Workflow` | Class | Keyed `run` and shared handlers |
| `Handler` | Public method | Exposes a handler; defaults to the PHP method name |
| `Shared` | Handler method | Read-only access to keyed state; required on workflow handlers other than `run` |
| `Input`, `Output` | Handler method | Override [payload metadata](../develop/serialization.md#content-types) or serializer for the indicated direction |

A class has exactly one service type. Handler names must be unique. Invalid definitions fail at
reflection time. [Context constraints](contexts.md) · [Options](service-configuration.md) · [Example](../../examples/attribute-greeter.php).
