<?php

declare(strict_types=1);

namespace App\Controller;

use Restate\Ingress\IngressClient;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class CheckoutController
{
    public function __construct(private IngressClient $restate)
    {
    }

    #[Route('/checkout', methods: ['POST'])]
    public function submit(Request $request): JsonResponse
    {
        $order = $request->toArray();
        $id = $order['orderId'] ?? null;
        $product = $order['product'] ?? null;
        $quantity = $order['quantity'] ?? null;
        if (!is_string($id) || !preg_match('/^[\w-]+$/D', $id)
            || !is_string($product) || !preg_match('/^[\w-]+$/D', $product)
            || !is_int($quantity) || $quantity < 1) {
            return new JsonResponse(['error' => 'Expected orderId, product and a positive integer quantity.'], 400);
        }

        $sent = $this->restate->workflowClient('Checkout', $id)->submit(compact('product', 'quantity'));

        return new JsonResponse(['orderId' => $id, 'invocationId' => $sent->invocationId()], 202);
    }

    #[Route('/checkout/{id}', methods: ['GET'])]
    public function status(string $id): JsonResponse
    {
        $output = $this->restate->workflowClient('Checkout', $id)->output();

        return $output->isReady() ? new JsonResponse($output->value()) : new JsonResponse(['status' => 'pending'], 202);
    }

    #[Route('/reserved/{product}', methods: ['GET'])]
    public function reserved(string $product): JsonResponse
    {
        return new JsonResponse($this->restate->objectClient('Inventory', $product)->request('reserved')->call());
    }
}
