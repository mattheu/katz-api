<?php

declare(strict_types=1);

namespace Katz;

use PDO;
use RuntimeException;
use Throwable;

final class Db
{
    /** @param array{host: string, port: int, database: string, username: string, password: string} $config */
    public static function open(array $config): PDO
    {
        if ($config['database'] === '' || $config['username'] === '') {
            throw new RuntimeException('DB_NAME and DB_USER must be set.');
        }
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $config['host'], $config['port'], $config['database']);
        $pdo = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Native prepares keep ints as ints and stop one string carrying two statements.
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET SESSION sql_mode = CONCAT(@@sql_mode, ',STRICT_ALL_TABLES')");
        return $pdo;
    }

    /**
     * Callers take row locks with SELECT ... FOR UPDATE inside, so two
     * requests can't both read the same state and then both write.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public static function transaction(PDO $pdo, callable $fn): mixed
    {
        $pdo->beginTransaction();
        try {
            $result = $fn();
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function now(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }
}
