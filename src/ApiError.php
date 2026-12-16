<?php

declare(strict_types=1);

namespace Katz;

use RuntimeException;

// Thrown by handlers for any error in the api.md table; ErrorHandler renders it.
final class ApiError extends RuntimeException
{
    /** @param array<string, mixed> $extra merged into the body beside `error`, e.g. `game` */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        string $message,
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public static function unauthorised(): self
    {
        return new self(401, 'unauthorised', 'Missing or unrecognised API key.');
    }

    public static function notFound(): self
    {
        return new self(404, 'not_found', 'Not found.');
    }

    public static function badRequest(string $message): self
    {
        return new self(422, 'bad_request', $message);
    }

    /** @return array<string, mixed> */
    public function body(): array
    {
        return ['error' => ['code' => $this->errorCode, 'message' => $this->getMessage()]] + $this->extra;
    }
}
