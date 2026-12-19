<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Restate\Ingress\IngressClient;

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/demo.php';

$restate = IngressClient::connect(
    getenv('RESTATE_INGRESS_URL') ?: 'http://localhost:8080',
    new Client(['timeout' => 30]),
    new HttpFactory(),
);

$key = 'demo-' . bin2hex(random_bytes(6));
foreach (demo($restate, $key, static function (string $email): string {
    echo "Find the verification token for {$email} in the greeter log and paste it here: ";

    return trim((string) fgets(STDIN));
}) as $line) {
    echo $line, PHP_EOL;
}
