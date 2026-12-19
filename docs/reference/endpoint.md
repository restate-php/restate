# Endpoint API

`Restate\Endpoint` requires a compatible extension at construction. An absent backend or contract
mismatch raises `BackendUnavailableException`. [Compatibility](../compatibility.md#versions).

| Method | Result |
| --- | --- |
| `Endpoint::serve($services, $identityKeys = null, $logger = null)` | Reads the current request and emits the response; `void` |
| `Endpoint::psr($services, $responseFactory, …)` | PSR-15 request handler |
| `Endpoint::fromServices($services, …)` | A built `Endpoint` |
| `Endpoint::builder()` | `EndpointBuilder` for factories, container, codecs, hooks and identity keys |
| `$endpoint->handleRequest($server, $body)` | `EndpointResponse` without emission |
| `$endpoint->handle($server, $body)` | Emits the response; `void` |

Health uses `/health`, discovery `/discover`, and handler attempts `/invoke/{service}/{handler}`.
The public ingress URL is different. [Full signatures](api.md) · [HTTP responses](../serving.md#error-responses) · [Examples](../../examples/serving/README.md).
