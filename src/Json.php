<?php

declare(strict_types=1);

namespace Katz;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class Json
{
    public static function write(ResponseInterface $response, mixed $data, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
    }

    // Every valid body is a few dozen bytes; anything near this is junk.
    public const MAX_BODY_BYTES = 1024;

    /** @return array<string, mixed> */
    public static function body(ServerRequestInterface $request): array
    {
        $raw = (string) $request->getBody();
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            throw new ApiError(413, 'too_large', 'Body is too large.');
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw ApiError::badRequest('Body must be a JSON object.');
        }
        return $data;
    }
}
