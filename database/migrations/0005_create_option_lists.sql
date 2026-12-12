-- 0005: dropdown lists built by the Admin in the Field Builder.
--
-- An option list is a named, reusable set of choices, for example "Species".
-- A list may depend on a parent list (for example "Variety" depends on
-- "Species"); then each of its items names the parent item it belongs to,
-- and the form only offers varieties of the chosen species.
--
-- Items are retired (is_active = 0) rather than deleted once they are used,
-- so old records keep their meaning.

CREATE TABLE option_lists (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    name           TEXT    NOT NULL UNIQUE COLLATE NOCASE,
    description    TEXT,
    parent_list_id INTEGER REFERENCES option_lists (id),
    is_active      INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at     TEXT    NOT NULL,
    updated_at     TEXT
);

CREATE TABLE option_items (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    list_id        INTEGER NOT NULL REFERENCES option_lists (id),
    label          TEXT    NOT NULL,
    parent_item_id INTEGER REFERENCES option_items (id),  -- set only in dependent lists
    sort_order     INTEGER NOT NULL,
    is_active      INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at     TEXT    NOT NULL,
    updated_at     TEXT
);

CREATE INDEX idx_option_items_list ON option_items (list_id, sort_order);
CREATE INDEX idx_option_items_parent ON option_items (parent_item_id);
