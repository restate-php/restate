<?php

declare(strict_types=1);

namespace Restate\Tests\Quickstart;

use PHPUnit\Framework\TestCase;
use Restate\Testing\Internal\Process;
use Restate\Tests\Integration\Support\HttpClient;
use Restate\Tests\Integration\Support\HttpResponse;
use Restate\Tests\Integration\Support\HttpTransportException;

/**
 * The Docker quickstart (examples/quickstart) as taught in docs/tutorials. Docker Compose starts
 * Restate, PHP and registration. Check commands alongside the results the lessons promise.
 *
 * RESTATE_PHP_QUICKSTART chooses what the PHP image installs: `local` (compose.local.yaml, the extension and the
 * packages of this checkout, from the image `just test quickstart local` builds) or `released` (PIE and Packagist,
 * as a user gets them). The Compose project has a name of its own, so a quickstart you run yourself keeps its
 * state; its ports are the same, so stop it first. `just test quickstart [local|released]`.
 */
final class QuickstartTest extends TestCase
{
    private const string PROJECT = 'restate-php-quickstart-test';

    private const string INGRESS = 'http://localhost:8080';

    private const string ADMIN = 'http://localhost:9070';

    /** Restate retries with backoff, and the greeting sleeps five seconds: a call can take a while. */
    private const float CALL_TIMEOUT = 120.0;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::compose(['down', '--volumes', '--remove-orphans']);
        self::compose(['up', '--build', '--detach'], check: true);

