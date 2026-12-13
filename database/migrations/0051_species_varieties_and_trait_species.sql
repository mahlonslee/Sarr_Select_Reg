-- 0051: Species, varieties and the traits of each species (D192, batch K1;
-- WALKTHROUGH_FIX_PLAN.md section 10.6). The owner, 2026-12-12: "treat them as
-- var rather than subspecies".
--
-- What changes:
--
--   The species list ('species')     brought down to the eight species. The six
--                                    forms that stood beside them ("Purpurea
--                                    Purpurea", "Purpurea Venosa", "Purpurea
--                                    Montana", "Purpurea Rosea", "Rubra
--                                    Jonesii", "Rubra Alabamensis") are
--                                    RETIRED, never deleted: the change log and
--                                    old addresses still name them.
--
--   option_lists 'varieties'         a new system list, "Sarracenia
--                                    varieties", that depends on the species
--                                    list: each of its 25 choices belongs to
--                                    one species (option_items.parent_item_id,
--                                    which exists since 0005), in the owner's
--                                    words and order. Each has a fixed key
--                                    (option_items.system_key, 'purpurea_venosa')
--                                    so its colour and short name survive a
--                                    rename.
--
--   plant_species_shares             one row per species AND variety: the new
--                                    column variety_item_id (NULL: no variety
--                                    recorded). So a hybrid can be "Purpurea
--                                    var. Venosa 25%, Purpurea var. Montana
--                                    25%, Flava 50%". SQLite cannot change a
--                                    primary key in place, so the table is made
--                                    again; nothing refers to it. The one-row-
--                                    per-plant-species-variety rule is a unique
--                                    index, with NULL read as 0.
--                                    Every share of a retired form moves to its
--                                    species with the matching variety:
--                                    "Purpurea Venosa" 50% becomes Purpurea 50%,
--                                    var. Venosa. Every other share is copied
--                                    as it is, with no variety.
--
--   option_items.description         a sentence about a choice, shown where the
--                                    choice is explained (the Traits card of a
--                                    plant). NULL for most choices.
--
--   Trait keys                       the four traits of 0037 get fixed keys
--                                    (option_items.system_key), found by their
--                                    labels as 0037 wrote them (capitals not
--                                    mattering). A trait an Admin has already
--                                    renamed is not matched and keeps no key.
--
--   "Dwarf"                          relabelled "WDwarf (Waccamaw Dwarf)", with
--                                    a description in the owner's words. The
--                                    rows on plants keep pointing at it.
--
--   trait_species                    which species a trait occurs in, from the
--                                    owner's lists. A trait with no row here
--                                    applies to every species (so a trait an
--                                    Admin adds works at once). The plant form
--                                    offers a plant the traits of the species
--                                    in its makeup; a trait already recorded on
--                                    a plant is always kept and shown.
--
-- What does not change: no plant's name, class or traits; no share's percent;
-- no plant's total.
--
-- The migration checks itself. It stops, with nothing changed (Core\Migrator
-- runs each file in one transaction), when:
--   - one of the eight species keys is missing from the species list, or a
--     list with the key 'varieties' already exists;
--   - after the move, the number of share rows, or any plant's total percent,
--     differs from before;
--   - any share is still on a retired form, or has a variety of another species.
-- Each check is a temporary table with a CHECK that the wrong answer fails.

-- ---- Before: what must hold, and what must not change ----------------------

CREATE TEMP TABLE migration_0051_ready (
    species_found  INTEGER NOT NULL CHECK (species_found = 8),
    variety_lists  INTEGER NOT NULL CHECK (variety_lists = 0)
);
INSERT INTO migration_0051_ready (species_found, variety_lists)
SELECT
    (SELECT COUNT(*) FROM option_items i JOIN option_lists l ON l.id = i.list_id
     WHERE l.system_key = 'species'
       AND i.system_key IN ('alata', 'flava', 'leucophylla', 'minor', 'psittacina', 'purpurea', 'rubra', 'oreophila')),
    (SELECT COUNT(*) FROM option_lists WHERE system_key = 'varieties');
DROP TABLE migration_0051_ready;

CREATE TEMP TABLE migration_0051_before AS
SELECT plant_id, COUNT(*) AS share_rows, ROUND(SUM(percent), 2) AS total
FROM plant_species_shares
GROUP BY plant_id;

-- ---- The varieties ---------------------------------------------------------

-- Each variety, under the key of its species. The owner's words and order
-- (WALKTHROUGH_FIX_PLAN.md section 10.4). The last six are the retired forms'
-- new places: old_key is the key the form had in the species list.
CREATE TEMP TABLE migration_0051_varieties (
    species_key TEXT    NOT NULL,
    label       TEXT    NOT NULL,
    system_key  TEXT    NOT NULL,
    sort_order  INTEGER NOT NULL,
    old_key     TEXT
);
INSERT INTO migration_0051_varieties (species_key, label, system_key, sort_order, old_key) VALUES
    ('alata', 'Alata', 'alata_alata', 10, NULL),
    ('alata', 'Atrorubra', 'alata_atrorubra', 20, NULL),
    ('alata', 'Cuprea', 'alata_cuprea', 30, NULL),
    ('alata', 'Nigropurpurea', 'alata_nigropurpurea', 40, NULL),
    ('alata', 'Ornata', 'alata_ornata', 50, NULL),
    ('alata', 'Rubrioperculata', 'alata_rubrioperculata', 60, NULL),
    ('flava', 'Flava', 'flava_flava', 70, NULL),
    ('flava', 'Atropurpurea', 'flava_atropurpurea', 80, NULL),
    ('flava', 'Cuprea', 'flava_cuprea', 90, NULL),
    ('flava', 'Maxima', 'flava_maxima', 100, NULL),
    ('flava', 'Ornata', 'flava_ornata', 110, NULL),
    ('flava', 'Rubricorpora', 'flava_rubricorpora', 120, NULL),
    ('flava', 'Rugelii', 'flava_rugelii', 130, NULL),
    ('purpurea', 'Rosea', 'purpurea_rosea', 140, 'purpurea_rosea'),
    ('purpurea', 'Montana', 'purpurea_montana', 150, 'purpurea_montana'),
    ('purpurea', 'Venosa', 'purpurea_venosa', 160, 'purpurea_venosa'),
    ('purpurea', 'Purpurea', 'purpurea_purpurea', 170, 'purpurea_purpurea'),
    ('minor', 'Minor', 'minor_minor', 180, NULL),
    ('minor', 'Okefenokeensis', 'minor_okefenokeensis', 190, NULL),
    ('rubra', 'Alabamensis', 'rubra_alabamensis', 200, 'alabamensis'),
    ('rubra', 'Rubra', 'rubra_rubra', 210, NULL),
    ('rubra', 'Jonesii', 'rubra_jonesii', 220, 'rubra_jonesii'),
    ('rubra', 'Wherryi', 'rubra_wherryi', 230, NULL),
    ('rubra', 'Viatorum', 'rubra_viatorum', 240, NULL),
    ('rubra', 'Gulfensis', 'rubra_gulfensis', 250, NULL);

INSERT INTO option_lists (name, description, parent_list_id, system_key, created_at)
SELECT
    'Sarracenia varieties',
    'The varieties of each species, recorded on each species share of a plant''s makeup. Used by the site itself (the Makeup group of a plant''s form).',
    l.id,
    'varieties',
    strftime('%Y-%m-%d %H:%M:%S', 'now')
FROM option_lists l
WHERE l.system_key = 'species';

INSERT INTO option_items (list_id, label, parent_item_id, sort_order, system_key, created_at)
SELECT vl.id, v.label, s.id, v.sort_order, v.system_key, strftime('%Y-%m-%d %H:%M:%S', 'now')
FROM migration_0051_varieties v
JOIN option_lists vl ON vl.system_key = 'varieties'
JOIN option_lists sl ON sl.system_key = 'species'
JOIN option_items s ON s.list_id = sl.id AND s.system_key = v.species_key;

-- ---- The shares, with their variety -----------------------------------------

-- Old species item id => (its species' item id, its variety's item id), for
-- the six forms only.
CREATE TEMP TABLE migration_0051_moves AS
SELECT old.id AS old_species_id, species.id AS species_id, variety.id AS variety_id
FROM migration_0051_varieties v
JOIN option_lists sl ON sl.system_key = 'species'
JOIN option_lists vl ON vl.system_key = 'varieties'
JOIN option_items old ON old.list_id = sl.id AND old.system_key = v.old_key
JOIN option_items species ON species.list_id = sl.id AND species.system_key = v.species_key
JOIN option_items variety ON variety.list_id = vl.id AND variety.system_key = v.system_key
WHERE v.old_key IS NOT NULL;

CREATE TABLE plant_species_shares_new (
    plant_id        INTEGER NOT NULL REFERENCES plants (id),
    species_item_id INTEGER NOT NULL REFERENCES option_items (id),
    variety_item_id INTEGER REFERENCES option_items (id),
    percent         REAL    NOT NULL CHECK (percent > 0 AND percent <= 100)
);

INSERT INTO plant_species_shares_new (plant_id, species_item_id, variety_item_id, percent)
SELECT s.plant_id, COALESCE(m.species_id, s.species_item_id), m.variety_id, s.percent
FROM plant_species_shares s
LEFT JOIN migration_0051_moves m ON m.old_species_id = s.species_item_id;

DROP TABLE plant_species_shares;
ALTER TABLE plant_species_shares_new RENAME TO plant_species_shares;

-- One share per plant, species and variety ("no variety" counts as one).
CREATE UNIQUE INDEX idx_plant_species_shares_one
    ON plant_species_shares (plant_id, species_item_id, IFNULL(variety_item_id, 0));
CREATE INDEX idx_plant_species_shares_species ON plant_species_shares (species_item_id);
CREATE INDEX idx_plant_species_shares_variety ON plant_species_shares (variety_item_id);

-- The six forms are retired: kept, no longer offered.
UPDATE option_items
SET is_active = 0, updated_at = strftime('%Y-%m-%d %H:%M:%S', 'now')
WHERE id IN (SELECT old_species_id FROM migration_0051_moves)
   OR (list_id = (SELECT id FROM option_lists WHERE system_key = 'species')
       AND system_key IN (SELECT old_key FROM migration_0051_varieties WHERE old_key IS NOT NULL));

-- ---- Traits -----------------------------------------------------------------

ALTER TABLE option_items ADD COLUMN description TEXT;

CREATE TEMP TABLE migration_0051_traits (label TEXT NOT NULL, system_key TEXT NOT NULL);
INSERT INTO migration_0051_traits (label, system_key) VALUES
    ('Anthocyanin-free', 'anthocyanin_free'),
    ('Lidless', 'lidless'),
    ('Veinless', 'veinless'),
    ('Dwarf', 'waccamaw_dwarf');

UPDATE option_items
SET system_key = (SELECT t.system_key FROM migration_0051_traits t WHERE t.label = option_items.label COLLATE NOCASE)
WHERE system_key IS NULL
  AND list_id = (SELECT id FROM option_lists WHERE system_key = 'traits')
  AND label COLLATE NOCASE IN (SELECT label FROM migration_0051_traits);

UPDATE option_items
SET label = 'WDwarf (Waccamaw Dwarf)',
    description = 'The only proven dwarf in Sarracenia so far. It comes from Flava Atropurpurea Waccamaw, which is heterozygous for it.',
    updated_at = strftime('%Y-%m-%d %H:%M:%S', 'now')
WHERE system_key = 'waccamaw_dwarf' AND label = 'Dwarf' COLLATE NOCASE
  AND list_id = (SELECT id FROM option_lists WHERE system_key = 'traits');

CREATE TABLE trait_species (
    trait_item_id   INTEGER NOT NULL REFERENCES option_items (id),
    species_item_id INTEGER NOT NULL REFERENCES option_items (id),
    PRIMARY KEY (trait_item_id, species_item_id)
);

CREATE INDEX idx_trait_species_species ON trait_species (species_item_id);

-- From the owner's lists (WALKTHROUGH_FIX_PLAN.md section 10.6). Oreophila has none yet.
INSERT INTO trait_species (trait_item_id, species_item_id)
SELECT t.id, s.id
FROM (
    SELECT 'anthocyanin_free' AS trait_key, 'alata' AS species_key
    UNION ALL SELECT 'anthocyanin_free', 'flava'
    UNION ALL SELECT 'anthocyanin_free', 'purpurea'
    UNION ALL SELECT 'anthocyanin_free', 'minor'
    UNION ALL SELECT 'anthocyanin_free', 'rubra'
    UNION ALL SELECT 'anthocyanin_free', 'leucophylla'
    UNION ALL SELECT 'anthocyanin_free', 'psittacina'
    UNION ALL SELECT 'veinless', 'alata'
    UNION ALL SELECT 'veinless', 'flava'
    UNION ALL SELECT 'veinless', 'purpurea'
    UNION ALL SELECT 'veinless', 'leucophylla'
    UNION ALL SELECT 'lidless', 'flava'
    UNION ALL SELECT 'lidless', 'leucophylla'
    UNION ALL SELECT 'waccamaw_dwarf', 'flava'
) p
JOIN option_lists tl ON tl.system_key = 'traits'
JOIN option_items t ON t.list_id = tl.id AND t.system_key = p.trait_key
JOIN option_lists sl ON sl.system_key = 'species'
JOIN option_items s ON s.list_id = sl.id AND s.system_key = p.species_key;

-- ---- After: the self-check --------------------------------------------------

CREATE TEMP TABLE migration_0051_after AS
SELECT plant_id, COUNT(*) AS share_rows, ROUND(SUM(percent), 2) AS total
FROM plant_species_shares
GROUP BY plant_id;

CREATE TEMP TABLE migration_0051_check (
    share_rows_changed  INTEGER NOT NULL CHECK (share_rows_changed = 0),
    totals_changed      INTEGER NOT NULL CHECK (totals_changed = 0),
    on_retired_forms    INTEGER NOT NULL CHECK (on_retired_forms = 0),
    variety_mismatches  INTEGER NOT NULL CHECK (variety_mismatches = 0),
    varieties_made      INTEGER NOT NULL CHECK (varieties_made = 25)
);
INSERT INTO migration_0051_check
SELECT
    (SELECT COUNT(*) FROM plant_species_shares)
        - (SELECT IFNULL(SUM(share_rows), 0) FROM migration_0051_before),
    (SELECT COUNT(*) FROM migration_0051_before b
     LEFT JOIN migration_0051_after a ON a.plant_id = b.plant_id
     WHERE a.total IS NOT b.total)
        + (SELECT COUNT(*) FROM migration_0051_after a
           WHERE a.plant_id NOT IN (SELECT plant_id FROM migration_0051_before)),
    (SELECT COUNT(*) FROM plant_species_shares
     WHERE species_item_id IN (SELECT old_species_id FROM migration_0051_moves)),
    (SELECT COUNT(*) FROM plant_species_shares s
     JOIN option_items v ON v.id = s.variety_item_id
     WHERE v.parent_item_id IS NOT s.species_item_id
        OR v.list_id <> (SELECT id FROM option_lists WHERE system_key = 'varieties')),
    (SELECT COUNT(*) FROM option_items
     WHERE list_id = (SELECT id FROM option_lists WHERE system_key = 'varieties'));

DROP TABLE migration_0051_check;
DROP TABLE migration_0051_after;
DROP TABLE migration_0051_before;
DROP TABLE migration_0051_moves;
DROP TABLE migration_0051_traits;
DROP TABLE migration_0051_varieties;
