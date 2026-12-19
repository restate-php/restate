<?php

declare(strict_types=1);

use App\Counter;
use App\Greeter;
use App\Notifications;
use App\Signup;
use App\StderrLogger;
use Restate\Endpoint;

$level = getenv('LOG_LEVEL');
$logger = new StderrLogger($level !== false && $level !== '' ? $level : 'info');

Endpoint::serve([new Greeter(new Notifications()), new Counter(), new Signup()], logger: $logger);
