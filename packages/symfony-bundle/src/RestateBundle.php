<?php

declare(strict_types=1);

namespace Restate\SymfonyBundle;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Restate\Attributes\Service;
use Restate\Attributes\VirtualObject;
use Restate\Attributes\Workflow;
use Restate\Endpoint;
use Restate\Ingress\IngressClient;
use Restate\SymfonyBundle\Internal\DebugCommand;
use Restate\SymfonyBundle\Internal\WorkerPass;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class RestateBundle extends AbstractBundle
{
    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $root = $definition->rootNode()->children();
        $ingress = $root->arrayNode('ingress')->children();
        $ingress->stringNode('url')->isRequired()->cannotBeEmpty();
        $ingress->arrayNode('headers')->normalizeKeys(false)->useAttributeAsKey('name')->stringPrototype();
        foreach (['http_client', 'request_factory', 'stream_factory'] as $name) {
            $ingress->stringNode($name)->cannotBeEmpty();
        }

        $worker = $root->arrayNode('workers')->normalizeKeys(false)->useAttributeAsKey('name')->arrayPrototype()->children();
        $worker->arrayNode('services')->stringPrototype()->cannotBeEmpty();
        foreach ([$root->arrayNode('worker_defaults')->children(), $worker] as $options) {
            $options->arrayNode('identity_keys')->defaultNull()->treatNullLike([])
                ->performNoDeepMerging()->requiresAtLeastOneElement()->stringPrototype()->cannotBeEmpty();
            $options->stringNode('logger')->cannotBeEmpty();
            $options->scalarNode('core_log_level');
            $options->stringNode('error_mapper')->cannotBeEmpty();
            $options->arrayNode('interceptors')->stringPrototype()->cannotBeEmpty();
            $serialization = $options->arrayNode('serialization')->children();
            $serialization->enumNode('adapter')->values(['builtin', 'symfony']);
            foreach (['normalization_context', 'denormalization_context'] as $context) {
                $serialization->variableNode($context)->validate()->ifTrue(static fn (mixed $value): bool => !is_array($value))->thenInvalid('Expected a context array.');
            }
        }
    }

    #[\Override]
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new WorkerPass());
    }

    /** @param array<mixed> $config */
    #[\Override]
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        if (isset($config['ingress'])) {
            $ingress = $config['ingress'];
            $container->register(IngressClient::class, IngressClient::class)
                ->setFactory([IngressClient::class, 'connect'])
                ->setArguments([
                    $ingress['url'],
                    isset($ingress['http_client']) ? new Reference($ingress['http_client']) : new Definition(Client::class),
                    isset($ingress['request_factory']) ? new Reference($ingress['request_factory']) : new Definition(HttpFactory::class),
                    isset($ingress['stream_factory']) ? new Reference($ingress['stream_factory']) : null,
                    $ingress['headers'],
                ]);
        }

        if (!class_exists(Endpoint::class)) {
            if (isset($config['worker_defaults']) || $config['workers'] !== []) {
                throw new \LogicException(WorkerPass::INSTALL_SDK);
            }

            return;
        }

        foreach ([Service::class, VirtualObject::class, Workflow::class] as $attribute) {
            $container->registerAttributeForAutoconfiguration($attribute, static function (ChildDefinition $service): void {
                $service->addTag('restate.service');
            });
        }

        $container->setParameter('restate.worker_defaults', $config['worker_defaults'] ?? []);
        $container->setParameter('restate.workers', $config['workers'] + ['default' => []]);
        $container->register(DebugCommand::class, DebugCommand::class)->addTag('console.command', ['command' => 'debug:restate']);
    }
}
