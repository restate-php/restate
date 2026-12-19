# Reference

[Public PHP signatures and defaults](api.md) · [Compatibility and release availability](../compatibility.md) · [Feature status and evidence](../status.md)

## Handler API

| Area | Lookup |
| --- | --- |
| Definitions | [Attributes](attributes.md), [builders](builders.md), [contexts and signatures](contexts.md), [request](../develop/services.md#the-invocation-request) |
| Configuration | [Service and handler options](service-configuration.md), [retry policies](retry-policies.md), [exceptions](exceptions.md) |
| Execution | [Steps, time and random values](../develop/durable-steps.md), [state](../develop/state.md), [timers](../develop/timers.md) |
| Messaging | [Clients and targets](../develop/communication.md), [handles](../develop/communication.md#invocation-handles), [scopes](../develop/communication.md#scopes-and-limit-keys) |
| Waiting | [Futures and combinators](futures.md), [awakeables, signals and promises](../develop/external-events.md) |
| Payloads | [Type mapping and schemas](../develop/serialization.md), [serializer precedence](serialization.md), [journal codecs](../develop/serialization.md#journal-value-codecs) |
| Observability | [Logging](../develop/logging-and-hooks.md), [interceptors](../develop/logging-and-hooks.md#interceptors) |

## Endpoints and clients

- [Endpoint API](endpoint.md), [PHP settings](php-settings.md), [HTTP error responses](../serving.md#error-responses)
- [Ingress client](../ingress-client.md): connection parameters, calls, sends, workflow handles and failures
- [Test harness](testing.md), [endpoint settings](../develop/testing.md#configuring-the-endpoint), [lifecycle controls](testing.md#lifecycle-and-failure-controls), [environment variables](testing-environment.md)
- [Symfony configuration](symfony-configuration.md) — **preview on main**, as are [named listeners](../how-to/testing/multiple-endpoints.md)

[Documentation](../README.md) · [Task guides](../how-to/README.md)
