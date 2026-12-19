# Explanation

Start with [how Restate runs PHP handlers](../concepts.md) for the path from an HTTP client to a service.

## Execution and recovery

- [What makes execution durable?](durable-execution.md)
- [How the journal prevents repeated work](journal-and-replay.md)
- [Why the PHP request ends](suspension.md)
- [Why replay requires deterministic handlers](determinism.md)
- [Why deployments are immutable](deployment-versioning.md)

## Designing a service

- [Basic Service, Virtual Object or Workflow?](service-types.md)
- [What runs concurrently?](concurrency.md)
- [Awakeable, signal or durable promise?](external-events.md)
- [Why a PHP type, JSON schema and serializer can differ](serialization.md)
- [Request/response mode and the cost of long journals](request-response-model.md)

[Try it in a tutorial](../tutorials/README.md) · [Look up an API](../reference/README.md) · [Documentation](../README.md)
