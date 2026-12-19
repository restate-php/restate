<?php

declare(strict_types=1);

use App\Kernel;
use PHPUnit\Framework\TestCase;
use Restate\Testing\PHPUnit\InteractsWithRestate;
use Restate\Testing\PhpCliServer;
use Restate\Testing\RestateContainer;
use Restate\Testing\RestateProcess;
use Symfony\Component\HttpFoundation\Request;

final class CheckoutTest extends TestCase
{
    use InteractsWithRestate;

    protected static function restateContainer(): RestateContainer|RestateProcess
    {
        return getenv('RESTATE_PHP_TEST_RESTATE') === 'process' ? RestateProcess::default() : RestateContainer::default();
    }

    protected static function restateEndpoint(): array
    {
        $server = PhpCliServer::forScript(__DIR__ . '/../bin/restate.php')
            ->withEnvironment(['APP_ENV' => 'prod', 'APP_DEBUG' => '0']);

        return ['default' => $server, 'payments' => $server->withEnvironment(['RESTATE_WORKER' => 'payments'])];
    }

    public function testCheckout(): void
    {
        $_SERVER['RESTATE_INGRESS_URL'] = self::restate()->ingressUrl();
        $web = new Kernel('prod', false);
        $order = bin2hex(random_bytes(6));
        $product = 'book-' . $order;
        $json = json_encode(['orderId' => $order, 'product' => $product, 'quantity' => 2], JSON_THROW_ON_ERROR);
        $response = $web->handle(Request::create('/checkout', 'POST', content: $json));
        self::assertSame(202, $response->getStatusCode(), $response->getContent());
        $accepted = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::restate()->waitForInvocationStatus($accepted['invocationId'], 'completed', 20);
        $result = $web->handle(Request::create("/checkout/{$order}"));
        self::assertSame(['status' => 'paid', 'receipt' => "receipt-{$order}"], json_decode($result->getContent(), true));
        // A no-input call through the autowired client.
        self::assertSame('2', $web->handle(Request::create("/reserved/{$product}"))->getContent());
        foreach (['/discover', '/health', '/invoke/Payments/charge'] as $path) {
            self::assertSame(404, $web->handle(Request::create($path))->getStatusCode());
        }
    }
}
