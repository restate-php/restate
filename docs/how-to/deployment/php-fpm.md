# Serve an endpoint behind PHP-FPM

1. Load the [matching extension](../../installation.md#checking-that-it-loads) in the FPM pool.
   Point all paths on a dedicated private listener at the script that calls `Endpoint::serve()`.
2. Configure nginx as below, changing the script path and upstream for your pool. For Caddy, use
   the [Caddy template](../../../docker/fpm/Caddyfile.template) and adjust its buffer and timeouts.

```nginx
server {
    listen 9080;
    client_max_body_size 64m;
    location / {
        include /etc/nginx/fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /app/index.php;
        fastcgi_request_buffering on;
        fastcgi_read_timeout 610s;
        fastcgi_send_timeout 610s;
        fastcgi_pass 127.0.0.1:9000;
    }
}
```

3. Check `GET /health` from Restate's network. [Register the nginx listener](../../serving.md#registering-the-deployment)
   using `use_http_11: true`. Invoke a handler through ingress with a representative payload.
   See the [runtime examples](../../../examples/serving/README.md) for executable checks.

## Size the front door and pool

**Tested** with php-fpm (PHP 8.4, OPcache on, `php.ini-production`) behind nginx 1.26 over HTTP/1.1 and h2c and behind Caddy 2.11.9 `php_fastcgi` over h2c, with the settings below. Apache httpd 2.4.71 `mod_proxy_fcgi` and every "at its defaults" outcome below were measured too ([TESTING.md](../../../TESTING.md#serving-large-bodies-php-fpm-and-front-door-hazards)).

**Restate sends invocation bodies without a length.** Restate 1.8.1 sends every invocation request with `Transfer-Encoding: chunked` over HTTP/1.1 (and no length over h2c), never with `Content-Length`. php-fpm reads at most `CONTENT_LENGTH` bytes of a FastCGI request body, so the front door must buffer the body and send a length.

With the defaults, each common front door fails above some size. Each failure is transient for Restate: it retries every attempt until the invocation's retry policy gives up, and the handler never runs. Measured outcomes (Restate 1.8.1, retry policy of three attempts then kill):

| Front door | At its defaults | Set |
| --- | --- | --- |
| Caddy `php_fastcgi` | Since 2.9.0 it answers `411 Length Required` to a body without a length, and since 2.10.0 it buffers only 4096 bytes before doing so. Any journal over 4 KiB fails every attempt. Measured on 2.11.9: 3.5 KiB passes, 5 KiB fails with the `411` in the invocation's failure. | `request_buffers` in the `php_fastcgi` block, above the largest journal (for example `request_buffers 64MiB`) |
| Apache `mod_proxy_fcgi` (2.4.47 or newer) | It prefetches up to 16 KiB and sends a length only if the whole body fit. Above that it streams without a length, and php-fpm reads an empty body. Measured on 2.4.71: 8 KiB passes; 64 KiB reaches PHP empty, and the attempt fails with `571 Protocol violation: The input was closed while still waiting to receive all journal to replay`. | `SetEnv proxy-sendcl 1`, which makes it spool the body and send its length (measured: 9 MiB passes) |
| nginx | It buffers the whole body and sends its length, but answers `413` above `client_max_body_size`, 1m by default (`client intended to send too large chunked body` in its log). Measured on 1.26.3: 512 KiB passes, 2 MiB fails with `service replied with content too large`. Do not turn off `fastcgi_request_buffering`: then nginx sends no length and php-fpm reads 0 bytes. | `client_max_body_size` above the largest journal |

**How large to set them.** Restate's own per-message limit is 32 MiB (`networking.message-size-limit`), and its ingress rejects a 40 MiB input with `413 length limit exceeded`, so a limit just above 32 MiB covers anything Restate sends. A 31 MiB input or output passes every front door with the settings above, and a 31 MiB response passes all three at their defaults too.

A value over 32 MiB that a handler produces (its output, a state value, a run result) reaches Restate in a valid response, and Restate refuses the message: `RT0003 message encoding error: hit message size limit: 34603018 >= 33816576`. That error is transient as well, not the non-transient `OutOfMemory`: Restate retries the attempt, the handler produces the value again, and only the retry policy ends it.

**Timeouts.** In request/response mode Restate guards an attempt only with its abort timeout, 600 s by default (see [Long Journals](../../explanation/request-response-model.md#long-journals-cost-quadratic-replay); the inactivity timeout does not apply). Every timeout between Restate and the handler must be at least the handler's abort timeout, or a long attempt fails at the front door on every retry and the invocation never completes:

- nginx: `fastcgi_read_timeout` (60 s by default: an attempt over 60 s gets `504`).
- Caddy: the `php_fastcgi` transport's `read_timeout`. Separately, Caddy 2.11's `read_idle_timeout` (60 s by default, reset on every read of the body) drops a request body that stalls longer than that, and Restate sees a `499`; that happens only on network faults.
- Apache: `ProxyTimeout` or the `timeout=` of the `ProxyPass`/`SetHandler` worker.
- php-fpm: `request_terminate_timeout` (a terminated worker is a `502`), and PHP's `max_execution_time`.

Either raise them to the abort timeout, or lower the abort timeout of long-running handlers to fit (`InvocationConfiguration(abortTimeoutMillis: …)`).

Measured with the timeouts lowered to 2 s: a run that sleeps 5 s gets `504` from nginx (`upstream timed out`) or a timeout from Caddy; with php-fpm's `request_terminate_timeout` the worker is killed and nginx answers `502`. Each time Restate retries, the run executes again because its result was never journaled (at least once), and the invocation completes on the third attempt. The first worker keeps running until its own work ends, holding a pool slot. A handler that is always slower than the front door never completes: every attempt fails the same way, and only the retry policy stops it (paused after five attempts in the test).

**Workers that die, reloads and back-pressure** (measured):

- A php-fpm worker killed after writing its response (SIGKILL, the OOM killer) loses the attempt in full behind nginx, even a complete response: nginx logs `readv() failed (104: Connection reset by peer) while reading upstream` and Restate sees the body break off (RT0010). Behind Caddy what was written arrives. Either way Restate retries, and runs that were not journaled execute again: at least once.
- A graceful reload (`USR2`) or stop (`QUIT`, the php images' stop signal) loses the attempts in flight with php-fpm's default `process_control_timeout = 0`. For rolling deploys set it to at least the longest attempt (the handlers' abort timeout): with `10s` a 3 s attempt finishes and its run executes once.
- A front door that sheds load with `503` or `429` and `Retry-After`: Restate waits that long before the next attempt, and such attempts do not count towards the invocation's retry policy.

**Environment.** php-fpm's own default is `clear_env = yes` (php-src `www.conf`), which hides the environment from workers: `getenv('RESTATE_IDENTITY_KEY')` then returns `false`. The official `php:*-fpm` Docker images set `clear_env = no`. Either set `clear_env = no`, or pass the variable explicitly (`env[RESTATE_IDENTITY_KEY] = $RESTATE_IDENTITY_KEY` in the pool).

With identity keys configured as in [Request Identity Validation](identity.md), a hidden key makes building the endpoint throw instead of accepting unsigned requests. Measured: with `clear_env = yes` the endpoint answers `500` to every request, `/health` included, and php-fpm logs `Uncaught InvalidArgumentException` naming the identity key; with `clear_env = no` the same endpoint answers unsigned discovery with `401` and signed discovery with `200`.

**PHP settings** as in [PHP Settings](../../reference/php-settings.md): `display_errors=Off` with `log_errors=On`, `enable_post_data_reading=0`, and OPcache on.

**Other differences from `php -S`.** FastCGI front doors pass `CONTENT_TYPE` and `CONTENT_LENGTH` even when the request had neither (empty); the endpoint treats an empty one as missing. Caddy gives a `POST` without a content type a form content type, so such a request (never one from Restate) gets a `500` instead of the `415` for a missing content type ([Error Responses](../../serving.md#error-responses)).

**HTTP/2.** Restate talks h2c to a deployment registered with `use_http_11: false` (the default; see [Registering the deployment](../../serving.md#registering-the-deployment)). nginx (1.25.1 or newer, `http2 on`) and Caddy (`servers { protocols h1 h2c }`) then serve h2c with prior knowledge and HTTP/1.1 on the same port.
