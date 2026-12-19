# Symfony worker configuration

**Preview on main.** [Hosting prerequisites](../symfony.md#hosting-services) · [Working configuration](../../examples/symfony/config/packages/restate.yaml).

Every service belongs to one worker. Unassigned services go to `default`, even if it is omitted below. Assign whole services by Symfony service ID (usually the class name):

```yaml
# config/packages/restate.yaml
restate:
    worker_defaults:
        identity_keys: ['%env(RESTATE_IDENTITY_KEY)%']
        logger: monolog.logger.restate
        core_log_level: info
        serialization: { adapter: builtin }
    workers:
        default: ~
        payments:
            services: [App\Restate\Payments, App\Restate\Refunds]
            interceptors: [App\AuditInterceptor]
            error_mapper: App\PaymentErrorMapper
        reports:
            services: [App\Restate\Reports]
            serialization:
                adapter: symfony
                normalization_context: { groups: [read] }
                denormalization_context: { groups: [write] }
```

Alternatively, tag services, including those outside autoconfiguration:

```yaml
# config/services.yaml
services:
    App\Restate\Payments\:
        resource: ../src/Restate/Payments/
        tags: [{ name: restate.service, worker: payments }]
```

An unqualified tag discovers the service without assigning it. Identical assignments agree; conflicts, unknown workers, missing services and duplicate Restate names fail compilation. Worker names start with a letter and may contain letters, digits, `_`, `.` and `-`. `php bin/console debug:restate --worker=payments` shows placement and PHP payload types without resolving keys or constructing handlers. Starting an unknown or empty worker fails.

- Worker settings override defaults. **Identity key lists replace the entire inherited list**. Omit keys only for unsigned traffic. Empty or malformed keys fail; use Symfony env or secrets for `publickeyv1_…` keys. The SDK verifies discovery and invocations, leaving health open. Ingress credentials are separate.
- The default logger is `Psr\Log\LoggerInterface` if available. The example assumes you configured a Monolog channel named `restate`. `core_log_level` controls native logs (`null` disables them). Use `$ctx->logger()` to suppress replayed records; a directly injected logger logs every attempt.
- Tag `HandlerInterceptor` or `RunInterceptor` services with `restate.interceptor`, optionally specifying `worker` and integer `priority`. Matching global and worker tags run first, highest priority outermost, in registration order for ties. Then come `worker_defaults.interceptors`, then the worker's list, in order. A repeated service runs once, even when it implements both interfaces. `error_mapper` names an `ErrorMapper` service. See [Logging and hooks](../develop/logging-and-hooks.md).
- Installing [Symfony Serializer](../develop/serialization.md#symfony-serializer) alone keeps built-in mapping. `adapter: symfony` uses the enabled `serializer` service and `SymfonyJsonPayloadAdapter`. Each context replaces its inherited context independently. DTO schemas are unknown unless [specified explicitly](../develop/serialization.md#json-schema-for-discovery).
