# How-to guides

These recipes assume you know what an endpoint and an invocation are. For a guided introduction,
start with [your first handler](../tutorials/first-service.md).

## Install and serve

- [Install the extension and SDK](../installation.md#installing-the-extension) with PIE, Docker, source or Nix.
- [Run with local PHP](installation/local-php.md) and [register a deployment](../serving.md#registering-the-deployment).
- [Use PHP-FPM](deployment/php-fpm.md), [FrankenPHP workers](deployment/frankenphp.md) or [a PSR-15 framework](deployment/psr-15.md).
- [Validate signed requests](deployment/identity.md) and [deploy without breaking in-flight invocations](deployment/upgrade.md).
- [Diagnose installation, registration and runtime errors](../troubleshooting.md).

## Write handlers

- [Define a service with attributes or builders](services/define.md) and [inject dependencies](services/define.md#inject-dependencies).
- [Make external calls durable](services/side-effects.md), [avoid duplicate payments](services/side-effects.md#avoid-duplicate-charges)
  and [limit retries or handle a decline](services/side-effects.md#handle-a-decline).
- [Schedule recurring work](services/recurring-work.md), [add replay-aware logging](../develop/logging-and-hooks.md#logging-from-handlers)
  or [map application exceptions](../develop/errors.md#mapping-exceptions-with-an-error-mapper).
- [Use DTOs, customise schemas and configure serializers](serialization/payloads.md).

## Communicate and wait

- [Call an endpoint from PHP](communication/ingress.md) using the extension-free ingress client.
- [Call, send or delay a message in a handler](communication/calls.md) and [cancel a scheduled invocation](communication/calls.md#cancel-a-scheduled-invocation).
- [Run calls concurrently and time out a wait](communication/concurrency.md).
- [Collect an approval or receive a webhook](workflows/approval.md).

## Test and integrate

- [Use PHPUnit and test recovery](testing/phpunit.md), [run without containers](testing/native.md)
  or [reuse an existing test environment](testing/external.md).
- **Preview on main:** [test multiple endpoints](testing/multiple-endpoints.md), [inject the Symfony client](../symfony.md#calling-services),
  [host a private listener](../symfony.md#a-private-listener) or [deploy Symfony workers](../symfony.md#production).

[All examples](../../examples/README.md) · [API reference](../reference/README.md) · [Documentation](../README.md)
