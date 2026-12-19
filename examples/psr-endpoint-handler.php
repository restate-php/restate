<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\ServerRequest;
use Restate\Context;
use Restate\Endpoint;
use Restate\Service;

require dirname(__DIR__) . '/vendor/autoload.php';

$greeter = Service::new('Hello')
    ->handler('greet', static fn (Context $ctx, string $name): string => "Hello {$name}");

$handler = Endpoint::psr([$greeter], new HttpFactory());
$response = $handler->handle(ServerRequest::fromGlobals());

// A framework usually emits this response for you.
http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    foreach ($values as $value) {
        header("{$name}: {$value}", false);
    }
}
echo $response->getBody();
