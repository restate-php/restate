# Call the quickstart without the extension

[Guide](../../docs/how-to/communication/ingress.md) · [Client reference](../../docs/ingress-client.md)

Start the [Docker quickstart](../quickstart/README.md). With PHP 8.4–8.6 and Composer, in this directory:

```bash
composer install
php client.php
```

Expect `You said hi to Mary!`, `First result: 2` and `Count after resending: 2`. When prompted, find the
token for the printed address with `docker compose logs greeter` in `examples/quickstart`, then paste
it into the client. Expect `Welcome, demo-…@example.com!`.

[client.php](client.php) connects to `RESTATE_INGRESS_URL` (default `http://localhost:8080`);
[demo.php](demo.php) makes the calls. `just test examples-install` at the repository root installs
the quickstart and client separately and answers the prompt with a token from the endpoint log.
Stop the quickstart with `docker compose down -v` in its directory.
