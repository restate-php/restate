<?php

declare(strict_types=1);

namespace App;

/** Simulate one transient outage per order, even when the retry runs in a different PHP process. */
final class Gateway
{
    public function charge(string $orderId): string
    {
        $marker = sys_get_temp_dir() . '/payment-' . hash('sha256', $orderId);
        if (!file_exists($marker)) {
            touch($marker);
            throw new \RuntimeException('Payment gateway temporarily unavailable');
        }

        return 'receipt-' . $orderId;
    }
}
