<?php

declare(strict_types=1);

namespace OwnPass\Database;

use Doctrine\DBAL\Connection;

/**
 * Locks that work the same on every database: an update that changes nothing. Postgres and MySQL lock the row until
 * the transaction ends, SQLite takes its one write lock.
 *
 * Call one of these as the first statement of a transaction that reads before it writes. SQLite refuses, without
 * waiting, to let a transaction that started by reading become a writer after somebody else wrote.
 */
final class Locks
{
    /** Held by every write of records and shares, so change numbers are given out in the order of the commits. */
    public static function records(Connection $db): void
    {
        $db->executeStatement('UPDATE sync_state SET change_seq = change_seq');
    }

    /** The next change number. Only for a transaction that holds records(). */
    public static function nextChange(Connection $db): int
    {
        $db->executeStatement('UPDATE sync_state SET change_seq = change_seq + 1');

        return (int) $db->fetchOne('SELECT change_seq FROM sync_state');
    }

    /** @param 'registration' $name */
    public static function named(Connection $db, string $name): void
    {
        $db->executeStatement('UPDATE locks SET name = name WHERE name = ?', [$name]);
    }

    public static function account(Connection $db, string $accountId): void
    {
        $db->executeStatement('UPDATE accounts SET id = id WHERE id = ?', [$accountId]);
    }

    public static function token(Connection $db, string $tokenHash): void
    {
        $db->executeStatement('UPDATE tokens SET token_hash = token_hash WHERE token_hash = ?', [$tokenHash]);
    }
}
