-- 0045: "Suggest a correction" (DECISIONS D161 point 14, D162;
-- docs/SUGGEST_CORRECTION_PLAN.md section 3).
--
-- A signed-in member points out a mistake in a record they cannot edit
-- themself: one field, what it should say, and why. The record's creator and
-- the Moderators decide. A suggestion is never deleted (D12); it ends with a
-- status.
--
--   record_kind, record_id   the record: plant, directional_cross, seed_cross or growout (D162 (2a))
--   field_key                a built-in field's key ('name', 'pod_parent', ...), 'field:<id>' for a
--                            custom field, or 'other' for "Something else" (D162 (3a));
--                            the keys are Corrections\CorrectionFields'
--   field_label              the field's label when suggested (a custom field can be renamed later)
--   value_then               the field's value when suggested, as text; '' for 'other' (D162 (9a))
--   suggested_value          what it should say
--   reason                   why
--   status                   open, approved (shown as "accepted"), declined, withdrawn (by the
--                            suggester) or closed (by a Moderator as "not a correction", or by the
--                            site when the plant is removed or merged or the suggester is blocked)
--   creator_declined_*       the record creator's decline. The suggestion stays open for 30 days
--                            after it, so a Moderator may still make the change; then the decline
--                            stands (D162 (6a); Corrections\CorrectionService). NULL if none.
--   decided_by, decided_at,  who ended it, when, and the note; NULL while open. A decline that
--   decision_note            stood after 30 days names the creator, at the moment it stood.
--
-- The partial unique index allows one open suggestion per member, record and
-- field (D162 (8)). The other indexes serve a record's list, a member's own
-- list and the review queue (oldest first).
--
-- users.suggestions_seen_at is when the member last opened "My suggestions",
-- for the count of their suggestions decided since (D162 (7a)); NULL until then.

CREATE TABLE correction_suggestions (
    id                   INTEGER PRIMARY KEY AUTOINCREMENT,
    record_kind          TEXT    NOT NULL
                         CHECK (record_kind IN ('plant', 'directional_cross', 'seed_cross', 'growout')),
    record_id            INTEGER NOT NULL CHECK (record_id > 0),
    field_key            TEXT    NOT NULL CHECK (field_key <> ''),
    field_label          TEXT    NOT NULL CHECK (field_label <> ''),
    value_then           TEXT    NOT NULL DEFAULT '',
    suggested_value      TEXT    NOT NULL CHECK (suggested_value <> ''),
    reason               TEXT    NOT NULL CHECK (reason <> ''),
    suggested_by         INTEGER NOT NULL REFERENCES users (id),
    created_at           TEXT    NOT NULL,
    status               TEXT    NOT NULL DEFAULT 'open'
                         CHECK (status IN ('open', 'approved', 'declined', 'withdrawn', 'closed')),
    creator_declined_by  INTEGER REFERENCES users (id),
    creator_declined_at  TEXT,
    creator_note         TEXT,
    decided_by           INTEGER REFERENCES users (id),
    decided_at           TEXT,
    decision_note        TEXT,
    -- A creator's decline is whole or absent.
    CHECK ((creator_declined_by IS NULL) = (creator_declined_at IS NULL)),
    CHECK ((creator_declined_by IS NULL) = (creator_note IS NULL)),
    -- Open means nobody has ended it yet; every other status says who and when.
    CHECK ((status = 'open') = (decided_by IS NULL)),
    CHECK ((status = 'open') = (decided_at IS NULL))
);

CREATE UNIQUE INDEX correction_suggestions_one_open
    ON correction_suggestions (suggested_by, record_kind, record_id, field_key) WHERE status = 'open';
CREATE INDEX correction_suggestions_record ON correction_suggestions (record_kind, record_id, status);
CREATE INDEX correction_suggestions_suggester ON correction_suggestions (suggested_by, status);
CREATE INDEX correction_suggestions_queue ON correction_suggestions (status, created_at);

ALTER TABLE users ADD COLUMN suggestions_seen_at TEXT;
