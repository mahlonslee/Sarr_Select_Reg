-- 0065: Cultivar records (D246 to D248; the accepted design "Cultivar records").
--
-- Until now a cultivar name existed only as part of one plant's record. Now
-- each cultivar name has a record of its own, which can exist before anyone
-- here holds the plant. A plant points at one cultivar at most, and says how:
--
--   confirmed   this plant IS the cultivar. One plant for each cultivar,
--               because a cultivar here is one clone (D38).
--   labelled    this plant was received under the cultivar's name, or was its
--               confirmed plant once and was moved below Cultivar.
--
--   cultivars
--     name, name_key           the clone name without quotation marks, and its compared
--                              form (Plants\PlantName::key()): one cultivar for each name
--     icps_registered          1 when the ICPS has registered it (D100 to D103)
--     icps_name, icps_name_key the name it is registered under, which may differ (D105)
--     icps_note                where that registration is published
--     originator               who raised or named it
--     published_in             where the name was published
--     published_date           when: YYYY, YYYY-MM or YYYY-MM-DD (Core\PartialDate)
--     note                     anything else worth knowing
--     created_by, created_at   who made the record and when, UTC; updated_* the last change
--   plants.cultivar_id         the cultivar, or NULL
--   plants.cultivar_link       'confirmed' or 'labelled'; NULL without a cultivar
--
-- The ICPS facts move from the plant to its cultivar, so they are kept in one
-- place, and the four plants.icps_* columns of 0029 go. stage_requests.icps_*
-- stay: they are what was suggested at the time.
--
-- BEFORE running this on real data: make a backup, then run
--     php tools\check-cultivar-move.php
-- It lists every plant this file would stop at. If any is left, the check
-- below fails and nothing at all is changed.

-- ---- Before: what must hold --------------------------------------------------

-- The plants that get a cultivar: at Cultivar or above, not merged away. A
-- removed one keeps its link, so it can be restored (D126).
CREATE TEMP TABLE move_0065 AS
SELECT p.id, p.clone_name, lower(p.clone_name) AS name_key, p.deleted_at IS NOT NULL AS is_removed,
       p.icps_registered, p.icps_name, p.icps_name_key, p.icps_note,
       -- SQLite's lower() knows the letters A to Z only, and PlantName::key() also turns a
       -- lone x into × and tidies brackets. A name where the two could differ is not guessed at.
       -- ’, × and – have no capitals, so they are safe.
       replace(replace(replace(p.clone_name, '’', ''), '×', ''), '–', '') GLOB '*[^ -~]*'
           OR p.clone_name GLOB '*["]*' OR p.clone_name GLOB '''*' OR p.clone_name GLOB '*'''
           OR p.clone_name GLOB '* [xX] *' OR p.clone_name GLOB '*( *' OR p.clone_name GLOB '* )*'
           OR p.clone_name GLOB '*  *' OR p.clone_name <> trim(p.clone_name) AS is_unclear
  FROM plants p
 WHERE p.stage IN ('cultivar', 'registered_cultivar') AND p.merged_into_id IS NULL;

CREATE TEMP TABLE check_0065_before (
    plants_without_clone_name  INTEGER NOT NULL CHECK (plants_without_clone_name = 0),
    plants_with_unclear_name   INTEGER NOT NULL CHECK (plants_with_unclear_name = 0),
    clone_names_used_twice     INTEGER NOT NULL CHECK (clone_names_used_twice = 0)
);
INSERT INTO check_0065_before
SELECT (SELECT COUNT(*) FROM move_0065 WHERE NOT is_removed AND COALESCE(clone_name, '') = ''),
       (SELECT COUNT(*) FROM move_0065 WHERE NOT is_removed AND is_unclear),
       (SELECT COUNT(*) FROM (SELECT 1 FROM move_0065 WHERE NOT is_removed AND clone_name <> ''
                               GROUP BY name_key HAVING COUNT(*) > 1));

-- A removed record cannot be edited, so one that could not be moved does not stop the move:
-- it stays without a cultivar, and gets one if it is ever restored.
DELETE FROM move_0065 WHERE is_removed AND (COALESCE(clone_name, '') = '' OR is_unclear);

-- ---- The table and the link --------------------------------------------------

CREATE TABLE cultivars (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    name            TEXT    NOT NULL,
    name_key        TEXT    NOT NULL UNIQUE,
    icps_registered INTEGER NOT NULL DEFAULT 0 CHECK (icps_registered IN (0, 1)),
    icps_name       TEXT,
    icps_name_key   TEXT,
    icps_note       TEXT,
    originator      TEXT,
    published_in    TEXT,
    published_date  TEXT,
    note            TEXT,
    created_by      INTEGER NOT NULL REFERENCES users (id),
    created_at      TEXT    NOT NULL,
    updated_by      INTEGER REFERENCES users (id),
    updated_at      TEXT,
    CHECK (icps_registered = 0 OR icps_name IS NOT NULL),
    CHECK ((icps_name IS NULL) = (icps_name_key IS NULL))
);

ALTER TABLE plants ADD COLUMN cultivar_id INTEGER REFERENCES cultivars (id);
ALTER TABLE plants ADD COLUMN cultivar_link TEXT
    CHECK ((cultivar_id IS NULL) = (cultivar_link IS NULL)
           AND (cultivar_link IS NULL OR cultivar_link IN ('labelled', 'confirmed')));

