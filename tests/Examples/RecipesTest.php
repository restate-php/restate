<?php

declare(strict_types=1);

namespace Restate\Tests\Examples;

use GuzzleHttp\Client;
use Restate\Ingress\IngressClient;
use Restate\Testing\PhpCliServer;
use Restate\Testing\RestateProcess;
use Restate\Testing\RestateTestEnvironment;
use Restate\Tests\Integration\Support\IdentityKeys;

final class RecipesTest extends DocumentationTestCase
{
    private function serve(string $source): IngressClient
    {
        return $this->start($this->write('index.php', "<?php\nrequire __DIR__ . '/vendor/autoload.php';\n" . $source));
    }

    public function testRecurringWork(): void
    {
        $source = str_replace(
            ['60_000', '// Fetch and process the feed here.'],
            ['300', 'file_put_contents(__DIR__ . "/ticks", $feedUrl . "\n", FILE_APPEND);'],
            self::snippet('how-to/services/recurring-work'),
        );
        $poller = $this->serve($source)->objectClient('FeedPoller', 'news');
        self::assertSame('started', $poller->request('start')->call());
        self::assertSame('already running', $poller->request('start')->call());
        $file = $this->dir . '/ticks';
        $deadline = microtime(true) + 10;
        while (substr_count((string) @file_get_contents($file), "news\n") < 2) {
            if (microtime(true) >= $deadline) {
                self::fail('The poller did not reschedule itself.');
            }
            usleep(50_000);
        }
        self::assertSame('stopped', $poller->request('stop')->call());
        $ticks = file_get_contents($file);
        $poller->request('tick')->call(); // Stale tick after stop must not resume the chain.
        usleep(700_000);
        self::assertSame($ticks, file_get_contents($file));
        self::assertSame('started', $poller->request('start')->call());
        self::assertSame('stopped', $poller->request('stop')->call());
    }

    public function testCallsAndCancellation(): void
    {
        $source = <<<'PHP'
            use Restate\Context;
            use Restate\Service;
            use Restate\Endpoint;

            require 'CHECKOUT';
            $orders = Service::new('Orders')
                ->handler('buy', static function (Context $ctx, string $orderId): string {
                    $product = 'book';
                    $quantity = 2;
                    /* calls */
                    return $receipt;
                })
                ->handler('schedule', static function (Context $ctx, string $receipt): string {
                    /* schedule */
                    return $id;
                })
                ->handler('cancel', static function (Context $ctx, string $id): void {
                    $ctx->invocation($id)->cancel();
                });
            $payments = Service::new('Payments')
                ->handler('charge', static function (Context $ctx, string $orderId): string {
                    $gateway = new class {
                        public function charge(string $orderId, string $idempotencyKey): string {
                            $file = __DIR__ . '/charges';
                            $first = !is_file($file);
                            file_put_contents($file, $idempotencyKey . "\n", FILE_APPEND);
                            if ($first) {
                                throw new RuntimeException('Transient gateway failure');
                            }
                            return 'receipt-' . $orderId;
                        }
                    };
                    /* charge */
                    return $receipt;
                });
            $notifications = Service::new('Notifications')
                ->handler('confirm', static function (Context $ctx, string $receipt): void {
                    file_put_contents(__DIR__ . '/sent', $receipt);
                });
            Endpoint::serve([$orders, new Inventory(), $payments, $notifications]);
            PHP;
        $client = $this->serve(strtr($source, [
            'CHECKOUT' => self::EXAMPLES . 'checkout/services.php',
            '/* calls */' => self::snippet('how-to/communication/calls'),
            '/* schedule */' => self::snippet('how-to/communication/calls', 2),
            '/* charge */' => self::snippet('how-to/services/side-effects'),
        ]));
        $orders = $client->serviceClient('Orders');
        self::assertSame('receipt-42', $orders->request('buy', '42')->call());
        self::assertSame("42\n42\n", file_get_contents($this->dir . '/charges'));
        self::assertSame(2, $client->objectClient('Inventory', 'book')->request('reserved')->call());
        $id = $orders->request('schedule', 'later')->call();
        self::assertIsString($id);
        $this->env->waitForInvocationStatus($id, 'scheduled');
        $orders->request('cancel', $id)->call();
        $deadline = microtime(true) + 5;
        while ($this->env->invocationRow($id) !== null || @file_get_contents($this->dir . '/sent') !== 'receipt-42') {
            if (microtime(true) >= $deadline) {
                self::fail('Expected only the immediate confirmation and no scheduled invocation.');
            }
            usleep(50_000);
        }
        self::assertSame('receipt-42', file_get_contents($this->dir . '/sent'));
        self::assertTerminal(404, fn () => $client->invocation($id)->attach());
    }

