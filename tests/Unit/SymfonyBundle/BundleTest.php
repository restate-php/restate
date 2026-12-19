<?php

declare(strict_types=1);

namespace Restate\Tests\Unit\SymfonyBundle;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Restate\SymfonyBundle\WorkerRegistry;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;

final class BundleTest extends TestCase
{
    private TestKernel $kernel;

    #[\Override]
    protected function tearDown(): void
    {
        $this->kernel->shutdown();
        new Filesystem()->remove($this->kernel->getProjectDir());
    }

    public function testImplicitDefaultAndPrivateAutoconfiguredService(): void
    {
        $this->kernel = new TestKernel(debug: true);
        $before = Greeter::$instances;
        self::assertMatchesRegularExpression('/default\s+Welcome\s+SERVICE\s+greet\s+string\s+string/', $this->kernel->debugWorkers());
        self::assertSame($before, Greeter::$instances);
        self::assertFalse($this->kernel->getContainer()->has('custom.greeter'));
    }

    public function testOptimizedContainerAndDebugNeedNeitherKeysNorAnEndpoint(): void
    {
        $this->kernel = new TestKernel([
            'worker_defaults' => ['identity_keys' => ['%env(MISSING_RESTATE_KEY)%']],
            'workers' => ['custom-worker' => ['services' => ['custom.greeter']]],
        ], static function (ContainerBuilder $builder): void {
            $builder->getDefinition('custom.greeter')->addTag('restate.service', ['worker' => 'custom-worker']);
        });
        $this->kernel->boot();
        $before = Greeter::$instances;
        $output = $this->kernel->debugWorkers('custom-worker');
        self::assertStringContainsString('Welcome', $output);
        self::assertStringNotContainsString('MISSING_RESTATE_KEY', $output);
        self::assertStringNotContainsString('Welcome', $this->kernel->debugWorkers('default'));
        self::assertSame($before, Greeter::$instances);
        $registry = $this->kernel->getContainer()->get(WorkerRegistry::class);
        self::assertInstanceOf(WorkerRegistry::class, $registry);
        try {
            $registry->get('typo');
            self::fail('Unknown worker accepted.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('custom-worker', $e->getMessage());
        }
        $this->expectExceptionMessage('has no services');
        $registry->get();
    }

    public function testTagWithoutAutoconfigurationAndAliasReferToTheSameService(): void
    {
        $this->kernel = new TestKernel(['workers' => ['mail' => ['services' => [Greeter::class]]]], static function (ContainerBuilder $builder): void {
            $builder->setAlias(Greeter::class, 'custom.greeter');
            $builder->getDefinition('custom.greeter')->setAutoconfigured(false)
                ->addTag('restate.service', ['worker' => 'mail'])
                ->addTag('restate.service', ['worker' => 'mail']);
        });
        self::assertSame(1, substr_count($this->kernel->debugWorkers('mail'), 'Welcome'));
        self::assertStringNotContainsString('Welcome', $this->kernel->debugWorkers('default'));
    }

    /** @return iterable<string, array{array<string, mixed>, string, ?\Closure}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'name' => [['workers' => ['a/b' => []]], 'Invalid Restate worker name', null];
        yield 'missing' => [['workers' => ['a' => ['services' => ['missing']]]], 'missing Symfony service', null];
        yield 'keys' => [['worker_defaults' => ['identity_keys' => []]], 'identity_keys', null];
        yield 'null keys' => [['worker_defaults' => ['identity_keys' => null]], 'identity_keys', null];
        yield 'unknown' => [[], 'Unknown Restate worker', static function (ContainerBuilder $builder): void {
            $builder->getDefinition('custom.greeter')->addTag('restate.service', ['worker' => 'absent']);
        }];
        yield 'conflict' => [['workers' => ['a' => ['services' => ['custom.greeter']]]], 'Conflicting Restate workers', static function (ContainerBuilder $builder): void {
            $builder->getDefinition('custom.greeter')->addTag('restate.service', ['worker' => 'default']);
        }];
        yield 'duplicate' => [[], 'Duplicate Restate service', static function (ContainerBuilder $builder): void {
            $builder->register('another', Greeter::class)->addTag('restate.service');
        }];
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationFailsCompilation(array $config, string $message, ?\Closure $services): void
    {
        $this->kernel = new TestKernel($config, $services);
        $this->expectExceptionMessage($message);
        $this->kernel->boot();
    }
}