        // register runs once Restate and the PHP service are healthy, and exits.
        $state = '';
        self::eventually(static function () use (&$state): bool {
            [, $state] = self::compose(['ps', '--all', '--format', '{{.State}} {{.ExitCode}}', 'register']);
            $state = trim($state);
            if (str_starts_with($state, 'exited') && $state !== 'exited 0') {
                self::fail("register exited: {$state}\n" . self::logs());
            }

            return $state === 'exited 0';
        }, 180.0, static fn (): string => "register did not finish: {$state}");
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::compose(['down', '--volumes', '--remove-orphans']);
    }

    /** Lesson 1: registration. */
    public function testRegistersTheThreeServices(): void
    {
        self::assertReadmeShows('docker compose up --build -d');
        self::assertReadmeShows('docker compose ps --all');
        self::assertReadmeShows('docker compose logs register');

        $services = HttpClient::get(self::ADMIN . '/services');
        self::assertTrue($services->isSuccessful(), $services->body);
        $names = array_column(self::decode($services->body)['services'] ?? [], 'name');
        sort($names);
        self::assertSame(['Counter', 'Greeter', 'Signup'], $names);

        self::assertStringContainsString('"name":"Greeter"', self::compose(['logs', '--no-log-prefix', 'register'], check: true)[1]);
    }

    /** The first call can meet a server that is still starting its partitions, so it is retried a while. */
    public function testGreetsSarah(): void
    {
        self::assertReadmeShows(<<<'SH'
            curl localhost:8080/Greeter/greet --json '{"name": "Sarah"}'
            SH);

        $last = 'no response';
        self::eventually(static function () use (&$last): bool {
            try {
                $response = self::greet('Sarah');
            } catch (HttpTransportException $e) {
                $last = $e->getMessage();

                return false;
            }
            $last = $response->body;

            return $response->isSuccessful();
        }, 30.0, static fn (): string => "greet Sarah: {$last}");

        self::assertSame('{"message":"You said hi to Sarah!"}', $last);
    }

    public function testRetriesAlicesReminderWithoutRepeatingHerNotification(): void
    {
        self::assertReadmeShows(<<<'SH'
            curl localhost:8080/Greeter/greet --json '{"name": "Alice"}'
            SH);

        $before = self::greeterLog();
        self::assertSame('{"message":"You said hi to Alice!"}', self::greet('Alice')->body);
        $lines = substr(self::greeterLog(), strlen($before));
        self::assertSame(1, substr_count($lines, '[SIMULATED] Failed to send reminder'));
        self::assertSame(1, substr_count($lines, 'Notification sent:'));
        self::assertSame(1, substr_count($lines, 'Reminder sent:'));
    }

    /** Lesson 2: kill PHP while the greeting sleeps. */
    public function testFinishesAGreetingThePhpServiceWasKilledIn(): void
    {
        self::assertReadmeShows('id=$(sh crash.sh)');
        self::assertReadmeShows('docker compose exec restate restate invocations describe "$id"');
        self::assertReadmeShows('docker compose start greeter');
        self::assertReadmeShows('curl "localhost:8080/restate/invocation/$id/attach"');
        [$code, $stdout, $stderr] = Process::run(['sh', 'crash.sh'], self::environment(), self::directory());
        self::assertSame(0, $code, $stderr);
        $id = trim($stdout);
        self::assertStringStartsWith('inv_', $id);

        $description = '';
        self::eventually(static function () use ($id, &$description): bool {
            [, $description] = self::compose(['exec', '-T', 'restate', 'restate', 'invocations', 'describe', $id]);

            return str_contains($description, 'backing-off');
        }, 30.0, static fn (): string => "Restate does not show {$id} backing off:\n{$description}");

        self::compose(['start', 'greeter'], check: true);
        $result = HttpClient::get(self::INGRESS . "/restate/invocation/{$id}/attach", timeout: self::CALL_TIMEOUT);
        self::assertSame('{"message":"You said hi to Mary!"}', $result->body);

        self::assertSame(1, self::countInGreeterLog($id, 'Notification sent'));
        self::assertSame(1, self::countInGreeterLog($id, 'Reminder sent'));
    }

    /** Lesson 3: a Virtual Object's state, per key. */
    public function testCountsPerKey(): void
    {
        self::assertReadmeShows('curl localhost:8080/Counter/mary/add --json 1');
        self::assertReadmeShows('curl localhost:8080/Counter/mary/add --json 2');
        self::assertReadmeShows('curl -X POST localhost:8080/Counter/mary/get');

        self::assertSame('1', HttpClient::postJson(self::INGRESS . '/Counter/mary/add', '1')->body);
        self::assertSame('3', HttpClient::postJson(self::INGRESS . '/Counter/mary/add', '2')->body);
        self::assertSame('3', HttpClient::postJson(self::INGRESS . '/Counter/mary/get', null)->body);
    }

    /** Lesson 4: a Workflow waits for a valid click. */
    public function testWaitsForTheSignupClick(): void
    {
        self::assertReadmeShows(<<<'SH'
            curl localhost:8080/Signup/mary/run/send --json '"mary@example.com"'
            SH);
        self::assertReadmeShows('curl localhost:8080/Signup/mary/click --json');
        self::assertReadmeShows('curl localhost:8080/restate/workflow/Signup/mary/attach');

        $sent = HttpClient::postJson(self::INGRESS . '/Signup/mary/run/send', '"mary@example.com"');
        self::assertTrue($sent->isSuccessful(), $sent->body);

        $secret = null;
        self::eventually(static function () use (&$secret): bool {
            $found = preg_match_all('/Verification secret for mary@example\.com: ([0-9a-f-]+)/', self::greeterLog(), $matches);
            $secret = $found > 0 ? end($matches[1]) : null;

            return $secret !== null;
        }, 30.0, static fn (): string => 'no verification secret in the log');

        self::assertSame(400, HttpClient::postJson(self::INGRESS . '/Signup/mary/click', '"wrong"')->status);
        $clicked = HttpClient::postJson(self::INGRESS . '/Signup/mary/click', (string) json_encode($secret));
        self::assertTrue($clicked->isSuccessful(), $clicked->body);
        $result = HttpClient::get(self::INGRESS . '/restate/workflow/Signup/mary/attach', timeout: self::CALL_TIMEOUT);
        self::assertSame('"Welcome, mary@example.com!"', $result->body);
        $duplicate = HttpClient::postJson(self::INGRESS . '/Signup/mary/run/send', '"mary@example.com"');
        $submission = self::decode($duplicate->body);
        self::assertSame('PreviouslyAccepted', $submission['status']);
        self::assertSame(self::decode($sent->body)['invocationId'], $submission['invocationId']);
    }

    #[\Override]
    protected function onNotSuccessfulTest(\Throwable $t): never
    {
        fwrite(STDERR, "\n{$this->name()}: the Compose project's logs\n" . self::logs() . "\n");

        throw $t;
    }

    private static function greet(string $name): HttpResponse
    {
        return HttpClient::postJson(self::INGRESS . '/Greeter/greet', (string) json_encode(['name' => $name]), timeout: self::CALL_TIMEOUT);
    }

    /** The quickstart lessons show the commands this suite exercises. */
    private static function assertReadmeShows(string $command): void
    {
        $lessons = ['first-service', 'durable-execution', 'stateful-counter', 'signup-workflow'];
        $text = '';
        foreach ($lessons as $lesson) {
            $text .= file_get_contents(dirname(__DIR__, 2) . "/docs/tutorials/{$lesson}.md");
        }
        self::assertStringContainsString($command, $text, 'Change the quickstart tutorials and the test together.');
    }

    private static function countInGreeterLog(string $invocationId, string $message): int
    {
        $count = 0;
        foreach (explode("\n", self::greeterLog()) as $line) {
            if (str_contains($line, $invocationId) && str_contains($line, $message)) {
                ++$count;
            }
        }

        return $count;
    }

    private static function greeterLog(): string
    {
        return self::compose(['logs', '--no-log-prefix', 'greeter'], check: true)[1];
    }

    private static function logs(): string
    {
        [, $stdout, $stderr] = self::compose(['logs', '--no-color', '--tail', '200']);

        return $stdout . $stderr;
    }

    /**
     * `docker compose` in examples/quickstart, on this test's project.
     *
     * @param list<string> $arguments
     *
     * @return array{int, string, string} exit code, stdout, stderr
     */
    private static function compose(array $arguments, bool $check = false): array
    {
        $result = Process::run(['docker', 'compose', ...$arguments], self::environment(), self::directory());
        if ($check && $result[0] !== 0) {
            self::fail('docker compose ' . implode(' ', $arguments) . " exited {$result[0]}:\n{$result[2]}");
        }

        return $result;
    }

    /** @return array<string, string> */
    private static function environment(): array
    {
        $source = getenv('RESTATE_PHP_QUICKSTART');
        $files = match ($source === false || $source === '' ? 'local' : $source) {
            'local' => 'compose.yaml:compose.local.yaml',
            'released' => 'compose.yaml',
            default => throw new \RuntimeException('RESTATE_PHP_QUICKSTART is local or released'),
        };
        return ['COMPOSE_FILE' => $files, 'COMPOSE_PROJECT_NAME' => self::PROJECT];
    }

    /**
     * Poll until `$done` returns true, or fail with `$message` after `$timeout` seconds.
     *
     * @param \Closure(): bool $done
     * @param \Closure(): string $message
     */
    private static function eventually(\Closure $done, float $timeout, \Closure $message): void
    {
        $deadline = microtime(true) + $timeout;
        while (!$done()) {
            if (microtime(true) > $deadline) {
                self::fail($message());
            }
            usleep(500_000);
        }
    }

    /** @return array<array-key, mixed> */
    private static function decode(string $json): array
    {
        $decoded = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded, $json);

        return $decoded;
    }

    private static function directory(): string
    {
        return dirname(__DIR__, 2) . '/examples/quickstart';
    }
}
