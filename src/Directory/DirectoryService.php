<?php

declare(strict_types=1);

namespace OwnPass\Directory;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use OwnPass\Auth\AuthContext;
use OwnPass\Database\Text;
use OwnPass\Http\ProblemException;

/** Finding accounts to share with. Only active accounts, never the caller, and only what sharing needs. */
class DirectoryService
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @return array{items: list<array{id: string, name: string, email: string, publicKey: string}>, nextCursor: string|null}
     */
    public function search(AuthContext $auth, ?string $query, int $limit, ?string $cursor): array
    {
        $offset = $cursor === null ? 0 : self::offset($cursor);
        $where = ["status = 'active'", 'id <> :me'];
        $params = ['me' => $auth->accountId];
        if ($query !== null && $query !== '') {
            $where[] = "(name_key LIKE :q ESCAPE '!' OR email_key LIKE :q ESCAPE '!')";
            $params['q'] = '%' . strtr(Text::key($query), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }

        $rows = $this->db->fetchAllAssociative(
            'SELECT id, name, email, public_key FROM accounts WHERE ' . implode(' AND ', $where)
            . ' ORDER BY name_key, email_key, id LIMIT :limit OFFSET :offset',
            $params + ['limit' => $limit + 1, 'offset' => $offset],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );

        $items = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            $items[] = ['id' => (string) $row['id'], 'name' => (string) $row['name'], 'email' => (string) $row['email'], 'publicKey' => (string) $row['public_key']];
        }

        return ['items' => $items, 'nextCursor' => count($rows) > $limit ? self::cursor($offset + $limit) : null];
    }

    public static function cursor(int $offset): string
    {
        return rtrim(strtr(base64_encode('o:' . $offset), '+/', '-_'), '=');
    }

    public static function offset(string $cursor): int
    {
        $plain = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($plain === false || preg_match('/^o:([0-9]{1,9})$/', $plain, $m) !== 1) {
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'cursor', 'message' => 'Not a cursor']]);
        }

        return (int) $m[1];
    }
}
