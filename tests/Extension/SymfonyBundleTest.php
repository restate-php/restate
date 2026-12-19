<?php

declare(strict_types=1);

namespace Restate\Tests\Extension;

use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Restate\Attributes\Handler;
use Restate\Attributes\Service;
use Restate\Context;
use Restate\EndpointResponse;
use Restate\ErrorMapper;
use Restate\HandlerExecution;
use Restate\HandlerInterceptor;
use Restate\RunExecution;
use Restate\RunInterceptor;
use Restate\SymfonyBundle\Internal\ProtocolResponse;
use Restate\SymfonyBundle\WorkerApplication;
use Restate\TerminalError;
use Restate\Tests\Support\Protocol\FrameCodec;
use Restate\Tests\Support\RequestIdentityTestSupport;
use Restate\Tests\Unit\SymfonyBundle\AttemptState;
use Restate\Tests\Unit\SymfonyBundle\Greeter;
use Restate\Tests\Unit\SymfonyBundle\TestKernel;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\Attribute\Groups;

final class SymfonyBundleTest extends ExtensionTestCase
{
    private const string DISCOVERY = 'application/vnd.restate.endpointmanifest.v5+json';
    private TestKernel $kernel;

    #[\Override]
    protected function tearDown(): void
    {
        if (isset($this->kernel)) {
            $this->kernel->shutdown();
            new Filesystem()->remove($this->kernel->getProjectDir());
        }
    }

    public function testDiscoveryAndSignedBinaryInvocationsUseTheSelectedWorker(): void
    {
        [$discoveryKey, $discovery] = RequestIdentityTestSupport::signedIdentity('/discover');
        [$invokeKey, $invocation] = RequestIdentityTestSupport::signedIdentity('/invoke/Welcome/greet');
        $this->kernel = new TestKernel([
            'worker_defaults' => ['identity_keys' => ['%env(MISSING_DEFAULT_KEY)%'], 'logger' => 'monolog.logger.restate', 'core_log_level' => null],
            'workers' => ['secure' => ['services' => ['custom.greeter'], 'identity_keys' => [$discoveryKey, $invokeKey]]],
        ], static function (ContainerBuilder $container): void {
            $container->setAlias(Greeter::class, 'custom.greeter')->setPublic(true);
            $container->register(TestHandler::class, TestHandler::class)->setPublic(true);
            $container->register('monolog.logger.restate', Logger::class)->setArguments(['restate', [new Reference(TestHandler::class)]]);
        });
        $before = Greeter::$instances;
        $app = new WorkerApplication($this->kernel, 'secure');
        self::assertSame(200, $app->handle(Request::create('/health'))->getStatusCode());
        $request = Request::create('/discover?worker=default', server: ['HTTP_ACCEPT' => self::DISCOVERY]);
        self::assertSame(401, $app->handle($request)->getStatusCode());
        $logs = $this->kernel->getContainer()->get(TestHandler::class);
        self::assertInstanceOf(TestHandler::class, $logs);
        self::assertTrue($logs->hasErrorRecords());
        $request->headers->add($discovery);
        $response = $app->handle($request);
        self::assertSame('1.1', $response->getProtocolVersion());
        self::assertSame(self::DISCOVERY, $response->headers->get('Content-Type'));
        $manifest = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['Welcome'], array_column($manifest['services'], 'name'));
        self::assertSame(['greet'], array_column($manifest['services'][0]['handlers'], 'name'));
        self::assertMatchesRegularExpression('/secure\s+Welcome\s+SERVICE\s+greet/', $this->kernel->debugWorkers('secure'));
        self::assertSame($before, Greeter::$instances);

