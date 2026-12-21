<?php

declare(strict_types=1);

namespace Katz;

use Dotenv\Dotenv;

final class Config
{
    /** @return array{dbPath: string, allowedOrigins: list<string>} */
    public static function load(string $root): array
    {
        // Forge writes .env, but real environment variables still win.
        Dotenv::createImmutable($root)->safeLoad();

        $dbPath = self::env('DB_PATH') ?: 'storage/katz.sqlite';
        if (!str_starts_with($dbPath, '/')) {
            $dbPath = $root . '/' . $dbPath;
        }

        $origins = array_values(array_filter(array_map('trim', explode(',', self::env('ALLOWED_ORIGINS')))));

        return ['dbPath' => $dbPath, 'allowedOrigins' => $origins];
    }

    private static function env(string $name): string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
        return is_string($value) ? trim($value) : '';
    }
}
