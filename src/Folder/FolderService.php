<?php

declare(strict_types=1);

namespace OwnPass\Folder;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OwnPass\Auth\AuthContext;
use OwnPass\Http\ProblemException;

/** The folder document of an account (crypto-spec 7.11). The server only ever sees ciphertext. */
class FolderService
{
    public const MAX_DATA_LENGTH = 524288;

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array{data: string|null, revision: int} */
    public function get(AuthContext $auth): array
    {
        $row = $this->db->fetchAssociative('SELECT data, revision FROM folder_documents WHERE account_id = ?', [$auth->accountId]);

        return is_array($row) ? ['data' => (string) $row['data'], 'revision' => (int) $row['revision']] : ['data' => null, 'revision' => 0];
    }

    /**
     * Writes only when the document still has the revision the client saw, 0 for none. Each branch is one statement, so
     * no transaction is needed.
     *
     * @return int the new revision
     */
    public function replace(AuthContext $auth, int $expectedRevision, string $data): int
    {
        if ($expectedRevision === 0) {
            try {
                $this->db->executeStatement('INSERT INTO folder_documents (account_id, data) VALUES (?, ?)', [$auth->accountId, $data]);
            } catch (UniqueConstraintViolationException) {
                throw self::stale();
            }

            return 1;
        }

        $changed = $this->db->executeStatement(
            'UPDATE folder_documents SET data = ?, revision = revision + 1 WHERE account_id = ? AND revision = ?',
            [$data, $auth->accountId, $expectedRevision],
        );
        if ((int) $changed === 0) {
            throw self::stale();
        }

        return $expectedRevision + 1;
    }

    private static function stale(): ProblemException
    {
        return new ProblemException(412, 'revision_conflict', 'The folders changed since they were read');
    }
}