        // Other consumers see the original shared service, distinct from every attempt.
        $shared = $this->kernel->getContainer()->get(Greeter::class);
        self::assertInstanceOf(Greeter::class, $shared);
        self::assertSame(++$before, Greeter::$instances);
        $state = $this->kernel->getContainer()->get(AttemptState::class);
        self::assertInstanceOf(AttemptState::class, $state);
        foreach (["a\x00\xff", 'second'] as $input) {
            $request = self::invocation($input);
            self::assertSame(401, $app->handle($request)->getStatusCode());
            $request->headers->add($invocation);
            $response = $app->handle($request);
            self::assertSame(200, $response->getStatusCode());
            self::assertStringContainsString(FrameCodec::outputSuccessFrame(++$before . ':' . $input), (string) $response->getContent());
            self::assertSame($input, $state->tenant);
            $app->terminate($request, $response);
            self::assertNull($state->tenant);
        }
        self::assertSame(2, $state->resets);
        self::assertSame($shared, $this->kernel->getContainer()->get(Greeter::class));
    }

    public function testUnsignedDiscoveryProtocolErrorsAndRepeatedHeaders(): void
    {
        $this->kernel = new TestKernel();
        $app = new WorkerApplication($this->kernel);
        self::assertSame(200, $app->handle(Request::create('/discover', server: ['HTTP_ACCEPT' => self::DISCOVERY]))->getStatusCode());
        self::assertSame(415, $app->handle(Request::create('/discover'))->getStatusCode());
        self::assertSame(404, $app->handle(Request::create('/checkout'))->getStatusCode());
        $request = self::invocation('test');
        $request->headers->remove('Content-Type');
        self::assertSame(415, $app->handle($request)->getStatusCode());
        $response = new ProtocolResponse(new EndpointResponse(202, [['x-test', 'one'], ['X-Test', 'two']], "\0\xff"));
        self::assertSame(['one', 'two'], $response->headers->all('x-test'));
        self::assertSame("\0\xff", $response->getContent());
    }

    public function testInvalidKeyFailsClosedOnlyOnSelectedEndpoint(): void
    {
        $this->kernel = new TestKernel(['worker_defaults' => ['identity_keys' => ['invalid']]]);
        $this->kernel->boot();
        $this->expectException(\InvalidArgumentException::class);
        new WorkerApplication($this->kernel);
    }

    public function testOrderedHooksAndErrorMapping(): void
    {
        $this->kernel = new TestKernel([
            'worker_defaults' => ['error_mapper' => 'outer', 'interceptors' => ['outer', 'middle']],
            'workers' => ['default' => ['interceptors' => ['last']]],
        ], static function (ContainerBuilder $container): void {
            foreach (['inner', 'outer', 'middle', 'last'] as $id) {
                $container->register($id, TestHook::class)->setArguments([$id]);
            }
            $container->getDefinition('inner')->addTag('restate.interceptor', ['worker' => 'default']);
            $container->getDefinition('outer')->addTag('restate.interceptor', ['priority' => 100])->addTag('restate.interceptor');
        });
        $app = new WorkerApplication($this->kernel);
        TestHook::$calls = [];
        $response = $app->handle(self::invocation('fail'));
        self::assertStringContainsString(FrameCodec::terminalFailureFrame(422, 'mapped'), (string) $response->getContent());
        self::assertSame(['outer', 'inner', 'middle', 'last'], TestHook::$calls);
        TestHook::$calls = [];
        $app->handle(self::invocation('step'));
        self::assertSame(['outer', 'inner', 'middle', 'last', 'run:outer', 'run:inner', 'run:middle', 'run:last'], TestHook::$calls);
    }

    public function testSymfonySerializerContextsAreOptInAndWorkerSpecific(): void
    {
        $this->kernel = new TestKernel([
            'workers' => ['api' => ['services' => ['dto'], 'serialization' => [
                'adapter' => 'symfony',
                'normalization_context' => ['groups' => ['read']],
                'denormalization_context' => ['groups' => ['write']],
            ]]],
        ], static function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', ['serializer' => ['enabled' => true]]);
            $container->register('dto', DtoService::class);
        });
        $request = self::invocation('{"name":"Mary","ignored":"hidden"}', '/invoke/Dto/echo');
        $response = new WorkerApplication($this->kernel, 'api')->handle($request);
        self::assertStringContainsString(FrameCodec::outputSuccessFrame('{"name":"Mary"}'), (string) $response->getContent());
        $other = new WorkerApplication($this->kernel)->handle($request);
        self::assertStringContainsString(FrameCodec::terminalFailureFrame(404, 'Unknown service Dto'), (string) $other->getContent());
    }

    private static function invocation(string $input, string $path = '/invoke/Welcome/greet'): Request
    {
        $journal = FrameCodec::startFrame('inv-1', 1) . FrameCodec::inputCommandFrame($input);

        return Request::create($path, 'POST', server: ['CONTENT_TYPE' => self::V7], content: $journal);
    }
}

final class TestHook implements HandlerInterceptor, RunInterceptor, ErrorMapper
{
    /** @var list<string> */
    public static array $calls = [];

    public function __construct(private string $id)
    {
    }

    #[\Override]
    public function interceptHandler(HandlerExecution $execution, \Closure $next): void
    {
        self::$calls[] = $this->id;
        $next();
    }

    #[\Override]
    public function interceptRun(RunExecution $execution, \Closure $next): void
    {
        self::$calls[] = 'run:' . $this->id;
        $next();
    }

    #[\Override]
    public function map(\Throwable $error): ?TerminalError
    {
        return $error instanceof \DomainException ? new TerminalError('mapped', 422) : null;
    }
}

final class TestDto
{
    #[Groups(['read', 'write'])]
    public string $name;
    public string $ignored = '';
}

#[Service('Dto')]
final class DtoService
{
    #[Handler]
    public function echo(Context $ctx, TestDto $dto): TestDto
    {
        return $dto;
    }
}
