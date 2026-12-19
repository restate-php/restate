<?php

declare(strict_types=1);

namespace Restate\SymfonyBundle;

use Psr\Container\ContainerInterface;
use Restate\Endpoint;

/** Resolves only the selected worker, independently of the environment that warmed the cache. */
final readonly class WorkerRegistry
{
    /** @param list<string> $names */
    public function __construct(private ContainerInterface $endpoints, private array $names)
    {
    }

    public function get(string $worker = 'default'): Endpoint
    {
        if (!in_array($worker, $this->names, true)) {
            throw new \InvalidArgumentException("Unknown Restate worker '{$worker}'. Available workers: " . implode(', ', $this->names) . '.');
        }
        if (!$this->endpoints->has($worker)) {
            throw new \LogicException("Restate worker '{$worker}' has no services. Enable autoconfiguration or tag services with restate.service.");
        }

        return $this->endpoints->get($worker);
    }
}
