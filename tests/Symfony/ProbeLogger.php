<?php

declare(strict_types=1);

namespace App;

use Psr\Log\AbstractLogger;
use Symfony\Contracts\Service\ResetInterface;

/** Deliberately keep both a per-worker identity and request-local logging context. */
final class ProbeLogger extends AbstractLogger implements ResetInterface
{
    public readonly string $worker;
    public ?string $tenant = null;
    private bool $dirty = false;

    public function __construct()
    {
        $this->worker = bin2hex(random_bytes(6));
    }

    public function isClean(): bool
    {
        return $this->tenant === null && !$this->dirty;
    }

    #[\Override]
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if ($message === 'probe') {
            $this->dirty = true;
        }
    }

    #[\Override]
    public function reset(): void
    {
        $this->tenant = null;
        $this->dirty = false;
    }
}
