<?php

declare(strict_types=1);

namespace OwnPass\Database;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\DefaultExpression\CurrentTimestamp;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\ForeignKeyConstraint\ReferentialAction;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\Index\IndexType;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;

/**
 * The tables, described once for every database. Everything the server stores about secrets is ciphertext
 * (docs/crypto-spec.md).
 *
 * "bin/migrate migrations:diff" compares this with a database. It does not see the checks, and a generated SQLite
 * migration that rebuilds a table drops them: add them back by hand. The first migration builds the tables of the first
 * release from it, and a later migration can build a whole new table from it (ADDED_LATER). A change to a table of a
 * release needs its own SQL in a new migration, and the migration that built the table must then stop reading it here.
 */
final class SchemaDefinition
{
    /** Tables that came after the first release, each made by its own migration. */
    public const ADDED_LATER = ['emergency_grants', 'folder_documents'];

    /** Columns the first release did not have, by table. */
    private const array COLUMNS_ADDED_LATER = ['accounts' => 'website_icons'];

    /** Check constraints by table. The schema classes of Doctrine cannot hold them, so createSql() adds them. */
    private const CHECKS = [
        'accounts' => ["role IN ('user', 'admin')", "status IN ('active', 'inactive')"],
        'invitations' => ["role IN ('user', 'admin')"],
        'tokens' => ["kind IN ('pending', 'access', 'refresh')", "step IN ('device_required', 'mfa_required')"],
        'emergency_grants' => ['wait_days BETWEEN 1 AND 90'],
        'folder_documents' => ['revision >= 1'],
        'records' => ['revision >= 1', '(deleted_at IS NULL) = (record_key IS NOT NULL AND data IS NOT NULL)'],
        'record_shares' => ["access IN ('view', 'edit')", '(removed_at IS NULL) = (share_key IS NOT NULL)'],
    ];

    /**
     * @param list<string>|null $only the tables to create, by default those of the first release
     * @return list<string> the statements that create them
     */
    public static function createSql(AbstractPlatform $platform, ?array $only = null): array
    {
        $schema = self::schema();
        if ($only === null) {
            // A later migration adds these, to new and existing databases alike.
            foreach (self::COLUMNS_ADDED_LATER as $table => $column) {
                $schema->getTable($table)->dropColumn($column);
            }
        }
        $tables = array_values(array_filter(
            $schema->getTables(),
            static fn (Table $table): bool => in_array($table->getObjectName()->toString(), $only ?? [], true)
                || ($only === null && !in_array($table->getObjectName()->toString(), self::ADDED_LATER, true)),
        ));

        return array_map(static function (string $sql): string {
            foreach (self::CHECKS as $table => $checks) {
                if (preg_match('/^CREATE TABLE ["`]?' . $table . '["`]? \(/', $sql) === 1) {
                    $end = (int) strrpos($sql, ')');
                    $constraints = implode('', array_map(static fn (string $check): string => ", CHECK ($check)", $checks));

                    return substr($sql, 0, $end) . $constraints . substr($sql, $end);
                }
            }

            return $sql;
        }, (new Schema($tables))->toSql($platform));
    }

