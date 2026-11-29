DROP TABLE login_attempts;

-- Throttle rows only matter for 15 minutes, so old rows are dropped rather than copied.
CREATE TABLE rate_limit_hits
(
    bucket   TEXT    NOT NULL,
    key_hash TEXT    NOT NULL,
    hit_at   INTEGER NOT NULL
) STRICT;

CREATE INDEX rate_limit_hits_bucket_key_hash_hit_at ON rate_limit_hits (bucket, key_hash, hit_at);
