<?php

declare(strict_types=1);

namespace Restate\SymfonyBundle;

use Restate\Endpoint;
use Restate\SymfonyBundle\Internal\ProtocolResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Contracts\Service\ResetInterface;

/** The Symfony Runtime application for a dedicated Restate listener. */
final readonly class WorkerApplication implements HttpKernelInterface, TerminableInterface
{
    private Endpoint $endpoint;

    public function __construct(private KernelInterface $kernel, string $worker = 'default')
    {
        $kernel->boot();
        $container = $kernel->getContainer();
        $registry = $container->has(WorkerRegistry::class) ? $container->get(WorkerRegistry::class) : null;
        if (!$registry instanceof WorkerRegistry) {
            throw new \LogicException('Enable RestateBundle and install restate/sdk to serve a worker.');
        }
        $this->endpoint = $registry->get($worker);
    }

    #[\Override]
    public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
    {
        $server = ['REQUEST_URI' => $request->getRequestUri()];
        foreach ($request->headers->all() as $name => $values) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = implode(', ', $values);
        }

        return new ProtocolResponse($this->endpoint->handleRequest($server, $request->getContent()));
    }

    #[\Override]
    public function terminate(Request $request, Response $response): void
    {
        try {
            if ($this->kernel instanceof TerminableInterface) {
                $this->kernel->terminate($request, $response);
            }
        } finally {
            // Kernel::handle() normally schedules this for the next boot. Protocol traffic bypasses it.
            $container = $this->kernel->getContainer();
            if ($container->has('services_resetter')) {
                $resetter = $container->get('services_resetter');
                if (!$resetter instanceof ResetInterface) {
                    throw new \LogicException('Expected a resettable Symfony services_resetter.');
                }
                $resetter->reset();
            }
        }
    }
}
