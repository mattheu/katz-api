<?php

declare(strict_types=1);

namespace Katz;

use Dotenv\Dotenv;

final class Config
{
    /** @return array{db: array{host: string, port: int, database: string, username: string, password: string}, allowedOrigins: list<string>} */
    public static function load(string $root): array
    {
        // Forge writes .env, but real environment variables still win.
        Dotenv::createImmutable($root)->safeLoad();

        $origins = array_values(array_filter(array_map('trim', explode(',', self::env('ALLOWED_ORIGINS')))));

        return ['db' => self::db(''), 'allowedOrigins' => $origins];
    }

    /**
     * The tests read the same settings with a TEST_ prefix, so they can never
     * point at the real database by accident.
     *
     * @return array{host: string, port: int, database: string, username: string, password: string}
     */
    public static function db(string $prefix): array
    {
        return [
            'host' => self::env($prefix . 'DB_HOST') ?: '127.0.0.1',
            'port' => (int) (self::env($prefix . 'DB_PORT') ?: 3306),
            'database' => self::env($prefix . 'DB_NAME'),
            'username' => self::env($prefix . 'DB_USER'),
            'password' => self::env($prefix . 'DB_PASS'),
        ];
    }

    private static function env(string $name): string
    {
        $value = $_ENV[$name] ?? $_SERVER[$name] ?? getenv($name);
        return is_string($value) ? trim($value) : '';
    }
}
