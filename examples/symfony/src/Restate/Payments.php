<?php

declare(strict_types=1);

namespace App\Restate;

use App\Gateway;
use Restate\Attributes\Handler;
use Restate\Attributes\Service;
use Restate\Context;
use Restate\RunRetryPolicy;

#[Service('Payments')]
final readonly class Payments
{
    public function __construct(private Gateway $gateway)
    {
    }

    #[Handler]
    public function charge(Context $ctx, string $orderId): string
    {
        return $ctx->run('charge', fn () => $this->gateway->charge($orderId), RunRetryPolicy::fixedDelay(500));
    }
}
