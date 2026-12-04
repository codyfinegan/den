-- Single-use links for setting or resetting a password. Only the hash of the token is stored.
CREATE TABLE password_tokens
(
    token_hash TEXT PRIMARY KEY, -- sha256 of the raw token
    user_id    INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    created_at INTEGER NOT NULL,
    expires_at INTEGER NOT NULL,
    used_at    INTEGER -- NULL until the token is consumed
) STRICT;

CREATE INDEX password_tokens_user_id ON password_tokens (user_id);
CREATE INDEX password_tokens_expires_at ON password_tokens (expires_at);
