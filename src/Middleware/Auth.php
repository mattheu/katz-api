<?php

declare(strict_types=1);

namespace Katz\Middleware;

use Katz\ApiError;
use Katz\Users;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class Auth implements MiddlewareInterface
{
    public const USER = 'user';

    public function __construct(private Users $users)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $header = $request->getHeaderLine('Authorization');
        $key = str_starts_with($header, 'Bearer ') ? substr($header, 7) : '';
        // Shape check first so junk never reaches the database.
        if (!preg_match(Users::KEY_PATTERN, $key)) {
            throw ApiError::unauthorised();
        }
        // Hash here so the plaintext key is never an argument in a logged stack trace.
        $user = $this->users->findByHash(Users::hash($key));
        if ($user === null) {
            throw ApiError::unauthorised();
        }
        return $handler->handle($request->withAttribute(self::USER, $user));
    }
}
