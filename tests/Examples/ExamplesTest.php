<?php

declare(strict_types=1);

namespace Restate\Tests\Examples;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Restate\Ingress\SendStatus;
use Restate\TerminalError;
use Restate\Testing\PhpCliServer;
use Restate\Testing\RestateProcess;
use Restate\Testing\RestateTestEnvironment;

final class ExamplesTest extends TestCase
{
    private const string EXAMPLES = __DIR__ . '/../../examples/';

    private RestateTestEnvironment $env;

    private function start(string $script): void
    {
        $this->env = RestateTestEnvironment::start(PhpCliServer::forScript($script), RestateProcess::default());
    }

    protected function tearDown(): void
    {
        if (isset($this->env)) {
            $this->env->stop();
        }
    }

    public function testHandlerEditsFromTheLessons(): void
    {
        // Apply the learner's edits to copies, leaving their working directory untouched.
        $preview = self::lessonCode('first-service');
        $preview = explode('{', $preview, 2)[0] . "{\n" . self::lessonCode('durable-execution') . "\n}";
        $dir = sys_get_temp_dir() . '/restate-lessons-' . bin2hex(random_bytes(6));
        mkdir($dir, 0o700);
        try {
            $project = self::EXAMPLES . 'quickstart/';
            foreach (['Greeter' => $preview, 'Counter' => self::lessonCode('stateful-counter')] as $class => $method) {
                $source = (string) file_get_contents($project . "src/{$class}.php");
                $source = substr($source, 0, (int) strrpos($source, '}'));
                file_put_contents("{$dir}/{$class}.php", $source . "\n{$method}\n}\n");
            }
            $this->env = RestateTestEnvironment::start(
                PhpCliServer::forScript(__DIR__ . '/quickstart.php')->withEnvironment(['LESSON_CLASSES' => $dir]),
                RestateProcess::default(),
            );
            $client = $this->env->ingressClient();
            $response = $client->serviceClient('Greeter')->request('preview', ['name' => 'Sam'])->call();
            self::assertSame(['message' => 'Hello, Sam!'], $response);
            $mary = $client->objectClient('Counter', 'mary');
            $sam = $client->objectClient('Counter', 'sam');
            self::assertSame(1, $mary->request('add', 1)->call());
            self::assertSame(3, $mary->request('add', 2)->call());
            $sam->request('add', 4)->call();
            $mary->request('reset')->call();
            self::assertSame(0, $mary->request('get')->call());
            self::assertSame(4, $sam->request('get')->call());
        } finally {
            foreach (['Greeter', 'Counter'] as $class) {
                $copy = "{$dir}/{$class}.php";
                if (is_file($copy)) {
                    unlink($copy);
                }
            }
            rmdir($dir);
        }
    }

    private static function lessonCode(string $name): string
    {
        $lesson = (string) file_get_contents(__DIR__ . "/../../docs/tutorials/{$name}.md");
        self::assertSame(1, preg_match('/```php\n(.*?)\n```/s', $lesson, $matches));

        return $matches[1];
    }

    public function testCheckout(): void
    {
        $this->start(self::EXAMPLES . 'checkout/index.php');
        $client = $this->env->ingressClient();
        $stock = $client->objectClient('Inventory', 'book');
        $order = ['product' => 'book', 'quantity' => 2];
        $checkout = $client->workflowClient('Checkout', 'order-1');
        $paid = ['status' => 'paid', 'receipt' => 'receipt-order-1'];
        self::assertSame($paid, $checkout->request('run', $order)->call());
        try {
            $checkout->request('run', $order)->call();
            self::fail('Calling run twice with the same workflow key should conflict.');
        } catch (TerminalError $error) {
            self::assertSame(409, $error->statusCode());
        }
        self::assertSame(SendStatus::PreviouslyAccepted, $checkout->submit($order)->status());
        self::assertSame($paid, $checkout->attach());
        self::assertSame(2, $stock->request('reserved')->call());

        $rejected = $client->workflowClient('Checkout', 'decline-2');
        try {
            $rejected->request('run', ['product' => 'book', 'quantity' => 1])->call();
            self::fail('Expected a declined payment');
        } catch (TerminalError $error) {
            self::assertSame(402, $error->statusCode());
        }
        self::assertSame(2, $stock->request('reserved')->call());
    }

