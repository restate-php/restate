<?php

declare(strict_types=1);

use Restate\Attributes as Restate;
use Restate\Context;
use Restate\ObjectContext;
use Restate\ObjectSharedContext;
use Restate\RunRetryPolicy;
use Restate\TerminalError;
use Restate\WorkflowContext;

final readonly class Order
{
    public function __construct(public string $product, public int $quantity)
    {
    }
}

#[Restate\Workflow('Checkout')]
final class Checkout
{
    #[Restate\Handler]
    public function run(WorkflowContext $ctx, Order $order): array
    {
        if ($order->product === '' || $order->quantity < 1) {
            throw new TerminalError('Expected a product and a positive quantity', 400);
        }

        $inventory = $ctx->objectClient('Inventory', $order->product);
        $inventory->request('reserve', $order->quantity)->call();

        try {
            $receipt = $ctx->serviceClient('Payments')->request('charge', $ctx->key())->call();
        } catch (TerminalError $failure) {
            $inventory->request('release', $order->quantity)->call();

            throw $failure;
        }

        $ctx->serviceClient('Notifications')->request('confirm', $receipt)->send();

        return ['status' => 'paid', 'receipt' => $receipt];
    }
}

#[Restate\VirtualObject('Inventory')]
final class Inventory
{
    #[Restate\Handler]
    public function reserve(ObjectContext $ctx, int $quantity): void
    {
        if ($quantity < 1) {
            throw new TerminalError('Expected a positive quantity', 400);
        }
        $ctx->set('reserved', $this->reserved($ctx) + $quantity);
    }

    #[Restate\Handler]
    public function release(ObjectContext $ctx, int $quantity): void
    {
        $reserved = $this->reserved($ctx);
        if ($quantity < 1 || $quantity > $reserved) {
            throw new TerminalError('Invalid release', 400);
        }
        $ctx->set('reserved', $reserved - $quantity);
    }

    #[Restate\Handler, Restate\Shared]
    public function reserved(ObjectSharedContext $ctx): int
    {
        return $ctx->get('reserved') ?? 0;
    }
}

#[Restate\Service('Payments')]
final class Payments
{
    #[Restate\Handler]
    public function charge(Context $ctx, string $orderId): string
    {
        return $ctx->run('charge', static function () use ($orderId): string {
            // Simulate a provider that uses the order ID as its idempotency key.
            if (str_starts_with($orderId, 'decline-')) {
                throw new TerminalError('Card declined', 402);
            }

            return 'receipt-' . $orderId;
        }, RunRetryPolicy::fixedDelay(500));
    }
}

#[Restate\Service('Notifications')]
final class Notifications
{
    #[Restate\Handler]
    public function confirm(Context $ctx, string $receipt): void
    {
        $ctx->logger()->notice("Sending confirmation for {$receipt}");
    }
}
