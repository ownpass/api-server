-- Login support: the client a pending login started from, activation attempts, and rate limit counters.

ALTER TABLE tokens ADD COLUMN client_id text REFERENCES clients (id);
ALTER TABLE devices ADD COLUMN activation_attempts integer NOT NULL DEFAULT 0;

CREATE TABLE rate_limits (
    key          text NOT NULL,
    window_start timestamptz NOT NULL,
    hits         integer NOT NULL,
    PRIMARY KEY (key, window_start)
);
