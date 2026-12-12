-- 0030: Self-pollinated Directional Crosses (table directional_crosses 0007, 0011, 0016).
--
-- A Directional Cross can be a self: the pod parent pollinated with its own
-- pollen (DECISIONS D98, D134). It is shown everywhere as "<pod parent> × Self".
--
--   is_self   1 for a self, else 0
--
-- A self has no pollen parent of its own. Its pollen columns repeat the pod
-- parent's (name, key and plant link), so every query that reads "the two
-- parents" keeps working, and it never has a reciprocal. The CHECK below
-- holds both, whatever the code does.
--
-- What makes two crosses "the same" changes with this:
--
--   an ordinary cross   the two parent keys, as before
--   a self              the pod parent's key and the plant record it is linked
--                       to. Two plant records that share a name each have
--                       their own self (D134); a self whose pod parent is not
--                       linked yet is one more, of "the plant of that name".
--
-- So a self of "A" and an "A × A" typed by hand (which is never turned into a
-- self, D98) can both be recorded. The UNIQUE rule of 0007 would refuse that,
-- and SQLite cannot drop a UNIQUE rule in place, so the table is made again
-- with the same rows and two unique indexes take the rule's place.
--
-- seed_crosses.directional_cross_id and reciprocal_id point at this table.
-- Foreign keys are checked when the migration is committed rather than at
-- each statement (the PRAGMA lasts until then): by that time every row is
-- back under the id it had.

PRAGMA defer_foreign_keys = ON;

CREATE TEMP TABLE directional_crosses_0030 AS SELECT * FROM directional_crosses;
-- The highest id ever given, so an id is never used twice (AUTOINCREMENT).
CREATE TEMP TABLE directional_crosses_seq_0030 AS
    SELECT name, seq FROM sqlite_sequence WHERE name = 'directional_crosses';

DROP TABLE directional_crosses;

CREATE TABLE directional_crosses (
    id                     INTEGER PRIMARY KEY AUTOINCREMENT,
    pod_parent             TEXT    NOT NULL,
    pollen_parent          TEXT    NOT NULL,
    pod_parent_key         TEXT    NOT NULL,
    pollen_parent_key      TEXT    NOT NULL,
    reciprocal_id          INTEGER REFERENCES directional_crosses (id),
    created_by             INTEGER NOT NULL REFERENCES users (id),
    created_at             TEXT    NOT NULL,
    updated_by             INTEGER REFERENCES users (id),
    updated_at             TEXT,
    reciprocal_by_hand     INTEGER NOT NULL DEFAULT 0 CHECK (reciprocal_by_hand IN (0, 1)),
    pod_parent_plant_id    INTEGER REFERENCES plants (id),
    pollen_parent_plant_id INTEGER REFERENCES plants (id),
    is_self                INTEGER NOT NULL DEFAULT 0 CHECK (is_self IN (0, 1)),
    -- A self: the pollen columns repeat the pod parent's, and there is no reciprocal.
    CHECK (is_self = 0 OR (
        pollen_parent = pod_parent
        AND pollen_parent_key = pod_parent_key
        AND pollen_parent_plant_id IS pod_parent_plant_id
        AND reciprocal_id IS NULL
    ))
);

INSERT INTO directional_crosses (
    id, pod_parent, pollen_parent, pod_parent_key, pollen_parent_key, reciprocal_id,
    created_by, created_at, updated_by, updated_at, reciprocal_by_hand,
    pod_parent_plant_id, pollen_parent_plant_id, is_self
)
SELECT
    id, pod_parent, pollen_parent, pod_parent_key, pollen_parent_key, reciprocal_id,
    created_by, created_at, updated_by, updated_at, reciprocal_by_hand,
    pod_parent_plant_id, pollen_parent_plant_id, 0
FROM directional_crosses_0030
ORDER BY id;

DELETE FROM sqlite_sequence WHERE name = 'directional_crosses';
INSERT INTO sqlite_sequence (name, seq) SELECT name, seq FROM directional_crosses_seq_0030;

DROP TABLE directional_crosses_0030;
DROP TABLE directional_crosses_seq_0030;

-- The indexes the old table had (0007, 0016).
CREATE INDEX idx_directional_crosses_reciprocal   ON directional_crosses (reciprocal_id);
CREATE INDEX idx_directional_crosses_pod_plant    ON directional_crosses (pod_parent_plant_id);
CREATE INDEX idx_directional_crosses_pollen_plant ON directional_crosses (pollen_parent_plant_id);

-- An ordinary cross is recorded once per pair of parents, in that direction.
CREATE UNIQUE INDEX idx_directional_crosses_unique_cross
    ON directional_crosses (pod_parent_key, pollen_parent_key) WHERE is_self = 0;

-- A self is recorded once per pod parent: per plant record when it is linked,
-- and once more for the name with no record linked (0 stands for "not linked").
CREATE UNIQUE INDEX idx_directional_crosses_unique_self
    ON directional_crosses (pod_parent_key, COALESCE(pod_parent_plant_id, 0)) WHERE is_self = 1;
