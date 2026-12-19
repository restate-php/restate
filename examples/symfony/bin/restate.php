<?php

declare(strict_types=1);

use App\Kernel;
use Restate\SymfonyBundle\WorkerApplication;

// Always bootstrap this script, including when used as the router for php -S.
$_SERVER['SCRIPT_FILENAME'] = __FILE__;
require_once dirname(__DIR__) . '/vendor/autoload_runtime.php';

return static fn (array $context) => new WorkerApplication(
    new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']),
    $context['RESTATE_WORKER'] ?? 'default',
);
