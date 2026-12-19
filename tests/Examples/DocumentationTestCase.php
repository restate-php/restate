<?php

declare(strict_types=1);

namespace Restate\Tests\Examples;

use GuzzleHttp\Client;
use PHPUnit\Framework\TestCase;
use Restate\Ingress\IngressClient;
use Restate\TerminalError;
use Restate\Testing\PhpCliServer;
use Restate\Testing\RestateProcess;
use Restate\Testing\RestateTestEnvironment;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

abstract class DocumentationTestCase extends TestCase
{
    protected const string ROOT = __DIR__ . '/../..';
    protected const string EXAMPLES = self::ROOT . '/examples/';
    protected RestateTestEnvironment $env;
    protected string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/restate-docs-' . bin2hex(random_bytes(8));
        mkdir($this->dir, 0o700);
        symlink(self::ROOT . '/vendor', $this->dir . '/vendor');
    }

    protected function tearDown(): void
    {
        if (isset($this->env)) {
            $this->env->stop();
        }
        new Filesystem()->remove($this->dir);
    }

    protected function start(string|PhpCliServer $script): IngressClient
    {
        $this->env = RestateTestEnvironment::start(
            is_string($script) ? PhpCliServer::forScript($script) : $script,
            RestateProcess::default(),
        );

        return $this->env->ingressClient(new Client(['timeout' => 30]));
    }

    protected static function snippet(string $page, int $number = 1, string $language = 'php'): string
    {
        $text = (string) file_get_contents(self::ROOT . "/docs/{$page}.md");
        preg_match_all("/^ *```{$language}\\h*\\n(.*?)^ *``` *$/ms", $text, $blocks);

        return rtrim($blocks[1][$number - 1] ?? self::fail("Missing {$language} block {$number} in {$page}"));
    }

    protected function write(string $file, string $code): string
    {
        $path = "{$this->dir}/{$file}";
        file_put_contents($path, $code);

        return $path;
    }

    protected static function addMethod(string $source, string $method): string
    {
        return substr($source, 0, (int) strrpos($source, '}')) . "\n{$method}\n}\n";
    }

    /** @param array<string, string> $environment */
    protected function runTestFile(string $source, array $environment = [], ?string $filter = null, int $exit = 0): string
    {
        $file = $this->write('GreeterTest.php', $source);
        $args = [PHP_BINARY, 'vendor/bin/phpunit', '--no-configuration', '--bootstrap', 'vendor/autoload.php', '--colors=never', $file];
        if ($filter !== null) {
            array_push($args, '--filter', $filter);
        }
        $process = new Process($args, self::ROOT, $environment + ['RESTATE_PHP_TEST_RESTATE' => 'process']);
        $process->run();
        $output = $process->getOutput() . $process->getErrorOutput();
        self::assertSame($exit, $process->getExitCode(), $output);

        return $output;
    }

    protected static function assertTerminal(int $status, \Closure $call): void
    {
        try {
            $call();
            self::fail("Expected terminal error {$status}");
        } catch (TerminalError $error) {
            self::assertSame($status, $error->statusCode(), $error->getMessage());
        }
    }
}
