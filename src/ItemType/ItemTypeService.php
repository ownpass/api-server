<?php

declare(strict_types=1);

namespace OwnPass\ItemType;

use OwnPass\Http\ProblemException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/** The item type definitions every account of the server shares (crypto-spec 7.7). Writing needs an administrator. */
class ItemTypeService
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        return array_map(
            static fn (mixed $json): array => json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR),
            $this->db->fetchFirstColumn('SELECT definition FROM item_types ORDER BY id'),
        );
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
            $this->db->executeStatement('INSERT INTO item_types (id, definition) VALUES (?, ?::jsonb)', [$definition['id'], json_encode($definition, JSON_THROW_ON_ERROR)]);
        } catch (UniqueConstraintViolationException) {
            throw new ProblemException(409, 'already_exists', 'An item type with this id already exists');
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
        $statement = $this->db->executeStatement('UPDATE item_types SET definition = ?::jsonb WHERE id = ?', [json_encode($definition, JSON_THROW_ON_ERROR), $id]);
        if ($statement !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        return $definition;
    }

    public function delete(string $id): void
    {
        $deleted = $this->db->executeStatement('DELETE FROM item_types WHERE id = ?', [$id]);
        if ($deleted !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }
    }
}
