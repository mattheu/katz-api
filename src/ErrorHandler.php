<?php

declare(strict_types=1);

namespace Katz;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpMethodNotAllowedException;
use Slim\Exception\HttpNotFoundException;
use Throwable;

final class ErrorHandler
{
    public function __construct(private ResponseFactoryInterface $responses)
    {
    }

    public function __invoke(ServerRequestInterface $request, Throwable $e): ResponseInterface
    {
        // A wrong method on a real path is still "no such route" as far as the contract goes.
        if ($e instanceof HttpNotFoundException || $e instanceof HttpMethodNotAllowedException) {
            $e = ApiError::notFound();
        }
        if (!$e instanceof ApiError) {
            error_log((string) $e);
            $e = new ApiError(500, 'server_error', 'Something went wrong.');
        }
        return Json::write($this->responses->createResponse(), $e->body(), $e->status);
    }
}
