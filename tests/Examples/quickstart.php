<?php

declare(strict_types=1);

// Use the exact same services and wiring with the test installation of the SDK.
$loader = require dirname(__DIR__, 2) . '/vendor/autoload.php';
$project = dirname(__DIR__, 2) . '/examples/quickstart';
$loader->addPsr4('App\\', $project . '/src');
if (($lessons = getenv('LESSON_CLASSES')) !== false) {
    $loader->addPsr4('App\\', $lessons, true);
}
require $project . '/serve.php';
