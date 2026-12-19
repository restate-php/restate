<?php

declare(strict_types=1);

use Restate\Context;
use Restate\Endpoint;
use Restate\Service;
use Restate\Target;
use Restate\Tests\Integration\Services\ChaosRecorder;
use Restate\Workflow;
use Restate\WorkflowContext;
use Restate\WorkflowSharedContext;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

// Payments is mounted at /billing. Route requests relative to its mount point.
if (getenv('TEST_SERVICE') === 'Payments') {
    $uri = (string) $_SERVER['REQUEST_URI'];
    if (!str_starts_with($uri, '/billing/')) {
        http_response_code(404);

        return;
    }
    $_SERVER['REQUEST_URI'] = substr($uri, strlen('/billing'));
}

// Each listener serves only its own manifest, even though both run this script.
$service = match (getenv('TEST_SERVICE')) {
    'Orders' => Workflow::new('Orders')
        ->run(static function (WorkflowContext $ctx, string $order): mixed {
            $recorder = ChaosRecorder::fromEnvironment();
            $id = ChaosRecorder::invocationId($ctx);
            $attempt = $recorder->attempt($id);
            $ctx->run('reserve', static fn (): int => $recorder->effect($id, 'reserve', $attempt));

            return $ctx->call(Target::service('Payments', 'charge'), $order);
        })
        ->sharedHandler('ping', static function (WorkflowSharedContext $ctx, string $input): string {
            error_log("Orders ping: {$input}");

            return "pong {$input}";
        }),
    'Payments' => Service::new('Payments')
        ->handler('charge', static function (Context $ctx, string $order): string {
            error_log("Payments charge: {$order}");

            return "paid {$order}";
        }),
    default => throw new RuntimeException('Unknown TEST_SERVICE.'),
};

Endpoint::serve([$service]);
