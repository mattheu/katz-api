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
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (name VARCHAR(191) NOT NULL PRIMARY KEY, applied_at CHAR(20) NOT NULL)
             ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin'
        );
        $done = $this->db->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);

        $files = glob($this->dir . '/*.sql') ?: [];
        sort($files, SORT_STRING);

        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }
            // MySQL commits DDL as it goes, so a migration can't be wrapped in a
            // transaction. One that fails halfway needs tidying by hand.
            foreach (self::statements((string) file_get_contents($file)) as $sql) {
                $this->db->exec($sql);
            }
            $this->db->prepare('INSERT INTO schema_migrations (name, applied_at) VALUES (?, ?)')
                ->execute([$name, Db::now()]);
            $applied[] = $name;
        }
        return $applied;
    }

    /** @return list<string> split on a semicolon that ends a line */
    private static function statements(string $sql): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/;\s*$/m', $sql)), fn ($s) => $s !== ''));
    }
}
