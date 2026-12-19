<?php

declare(strict_types=1);

namespace Restate\Tests\Integration;

use GuzzleHttp\Client;
use PHPUnit\Framework\Attributes\Group;
use Restate\Testing\EndpointContainer;
use Restate\Testing\RestateTestEnvironment;
use Restate\Tests\Examples\DocumentationTestCase;
use Restate\Tests\Integration\Support\IdentityKeys;
use Restate\Tests\Integration\Support\IntegrationEndpoint;
use Restate\Tests\Integration\Support\IntegrationRestate;
use Restate\Tests\Support\Repository;

#[Group('runtime')]
final class DocumentedRuntimeTest extends DocumentationTestCase
{
    public function testServerConfiguration(): void
    {
        $server = IntegrationEndpoint::server();
        if (!in_array($server, ['nginx-fpm', 'frankenphp-worker'], true)) {
            self::markTestSkipped('Run on nginx-fpm or frankenphp-worker.');
        }
        $runtime = IntegrationEndpoint::get();
        self::assertInstanceOf(EndpointContainer::class, $runtime);
        $app = $this->dir . '/app';
        mkdir($app . '/vendor', 0o755, true);
        $endpoint = EndpointContainer::forImage($runtime->image, 9080)
            ->withVolume(Repository::ROOT, '/repo', readOnly: true)
            ->withVolume($app, '/app', readOnly: true);
        $hello = self::snippet('how-to/installation/local-php');
        $autoload = "<?php\nrequire '/repo/vendor/autoload.php';\n";
        if ($server === 'frankenphp-worker') {
            [$pem, $key] = IdentityKeys::keyPair();
            $restate = IdentityKeys::restate($this->write('identity.pem', $pem));
            $page = 'how-to/deployment/frankenphp';
            $this->write('app/Caddyfile', self::snippet($page, language: 'caddyfile') . "\n");
            $this->write('app/worker.php', self::snippet($page));
            $this->write('app/Hello.php', str_replace(["require __DIR__ . '/vendor/autoload.php';", 'Endpoint::serve([new Hello()]);'], '', $hello));
            $this->write('app/vendor/autoload.php', $autoload . "require_once '/app/Hello.php';\n");
            $endpoint = $endpoint->withEnvironment(['RESTATE_IDENTITY_KEY' => $key])
                ->withCommand(['frankenphp', 'run', '--config', '/app/Caddyfile']);
        } else {
            $restate = IntegrationRestate::get();
            $this->write('app/vendor/autoload.php', $autoload);
            $this->write('app/index.php', $hello);
            $nginx = self::snippet('how-to/deployment/php-fpm', language: 'nginx');
            $config = $this->write('nginx.conf', "daemon off;\nevents {}\nhttp {\n{$nginx}\n}\n");
            $endpoint = $endpoint->withVolume($config, '/etc/restate-fpm/nginx.conf.template', readOnly: true)
                ->withEnvironment(['RESTATE_PHP_FPM_SCRIPT' => '/app/index.php']);
        }
        $this->env = RestateTestEnvironment::start($endpoint, $restate);
        $client = $this->env->ingressClient(new Client(['timeout' => 20]));
        self::assertSame('Hello Mary', $client->serviceClient('Hello')->request('greet', 'Mary')->call());
    }
}
