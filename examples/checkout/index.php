<?php

declare(strict_types=1);

use Restate\Endpoint;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/services.php';

Endpoint::serve([new Checkout(), new Inventory(), new Payments(), new Notifications()]);
