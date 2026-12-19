CREATE TABLE task_runs
(
    name             TEXT PRIMARY KEY,
    last_started_at  INTEGER NOT NULL,
    last_finished_at INTEGER,
    last_error       TEXT
) STRICT;

CREATE TABLE scheduler_lease
(
    id         INTEGER PRIMARY KEY CHECK (id = 1),
    holder     TEXT    NOT NULL,
    expires_at INTEGER NOT NULL
) STRICT;
