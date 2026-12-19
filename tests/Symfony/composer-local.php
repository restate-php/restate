<?php

declare(strict_types=1);

// Use the split packages, never the root autoloader. Run with a private COMPOSER_HOME.
$home = getenv('COMPOSER_HOME');
if ($home === false || $home === '' || file_exists($home . '/config.json')) {
    throw new LogicException('Expected an empty COMPOSER_HOME.');
}
$argv = $_SERVER['argv'];
$versions = [];
$files = glob($argv[1] . '/*/composer.json');
if ($files === false || $files === []) {
    throw new LogicException('No Restate packages found.');
}
foreach ($files as $file) {
    $versions['restate/' . basename(dirname($file))] = $argv[2];
}
file_put_contents($home . '/config.json', json_encode(['repositories' => ['restate' => [
    'type' => 'path',
    'url' => $argv[1] . '/*',
    'options' => ['symlink' => false, 'versions' => $versions],
]]], JSON_THROW_ON_ERROR));
