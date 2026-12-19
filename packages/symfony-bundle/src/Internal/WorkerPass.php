<?php

declare(strict_types=1);

namespace Restate\SymfonyBundle\Internal;

use Psr\Log\LoggerInterface;
use Restate\Bridge\Symfony\SymfonyJsonPayloadAdapter;
use Restate\Endpoint;
use Restate\Reflection\ServiceReflector;
use Restate\SymfonyBundle\WorkerRegistry;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/** @internal */
final class WorkerPass implements CompilerPassInterface
{
    public const string INSTALL_SDK = 'Hosting Restate services requires the Restate PHP extension and composer require restate/sdk.';

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
        $interceptors = $container->findTaggedServiceIds('restate.interceptor', true);
        if (!$container->hasParameter('restate.workers')) {
            if ($container->findTaggedServiceIds('restate.service') !== [] || $interceptors !== []) {
                throw new \LogicException(self::INSTALL_SDK);
            }

            return;
        }

        /** @var array<array-key, array<string, mixed>> $workers */
        $workers = $container->getParameter('restate.workers');
        /** @var array<string, mixed> $defaults */
        $defaults = $container->getParameter('restate.worker_defaults');
        // Account for env placeholders even when every populated worker overrides a default.
        // The default format restores %env(...)% names without reading any values.
        $container->resolveEnvPlaceholders([$defaults, $workers]);
        $container->getParameterBag()->remove('restate.workers');
        $container->getParameterBag()->remove('restate.worker_defaults');

        $handlers = $this->collectHandlers($container, $workers);
        $priorities = $this->interceptorPriorities($workers, $interceptors);
        $endpoints = [];
        foreach ($handlers as $name => $locator) {
            $config = $workers[$name];
            $order = $priorities[$name] ?? [];
            arsort($order);
            $hooks = array_unique([...array_keys($order), ...($defaults['interceptors'] ?? []), ...($config['interceptors'] ?? [])]);
            $serialization = ($config['serialization'] ?? []) + ($defaults['serialization'] ?? []);
            $config += $defaults + ['core_log_level' => 'info'];
            $id = '.restate.endpoint.' . $name;
            $container->register($id, Endpoint::class)
                ->setFactory([EndpointFactory::class, 'create'])
                ->setArguments([
                    ServiceLocatorTagPass::register($container, $locator),
                    array_keys($locator),
                    $config['identity_keys'] ?? $defaults['identity_keys'] ?? null,
                    isset($config['logger']) ? new Reference($config['logger']) : new Reference(LoggerInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    $config['core_log_level'],
                    array_map(static fn (string $hook): Reference => new Reference($hook), array_values($hooks)),
                    isset($config['error_mapper']) ? new Reference($config['error_mapper']) : null,
                    $this->adapter($container, $name, $serialization),
                ]);
            $endpoints[$name] = new Reference($id);
        }
        $container->register(WorkerRegistry::class, WorkerRegistry::class)
            ->setPublic(true)
            ->setArguments([ServiceLocatorTagPass::register($container, $endpoints), array_keys($workers)]);
    }

    /**
     * @param array<array-key, array<string, mixed>> $workers
     * @return array<string, array<class-string, Reference>>
     */
    private function collectHandlers(ContainerBuilder $container, array $workers): array
    {
        foreach ($workers as $name => $config) {
            if (!is_string($name) || preg_match('/^[a-zA-Z][a-zA-Z0-9_.-]*$/D', $name) !== 1) {
                throw new \InvalidArgumentException("Invalid Restate worker name '{$name}'. Use a letter followed by letters, digits, _, . or -.");
            }
            foreach ($config['services'] ?? [] as $id) {
                if (!$container->has($id)) {
                    throw new \InvalidArgumentException("Restate worker '{$name}' references missing Symfony service '{$id}'.");
                }
                $container->findDefinition($id)->addTag('restate.service', ['worker' => $name]);
            }
        }

        $handlers = $names = [];
        $rows = array_fill_keys(array_keys($workers), []);
        foreach ($container->findTaggedServiceIds('restate.service', true) as $id => $tags) {
            $assignment = null;
            foreach ($tags as $tag) {
                if (!array_key_exists('worker', $tag)) {
                    continue;
                }
                $worker = $tag['worker'];
                if (!is_string($worker) || !isset($workers[$worker])) {
                    throw new \InvalidArgumentException("Unknown Restate worker '{$worker}' for service '{$id}'. Available workers: " . implode(', ', array_keys($workers)));
                }
                if ($assignment !== null && $assignment !== $worker) {
                    throw new \InvalidArgumentException("Conflicting Restate workers for '{$id}': '{$assignment}' and '{$worker}'.");
                }
                $assignment = $worker;
            }
            $worker = $assignment ?? 'default';
            $definition = $container->getDefinition($id);
            $class = $container->getParameterBag()->resolveValue($definition->getClass());
            if (!is_string($class) || !class_exists($class) || $definition->isAbstract() || $definition->isSynthetic()) {
                throw new \InvalidArgumentException("Restate service '{$id}' needs a concrete Symfony service definition with a class.");
            }
            try {
                $service = ServiceReflector::fromClass($class, static fn (): never => throw new \LogicException('Reflection only.'));
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException("Invalid Restate service '{$id}': " . $e->getMessage(), previous: $e);
            }
            if (isset($names[$service->name])) {
                throw new \InvalidArgumentException("Duplicate Restate service '{$service->name}' on '{$names[$service->name]}' and '{$id}'.");
            }
            $names[$service->name] = $id;
            foreach ($service->handlers as $handler) {
                $rows[$worker][] = [$service->name, $service->type->value, $handler->name, (string) ($handler->inputType ?? '—'), (string) ($handler->outputType ?? '—')];
            }

            // Inherit the actual wiring, including custom IDs, factories and bindings. Other consumers keep their shared service.
            $prototype = '.restate.handler.' . $id;
            $container->setDefinition($prototype, new ChildDefinition($id)->setShared(false)->setPublic(false));
            $handlers[$worker][$class] = new Reference($prototype);
        }
        $container->getDefinition(DebugCommand::class)->setArguments([$rows]);

        return $handlers;
    }

    /**
     * @param array<array-key, array<string, mixed>> $workers
     * @param array<string, array<array<string, mixed>>> $interceptors
     * @return array<array-key, array<string, int>>
     */
    private function interceptorPriorities(array $workers, array $interceptors): array
    {
        $priorities = [];
        foreach ($interceptors as $id => $tags) {
            foreach ($tags as $tag) {
                $worker = $tag['worker'] ?? null;
                if ($worker !== null && !isset($workers[$worker])) {
                    throw new \InvalidArgumentException("Unknown Restate worker '{$worker}' for interceptor '{$id}'.");
                }
                foreach ($worker === null ? array_keys($workers) : [$worker] as $name) {
                    $priority = (int) ($tag['priority'] ?? 0);
                    $priorities[$name][$id] = max($priority, $priorities[$name][$id] ?? $priority);
                }
            }
        }

        return $priorities;
    }

    /** @param array<string, mixed> $serialization */
    private function adapter(ContainerBuilder $container, string $name, array $serialization): ?Definition
    {
        if (($serialization['adapter'] ?? 'builtin') === 'builtin') {
            return null;
        }
        if (!$container->has('serializer')) {
            throw new \LogicException("Restate worker '{$name}' needs symfony/serializer and framework.serializer enabled.");
        }

        return new Definition(SymfonyJsonPayloadAdapter::class, [
            new Reference('serializer'),
            $serialization['normalization_context'] ?? [],
            $serialization['denormalization_context'] ?? [],
        ]);
    }
}
