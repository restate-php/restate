# Validate requests from Restate

Give the endpoint the public keys of your Restate server (`publickeyv1_…`), and it rejects with `401` every invocation and discovery request that Restate did not sign with a matching private key. Only `/health` stays open; unknown paths still get `404`. This is the `identityKeys` option of the official SDKs, checked by the same verifier.

Without identity keys (do not pass `identityKeys`, or pass `null` to the shortcuts) the endpoint accepts unsigned requests, for local development.

```php
<?php

use Restate\Endpoint;

// $greeter is a service object; $responseFactory is your PSR-17 response factory.

// Throws InvalidArgumentException when RESTATE_IDENTITY_KEY is not set or empty, rather than accepting unsigned requests.
$identityKeys = [getenv('RESTATE_IDENTITY_KEY')];

Endpoint::serve([$greeter], identityKeys: $identityKeys);

$endpoint = Endpoint::builder()
    ->identityKeys($identityKeys)
    ->services([$greeter])
    ->build();

$handler = Endpoint::psr([$greeter], $responseFactory, identityKeys: $identityKeys);
```

**Configured keys fail closed.** Building the endpoint throws `InvalidArgumentException` when the configured list is empty, or a key is an empty string or `false`, which is what `getenv()` returns for a variable that is not set. A missing key therefore stops the endpoint instead of turning verification off. A malformed key throws `InvalidArgumentException` too. Under PHP-FPM, check `clear_env` ([PHP-FPM and FastCGI](php-fpm.md)).

**Giving Restate its key.** Restate signs its requests once it has an Ed25519 private key: a PKCS#8 PEM file named by `worker.invoker.request-identity-private-key-pem-file` (environment variable `RESTATE_WORKER__INVOKER__REQUEST_IDENTITY_PRIVATE_KEY_PEM_FILE`). Restate 1.8.1 still reads the top-level `request-identity-private-key-pem-file`, with a deprecation warning. The endpoint's identity key is the matching public key as `publickeyv1_<base58 of the 32 key bytes>`.

**Creating a key pair.** Generate the private key with OpenSSL and start Restate with it; Restate logs the matching identity key when it loads the file:

```bash
openssl genpkey -algorithm ed25519 -out restate-identity.pem
RESTATE_WORKER__INVOKER__REQUEST_IDENTITY_PRIVATE_KEY_PEM_FILE=restate-identity.pem restate-server
# INFO … Loaded request identity key
#     kid: "publickeyv1_Fnm7xqS7gRFmHkMQeTp3q4ro1sVJ6uZ4LDtbYxWoVWe2"
```

Give that `kid` to the endpoint (`RESTATE_IDENTITY_KEY` above), and keep the PEM file where only Restate reads it. The [Restate documentation](https://docs.restate.dev) covers the server's side.

An endpoint that does not trust the key refuses discovery, so Restate cannot register it: on 1.8.1 `POST /deployments` fails with `500` and `META0003 got status code '401 Unauthorized'`, carrying the endpoint's body.

**What a request must carry.** When keys are configured, invocation and discovery requests must carry `x-restate-signature-scheme: v1` and a valid `x-restate-jwt-v1` token. Invalid, missing or explicitly unsigned identity is rejected with `401` before discovery or handler execution. The endpoint answers `/health` first and unknown paths with `404` before it checks identity. With a logger, the rejection is logged at error level, with the verifier's reason in `restate.identity.error` (for example `invalid JWT: ExpiredSignature`).

**The audience is the request path:** `/invoke/<Service>/<handler>` or `/discover`. Restate never puts an object or workflow key in the path (the key travels in the invocation's start message), so `/invoke/Counter/add` is the audience for every Counter key. Restate signs the path it appends to the deployment URI, not including the path of the deployment URI itself (as of 1.8.1). The SDK therefore compares the token with the request path's last three segments when they are `/invoke/<Service>/<handler>`, or with `/discover`, whatever prefix the endpoint is mounted under.

**The token checks**, with zero leeway:

| Claim | Rule |
| --- | --- |
| `alg` | Must be `EdDSA` |
| signature | The Ed25519 signature must verify against one of the configured keys |
| `aud` | The request path, as a string or a list of strings that contains it |
| `nbf`, `exp` | Both required, non-negative numbers (a fraction is rounded to the nearest second). The token is valid from `nbf` through `exp` inclusive |
| `iat`, `sub`, `target` | Not checked; newer servers add `sub` and `target` |

restate-server signs `nbf = now - leeway`, `iat = now` and `exp = now + leeway` with `request-identity-expiration` (default 60 s), so that setting is the clock-skew allowance; the SDK adds none.

The endpoint builds the verifier once, from its keys, and reuses it for every request. In a worker that is the worker's lifetime.

Discovery is identity-checked as in the official SDKs: Restate signs discovery requests through the same client as invocations, with audience `/discover`.
