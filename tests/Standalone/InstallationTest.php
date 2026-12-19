<?php

declare(strict_types=1);

namespace Restate\Tests\Standalone;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use Restate\Tests\Examples\DocumentationTestCase;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

final class InstallationTest extends DocumentationTestCase
{
    private function project(string $name): string
    {
        $base = getenv('RESTATE_TEST_PROJECTS');
        if ($base === false || $base === '') {
            self::fail('Run with just test examples-install');
        }

        return "{$base}/{$name}";
    }

    /** @return iterable<string, array{string}> */
    public static function servers(): iterable
    {
        foreach (['local', 'slim', 'mezzio'] as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('servers')]
    public function testDiscoveryAndRouting(string $name): void
    {
        $source = self::snippet('how-to/installation/local-php');
        if ($name !== 'local') {
            $app = match ($name) {
                'slim' => <<<'PHP'
                    $responseFactory = new \Slim\Psr7\Factory\ResponseFactory();
                    $app = \Slim\Factory\AppFactory::create($responseFactory);
                    PHP,
                'mezzio' => <<<'PHP'
                    $responseFactory = new \Laminas\Diactoros\ResponseFactory();
                    $container = new \Laminas\ServiceManager\ServiceManager(array_replace_recursive(
                        ['services' => ['config' => []]],
                        (new \Mezzio\ConfigProvider())->getDependencies(),
                        (new \Mezzio\Router\ConfigProvider())->getDependencies(),
                        (new \Mezzio\Router\FastRouteRouter\ConfigProvider())->getDependencies(),
                    ));
                    $app = $container->get(\Mezzio\Application::class);
                    $app->pipe(\Mezzio\Router\Middleware\RouteMiddleware::class);
                    $app->pipe(\Mezzio\Router\Middleware\DispatchMiddleware::class);
                    PHP,
                default => self::fail("Unknown framework: {$name}"),
            };
            $page = 'how-to/deployment/psr-15';
            $source = str_replace('Endpoint::serve([new Hello()]);', implode("\n", [
                $app, '$services = [new Hello()];', self::snippet($page),
                self::snippet($page, $name === 'slim' ? 2 : 3), '$app->run();',
            ]), $source, $count);
            self::assertSame(1, $count);
        }
        $path = $this->project($name) . '/index.php';
        file_put_contents($path, $source);
        $client = $this->start($path);
        $http = new Client(['timeout' => 5, 'http_errors' => false]);
        self::assertSame(200, $http->get($this->env->endpointUrl() . '/health')->getStatusCode());
        self::assertSame(404, $http->get($this->env->endpointUrl() . '/unknown')->getStatusCode());
        self::assertSame('Hello Mary', $client->serviceClient('Hello')->request('greet', 'Mary')->call());
    }

    public function testStandaloneClient(): void
    {
        $this->start($this->project('quickstart') . '/index.php');
        $dir = $this->project('ingress');
        self::assertDirectoryDoesNotExist($dir . '/vendor/restate/sdk');
        $probe = new Process([PHP_BINARY, '-r', 'exit(extension_loaded("restate") ? 1 : 0);'], $dir);
        self::assertSame(0, $probe->run(), 'Run the standalone client with the extension disabled.');
        $url = $this->env->ingressUrl();
        $call = str_replace('http://localhost:8080', $url, self::snippet('how-to/communication/ingress'));
        file_put_contents($dir . '/call.php', $call);
        $example = new Process([PHP_BINARY, 'call.php'], $dir);
        self::assertSame('You said hi to Mary!', $example->mustRun()->getOutput());

        $input = new InputStream();
        $cli = new Process([PHP_BINARY, 'client.php'], $dir, ['RESTATE_INGRESS_URL' => $url], $input, 30);
        $cli->start();
        try {
            $cli->waitUntil(static fn (string $type, string $text): bool => str_contains($text, 'paste it here:'));
            self::assertSame(1, preg_match('/token for (demo-[a-f0-9]+@example.com)/', $cli->getOutput(), $match), $cli->getErrorOutput());
            $email = $match[1];
            $deadline = microtime(true) + 10;
            do {
                if (preg_match('/Verification secret for ' . preg_quote($email, '/') . ': ([a-f0-9]{32})/', $this->env->endpointLog(), $token) === 1) {
                    $input->write($token[1] . "\n");
                    break;
                }
                if (microtime(true) >= $deadline) {
                    self::fail("No verification token for {$email}");
                }
                usleep(50_000);
            } while (true);
            $input->close();
            self::assertSame(0, $cli->wait(), $cli->getErrorOutput());
            self::assertStringStartsWith("You said hi to Mary!\nFirst result: 2\nCount after resending: 2\n", $cli->getOutput());
            self::assertStringEndsWith("Welcome, {$email}!\n", $cli->getOutput());
        } finally {
            $cli->stop();
        }
    }
}