    public static function schema(): Schema
    {
        return new Schema([
            self::table('clients', [
                self::string('id', 32), self::string('name', 100), self::flag('enabled', true),
            ], ['id']),
            self::table('accounts', [
                self::uuid('id'),
                // The *_key columns are lower case copies, for comparing and sorting without regard to case.
                self::string('email', 320), self::string('email_key', 320), self::string('name', 100), self::string('name_key', 100),
                self::string('role', 16), self::string('status', 16), self::column('kdf', Types::JSON),
                self::string('auth_verifier'), self::text('protected_vault_key'), self::text('public_key'),
                self::text('encrypted_private_key'), self::string('recovery_auth_verifier'), self::text('recovery_protected_vault_key'),
                self::text('totp_secret', true), self::text('totp_pending_secret', true), self::column('totp_last_step', Types::BIGINT, true),
                self::flag('mfa_enabled', false), self::created(), self::time('last_login_at'), self::flag('website_icons', true),
            ], ['id'], unique: [['email_key']]),
            self::table('totp_backup_codes', [
                self::uuid('account_id'), self::string('code_hash', 64), self::time('used_at'),
            ], ['account_id', 'code_hash'], cascade: ['account_id' => 'accounts']),
            self::table('invitations', [
                self::uuid('id'), self::string('email', 320), self::string('email_key', 320),
                // Set while the invitation is open: an address can have only one of those, and any number of accepted ones.
                self::string('open_email_key', 320, true),
                self::string('name', 100), self::string('name_key', 100), self::string('role', 16), self::string('token_hash', 64),
                self::uuid('invited_by', true), self::created(), self::time('expires_at', false), self::time('accepted_at'),
            ], ['id'], unique: [['open_email_key'], ['token_hash']], setNull: ['invited_by' => 'accounts']),
            self::table('devices', [
                self::uuid('id'), self::uuid('account_id'), self::string('client_id', 32), self::string('name', 100),
                self::string('description', 255, true), self::string('remote_address', 64, true), self::string('user_agent', 255, true),
                self::flag('active', false), self::string('device_token_hash', 64, true), self::string('activation_code_hash', 64, true),
                self::time('activation_code_expires_at'), self::integer('activation_attempts', 0), self::created(), self::time('last_seen_at'),
            ], ['id'], unique: [['device_token_hash']], indexes: [['account_id']], cascade: ['account_id' => 'accounts'], restrict: ['client_id' => 'clients']),
            // Short lived pending tokens (device activation, second factor) and sessions share one table, told apart by kind.
            self::table('tokens', [
                self::uuid('id'), self::string('kind', 16), self::string('token_hash', 64), self::uuid('account_id'),
                self::uuid('device_id', true), self::uuid('session_id'), self::string('step', 32, true), self::string('client_id', 32, true),
                self::created(), self::time('expires_at', false), self::time('used_at'),
            ], ['id'], unique: [['token_hash']], indexes: [['account_id'], ['expires_at']],
                cascade: ['account_id' => 'accounts', 'device_id' => 'devices'], restrict: ['client_id' => 'clients']),
            self::table('item_types', [
                self::string('id', 32), self::column('definition', Types::JSON),
            ], ['id']),
            self::table('records', [
                self::uuid('id'), self::uuid('owner_id'), self::string('record_key', 1024, true), self::text('data', true),
                self::integer('revision', 1), self::column('change_seq', Types::BIGINT),
                self::created(), self::created('updated_at'), self::time('deleted_at'),
            ], ['id'], indexes: [['owner_id', 'change_seq'], ['deleted_at']], cascade: ['owner_id' => 'accounts']),
            // A share that ends stays as a row with removed_at set and no key, so the recipient's sync feed can tell
            // their devices about it.
            self::table('record_shares', [
                self::uuid('record_id'), self::uuid('recipient_id'), self::string('access', 8), self::string('share_key', 1024, true),
                self::column('change_seq', Types::BIGINT), self::created(), self::time('removed_at'),
            ], ['record_id', 'recipient_id'], indexes: [['recipient_id', 'change_seq'], ['removed_at']],
                cascade: ['record_id' => 'records', 'recipient_id' => 'accounts']),
            // The vault key of an owner, wrapped for a trusted contact (crypto-spec 7.10). requested_at starts the waiting
            // period, notice_stage is the last reminder mail that went out.
            self::table('emergency_grants', [
                self::uuid('id'), self::uuid('owner_id'), self::uuid('contact_id'), self::integer('wait_days'),
                self::string('grant_key', 1024), self::time('requested_at'), self::integer('notice_stage', 0),
                self::time('vault_read_at'), self::created(),
            ], ['id'], unique: [['owner_id', 'contact_id']], indexes: [['contact_id']],
                cascade: ['owner_id' => 'accounts', 'contact_id' => 'accounts']),
            // The folders of an account and what is in them, as one document only that account can read (crypto-spec 7.11).
            self::table('folder_documents', [
                self::uuid('account_id'), self::text('data'), self::integer('revision', 1),
            ], ['account_id'], cascade: ['account_id' => 'accounts']),
            self::table('rate_limits', [
                self::string('bucket', 64), self::column('window_start', Types::BIGINT), self::integer('hits'),
            ], ['bucket', 'window_start']),
            // One row. change_seq numbers every change to records, for the sync cursor of GET /v1/records (crypto-spec 7.4).
            // The purge raises tombstone_floor to the newest tombstone it deleted: a cursor below it may have missed a
            // delete, so the server answers 410 and the client does a full resync.
            self::table('sync_state', [
                self::column('id', Types::SMALLINT), self::column('change_seq', Types::BIGINT), self::column('tombstone_floor', Types::BIGINT),
            ], ['id']),
            // Rows to lock when something has to happen one request at a time (Locks).
            self::table('locks', [self::string('name', 32)], ['name']),
        ]);
    }

