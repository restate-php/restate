# Call Restate from a PHP application

For a controller, CLI or queue consumer, install `composer require restate/ingress guzzlehttp/guzzle`.
Start the [quickstart](../../../examples/quickstart/README.md) to use the following payloads.

```php
<?php
require __DIR__ . '/vendor/autoload.php';

use Restate\Ingress\IngressClient;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;

$client = IngressClient::connect('http://localhost:8080', new Client(['timeout' => 30]), new HttpFactory());
$result = $client->serviceClient('Greeter')->request('greet', ['name' => 'Mary'])->call();
echo $result['message'];
```

Save beside `composer.json` as `call.php`. `php call.php` prints `You said hi to Mary!`.
For background work, replace `call()` with `send()`, store the returned `invocationId()` and later
use `$client->invocation($id)->attach()`. Reuse an idempotency key when retrying the submission.

The [standalone client](../../../examples/ingress-client/README.md) also submits and completes a workflow.
See [headers and transport options](../../ingress-client.md#connecting) and [error handling](../../ingress-client.md#errors).
