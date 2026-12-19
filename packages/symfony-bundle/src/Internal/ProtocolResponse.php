<?php

declare(strict_types=1);

namespace Restate\SymfonyBundle\Internal;

use Restate\EndpointResponse;
use Symfony\Component\HttpFoundation\Response;

/** @internal */
final class ProtocolResponse extends Response
{
    public function __construct(EndpointResponse $result)
    {
        parent::__construct($result->body, $result->statusCode);
        // Discovery negotiates the transport too. HttpFoundation defaults to HTTP/1.0, which
        // cannot carry Restate's chunked invocation journals.
        $this->setProtocolVersion('1.1');
        foreach ($result->headers as [$name, $value]) {
            $this->headers->set($name, $value, false);
        }
    }
}
