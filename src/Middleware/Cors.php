<?php

declare(strict_types=1);

namespace Katz\Middleware;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class Cors implements MiddlewareInterface
{
    /** @param list<string> $allowedOrigins */
    public function __construct(private ResponseFactoryInterface $responses, private array $allowedOrigins)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $origin = $request->getHeaderLine('Origin');
        $allowed = $origin !== '' && in_array($origin, $this->allowedOrigins, true);

        if ($request->getMethod() === 'OPTIONS') {
            $response = $this->responses->createResponse(204);
            if ($allowed) {
                $response = $response
                    ->withHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type')
                    ->withHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
                    ->withHeader('Access-Control-Max-Age', '86400');
            }
        } else {
            $response = $handler->handle($request);
        }

        if ($allowed) {
            $response = $response->withHeader('Access-Control-Allow-Origin', $origin);
        }
        // Every response varies by origin, so caches mustn't share them across origins.
        return $response->withAddedHeader('Vary', 'Origin');
    }
}
