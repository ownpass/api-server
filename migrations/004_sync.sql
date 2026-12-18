-- Sharing and sync support.
--
-- A share that ends (revoked, left, or its record deleted) stays as a row with removed_at set, so the recipient's sync
-- feed can tell their devices about it. Its key is cleared: the ciphertext is gone like in a record tombstone.
ALTER TABLE record_shares ALTER COLUMN key DROP NOT NULL;
ALTER TABLE record_shares ADD COLUMN removed_at timestamptz;
ALTER TABLE record_shares ADD CONSTRAINT record_shares_removed CHECK ((removed_at IS NULL) = (key IS NOT NULL));

CREATE INDEX record_shares_removed ON record_shares (removed_at) WHERE removed_at IS NOT NULL;

-- The purge job raises tombstone_floor to the change_seq of the newest tombstone it deleted. A sync cursor below it may
-- have missed a delete, so the server answers 410 and the client does a full resync (crypto-spec 7.4).
CREATE TABLE sync_state (
    id              boolean PRIMARY KEY DEFAULT true CHECK (id),
    tombstone_floor bigint NOT NULL DEFAULT 0
);

INSERT INTO sync_state DEFAULT VALUES;
