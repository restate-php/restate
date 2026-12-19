# Serve a PHP endpoint

Use [native setup](../README.md#run-a-native-example) with `just example psr-endpoint-handler.php`.
After registration, `curl localhost:8080/Hello/greet --json '"Mary"'` returns `"Hello Mary"`.
Stop both servers afterwards. `just test examples` checks this [PSR-15 endpoint](../psr-endpoint-handler.php).

For production servers, use the repository's tested configurations:

| Task | Working configuration | Verify in the dev shell with Docker and Buildx |
| --- | --- | --- |
| [Serve with PHP-FPM](../../docs/how-to/deployment/php-fpm.md) | [nginx and Caddy](../../docker/fpm/) | `just test integration nginx-fpm` |
| [Serve with FrankenPHP](../../docs/how-to/deployment/frankenphp.md) | [Worker Caddyfile](../../docker/frankenphp/worker.Caddyfile) | `just test integration frankenphp-worker` |
| [Route with PSR-15](../../docs/how-to/deployment/psr-15.md) | [Guzzle PSR-7](../psr-endpoint-handler.php) | `just test examples` |
| [Route with Slim or Mezzio](../../docs/how-to/deployment/psr-15.md) | [Isolated applications](../../tests/Standalone/InstallationTest.php) | `just test examples-install` (native) |

[PHP settings](../../docs/reference/php-settings.md) · [Deployment registration](../../docs/serving.md#registering-the-deployment)
