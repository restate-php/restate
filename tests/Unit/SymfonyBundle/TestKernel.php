<?php

declare(strict_types=1);

namespace Restate\Tests\Unit\SymfonyBundle;

use Restate\SymfonyBundle\RestateBundle;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

final class TestKernel extends Kernel
{
    /**
     * @param array<string, mixed> $config
     * @param null|\Closure(ContainerBuilder): void $services
     */
    public function __construct(private array $config = [], private ?\Closure $services = null, bool $debug = false)
    {
        parent::__construct('test' . bin2hex(random_bytes(6)), $debug);
    }

    #[\Override]
    public function getProjectDir(): string
    {
        return sys_get_temp_dir() . '/restate-' . $this->getEnvironment();
    }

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
            $container->loadFromExtension('framework', ['secret' => 'test']);
            $container->loadFromExtension('restate', $this->config);
            $container->register('custom.greeter', Greeter::class)->setAutowired(true)->setAutoconfigured(true);
            $container->register(AttemptState::class, AttemptState::class)->setAutoconfigured(true)->setPublic(true);
            if ($this->services !== null) {
                ($this->services)($container);
            }
        });
    }

    public function debugWorkers(?string $worker = null): string
    {
        $tester = new CommandTester(new Application($this)->find('debug:restate'));
        $tester->execute($worker === null ? [] : ['--worker' => $worker]);

        return $tester->getDisplay();
    }
}
