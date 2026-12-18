-- OwnPass initial schema. Everything the server stores about secrets is ciphertext (docs/crypto-spec.md).

CREATE EXTENSION IF NOT EXISTS citext;

-- Monotonic change counter behind the sync cursor of GET /v1/records (crypto-spec 7.4).
CREATE SEQUENCE change_seq;

CREATE TABLE clients (
    id      text PRIMARY KEY CHECK (id ~ '^[a-z0-9][a-z0-9-]{1,31}$'),
    name    text NOT NULL,
    enabled boolean NOT NULL DEFAULT true
);

INSERT INTO clients (id, name) VALUES
    ('control-panel', 'Control panel'),
    ('chrome-extension', 'Chrome extension'),
    ('firefox-extension', 'Firefox extension'),
    ('android-app', 'Android app');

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
);

CREATE TABLE totp_backup_codes (
    account_id uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
    code_hash  text NOT NULL,
    used_at    timestamptz,
    PRIMARY KEY (account_id, code_hash)
);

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
);

CREATE UNIQUE INDEX invitations_open_email ON invitations (email) WHERE accepted_at IS NULL;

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
);

CREATE INDEX devices_account ON devices (account_id);

-- Short lived pending tokens (device activation, second factor) and sessions share one table, told apart by kind.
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
);

CREATE INDEX tokens_account ON tokens (account_id);

CREATE INDEX tokens_expiry ON tokens (expires_at);

CREATE TABLE item_types (
    id         text PRIMARY KEY CHECK (id ~ '^[a-z][a-z0-9-]{0,31}$'),
    definition jsonb NOT NULL                               -- plaintext and shared by every account (7.7)
);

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
);

CREATE INDEX records_owner_change ON records (owner_id, change_seq);

CREATE INDEX records_tombstones ON records (deleted_at) WHERE deleted_at IS NOT NULL;

CREATE TABLE record_shares (
    record_id    uuid NOT NULL REFERENCES records (id) ON DELETE CASCADE,
    recipient_id uuid NOT NULL REFERENCES accounts (id) ON DELETE CASCADE,
    access       text NOT NULL CHECK (access IN ('view', 'edit')),
    key          text NOT NULL,                             -- itemKey wrapped for the recipient (7.8.2)
    change_seq   bigint NOT NULL DEFAULT nextval('change_seq'),
    created_at   timestamptz NOT NULL DEFAULT now(),
    PRIMARY KEY (record_id, recipient_id)
);

CREATE INDEX record_shares_recipient_change ON record_shares (recipient_id, change_seq);