    public function testWebhook(): void
    {
        $source = <<<'PHP'
            if ($_SERVER['REQUEST_URI'] === '/webhook') {
                $secret = 'test-secret';
                $client = Restate\Ingress\IngressClient::connect(
                    file_get_contents(__DIR__ . '/ingress'),
                    new GuzzleHttp\Client(['timeout' => 5]),
                    new GuzzleHttp\Psr7\HttpFactory(),
                );
                /* webhook */
                return;
            }
            $reviews = Restate\Service::new('Reviews')
                ->handler('submit', static function (Restate\Context $ctx, string $document): bool {
                    $provider = new class {
                        public function submit(string $document, string $id): void {
                            file_put_contents(__DIR__ . '/submission', json_encode([$document, $id], JSON_THROW_ON_ERROR));
                        }
                    };
                    /* callback */
                    return $decision;
                });
            Restate\Endpoint::serve([$reviews]);
            PHP;
        $client = $this->serve(strtr($source, [
            '/* callback */' => self::snippet('how-to/workflows/approval'),
            '/* webhook */' => self::snippet('how-to/workflows/approval', 2),
        ]));
        $this->write('ingress', $this->env->ingressUrl());
        $http = new Client(['http_errors' => false, 'timeout' => 10]);
        $post = fn (string $body, string $key = 'test-secret'): int => $http->post($this->env->endpointUrl() . '/webhook', [
            'headers' => ['X-Signature' => hash_hmac('sha256', $body, $key)], 'body' => $body,
        ])->getStatusCode();
        foreach (['proposal' => true, 'revision' => false] as $document => $approved) {
            $sent = $client->serviceClient('Reviews')->request('submit', $document)->send();
            $this->env->waitForInvocationStatus($sent->invocationId(), 'suspended');
            [$submitted, $id] = json_decode((string) file_get_contents($this->dir . '/submission'), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($document, $submitted);
            self::assertIsString($id);
            $body = json_encode(compact('id', 'approved'), JSON_THROW_ON_ERROR);
            self::assertSame(401, $post($body, 'wrong'));
            self::assertSame(400, $post('{"approved":true}'));
            self::assertFalse($sent->output()->isReady());
            self::assertSame(204, $post($body));
            self::assertSame($approved, $sent->attach());
        }
    }

    public function testParallelCallsAndTimer(): void
    {
        $source = <<<'PHP'
            use Restate\Context;
            $service = Restate\Service::new('Shipping')
                ->handler('quote', static fn (Context $ctx, int $days): int => $days === 1 ? 1200 : 500)
                ->handler('compare', static function (Context $ctx): array {
                    /* quotes */
                    /* deadline */
                    return [$prices, $price];
                });
            Restate\Endpoint::serve([$service]);
            PHP;
        $client = $this->serve(strtr($source, [
            '/* quotes */' => self::snippet('how-to/communication/concurrency'),
            '/* deadline */' => self::snippet('how-to/communication/concurrency', 2),
        ]));
        self::assertSame([['express' => 1200, 'standard' => 500], 1200], $client->serviceClient('Shipping')->request('compare')->call());
    }

    public function testBuilder(): void
    {
        $client = $this->serve(self::snippet('how-to/services/define'));
        self::assertSame('Hello Mary', $client->serviceClient('Hello')->request('greet', 'Mary')->call());
    }

    public function testFactoryAndSchema(): void
    {
        $fixture = <<<'PHP'
            use Restate\Endpoint;
            #[Restate\Attributes\Service('Users')]
            final class MyService {
                public function __construct(private string $id) {}
                #[Restate\Attributes\Handler]
                /* input */
                public function create(Restate\Context $ctx, array $data): string {
                    return $data['user_name'] . ':' . $this->id;
                }
            }
            $clients = new class {
                public function forRequest(Restate\Request $request): string {
                    return $request->id;
                }
            };
            PHP;
        $client = $this->serve(str_replace('/* input */', self::snippet('how-to/serialization/payloads'), $fixture)
            . "\n" . self::snippet('how-to/services/define', 2));
        $response = new Client()->get($this->env->endpointUrl() . '/discover', [
            'headers' => ['Accept' => 'application/vnd.restate.endpointmanifest.v5+json'],
        ]);
        $input = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR)['services'][0]['handlers'][0]['input'];
        self::assertTrue($input['required']);
        self::assertSame(['user_name'], $input['jsonSchema']['required']);
        self::assertSame('string', $input['jsonSchema']['properties']['user_name']['type']);
        $sent = $client->serviceClient('Users')->request('create', ['user_name' => 'Mary'])->send();
        self::assertSame('Mary:' . $sent->invocationId(), $sent->attach());
    }

