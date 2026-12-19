<?php

declare(strict_types=1);

namespace Restate\Tests\Unit\SymfonyBundle;

use Symfony\Contracts\Service\ResetInterface;

final class AttemptState implements ResetInterface
{
    public ?string $tenant = null;
    public int $resets = 0;

    #[\Override]
    public function reset(): void
    {
        $this->tenant = null;
        ++$this->resets;
    }
}
