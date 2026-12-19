<?php

declare(strict_types=1);

use Restate\Context;
use Restate\Endpoint;
use Restate\Service;
use Restate\TerminalError;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$shipping = Service::new('Shipping')
    ->handler('quote', static function (Context $ctx, int $days): int {
        if ($days < 1) {
            throw new TerminalError('Same-day shipping unavailable', 422);
        }
        // Simulate a slow carrier for the deadline exercise.
        $ctx->sleep($days === 7 ? 3_000 : 200);

        return $days === 1 ? 1200 : 500;
    })
    ->handler('compare', static function (Context $ctx): array {
        $client = $ctx->serviceClient('Shipping');

        return $ctx->all([
            'express' => $client->request('quote', 1)->callFuture(),
            'standard' => $client->request('quote', 3)->callFuture(),
        ]);
    })
    ->handler('deadline', static function (Context $ctx, int $days): int {
        $call = $ctx->serviceClient('Shipping')->request('quote', $days)->callFuture();
        if ($ctx->select(['quote' => $call, 'timeout' => $ctx->sleepFuture(2_000)]) === 'timeout') {
            throw new TerminalError('Quote timed out', 504);
        }

        return $call->awaitResult();
    });

Endpoint::serve([$shipping]);
