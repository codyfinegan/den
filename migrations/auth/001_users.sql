CREATE TABLE users
(
    id            INTEGER PRIMARY KEY,
    email         TEXT    NOT NULL UNIQUE COLLATE NOCASE,
    password_hash TEXT,  -- password_hash() output; NULL = no password login
    created_at    INTEGER NOT NULL, -- unix seconds
    last_login_at INTEGER
) STRICT;