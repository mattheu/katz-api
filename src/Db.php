<?php

declare(strict_types=1);

namespace Katz;

use PDO;
use Throwable;

final class Db
{
    public static function open(string $path): PDO
    {
        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        // Timeout first so the switch to WAL itself waits on a busy file.
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    /**
     * IMMEDIATE takes the write lock up front, so two requests can't both
     * read the same state and then both write. PDO's beginTransaction() is
     * DEFERRED, hence the raw statements.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public static function immediate(PDO $pdo, callable $fn): mixed
    {
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $fn();
            $pdo->exec('COMMIT');
            return $result;
        } catch (Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    public static function now(): string
    {
        return gmdate('Y-m-d\TH:i:s\Z');
    }
}
