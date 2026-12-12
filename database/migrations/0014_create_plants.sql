-- 0014: Individual Plant Records, one row per unique plant.
--
-- Public ID SARR-000001 is made from id (see Core\RecordCode), so it is not
-- stored. AUTOINCREMENT means an id is never reused.
--
-- A plant comes about in one of three ways, and the parent columns follow:
--
--   picked out of a Growout      growout_id set; the four parent columns are NULL,
--                                because the parents are those of the Growout's
--                                Directional Cross and are read from there (D23)
--   entered directly, from a     growout_id NULL; pod_parent and pollen_parent hold
--   cross                        the names as typed, *_key their compared form
--                                (see Crosses\ParentName)
--   entered directly, not from   growout_id NULL and the four parent columns NULL
--   a recorded cross             (a species clone, a plant of unknown origin, D21)
--
--   name                optional working name or clone label; need not be unique (D20)
--   name_key            the name in compared form, for search
--   stage               where the plant is on the ladder: 'individual', 'candidate',
--                       'select', 'cultivar', 'registered_cultivar' (Plants\Stage; the
--                       list lives in the code, D25, so there is no CHECK on it here)
--   picked_date         when it was picked out or acquired: 'YYYY', 'YYYY-MM' or
--                       'YYYY-MM-DD'; NULL when not recorded
--   picked_date_approx  1 = approximate ("c. 2025")

CREATE TABLE plants (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    growout_id          INTEGER REFERENCES growouts (id),
    name                TEXT,
    name_key            TEXT,
    pod_parent          TEXT,
    pod_parent_key      TEXT,
    pollen_parent       TEXT,
    pollen_parent_key   TEXT,
    stage               TEXT    NOT NULL DEFAULT 'individual',
    picked_date         TEXT,
    picked_date_approx  INTEGER NOT NULL DEFAULT 0 CHECK (picked_date_approx IN (0, 1)),
    created_by          INTEGER NOT NULL REFERENCES users (id),
    created_at          TEXT    NOT NULL,
    updated_by          INTEGER REFERENCES users (id),
    updated_at          TEXT,
    -- Both parents or neither, each with its key.
    CHECK ((pod_parent IS NULL) = (pollen_parent IS NULL)),
    CHECK ((pod_parent IS NULL) = (pod_parent_key IS NULL)),
    CHECK ((pollen_parent IS NULL) = (pollen_parent_key IS NULL)),
    CHECK ((name IS NULL) = (name_key IS NULL)),
    -- A plant from a Growout never carries its own parents.
    CHECK (growout_id IS NULL OR pod_parent IS NULL)
);

CREATE INDEX idx_plants_growout ON plants (growout_id);
