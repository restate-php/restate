<?php

declare(strict_types=1);

namespace App;

use Restate\Attributes\Handler;
use Restate\Attributes\Service;
use Restate\Context;
use Restate\TerminalError;

#[Service('LifecycleProbe')]
final readonly class Probe
{
    private string $instance;

    public function __construct(private ProbeLogger $logger)
    {
        $this->instance = bin2hex(random_bytes(6));
    }

    #[Handler]
    public function check(Context $ctx, string $mode): string
    {
        $this->record('attempt', $mode);
        $this->logger->tenant = $mode;
        $this->logger->info('probe');
        if ($mode === 'fail') {
            throw new TerminalError('expected failure', 422);
        }
        if ($mode === 'sleep') {
            $ctx->run('record', fn () => $this->record('step', $mode));
            $ctx->sleep(100);
        }

        return 'ok';
    }

    private function record(string $event, string $mode): void
    {
        file_put_contents('/tmp/attempts.jsonl', json_encode([
            'event' => $event, 'mode' => $mode, 'worker' => $this->logger->worker, 'handler' => $this->instance,
            'clean' => $this->logger->isClean(), 'frankenphp' => isset($_SERVER['FRANKENPHP_WORKER']),
        ], JSON_THROW_ON_ERROR) . "\n", FILE_APPEND);
    }
}
