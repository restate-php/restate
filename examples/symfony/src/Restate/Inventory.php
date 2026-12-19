<?php

declare(strict_types=1);

namespace App\Restate;

use Restate\Attributes\Handler;
use Restate\Attributes\Shared;
use Restate\Attributes\VirtualObject;
use Restate\ObjectContext;
use Restate\ObjectSharedContext;

#[VirtualObject('Inventory')]
final class Inventory
{
    #[Handler]
    public function reserve(ObjectContext $ctx, int $quantity): void
    {
        $ctx->set('reserved', $this->reserved($ctx) + $quantity);
    }

    #[Handler, Shared]
    public function reserved(ObjectSharedContext $ctx): int
    {
        return $ctx->get('reserved') ?? 0;
    }
}
