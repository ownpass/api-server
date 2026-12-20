<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration;

use Doctrine\DBAL\Connection;
use OwnPass\Database\ConnectionFactory;

/**
 * An empty database of its own for one test, on the server that DATABASE_URL names: a temporary file for SQLite, a
 * schema for Postgres.
 */
final class ScratchDatabase
{
    private function __construct(public readonly Connection $db, private readonly ?string $file, private readonly string $schema)
    {
    }

    public static function open(string $name = 'scratch'): self
    {
        if (str_starts_with((string) getenv('DATABASE_URL'), 'sqlite:')) {
            $file = sys_get_temp_dir() . '/ownpass-' . $name . '-' . getmypid() . '.sqlite';
            self::delete($file);

            return new self(ConnectionFactory::create('sqlite:///' . $file), $file, $name);
        }
        $db = ConnectionFactory::fromEnvironment();
        $db->executeStatement("DROP SCHEMA IF EXISTS $name CASCADE; CREATE SCHEMA $name; SET search_path TO $name, public");

        return new self($db, null, $name);
    }

    public function drop(): void
    {
        if ($this->file === null) {
            $this->db->executeStatement("SET search_path TO public; DROP SCHEMA IF EXISTS $this->schema CASCADE");

            return;
        }
        $this->db->close();
        self::delete($this->file);
    }

    private static function delete(string $file): void
    {
        foreach ([$file, $file . '-wal', $file . '-shm'] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