-- ---- The move ----------------------------------------------------------------

-- One cultivar for each clone name. A plant that is not removed goes before a
-- removed one of the same name. Made by whoever first put the plant at
-- Cultivar or above, at that time, as the stage history says.
INSERT INTO cultivars (name, name_key, icps_registered, icps_name, icps_name_key, icps_note, created_by, created_at)
SELECT m.clone_name, m.name_key, m.icps_registered, m.icps_name, m.icps_name_key, m.icps_note,
       COALESCE((SELECT h.changed_by FROM plant_stage_history h WHERE h.plant_id = p.id
                  AND h.to_stage IN ('cultivar', 'registered_cultivar') ORDER BY h.id LIMIT 1), p.created_by),
       COALESCE((SELECT h.changed_at FROM plant_stage_history h WHERE h.plant_id = p.id
                  AND h.to_stage IN ('cultivar', 'registered_cultivar') ORDER BY h.id LIMIT 1), p.created_at)
  FROM move_0065 m
  JOIN plants p ON p.id = m.id
 WHERE NOT EXISTS (SELECT 1 FROM move_0065 earlier
                    WHERE earlier.name_key = m.name_key
                      AND (earlier.is_removed < m.is_removed OR (earlier.is_removed = m.is_removed AND earlier.id < m.id)))
 ORDER BY m.is_removed, m.id;

UPDATE plants
   SET cultivar_id = (SELECT c.id FROM cultivars c JOIN move_0065 m ON m.name_key = c.name_key WHERE m.id = plants.id),
       cultivar_link = 'confirmed'
 WHERE id IN (SELECT id FROM move_0065);

-- icps_registered first: its CHECK reads icps_name.
ALTER TABLE plants DROP COLUMN icps_registered;
ALTER TABLE plants DROP COLUMN icps_name;
ALTER TABLE plants DROP COLUMN icps_name_key;
ALTER TABLE plants DROP COLUMN icps_note;

-- ---- The guards --------------------------------------------------------------

CREATE UNIQUE INDEX idx_plants_one_confirmed
    ON plants (cultivar_id) WHERE cultivar_link = 'confirmed' AND deleted_at IS NULL;
CREATE INDEX idx_plants_cultivar ON plants (cultivar_id) WHERE cultivar_id IS NOT NULL;

-- The confirmed plant of an ICPS cultivar is a Registered Cultivar and stays
-- one (D102, D115), as the CHECK of 0029 held it. It takes three triggers,
-- because the two facts are now in two tables.
CREATE TRIGGER plants_icps_stage_guard_insert
BEFORE INSERT ON plants
WHEN NEW.cultivar_link = 'confirmed' AND NEW.deleted_at IS NULL AND NEW.stage <> 'registered_cultivar'
     AND EXISTS (SELECT 1 FROM cultivars WHERE id = NEW.cultivar_id AND icps_registered = 1)
BEGIN
    SELECT RAISE(ABORT, 'plants.stage: the plant of an ICPS cultivar is a registered cultivar');
END;

CREATE TRIGGER plants_icps_stage_guard_update
BEFORE UPDATE OF stage, cultivar_id, cultivar_link, deleted_at ON plants
WHEN NEW.cultivar_link = 'confirmed' AND NEW.deleted_at IS NULL AND NEW.stage <> 'registered_cultivar'
     AND EXISTS (SELECT 1 FROM cultivars WHERE id = NEW.cultivar_id AND icps_registered = 1)
BEGIN
    SELECT RAISE(ABORT, 'plants.stage: the plant of an ICPS cultivar is a registered cultivar');
END;

CREATE TRIGGER cultivars_icps_stage_guard
BEFORE UPDATE OF icps_registered ON cultivars
WHEN NEW.icps_registered = 1
     AND EXISTS (SELECT 1 FROM plants WHERE cultivar_id = NEW.id AND cultivar_link = 'confirmed'
                  AND deleted_at IS NULL AND stage <> 'registered_cultivar')
BEGIN
    SELECT RAISE(ABORT, 'cultivars.icps_registered: its plant is not a registered cultivar');
END;

-- ---- After: the self-check ---------------------------------------------------

CREATE TEMP TABLE check_0065_after (
    cultivars_without_a_link  INTEGER NOT NULL CHECK (cultivars_without_a_link = 0),
    links_below_cultivar      INTEGER NOT NULL CHECK (links_below_cultivar = 0),
    icps_details_changed      INTEGER NOT NULL CHECK (icps_details_changed = 0)
);
INSERT INTO check_0065_after
SELECT (SELECT COUNT(*) FROM plants WHERE stage IN ('cultivar', 'registered_cultivar')
          AND deleted_at IS NULL AND cultivar_link IS NOT 'confirmed'),
       (SELECT COUNT(*) FROM plants WHERE stage NOT IN ('cultivar', 'registered_cultivar') AND cultivar_id IS NOT NULL),
       (SELECT COUNT(*) FROM move_0065 m JOIN plants p ON p.id = m.id JOIN cultivars c ON c.id = p.cultivar_id
         WHERE NOT m.is_removed
           AND (c.icps_registered IS NOT m.icps_registered OR c.icps_name IS NOT m.icps_name
                OR c.icps_name_key IS NOT m.icps_name_key OR c.icps_note IS NOT m.icps_note));

DROP TABLE check_0065_after;
DROP TABLE check_0065_before;
DROP TABLE move_0065;
