<?php

declare(strict_types=1);

namespace Restate\Tests\Examples;

use Restate\Testing\ExternalRestate;
use Restate\Testing\PhpCliServer;
use Restate\Testing\RestateTestEnvironment;
use Symfony\Component\Process\Process;

final class EnvironmentTest extends DocumentationTestCase
{
    public function testNativeRecovery(): void
    {
        $source = str_replace("__DIR__ . '/../public/restate.php'", var_export(self::EXAMPLES . 'testing/endpoint.php', true), self::snippet('how-to/testing/native'));
        $body = self::snippet('how-to/testing/phpunit');
        $test = self::addMethod($source, "public function testRecovery(): void {\n{$body}\n}");
        self::assertStringContainsString('1 test, 1 assertion', $this->runTestFile($test));
    }

    public function testExternalEnvironment(): void
    {
        $client = $this->start(self::EXAMPLES . 'testing/endpoint.php');
        $source = str_replace('http://127.0.0.1:8000', $this->env->endpointUrl(), self::snippet('how-to/testing/external'));
        $test = self::addMethod($source, <<<'PHP'
            public function testExternal(): void {
                $client = self::restate()->ingressClient();
                self::assertSame(2, $client->objectClient('Counter', 'shared')->request('add', 2)->call());
            }
            PHP);
        $this->runTestFile($test, [
            'RESTATE_ADMIN_URL' => $this->env->adminUrl(),
            'RESTATE_INGRESS_URL' => $this->env->ingressUrl(),
        ]);
        self::assertSame(3, $client->objectClient('Counter', 'shared')->request('add', 1)->call());
    }

    public function testMultipleEndpoints(): void
    {
        $this->write('orders.php', <<<'PHP'
            <?php
            require __DIR__ . '/vendor/autoload.php';
            $orders = Restate\Workflow::new('Orders')
                ->run(static fn (Restate\WorkflowContext $ctx): string => 'done')
                ->sharedHandler('status', static fn (Restate\WorkflowSharedContext $ctx): string => 'ready');
            Restate\Endpoint::serve([$orders]);
            PHP);
        symlink(self::EXAMPLES . 'checkout/services.php', $this->dir . '/services.php');
        $this->write('payments.php', <<<'PHP'
            <?php
            require __DIR__ . '/vendor/autoload.php';
            require __DIR__ . '/services.php';
            Restate\Endpoint::serve([new Payments()]);
            PHP);
        $source = str_replace(']);', '], \Restate\Testing\RestateProcess::default());', self::snippet('how-to/testing/multiple-endpoints'));
        $script = $this->write('test.php', $source . "\n" . 'echo "$status:$receipt:$order";');
        $run = new Process([PHP_BINARY, '-d', 'auto_prepend_file=' . self::ROOT . '/vendor/autoload.php', $script], self::ROOT);
        self::assertMatchesRegularExpression('/^ready:receipt-(order-[0-9a-f]{16}):\1$/', $run->mustRun()->getOutput());
    }

    public function testUpgradeWhileSuspended(): void
    {
        $source = (string) file_get_contents(self::EXAMPLES . 'external-events/index.php');
        $source = str_replace('dirname(__DIR__, 2)', '__DIR__', $source);
        $client = $this->start($this->write('old.php', $source));
        $old = $this->env->query('SELECT id FROM sys_deployment')[0]['id'];
        self::assertIsString($old);
        $review = $client->workflowClient('Review', 'first');
        $sent = $review->submit('proposal');
        $this->env->waitForInvocationStatus($sent->invocationId(), 'suspended');

        $next = $this->write('new.php', str_replace('Approved:', 'Accepted:', $source));
        $new = RestateTestEnvironment::start(
            PhpCliServer::forScript($next),
            ExternalRestate::at($this->env->adminUrl(), $this->env->ingressUrl()),
        );
        try {
            $cli = ['restate', 'deployments'];
            $addresses = ['RESTATE_ADMIN_URL' => $this->env->adminUrl(), 'RESTATE_INGRESS_URL' => $this->env->ingressUrl()];
            $describe = new Process([...$cli, 'describe', $old, '--extra'], env: $addresses);
            self::assertStringContainsString('Review', $describe->mustRun()->getOutput());
            $second = $client->workflowClient('Review', 'second');
            $second->submit('proposal');
            $second->request('decide', true)->call();
            self::assertSame('Accepted: proposal', $second->attach());
            $review->request('decide', true)->call();
            self::assertSame('Approved: proposal', $review->attach());
            $this->env->waitForInvocationStatus($sent->invocationId(), 'completed');
            new Process([...$cli, 'remove', $old, '--yes'], env: $addresses)->mustRun();
            $this->env->killEndpoint();
            self::assertNotContains($old, array_column($this->env->query('SELECT id FROM sys_deployment'), 'id'));
            self::assertSame('Approved: proposal', $review->attach());
        } finally {
            $new->stop();
        }
    }
}
