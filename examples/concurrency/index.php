<?php

declare(strict_types=1);

use Restate\Context;
use Restate\Endpoint;
use Restate\Service;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$shipping = Service::new('Shipping')
    ->handler('quote', static function (Context $ctx, int $days): int {
        $ctx->sleep(200);

        return $days === 1 ? 1200 : 500;
    })
    ->handler('compare', static function (Context $ctx): array {
        $client = $ctx->serviceClient('Shipping');

        return $ctx->all([
            'express' => $client->request('quote', 1)->callFuture(),
            'standard' => $client->request('quote', 3)->callFuture(),
        ]);
    });

Endpoint::serve([$shipping]);
