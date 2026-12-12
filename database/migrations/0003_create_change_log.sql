-- 0003: change log (audit trail).
--
-- One row per change to a shared record or account: who did it, what record,
-- which field, the old and new values, and an optional note (for example the
-- reason a user was blocked). Rows are only ever added, never edited.
--
-- entity_type names the kind of record ('user', 'directional_cross', 'plant', ...).
-- user_id is NULL when the change was made by a command-line tool.

CREATE TABLE change_log (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id     INTEGER REFERENCES users (id),
    action      TEXT    NOT NULL,     -- 'create', 'edit', 'delete', 'role', 'block', ...
    entity_type TEXT    NOT NULL,
    entity_id   INTEGER NOT NULL,
    field       TEXT,
    old_value   TEXT,
    new_value   TEXT,
    note        TEXT,
    created_at  TEXT    NOT NULL
);

CREATE INDEX idx_change_log_entity ON change_log (entity_type, entity_id);
CREATE INDEX idx_change_log_user ON change_log (user_id);
