<?php

declare(strict_types=1);

namespace App;

/**
 * A simulated provider. A marker survives retries across PHP workers in this one container.
 */
final class Notifications
{
    public function send(string $greetingId, string $name): void
    {
        // A real implementation sends the notification here.
    }

    public function remind(string $greetingId, string $name): void
    {
        if ($name === 'Alice') {
            $marker = sys_get_temp_dir() . '/reminder-' . $greetingId;
            if (!file_exists($marker)) {
                touch($marker);
                throw new \RuntimeException("[SIMULATED] Failed to send reminder {$greetingId} to Alice");
            }
        }
    }
}
