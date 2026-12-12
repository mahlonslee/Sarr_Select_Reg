-- 0009: Growouts, one grower's stratification and germination of one Seed Cross.
--
-- Many growouts belong to one Seed Cross. Each sowing is its own row, even when
-- the same grower sows the same Seed Cross again in another year. Public ID
-- GO-000001 is made from id (see Core\RecordCode), so it is not stored.
--
--   grower_user_id   the site member who grew the seed, or NULL when
--   grower_name      the grower is typed as a name instead (someone without an
--                    account, a nursery...). Exactly one of the two is set.
--   sown_date        when the seed was sown: 'YYYY', 'YYYY-MM' or 'YYYY-MM-DD'
--   *_approx         1 = approximate ("c. 2025")
--   seeds_sown       seeds put into stratification or sown, if counted
--   germinated       seedlings that came up, if counted
--
-- growout_losses are dated entries (seedlings lost on a date, with an optional
-- note), not one running total, so the history is kept. They are only added,
-- never edited or deleted.

CREATE TABLE growouts (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    seed_cross_id     INTEGER NOT NULL REFERENCES seed_crosses (id),
    grower_user_id    INTEGER REFERENCES users (id),
    grower_name       TEXT,
    sown_date         TEXT    NOT NULL,
    sown_date_approx  INTEGER NOT NULL DEFAULT 0 CHECK (sown_date_approx IN (0, 1)),
    seeds_sown        INTEGER CHECK (seeds_sown IS NULL OR seeds_sown >= 0),
    germinated        INTEGER CHECK (germinated IS NULL OR germinated >= 0),
    created_by        INTEGER NOT NULL REFERENCES users (id),
    created_at        TEXT    NOT NULL,
    updated_by        INTEGER REFERENCES users (id),
    updated_at        TEXT,
    CHECK ((grower_user_id IS NULL) <> (grower_name IS NULL))
);

CREATE INDEX idx_growouts_seed_cross ON growouts (seed_cross_id);

CREATE TABLE growout_losses (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    growout_id        INTEGER NOT NULL REFERENCES growouts (id),
    loss_date         TEXT    NOT NULL,
    loss_date_approx  INTEGER NOT NULL DEFAULT 0 CHECK (loss_date_approx IN (0, 1)),
    lost              INTEGER NOT NULL CHECK (lost > 0),
    note              TEXT,
    created_by        INTEGER NOT NULL REFERENCES users (id),
    created_at        TEXT    NOT NULL
);

CREATE INDEX idx_growout_losses_growout ON growout_losses (growout_id);
