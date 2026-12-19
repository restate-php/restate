<?php

declare(strict_types=1);

use Restate\Ingress\IngressClient;

function demo(IngressClient $restate, string $key, callable $readToken): Generator
{
    $greeting = $restate->serviceClient('Greeter')->request('greet', ['name' => 'Mary'])->call();
    yield $greeting['message'];

    $counter = $restate->objectClient('Counter', $key);
    $add = $counter->request('add', 2)->idempotencyKey('first-add');
    $sent = $add->send();
    $add->send(); // The same logical request, even if the first response was lost.
    yield 'First result: ' . $sent->attach();
    yield 'Count after resending: ' . $counter->request('get')->call();

    $signup = $restate->workflowClient('Signup', $key);
    $signup->submit("{$key}@example.com");
    $signup->request('click', $readToken("{$key}@example.com"))->call();
    yield $signup->attach();
}
