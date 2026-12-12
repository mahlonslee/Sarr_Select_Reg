-- 0026: Requests to move a plant up a stage (table plants, 0014).
--
-- Cultivar and Registered Cultivar are not set by the grower: a member asks,
-- with a reason, and a Moderator or Admin decides with the evidence in front
-- of them (D82, D83). A request is never deleted; it is closed with a status.
--
--   from_stage, to_stage   the stage the plant had when asked, and the one asked for (D104)
--   reason                 the requester's case
--   changed_since          what has changed since an earlier request was declined (D108); otherwise NULL
--   evidence_asked         the evidence summary as it stood when asked, as JSON (D107)
--   evidence_decided       the same when it was approved or declined; NULL until then
--   status                 open, approved, declined, withdrawn (by the requester, D92) or
--                          closed (by the site, when the request can no longer be decided, D106)
--   decided_by, decided_at who closed it and when, whatever the closing status; NULL while open
--   decision_note          the reviewer's note, or the site's note for 'closed'
--
-- The partial unique index allows one open request per plant (D82).

CREATE TABLE stage_requests (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    plant_id          INTEGER NOT NULL REFERENCES plants (id),
    from_stage        TEXT    NOT NULL CHECK (from_stage IN ('select', 'cultivar')),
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
    decision_note     TEXT
);

CREATE UNIQUE INDEX stage_requests_one_open ON stage_requests (plant_id) WHERE status = 'open';
CREATE INDEX stage_requests_plant ON stage_requests (plant_id);
CREATE INDEX stage_requests_requester ON stage_requests (requested_by);