    /**
     * @param list<Column> $columns
     * @param non-empty-list<non-empty-string> $primary
     * @param list<non-empty-list<non-empty-string>> $unique
     * @param list<non-empty-list<non-empty-string>> $indexes
     * @param array<non-empty-string, non-empty-string> $cascade column to the table whose id it refers to
     * @param array<non-empty-string, non-empty-string> $setNull
     * @param array<non-empty-string, non-empty-string> $restrict
     * @param non-empty-string $name
     */
    private static function table(
        string $name,
        array $columns,
        array $primary,
        array $unique = [],
        array $indexes = [],
        array $cascade = [],
        array $setNull = [],
        array $restrict = [],
    ): Table {
        \assert($columns !== []);
        $editor = Table::editor()
            ->setUnquotedName($name)
            ->setColumns(...$columns)
            // Compare exactly: MySQL's usual collation would see e and é as one address in a unique index.
            ->setOptions(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_bin'])
            ->setPrimaryKeyConstraint(PrimaryKeyConstraint::editor()->setUnquotedColumnNames(...$primary)->create());

        foreach ([[$unique, IndexType::UNIQUE, 'uniq'], [$indexes, IndexType::REGULAR, 'idx']] as [$sets, $type, $prefix]) {
            foreach ($sets as $set) {
                $editor->addIndex(Index::editor()->setUnquotedName($prefix . '_' . $name . '_' . implode('_', $set))
                    ->setType($type)->setUnquotedColumnNames(...$set)->create());
            }
        }
        foreach ([[$cascade, ReferentialAction::CASCADE], [$setNull, ReferentialAction::SET_NULL], [$restrict, ReferentialAction::NO_ACTION]] as [$keys, $onDelete]) {
            foreach ($keys as $column => $referenced) {
                $editor->addForeignKeyConstraint(ForeignKeyConstraint::editor()
                    ->setUnquotedName('fk_' . $name . '_' . $column)
                    ->setUnquotedReferencingColumnNames($column)
                    ->setUnquotedReferencedTableName($referenced)
                    ->setUnquotedReferencedColumnNames('id')
                    ->setOnDeleteAction($onDelete)
                    ->create());
            }
        }

        return $editor->create();
    }

    /** @param non-empty-string $name */
    private static function column(string $name, string $type, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName($type)->setNotNull(!$nullable)->create();
    }

    /** @param non-empty-string $name */
    private static function string(string $name, int $length = 255, bool $nullable = false): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::STRING)->setLength($length)->setNotNull(!$nullable)->create();
    }

    /** @param non-empty-string $name */
    private static function text(string $name, bool $nullable = false): Column
    {
        return self::column($name, Types::TEXT, $nullable);
    }

    /** @param non-empty-string $name */
    private static function uuid(string $name, bool $nullable = false): Column
    {
        return self::column($name, Types::GUID, $nullable);
    }

    /** @param non-empty-string $name */
    private static function integer(string $name, ?int $default = null): Column
    {
        $editor = Column::editor()->setUnquotedName($name)->setTypeName(Types::INTEGER);

        return ($default === null ? $editor : $editor->setDefaultValue($default))->create();
    }

    /** @param non-empty-string $name */
    private static function flag(string $name, bool $default): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::BOOLEAN)->setDefaultValue($default)->create();
    }

    /**
     * A moment in UTC.
     *
     * @param non-empty-string $name
     */
    private static function time(string $name, bool $nullable = true): Column
    {
        return self::column($name, Types::DATETIME_IMMUTABLE, $nullable);
    }

    /** @param non-empty-string $name */
    private static function created(string $name = 'created_at'): Column
    {
        return Column::editor()->setUnquotedName($name)->setTypeName(Types::DATETIME_IMMUTABLE)->setDefaultValue(new CurrentTimestamp())->create();
    }
}
