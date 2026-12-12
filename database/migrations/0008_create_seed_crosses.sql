-- 0008: Seed Crosses, one person's specific cross event.
--
-- Each row belongs to one Directional Cross. The same person making the same
-- cross again in another year is a new row. Public ID SC-000001 is made from
-- id (see Core\RecordCode), so it is not stored.
--
--   made_by_user_id   the site member who made the cross, or NULL when
--   made_by_name      the maker is typed as a name instead (someone without
--                     an account, a nursery...). Exactly one of the two is set.
--   cross_date        when pollen was applied: 'YYYY', 'YYYY-MM' or 'YYYY-MM-DD'
--   harvest_date      when the seed was collected (optional), same format
--   *_approx          1 = approximate ("c. 2024")
--   seed_count        seeds harvested, if counted

CREATE TABLE seed_crosses (
    id                   INTEGER PRIMARY KEY AUTOINCREMENT,
    directional_cross_id INTEGER NOT NULL REFERENCES directional_crosses (id),
    made_by_user_id      INTEGER REFERENCES users (id),
    made_by_name         TEXT,
    cross_date           TEXT    NOT NULL,
    cross_date_approx    INTEGER NOT NULL DEFAULT 0 CHECK (cross_date_approx IN (0, 1)),
    harvest_date         TEXT,
    harvest_date_approx  INTEGER NOT NULL DEFAULT 0 CHECK (harvest_date_approx IN (0, 1)),
    seed_count           INTEGER CHECK (seed_count IS NULL OR seed_count >= 0),
    created_by           INTEGER NOT NULL REFERENCES users (id),
    created_at           TEXT    NOT NULL,
    updated_by           INTEGER REFERENCES users (id),
    updated_at           TEXT,
    CHECK ((made_by_user_id IS NULL) <> (made_by_name IS NULL))
);

CREATE INDEX idx_seed_crosses_directional ON seed_crosses (directional_cross_id);
