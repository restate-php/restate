<?php

declare(strict_types=1);

/*
 * The endpoint: every request Restate sends (discovery, invocations, /health) comes through this script.
 * PHP's built-in server runs it once per request; see php.ini next to it for the settings it needs.
 */

require __DIR__ . '/vendor/autoload.php';
require __DIR__ . '/serve.php';
