-- The last accepted TOTP time step, so a code cannot be used twice (RFC 6238 section 5.2).
ALTER TABLE accounts ADD COLUMN totp_last_step bigint;
