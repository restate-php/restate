<?php

declare(strict_types=1);

namespace Restate\Tests\Unit\SymfonyBundle;

use Restate\Attributes\Handler;
use Restate\Attributes\Input;
use Restate\Attributes\Output;
use Restate\Attributes\Service;
use Restate\Context;

#[Service('Welcome')]
final class Greeter
{
    public static int $instances = 0;
    private int $instance;

    public function __construct(private AttemptState $state)
    {
        $this->instance = ++self::$instances;
    }

    #[Handler, Input(json: false, contentType: 'application/octet-stream'), Output(json: false, contentType: 'application/octet-stream')]
    public function greet(Context $ctx, string $input): string
    {
        $this->state->tenant = $input;
        if ($input === 'fail') {
            throw new \DomainException('bad input');
        }
        if ($input === 'step') {
            $ctx->run('step', static fn (): string => 'ok');
        }

        return $this->instance . ':' . $input;
    }
}
