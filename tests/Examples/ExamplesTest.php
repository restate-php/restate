<?php

declare(strict_types=1);

namespace Restate\Tests\Examples;

use PHPUnit\Framework\Attributes\DataProvider;
use Restate\TerminalError;
use Restate\Testing\PhpCliServer;
use Symfony\Component\Process\Process;

final class ExamplesTest extends DocumentationTestCase
{
    /** Run the lesson's curl lines in order against this test's private ingress. */
    private function requests(string $lesson): \Closure
    {
        $text = (string) file_get_contents(self::ROOT . "/docs/tutorials/{$lesson}.md");
        preg_match_all('/^curl .+$/m', $text, $matches);
        $lines = $matches[0];
        $n = 0;

        return function (int $status = 200, array $variables = []) use ($lesson, $lines, &$n): mixed {
            $line = $lines[$n++] ?? self::fail("Missing curl command {$n} in {$lesson}");
            $command = str_replace(['localhost:8080', 'curl -i '], [$this->env->ingressUrl(), 'curl '], $line);
            $curl = new Process(['sh', '-ec', $command . ' -sS --max-time 30 -w "\n%{http_code}"'], $this->dir, $variables);
            $result = $curl->mustRun()->getOutput();
            self::assertSame((string) $status, substr($result, -3), "{$line}\n{$result}");
            $body = substr($result, 0, -4);

            return $body === '' ? null : json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        };
    }

    public function testHandlerEditsFromTheLessons(): void
    {
        $greeter = (string) file_get_contents(self::EXAMPLES . 'quickstart/src/Greeter.php');
        $preview = self::snippet('tutorials/first-service');
        $this->write('Greeter.php', self::addMethod($greeter, $preview));
        $this->start(PhpCliServer::forScript(__DIR__ . '/quickstart.php')
            ->withEnvironment(['LESSON_CLASSES' => $this->dir, 'LOG_LEVEL' => 'debug']));
        $first = $this->requests('first-service');
        self::assertSame(['message' => 'You said hi to Sarah!'], $first());
        $offset = $this->env->endpointLogSize();
        self::assertSame(['message' => 'Hello, Sam!'], $first());
        self::assertStringNotContainsString('Invocation suspended', $this->env->endpointLog($offset));

        $preview = explode('{', $preview, 2)[0] . "{\n" . self::snippet('tutorials/durable-execution') . "\n}";
        $this->write('Greeter.php', self::addMethod($greeter, $preview));
        $this->env->restartEndpoint();
        $durable = $this->requests('durable-execution');
        self::assertSame(['message' => 'Hello, Sam!'], $durable());
        self::assertStringContainsString('Invocation suspended', $this->env->endpointLog($offset));
        self::assertStringContainsString('Replaying invocation', $this->env->endpointLog($offset));
        self::assertSame(['message' => 'You said hi to Alice!'], $durable());
        self::assertSame(1, substr_count($this->env->endpointLog($offset), '[SIMULATED] Failed to send reminder'));

        $counterCall = $this->requests('stateful-counter');
        self::assertSame([1, 3, 3, 0], [$counterCall(), $counterCall(), $counterCall(), $counterCall()]);
        $counter = (string) file_get_contents(self::EXAMPLES . 'quickstart/src/Counter.php');
        $this->write('Counter.php', self::addMethod($counter, self::snippet('tutorials/stateful-counter')));
        $this->env->restartEndpoint();
        $this->env->registerEndpoint();
        self::assertSame([3, 4, null, 0, 4], [$counterCall(), $counterCall(), $counterCall(), $counterCall(), $counterCall()]);
    }

    public function testSignupExercise(): void
    {
        $this->start(__DIR__ . '/quickstart.php');
        $signup = $this->requests('signup-workflow');
        $sent = $signup(202);
        $this->env->waitForInvocationStatus($sent['invocationId'], 'suspended');
        self::assertSame(1, preg_match('/Verification secret for mary@example\.com: ([a-f0-9]{32})/', $this->env->endpointLog(), $match));
        $signup(400);
        self::assertNull($signup(200, ['token' => $match[1]]));
        self::assertSame('Welcome, mary@example.com!', $signup());
        $duplicate = $signup(202);
        self::assertSame('PreviouslyAccepted', $duplicate['status']);
        self::assertSame($sent['invocationId'], $duplicate['invocationId']);
    }

    public function testTwoCustomersExercise(): void
    {
        symlink(self::EXAMPLES . 'testing/endpoint.php', $this->dir . '/endpoint.php');
        $source = (string) file_get_contents(self::EXAMPLES . 'testing/GreeterTest.php');
        $test = self::addMethod($source, self::snippet('tutorials/testing-services'));
        self::assertStringContainsString('1 test, 2 assertions', $this->runTestFile($test, filter: 'testTwoCustomers'));
        $broken = str_replace("'-b'", "'-a'", $test);
        $failure = $this->runTestFile($broken, filter: 'testTwoCustomers', exit: 1);
        self::assertStringContainsString('Failed asserting that 3 is identical to 1', $failure);
        self::assertStringContainsString('4 tests, 6 assertions', $this->runTestFile($test));
    }

    public function testCheckout(): void
    {
        mkdir($this->dir . '/examples/checkout', 0o700, true);
        $source = (string) file_get_contents(self::EXAMPLES . 'checkout/services.php');
        $this->write('examples/checkout/services.php', $source);
        $index = $this->dir . '/examples/checkout/index.php';
        copy(self::EXAMPLES . 'checkout/index.php', $index);
        $client = $this->start($index);
        $stock = $client->objectClient('Inventory', 'book');
        $checkout = $this->requests('checkout');
        $paid = ['status' => 'paid', 'receipt' => 'receipt-order-1'];
        self::assertSame($paid, $checkout());
        self::assertSame(2, $checkout());
        $checkout(409);
        self::assertSame('PreviouslyAccepted', $checkout(202)['status']);
        self::assertSame($paid, $checkout());
        self::assertSame(2, $checkout());
        $checkout(402);
        self::assertSame(2, $checkout());

        $rule = self::snippet('tutorials/checkout');
        $this->write('examples/checkout/services.php', str_replace('if ($order->product', $rule . "\n" . 'if ($order->product', $source));
        $this->env->restartEndpoint();
        $checkout(400);
        self::assertSame(2, $checkout());
        $client->workflowClient('Checkout', 'order-4')->request('run', ['product' => 'book', 'quantity' => 5])->call();
        self::assertSame(7, $stock->request('reserved')->call());
    }

    public function testIngressAndRecovery(): void
    {
        require_once self::EXAMPLES . 'ingress-client/demo.php';
        $client = $this->start(PhpCliServer::forScript(__DIR__ . '/quickstart.php')->withEnvironment(['LOG_LEVEL' => 'debug']));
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
        $rejected = $this->env->ingressClient()->workflowClient('Review', 'draft-2');
        $rejected->submit('revision');
        $rejected->request('decide', false)->call();
        self::assertSame('Rejected: revision', $rejected->attach());
    }

    public function testQuotes(): void
    {
        $shipping = $this->start(self::EXAMPLES . 'concurrency/index.php')->serviceClient('Shipping');
        self::assertSame(['express' => 1200, 'standard' => 500], $shipping->request('compare')->call());
        self::assertSame(1200, $shipping->request('deadline', 1)->call());
        self::assertTerminal(422, fn () => $shipping->request('deadline', 0)->call());
        self::assertTerminal(504, fn () => $shipping->request('deadline', 7)->call());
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
