-- 0029: The ICPS designation (tables plants 0014, stage_requests 0026 and 0028).
--
-- A plant registered as a cultivar with the International Carnivorous Plant
-- Society carries a designation beside its stage; it is not a stage (D101).
-- Only an Admin sets, changes or clears it (D100). A plant that has it is a
-- Registered Cultivar (D102) and stays one while it has it (D115); the CHECK
-- below holds that, whatever the code does.
--
--   plants.icps_registered   1 while the plant has the designation
--   plants.icps_name         the name it is registered under; may equal the plant's name
--   plants.icps_name_key     the same in compared form (Crosses\ParentName::key()), for search (D112)
--   plants.icps_note         where the registration is published; optional

ALTER TABLE plants ADD COLUMN icps_name TEXT;
ALTER TABLE plants ADD COLUMN icps_name_key TEXT;
ALTER TABLE plants ADD COLUMN icps_note TEXT;
ALTER TABLE plants ADD COLUMN icps_registered INTEGER NOT NULL DEFAULT 0
    CHECK (icps_registered IN (0, 1)
           AND (icps_registered = 0 OR (stage = 'registered_cultivar' AND icps_name IS NOT NULL)));

-- A Moderator may suggest that the designation be set, changed or cleared;
-- an Admin approves or declines (D100). The suggestion is a request of kind
-- 'icps' (0028) and is closed like any other.
--
--   icps_action            'set' (set or change it) or 'clear'; NULL for a stage request
--   icps_name, icps_note   the name and publication suggested, for 'set'
--   from_stage             for 'icps': the plant's stage when suggested, which may be any stage
--   to_stage               for 'icps': registered_cultivar, the stage the plant has once approved
--
-- SQLite cannot change a CHECK in place, so the table is made again with the
-- same rows. plant_stage_history.request_id points at it (0027): those values
-- are set aside while the old table is dropped and put back afterwards.
--
-- The unique index now allows one open request of each kind per plant: a
-- suggestion about the designation does not stand in the way of a stage request.

CREATE TEMP TABLE history_requests_0029 AS
    SELECT id, request_id FROM plant_stage_history WHERE request_id IS NOT NULL;
UPDATE plant_stage_history SET request_id = NULL WHERE request_id IS NOT NULL;

CREATE TABLE stage_requests_new (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    plant_id          INTEGER NOT NULL REFERENCES plants (id),
    from_stage        TEXT    NOT NULL
                      CHECK (from_stage IN ('individual', 'candidate', 'select', 'cultivar', 'registered_cultivar')),
    to_stage          TEXT    NOT NULL CHECK (to_stage IN ('cultivar', 'registered_cultivar')),
    reason            TEXT    NOT NULL,
    changed_since     TEXT,
    evidence_asked    TEXT    NOT NULL,
    evidence_decided  TEXT,
    requested_by      INTEGER NOT NULL REFERENCES users (id),
    created_at        TEXT    NOT NULL,
    status            TEXT    NOT NULL DEFAULT 'open'
                      CHECK (status IN ('open', 'approved', 'declined', 'withdrawn', 'closed')),
    decided_by        INTEGER REFERENCES users (id),
    decided_at        TEXT,
    decision_note     TEXT,
    first_approved_by INTEGER REFERENCES users (id),
    first_approved_at TEXT,
    first_note        TEXT,
    kind              TEXT    NOT NULL DEFAULT 'stage' CHECK (kind IN ('stage', 'icps')),
    icps_action       TEXT    CHECK (icps_action IN ('set', 'clear')),
    icps_name         TEXT,
    icps_note         TEXT,
    -- A stage request starts from Select or Cultivar only (D104).
    CHECK (kind = 'icps' OR from_stage IN ('select', 'cultivar')),
    -- Only a suggestion about the designation says what to do with it.
    CHECK ((kind = 'icps') = (icps_action IS NOT NULL))
);

INSERT INTO stage_requests_new (
        id, plant_id, from_stage, to_stage, reason, changed_since, evidence_asked, evidence_decided,
        requested_by, created_at, status, decided_by, decided_at, decision_note,
        first_approved_by, first_approved_at, first_note, kind)
    SELECT id, plant_id, from_stage, to_stage, reason, changed_since, evidence_asked, evidence_decided,
        requested_by, created_at, status, decided_by, decided_at, decision_note,
        first_approved_by, first_approved_at, first_note, kind
    FROM stage_requests;

DROP TABLE stage_requests;
ALTER TABLE stage_requests_new RENAME TO stage_requests;

UPDATE plant_stage_history
    SET request_id = (SELECT kept.request_id FROM history_requests_0029 kept WHERE kept.id = plant_stage_history.id)
    WHERE id IN (SELECT id FROM history_requests_0029);
DROP TABLE history_requests_0029;

CREATE UNIQUE INDEX stage_requests_one_open ON stage_requests (plant_id, kind) WHERE status = 'open';
CREATE INDEX stage_requests_plant ON stage_requests (plant_id);
CREATE INDEX stage_requests_requester ON stage_requests (requested_by);
CREATE INDEX stage_requests_status ON stage_requests (status);
