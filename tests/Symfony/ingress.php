<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Restate\Ingress\IngressClient;
use Restate\SymfonyBundle\RestateBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

require __DIR__ . '/vendor/autoload.php';

if (extension_loaded('restate') || class_exists('Restate\Endpoint')) {
    throw new RuntimeException('This test requires an ingress-only installation.');
}

final readonly class Caller
{
    public function __construct(public IngressClient $client)
    {
    }
}

final class IngressKernel extends Kernel
{
    #[\Override]
    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new RestateBundle();
    }

    #[\Override]
    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', []);
            $container->loadFromExtension('restate', $this->getEnvironment() === 'hosting' ? ['workers' => ['default' => []]] : [
                'ingress' => ['url' => 'http://localhost:8080', 'headers' => ['X-App' => 'checkout'], 'http_client' => 'transport'],
            ]);
            $container->register('transport', Client::class)->setFactory([self::class, 'transport']);
            $container->register(Caller::class, Caller::class)->setAutowired(true)->setPublic(true);
        });
    }

    public static function transport(): Client
    {
        return new Client(['handler' => new MockHandler([static function (Psr\Http\Message\RequestInterface $request): Response {
            if ($request->getHeaderLine('X-App') !== 'checkout' || $request->hasHeader('Content-Type') || (string) $request->getBody() !== '') {
                throw new RuntimeException('Expected an authenticated, bodiless POST with no content type.');
            }

            return new Response(200, ['Content-Type' => 'application/json'], '"pong"');
        }])]);
    }
}

$kernel = new IngressKernel('prod', false);
$kernel->boot();
$caller = $kernel->getContainer()->get(Caller::class);
if (!$caller instanceof Caller || $caller->client->serviceClient('Example')->request('ping')->call() !== 'pong') {
    throw new RuntimeException('Autowiring the ingress client failed.');
}
try {
    new IngressKernel('hosting', false)->boot();
    throw new RuntimeException('Hosting was accepted without the SDK.');
} catch (LogicException $e) {
    if (!str_contains($e->getMessage(), 'restate/sdk')) {
        throw $e;
    }
}
