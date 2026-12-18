<?php

declare(strict_types=1);

namespace OwnPass\Database;

use PDO;

/** Applies the numbered SQL files of a directory, once each, in order. */
final class Migrator
{
    public function __construct(private readonly PDO $pdo, private readonly string $directory)
    {
    }

    /** @return list<string> the names of the migrations that were applied by this call */
    public function migrate(): array
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (name text PRIMARY KEY, applied_at timestamptz NOT NULL DEFAULT now())',
        );

        $statement = $this->pdo->query('SELECT name FROM schema_migrations');
        $done = $statement === false ? [] : $statement->fetchAll(PDO::FETCH_COLUMN);
        $files = glob(rtrim($this->directory, '/') . '/*.sql') ?: [];
        sort($files);

        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }

            $this->pdo->beginTransaction();
            try {
                $this->pdo->exec((string) file_get_contents($file));
                $insert = $this->pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)');
                $insert->execute([$name]);
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
            $applied[] = $name;
        }

        return $applied;
    }
}
