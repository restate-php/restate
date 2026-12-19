<?php

declare(strict_types=1);

namespace App\Restate;

use Restate\Attributes\Handler;
use Restate\Attributes\Workflow;
use Restate\WorkflowContext;

#[Workflow('Checkout')]
final class Checkout
{
    #[Handler]
    public function run(WorkflowContext $ctx, array $order): array
    {
        $ctx->objectClient('Inventory', $order['product'])->request('reserve', $order['quantity'])->call();
        $receipt = $ctx->serviceClient('Payments')->request('charge', $ctx->key())->call();
        $ctx->serviceClient('Notifications')->request('confirm', $receipt)->send();

        return ['status' => 'paid', 'receipt' => $receipt];
    }
}
