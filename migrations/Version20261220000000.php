<?php

declare(strict_types=1);

namespace OwnPass\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** The initial schema. Everything the server stores about secrets is ciphertext (docs/crypto-spec.md). */
final class Version20261220000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The initial schema';
    }

    public function up(Schema $schema): void
    {
        // OwnPass initial schema. Everything the server stores about secrets is ciphertext (docs/crypto-spec.md).
        $this->addSql(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS citext
            SQL);

        // Monotonic change counter behind the sync cursor of GET /v1/records (crypto-spec 7.4).
        $this->addSql(<<<'SQL'
            CREATE SEQUENCE change_seq
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE clients (
                id      text PRIMARY KEY CHECK (id ~ '^[a-z0-9][a-z0-9-]{1,31}$'),
                name    text NOT NULL,
                enabled boolean NOT NULL DEFAULT true
            )
            SQL);

        $this->addSql(<<<'SQL'
            INSERT INTO clients (id, name) VALUES
                ('control-panel', 'Control panel'),
                ('chrome-extension', 'Chrome extension'),
                ('firefox-extension', 'Firefox extension'),
                ('android-app', 'Android app')
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE accounts (
                id                          uuid PRIMARY KEY,
                email                       citext NOT NULL UNIQUE,
                name                        text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 100),
                role                        text NOT NULL CHECK (role IN ('user', 'admin')),
                status                      text NOT NULL CHECK (status IN ('active', 'inactive')),
                kdf                         jsonb NOT NULL,
                auth_verifier               text NOT NULL,              -- password_hash(b64url(authKey)), never authKey (5.4)
                protected_vault_key         text NOT NULL,
                public_key                  text NOT NULL,
                encrypted_private_key       text NOT NULL,
                recovery_auth_verifier      text NOT NULL,
                recovery_protected_vault_key text NOT NULL,
                totp_secret                 text,
                totp_pending_secret         text,
                mfa_enabled                 boolean NOT NULL DEFAULT false,
                created_at                  timestamptz NOT NULL DEFAULT now(),
                last_login_at               timestamptz
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE totp_backup_codes (
                account_id uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
                code_hash  text NOT NULL,
                used_at    timestamptz,
                PRIMARY KEY (account_id, code_hash)
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE invitations (
                id          uuid PRIMARY KEY,
                email       citext NOT NULL,
                name        text NOT NULL CHECK (char_length(name) BETWEEN 1 AND 100),
                role        text NOT NULL CHECK (role IN ('user', 'admin')),
                token_hash  text NOT NULL UNIQUE,                       -- SHA-256 of the emailed token
                invited_by  uuid REFERENCES accounts (id) ON DELETE SET NULL,
                created_at  timestamptz NOT NULL DEFAULT now(),
                expires_at  timestamptz NOT NULL,
                accepted_at timestamptz
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX invitations_open_email ON invitations (email) WHERE accepted_at IS NULL
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE devices (
                id                       uuid PRIMARY KEY,
                account_id               uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
                client_id                text NOT NULL REFERENCES clients (id),
                name                     text NOT NULL,
                description              text,
                remote_address           text,
                user_agent               text,
                active                   boolean NOT NULL DEFAULT false,
                device_token_hash        text UNIQUE,
                activation_code_hash     text,
                activation_code_expires_at timestamptz,
                created_at               timestamptz NOT NULL DEFAULT now(),
                last_seen_at             timestamptz
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX devices_account ON devices (account_id)
            SQL);

        // Short lived pending tokens (device activation, second factor) and sessions share one table, told apart by kind.
        $this->addSql(<<<'SQL'
            CREATE TABLE tokens (
                id         uuid PRIMARY KEY,
                kind       text NOT NULL CHECK (kind IN ('pending', 'access', 'refresh')),
                token_hash text NOT NULL UNIQUE,
                account_id uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
                device_id  uuid REFERENCES devices (id) ON DELETE CASCADE,
                session_id uuid NOT NULL,                               -- ties an access token to its refresh token
                step       text CHECK (step IN ('device_required', 'mfa_required')),
                created_at timestamptz NOT NULL DEFAULT now(),
                expires_at timestamptz NOT NULL,
                used_at    timestamptz
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX tokens_account ON tokens (account_id)
            SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX tokens_expiry ON tokens (expires_at)
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE item_types (
                id         text PRIMARY KEY CHECK (id ~ '^[a-z][a-z0-9-]{0,31}$'),
                definition jsonb NOT NULL                               -- plaintext and shared by every account (7.7)
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE records (
                id         uuid PRIMARY KEY,
                owner_id   uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
                key        text,                                        -- EncString, null in a tombstone
                data       text,                                        -- EncString, null in a tombstone
                revision   integer NOT NULL DEFAULT 1 CHECK (revision >= 1),
                change_seq bigint NOT NULL DEFAULT nextval('change_seq'),
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                deleted_at timestamptz,
                CHECK ((deleted_at IS NULL) = (key IS NOT NULL AND data IS NOT NULL))
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX records_owner_change ON records (owner_id, change_seq)
            SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX records_tombstones ON records (deleted_at) WHERE deleted_at IS NOT NULL
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE record_shares (
                record_id    uuid NOT NULL REFERENCES records (id) ON DELETE CASCADE,
                recipient_id uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
                access       text NOT NULL CHECK (access IN ('view', 'edit')),
                key          text NOT NULL,                             -- itemKey wrapped for the recipient (7.8.2)
                change_seq   bigint NOT NULL DEFAULT nextval('change_seq'),
                created_at   timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (record_id, recipient_id)
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX record_shares_recipient_change ON record_shares (recipient_id, change_seq)
            SQL);

        // Login support: the client a pending login started from, activation attempts, and rate limit counters.
        $this->addSql(<<<'SQL'
            ALTER TABLE tokens ADD COLUMN client_id text REFERENCES clients (id)
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE devices ADD COLUMN activation_attempts integer NOT NULL DEFAULT 0
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE rate_limits (
                key          text NOT NULL,
                window_start timestamptz NOT NULL,
                hits         integer NOT NULL,
                PRIMARY KEY (key, window_start)
            )
            SQL);

        // The last accepted TOTP time step, so a code cannot be used twice (RFC 6238 section 5.2).
        $this->addSql(<<<'SQL'
            ALTER TABLE accounts ADD COLUMN totp_last_step bigint
            SQL);

        // Sharing and sync support.
        // 
        // A share that ends (revoked, left, or its record deleted) stays as a row with removed_at set, so the recipient's sync
        // feed can tell their devices about it. Its key is cleared: the ciphertext is gone like in a record tombstone.
        $this->addSql(<<<'SQL'
            ALTER TABLE record_shares ALTER COLUMN key DROP NOT NULL
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE record_shares ADD COLUMN removed_at timestamptz
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE record_shares ADD CONSTRAINT record_shares_removed CHECK ((removed_at IS NULL) = (key IS NOT NULL))
            SQL);

        $this->addSql(<<<'SQL'
            CREATE INDEX record_shares_removed ON record_shares (removed_at) WHERE removed_at IS NOT NULL
            SQL);

        // The purge job raises tombstone_floor to the change_seq of the newest tombstone it deleted. A sync cursor below it may
        // have missed a delete, so the server answers 410 and the client does a full resync (crypto-spec 7.4).
        $this->addSql(<<<'SQL'
            CREATE TABLE sync_state (
                id              boolean PRIMARY KEY DEFAULT true CHECK (id),
                tombstone_floor bigint NOT NULL DEFAULT 0
            )
            SQL);

        $this->addSql(<<<'SQL'
            INSERT INTO sync_state DEFAULT VALUES
            SQL);
    }
}
