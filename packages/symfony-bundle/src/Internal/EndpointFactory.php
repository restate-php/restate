<?php

declare(strict_types=1);

namespace Restate\SymfonyBundle\Internal;

use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Restate\Bridge\Symfony\SymfonyJsonPayloadAdapter;
use Restate\Endpoint;
use Restate\ErrorMapper;
use Restate\HandlerInterceptor;
use Restate\JsonPayloadOptions;
use Restate\RunInterceptor;

/** @internal */
final class EndpointFactory
{
    /**
     * @param list<class-string> $classes
     * @param list<string>|null $identityKeys
     * @param list<HandlerInterceptor|RunInterceptor> $interceptors
     */
    public static function create(
        ContainerInterface $services,
        array $classes,
        ?array $identityKeys,
        ?LoggerInterface $logger,
        ?string $coreLogLevel,
        array $interceptors,
        ?ErrorMapper $errorMapper,
        ?SymfonyJsonPayloadAdapter $adapter,
    ): Endpoint {
        $builder = Endpoint::builder()->container($services)->services($classes);
        if ($identityKeys !== null) {
            $builder = $builder->identityKeys($identityKeys);
        }
        if ($logger !== null) {
            $builder = $builder->logger($logger, $coreLogLevel);
        }
        if ($adapter !== null) {
            $builder = $builder->jsonPayloads(JsonPayloadOptions::defaults()->withPayloadAdapter($adapter));
        }
        if ($errorMapper !== null) {
            $builder = $builder->errorMapper($errorMapper);
        }
        $unique = [];
        foreach ($interceptors as $interceptor) {
            $unique[spl_object_id($interceptor)] = $interceptor;
        }

        return $builder->interceptor(...array_values($unique))->build();
    }
}
