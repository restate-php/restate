<?php

declare(strict_types=1);

namespace App\Restate;

use Restate\Attributes\Handler;
use Restate\Attributes\Service;
use Restate\Context;

#[Service('Notifications')]
final class Notifications
{
    #[Handler]
    public function confirm(Context $ctx, string $receipt): void
    {
        $ctx->logger()->notice("Sending confirmation for {$receipt}");
    }
}
