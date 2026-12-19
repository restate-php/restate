<?php

declare(strict_types=1);

namespace App;

use Restate\Attributes as Restate;
use Restate\TerminalError;
use Restate\WorkflowContext;
use Restate\WorkflowSharedContext;

/**
 * A Workflow: `run` executes exactly once per workflow key; shared handlers interact with it while it runs.
 */
#[Restate\Workflow('Signup')]
final class Signup
{
    #[Restate\Handler]
    public function run(WorkflowContext $ctx, string $email): string
    {
        $secret = $ctx->run('verification token', static fn (): string => bin2hex(random_bytes(16)));
        $ctx->set('token', $secret);

        // The local log stands in for a mailbox. Never log verification tokens in production.
        $ctx->run('send verification email', static fn () => null);
        $ctx->logger()->info("Verification secret for {$email}: {$secret}");

        // Waits durably, for minutes or days, until click() resolves the promise. No PHP process waits meanwhile.
        $ctx->promise('email-link')->value();
        $ctx->clear('token');

        return "Welcome, {$email}!";
    }

    #[Restate\Handler]
    #[Restate\Shared]
    public function click(WorkflowSharedContext $ctx, string $secret): void
    {
        $token = $ctx->get('token');
        if (!is_string($token) || !hash_equals($token, $secret)) {
            throw new TerminalError('Invalid verification link', 400);
        }

        $ctx->promise('email-link')->resolve(true);
    }
}
