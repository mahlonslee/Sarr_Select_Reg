-- 0007: Directional Crosses, the top of the breeding hierarchy.
--
-- One row is "this pod parent crossed with this pollen parent, in this
-- direction", whoever made it and however often. A × B and B × A are two
-- separate rows, linked to each other through reciprocal_id.
--
-- The public ID (DC-000001) is made from id (see Core\RecordCode), so it is
-- not stored; AUTOINCREMENT makes sure an id is never used twice.
--
--   pod_parent, pollen_parent   the names as typed (spaces tidied)
--   *_key                       the same names made comparable: lower case,
--                               single spaces, " x " read as " × "
--                               (see Crosses\ParentName::key). The UNIQUE rule
--                               on the two keys is what stops the same cross
--                               being recorded twice.
--   reciprocal_id               the B × A row, if it is recorded. Set on both
--                               rows, by the site or by a Moderator.
--
-- Phase 5 adds optional links from each parent to a plant record.

CREATE TABLE directional_crosses (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    pod_parent        TEXT    NOT NULL,
    pollen_parent     TEXT    NOT NULL,
    pod_parent_key    TEXT    NOT NULL,
    pollen_parent_key TEXT    NOT NULL,
    reciprocal_id     INTEGER REFERENCES directional_crosses (id),
    created_by        INTEGER NOT NULL REFERENCES users (id),
    created_at        TEXT    NOT NULL,
    updated_by        INTEGER REFERENCES users (id),
    updated_at        TEXT,
    UNIQUE (pod_parent_key, pollen_parent_key)
);

CREATE INDEX idx_directional_crosses_reciprocal ON directional_crosses (reciprocal_id);
