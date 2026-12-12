-- 0017: Grower copies ("My collection") and the clones listed inside a copy.
--
-- A grower copy says that one member holds one plant. It is not a new plant:
-- SARR-000017 in three collections is one row in plants and three rows here.
-- A copy has no public ID of its own; its address is /copies/<id>.
--
-- grower_copies: one row per plant per member (D38).
--
--   plant_id, user_id      which plant, held by whom
--   acquired_date          when this grower got it: 'YYYY', 'YYYY-MM' or 'YYYY-MM-DD';
--                          NULL when not recorded
--   from_user_id           who it came from: a site member, or
--   from_name              a typed name (someone without an account, a nursery...).
--                          Both NULL when not recorded or when this grower raised it;
--                          never both set (D41)
--   show_holder            1 = the holder's name is shown on the plant's page;
--                          0 = the copy is counted, but the holder is not named (D40)
--   ended_date             set when the grower no longer has the plant (died, given
--                          away, sold). NULL while it is growing. An ended copy stays
--                          on record but is not counted in "Held in N collections" (D39)
--   ended_note             a short note on why; only with an ended date
--   *_approx               1 = approximate ("c. 2025")
--
-- grower_copy_clones: the clones (divisions) a member chooses to list inside
-- one copy, one line each (D38). Listing them is optional. A clone can be ended
-- on its own; the copy goes on.
--
--   label                  the grower's own label, e.g. "bog bed"
--   ended_date, ended_note as for a copy

CREATE TABLE grower_copies (
    id                    INTEGER PRIMARY KEY AUTOINCREMENT,
    plant_id              INTEGER NOT NULL REFERENCES plants (id),
    user_id               INTEGER NOT NULL REFERENCES users (id),
    acquired_date         TEXT,
    acquired_date_approx  INTEGER NOT NULL DEFAULT 0 CHECK (acquired_date_approx IN (0, 1)),
    from_user_id          INTEGER REFERENCES users (id),
    from_name             TEXT,
    show_holder           INTEGER NOT NULL DEFAULT 1 CHECK (show_holder IN (0, 1)),
    ended_date            TEXT,
    ended_date_approx     INTEGER NOT NULL DEFAULT 0 CHECK (ended_date_approx IN (0, 1)),
    ended_note            TEXT,
    created_at            TEXT    NOT NULL,
    updated_at            TEXT,
    -- One copy per plant per member.
    UNIQUE (plant_id, user_id),
    -- A member or a typed name, never both; and nobody receives a plant from themselves.
    CHECK (from_user_id IS NULL OR from_name IS NULL),
    CHECK (from_user_id IS NULL OR from_user_id <> user_id),
    -- An approximate flag only with its date; an ended note only with an ended date.
    CHECK (acquired_date IS NOT NULL OR acquired_date_approx = 0),
    CHECK (ended_date IS NOT NULL OR ended_date_approx = 0),
    CHECK (ended_date IS NOT NULL OR ended_note IS NULL)
);

-- The UNIQUE rule already gives an index that starts with plant_id.
CREATE INDEX idx_grower_copies_user ON grower_copies (user_id);

CREATE TABLE grower_copy_clones (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    grower_copy_id     INTEGER NOT NULL REFERENCES grower_copies (id),
    label              TEXT    NOT NULL CHECK (label <> ''),
    ended_date         TEXT,
    ended_date_approx  INTEGER NOT NULL DEFAULT 0 CHECK (ended_date_approx IN (0, 1)),
    ended_note         TEXT,
    created_at         TEXT    NOT NULL,
    updated_at         TEXT,
    CHECK (ended_date IS NOT NULL OR ended_date_approx = 0),
    CHECK (ended_date IS NOT NULL OR ended_note IS NULL)
);

CREATE INDEX idx_grower_copy_clones_copy ON grower_copy_clones (grower_copy_id);
