<?php

declare(strict_types=1);

use Restate\Endpoint;
use Restate\Workflow;
use Restate\WorkflowContext;
use Restate\WorkflowSharedContext;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$review = Workflow::new('Review')
    ->run(static function (WorkflowContext $ctx, string $document): string {
        $approved = $ctx->promise('decision')->value();

        return $approved ? "Approved: {$document}" : "Rejected: {$document}";
    })
    ->sharedHandler('decide', static function (WorkflowSharedContext $ctx, bool $approved): void {
        $ctx->promise('decision')->resolve($approved);
    });

Endpoint::serve([$review]);
