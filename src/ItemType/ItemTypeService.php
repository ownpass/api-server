<?php

declare(strict_types=1);

namespace OwnPass\ItemType;

use OwnPass\Http\ProblemException;
use PDO;

/** The item type definitions every account of the server shares (crypto-spec 7.7). Writing needs an administrator. */
class ItemTypeService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        $statement = $this->pdo->query('SELECT definition FROM item_types ORDER BY id');
        \assert($statement !== false);

        return array_values(array_map(
            static fn (mixed $json): array => json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR),
            $statement->fetchAll(PDO::FETCH_COLUMN),
        ));
    }

    /** @param list<array<string, mixed>> $types */
    public static function etag(array $types): string
    {
        return '"' . substr(hash('sha256', json_encode($types, JSON_THROW_ON_ERROR)), 0, 32) . '"';
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    public function create(array $definition): array
    {
        try {
            $this->pdo->prepare('INSERT INTO item_types (id, definition) VALUES (?, ?::jsonb)')
                ->execute([$definition['id'], json_encode($definition, JSON_THROW_ON_ERROR)]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23505') {
                throw new ProblemException(409, 'already_exists', 'An item type with this id already exists');
            }
            throw $e;
        }

        return $definition;
    }

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    public function replace(string $id, array $definition): array
    {
        if ($definition['id'] !== $id) {
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'id', 'message' => 'Must match the id in the path']]);
        }
        $statement = $this->pdo->prepare('UPDATE item_types SET definition = ?::jsonb WHERE id = ?');
        $statement->execute([json_encode($definition, JSON_THROW_ON_ERROR), $id]);
        if ($statement->rowCount() !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        return $definition;
    }

    public function delete(string $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM item_types WHERE id = ?');
        $statement->execute([$id]);
        if ($statement->rowCount() !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }
    }
}
