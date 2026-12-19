<?php

declare(strict_types=1);

namespace Restate\Tests\Integration;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use PHPUnit\Framework\TestCase;
use Restate\Tests\Integration\Services\ChaosRecorder;
use Restate\Tests\Integration\Support\IntegrationEndpoint;
use Restate\Tests\Integration\Support\IntegrationRestate;
use Restate\Testing\PHPUnit\InteractsWithRestate;
use Restate\Testing\PhpCliServer;
use Restate\Testing\RestateContainer;
use Restate\Testing\RestateProcess;
use Restate\Testing\RestateTestEnvironment;

final class NamedEndpointsTest extends TestCase
{
    use InteractsWithRestate;

    /** @return array<string, PhpCliServer> */
    #[\Override]
    protected static function restateEndpoint(): array
    {
        $server = PhpCliServer::forScript(__DIR__ . '/Support/named-endpoint.php')
            ->withEnvironment(['RESTATE_PHP_TEST_STATE_DIR' => IntegrationEndpoint::stateDir()]);

        return [
            'orders' => $server->withEnvironment(['TEST_SERVICE' => 'Orders']),
            'payments' => $server->withEnvironment(['TEST_SERVICE' => 'Payments'])->withPath('/billing'),
        ];
    }

    protected static function restateContainer(): RestateContainer|RestateProcess
    {
        return IntegrationRestate::get();
    }

    public function testTheWorkflowReplaysItsReservationAfterThePaymentEndpointRecovers(): void
    {
        $environment = self::restate();
        self::assertSame($environment, RestateTestEnvironment::sharedWithEndpoints(array_reverse(self::restateEndpoint()), self::restateContainer()));
        $client = $environment->ingressClient(new Client(['timeout' => 15]), new HttpFactory());
        $orders = $environment->endpoint('orders');
        $payments = $environment->endpoint('payments');
        $url = $payments->url();
        self::assertStringEndsWith('/billing', $url);
        self::assertNotSame($orders->port(), $payments->port());

        $order = bin2hex(random_bytes(6));
        $logs = $environment->endpointLogOffsets();
        self::assertSame("paid {$order}", $client->serviceClient('Payments')->request('charge', $order)->call());
        $payments->kill();
        try {
            self::assertFalse($payments->isRunning());
            $sent = $client->workflowClient('Orders', $order)->submit($order);
            $parent = $sent->invocationId();
            $child = self::waitForChild($parent);
            $environment->waitForInvocationStatus($child, 'backing-off');
            self::assertTrue($orders->isRunning());
            self::assertSame("pong {$order}", $client->workflowClient('Orders', "other-{$order}")->request('ping', $order)->call());

            $recorder = new ChaosRecorder(IntegrationEndpoint::stateDir());
            $reservation = $recorder->effects($parent, 'reserve');
            self::assertCount(1, $reservation);
        } finally {
            $payments->start();
        }

        self::assertSame($url, $payments->url());
        $environment->waitForInvocationStatus($parent, 'completed', 20.0);
        self::assertSame("paid {$order}", $sent->attach());
        self::assertSame($reservation, $recorder->effects($parent, 'reserve'));
        self::assertGreaterThan(1, count($recorder->attempts($parent)));

        $ordersLog = $orders->log($logs['orders']);
        $paymentsLog = $payments->log($logs['payments']);
        self::assertStringContainsString("Orders ping: {$order}", $ordersLog);
        self::assertStringNotContainsString("Payments charge: {$order}", $ordersLog);
        self::assertStringContainsString("Payments charge: {$order}", $paymentsLog);
        self::assertStringNotContainsString("Orders ping: {$order}", $paymentsLog);
    }

    private static function waitForChild(string $parent): string
    {
        $deadline = microtime(true) + 10;
        do {
            $rows = self::restate()->query("SELECT id FROM sys_invocation WHERE invoked_by_id = '{$parent}'");
            if (isset($rows[0]['id']) && is_string($rows[0]['id'])) {
                return $rows[0]['id'];
            }
            usleep(100_000);
        } while (microtime(true) < $deadline);

        self::fail("No child invocation for {$parent}.");
    }
}
