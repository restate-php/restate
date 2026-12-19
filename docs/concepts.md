# How Restate runs PHP handlers

This page follows a request from a client to your PHP handler. It explains why one invocation can
run the same PHP code several times, and what that means for deployment. To watch it happen,
try the [crash recovery tutorial](tutorials/durable-execution.md).

## Services, handlers and invocations

Your business logic lives in **services**. Each **handler** is a PHP method or a closure. A service
can be a [Basic Service, Virtual Object or Workflow](explanation/service-types.md). One PHP application,
the **endpoint**, serves one or more services over HTTP.

The Restate Server sits in front of your endpoint, like a reverse proxy. Clients never call PHP directly: they call Restate, and Restate calls your endpoint.

```mermaid
flowchart LR
    client[Client] -- "POST :8080/Greeter/greet" --> ingress
    subgraph restate[Restate Server]
        ingress[Ingress :8080]
        admin[Admin API :9070]
    end
    ingress -- "HTTP: one request per attempt" --> php[PHP endpoint :9080]
    you[You] -- "register http://…:9080" --> admin
    admin -- "GET /discover" --> php
```

| Port | What it is |
| --- | --- |
| 8080 | Restate's **ingress**: clients call handlers here, for example `POST /Greeter/greet` or `POST /Counter/my-key/add` for a Virtual Object |
| 9070 | Restate's **admin API**: you register endpoints, inspect and manage invocations |
| 9080 | Your PHP endpoint (any port works; 9080 is the convention). Only Restate needs to reach it |

Before Restate can call your handlers, you **register** the endpoint as a **deployment**: you give the admin API the endpoint's URL, and Restate calls the endpoint's `/discover` path to learn which services and handlers it serves ([Registering the deployment](serving.md#registering-the-deployment)).

Each request to run a handler is an **invocation**. Restate gives it an id (`inv_…`), stores it, and tracks it until it completes, retrying it through crashes and failures ([Key concepts](https://docs.restate.dev/foundations/key-concepts)).

## The journal and replay

An invocation can take many attempts. PHP starts at the top each time, but the SDK reads completed
actions from [the journal](explanation/journal-and-replay.md) instead of issuing them again.

## Request/response mode and suspension

When the next result isn't available, the SDK ends the request. Restate can wait hours without
holding a PHP worker. [Follow an invocation across three requests](explanation/suspension.md).

## Determinism

The journal only makes sense if replay reaches actions in the same order. Time, randomness and
external data can all change that order. [How to keep replay deterministic](explanation/determinism.md).

## Retries and terminal errors

Restate distinguishes two kinds of failure:

- **Any exception** a handler throws fails the attempt. Restate retries the invocation with exponential backoff, following its retry policy, and the retry replays the journal.
- A **`TerminalError`** fails the invocation for good: no retries. The caller gets the error. Use it for failures that retrying cannot fix, such as a declined payment or invalid input.

The same applies inside a step. An exception thrown by a `$ctx->run()` callback makes Restate retry the step; a `TerminalError` is recorded as the step's result and thrown from `$ctx->run()`, now and on every replay.

[Error handling](develop/errors.md) covers both, along with retry policies, retrying after a delay, pausing an invocation and mapping your own exceptions.

## Deployments and versioning

An invocation stays with the deployment that created its journal. New code can change the order
of actions, which is [why deployments are immutable](explanation/deployment-versioning.md).

## Next steps

- [Services](develop/services.md): define services and handlers with attributes or builders, and put them on an endpoint.
- [Durable steps](develop/durable-steps.md): `$ctx->run()`, retry policies, deterministic time and random values.
- [State](develop/state.md), [Communication](develop/communication.md), [External events](develop/external-events.md) and [Timers](develop/timers.md): the rest of the context.
- [Error handling](develop/errors.md): terminal and retryable errors in detail.
- [Serving](serving.md): run the endpoint under `php -S`, php-fpm or FrankenPHP, register it, and the PHP settings it needs.

## Design notes

- [Bidirectional streaming](decisions/0007-bidirectional-streaming.md): why the SDK serves request/response mode only.
- [Suspension is not an exception](decisions/0013-suspension-is-not-an-exception.md): how a suspension unwinds the handler.
