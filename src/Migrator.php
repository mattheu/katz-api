<?php

declare(strict_types=1);

namespace Katz;

use PDO;

final class Migrator
{
    public function __construct(private PDO $db, private string $dir)
    {
    }

    /** @return list<string> names of the files applied this run */
    public function run(): array
    {
        $this->db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (name TEXT PRIMARY KEY, applied_at TEXT NOT NULL)');
        $done = $this->db->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            Db::immediate($this->db, function () use ($file, $name) {
                $this->db->exec((string) file_get_contents($file));
                $this->db->prepare('INSERT INTO schema_migrations (name, applied_at) VALUES (?, ?)')
                    ->execute([$name, Db::now()]);
            });
            $applied[] = $name;
        }
        return $applied;
    }
}