    public function testIngressAndRecovery(): void
    {
        require_once self::EXAMPLES . 'ingress-client/demo.php';
        $this->env = RestateTestEnvironment::start(
            PhpCliServer::forScript(__DIR__ . '/quickstart.php')->withEnvironment(['LOG_LEVEL' => 'debug']),
            RestateProcess::default(),
        );
        $client = $this->env->ingressClient();
        $lines = \demo($client, 'demo', function (string $email) use ($client): string {
            $deadline = microtime(true) + 10;
            do {
                if (preg_match('/Verification secret for ' . preg_quote($email, '/') . ': ([0-9a-f]{32})/', $this->env->endpointLog(), $match) === 1) {
                    try {
                        $client->workflowClient('Signup', 'demo')->request('click', 'wrong')->call();
                        self::fail('An invalid token must leave the workflow waiting for a valid click.');
                    } catch (TerminalError $error) {
                        self::assertSame(400, $error->statusCode());
                    }

                    return $match[1];
                }
                usleep(100_000);
            } while (microtime(true) < $deadline);
            self::fail('No verification token in the log');
        });
        self::assertSame(['You said hi to Mary!', 'First result: 2', 'Count after resending: 2', 'Welcome, demo@example.com!'], iterator_to_array($lines));

        $offset = $this->env->endpointLogSize();
        $sent = $client->serviceClient('Greeter')->request('greet', ['name' => 'Alice'])->send();
        $this->env->waitForInvocationStatus($sent->invocationId(), 'suspended');
        self::assertStringContainsString("[{$sent->invocationId()}] Notification sent:", $this->env->endpointLog($offset));
        $this->env->killEndpoint();
        $this->env->waitForInvocationStatus($sent->invocationId(), 'backing-off', 15);
        $this->env->startEndpoint();
        self::assertSame(['message' => 'You said hi to Alice!'], $sent->attach());
        $log = $this->env->endpointLog($offset);
        self::assertSame(1, substr_count($log, '[SIMULATED] Failed to send reminder'));
        self::assertSame(1, substr_count($log, 'Notification sent:'));
        self::assertSame(1, substr_count($log, 'Reminder sent:'));
    }

    public function testApproval(): void
    {
        $this->start(self::EXAMPLES . 'external-events/index.php');
        $review = $this->env->ingressClient()->workflowClient('Review', 'draft-1');
        $review->submit('proposal');
        $review->request('decide', true)->call();
        self::assertSame('Approved: proposal', $review->attach());
    }

    public function testQuotes(): void
    {
        $this->start(self::EXAMPLES . 'concurrency/index.php');
        self::assertSame(['express' => 1200, 'standard' => 500], $this->env->ingressClient()->serviceClient('Shipping')->request('compare')->call());
    }

    /** @return iterable<string, array{string}> */
    public static function helloEndpoints(): iterable
    {
        foreach (['greeter.php', 'attribute-greeter.php', 'psr-endpoint-handler.php'] as $file) {
            yield $file => [$file];
        }
    }

    #[DataProvider('helloEndpoints')]
    public function testHello(string $file): void
    {
        $this->start(self::EXAMPLES . $file);
        self::assertSame('Hello Mary', $this->env->ingressClient()->serviceClient('Hello')->request('greet', 'Mary')->call());
    }

    /** @return iterable<string, array{string}> */
    public static function adapters(): iterable
    {
        yield 'Symfony' => ['Symfony'];
        yield 'Valinor' => ['Valinor'];
    }

    #[DataProvider('adapters')]
    public function testAdapters(string $adapter): void
    {
        $this->start(self::EXAMPLES . strtolower($adapter) . '-json-payloads.php');
        foreach (['Attribute', 'Builder'] as $style) {
            $users = $this->env->ingressClient()->serviceClient("{$adapter}{$style}Users");
            $result = $users->request('create', ['user_name' => 'Mary'])->call();
            self::assertIsArray($result);
            self::assertSame('Mary', $result['user_name']);
            self::assertSame('user-1', $result['user_id']);
            if ($adapter === 'Symfony') {
                self::assertNotFalse(\DateTimeImmutable::createFromFormat(DATE_ATOM, $result['created_at']));
            }
        }
    }
}
