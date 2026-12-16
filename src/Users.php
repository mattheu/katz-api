<?php

declare(strict_types=1);

namespace Katz;

use InvalidArgumentException;
use PDO;

final class Users
{
    public const KEY_PATTERN = '/^katz_[A-Za-z0-9_-]{43}$/D';

    public function __construct(private PDO $db)
    {
    }

    /** @return string the new key; only its hash is stored */
    public function add(string $id, string $username): string
    {
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di', $id)) {
            throw new InvalidArgumentException('User id must be a UUID.');
        }
        if (!preg_match('/^[A-Za-z0-9._-]{1,32}$/D', $username)) {
            throw new InvalidArgumentException('Username must be 1-32 letters, digits, dots, dashes or underscores.');
        }
        $key = self::newKey();
        $this->db->prepare('INSERT INTO users (id, username, key_hash, created_at) VALUES (?, ?, ?, ?)')
            ->execute([strtolower($id), $username, self::hash($key), Db::now()]);
        return $key;
    }

    public function rotate(string $username): string
    {
        $key = self::newKey();
        $stmt = $this->db->prepare('UPDATE users SET key_hash = ? WHERE username = ?');
        $stmt->execute([self::hash($key), $username]);
        if ($stmt->rowCount() !== 1) {
            throw new InvalidArgumentException("No user called {$username}.");
        }
        return $key;
    }

    /** @return list<array{id: string, username: string, created_at: string}> */
    public function all(): array
    {
        return $this->db->query('SELECT id, username, created_at FROM users ORDER BY created_at, username')->fetchAll();
    }

    /** @return array{id: string, username: string}|null */
    public function findByHash(string $hash): ?array
    {
        $stmt = $this->db->prepare('SELECT id, username FROM users WHERE key_hash = ?');
        $stmt->execute([$hash]);
        return $stmt->fetch() ?: null;
    }

    private static function newKey(): string
    {
        // 32 bytes is 43 base64url characters once the padding goes.
        return 'katz_' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }
}
