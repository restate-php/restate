# SDK exceptions

Every exception the SDK throws for you to handle implements the marker interface `Restate\Exception`, so `catch (\Restate\Exception $e)` catches all of them, and never a suspension.

| Exception | Package | Thrown when |
| --- | --- | --- |
| `Restate\TerminalError` | `restate/common` | You throw it to fail an invocation or run without retries. The SDK throws it for a terminal failure of a call, awakeable, signal, promise or run, and for a cancellation (409). The ingress client throws it when the invocation failed. |
| `Restate\RetryableError` | `restate/sdk` | You throw it to request a retry, optionally with a delay, status code and metadata. |
| `Restate\PauseError` | `restate/sdk` | You throw it to pause the invocation. |
| `Restate\JsonMappingException` | `restate/common` | A JSON value does not fit the declared PHP type (a DTO, enum or scalar), for example when a typed call result or an ingress response is decoded. Handler input that does not fit becomes a terminal `400` instead. |
| `Restate\UnsupportedJsonSchemaException` | `restate/sdk` | No JSON Schema provider can describe a handler's input or output type. Custom providers throw it to pass to the next one ([JSON Schema for discovery](../develop/serialization.md#json-schema-for-discovery)). |
| `Restate\DurableFutureAggregateException` | `restate/sdk` | Every future passed to `$ctx->any()` failed (or it got none); `failures()` lists them ([Durable Futures](../develop/concurrency.md)). |
| `Restate\BackendUnavailableException` | `restate/sdk` | Building the endpoint, when the Restate PHP extension is not loaded or does not match the SDK version ([Installation](../installation.md#checking-that-it-loads)). |
| `Restate\Ingress\IngressException` | `restate/ingress` | An ingress request failed for a reason other than the invocation's own failure: no response, a refusal by Restate (unknown service, unknown invocation), or an undecodable response ([Errors](../ingress-client.md#errors)). |
| `Restate\Testing\TestEnvironmentException` | `restate/testing` | The test environment could not start or be used: no container runtime, a container or endpoint that does not start, a Restate server that does not become ready ([When the environment does not start](../develop/testing.md#when-the-environment-does-not-start)). |
| `Restate\Testing\DeploymentRegistrationException` | `restate/testing` | Restate refused to register the test endpoint, for example because discovery failed. Extends `TestEnvironmentException`; `responseBody()` has Restate's reason. |

The SDK also uses an internal `Restate\Internal\BackendException` (it implements `Restate\Exception` too) for failures of the extension, such as a journal mismatch or a feature the Restate server is too old for. It fails the attempt, and Restate retries it. Do not catch it specifically.

PHP's own exceptions are not wrapped: invalid arguments throw `\InvalidArgumentException`, and a serializer's `\JsonException` propagates as it is.