    public function testCustomSerializer(): void
    {
        $handler = <<<'PHP'
            #[Restate\Attributes\Service('Profiles')]
            final class Profiles {
                #[Restate\Attributes\Handler]
                #[Restate\Attributes\Input(serde: ProfileSerde::class)]
                #[Restate\Attributes\Output(serde: ProfileSerde::class)]
                public function echoProfile(Restate\Context $ctx, Profile $profile): Profile {
                    return $profile;
                }
            }
            Restate\Endpoint::serve([new Profiles()]);
            PHP;
        $client = $this->serve(self::snippet('develop/serialization', 9) . "\n" . $handler);
        $profile = ['id' => '42', 'name' => 'Mary'];
        self::assertSame($profile, $client->serviceClient('Profiles')->request('echoProfile', $profile)->call());
        $http = new Client(['http_errors' => false, 'timeout' => 5]);
        $invalid = $http->post($this->env->ingressUrl() . '/Profiles/echoProfile', [
            'headers' => ['Content-Type' => 'application/json'], 'body' => '{',
        ]);
        self::assertSame(400, $invalid->getStatusCode());
    }

    public function testRequestIdentity(): void
    {
        [$pem, $key] = IdentityKeys::keyPair();
        $fixture = <<<'PHP'
            require __DIR__ . '/vendor/autoload.php';
            $responseFactory = new \GuzzleHttp\Psr7\HttpFactory();
            $greeter = \Restate\Service::new('Hello')
                ->handler('greet', static fn (\Restate\Context $ctx, string $name): string => "Hello {$name}");
            PHP;
        $script = str_replace('<?php', "<?php\n{$fixture}", self::snippet('how-to/deployment/identity'));
        $this->env = RestateTestEnvironment::start(
            PhpCliServer::forScript($this->write('index.php', $script))->withEnvironment(['RESTATE_IDENTITY_KEY' => $key]),
            RestateProcess::default()->withEnvironment([IdentityKeys::PEM_FILE_VARIABLE => $this->write('identity.pem', $pem)]),
        );
        $http = new Client(['http_errors' => false, 'timeout' => 5]);
        self::assertSame(401, $http->get($this->env->endpointUrl() . '/discover')->getStatusCode());
        self::assertSame(200, $http->get($this->env->endpointUrl() . '/health')->getStatusCode());
        self::assertSame('Hello Mary', $this->env->ingressClient()->serviceClient('Hello')->request('greet', 'Mary')->call());
    }
}
