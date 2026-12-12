-- 0042: The owner's species list, and "Received as" as an Admin list (D160,
-- items 12 and 21; docs/FILL_IN_WORDS.md sections 4 and 6).
--
-- The species list stays flat, with no subspecies rank (D160, item 12):
--   - "Purpurea Purpurea", "Purpurea Venosa", "Purpurea Montana",
--     "Purpurea Rosea" and "Rubra Jonesii" are added, each with the
--     option_items.system_key its colour waits under in site.css (0041).
--     A choice an Admin already added by hand under the same label (case
--     ignored) and with no key is given the key instead of a second row.
--   - "Alabamensis" is renamed "Rubra Alabamensis"; its key stays
--     'alabamensis'. A label an Admin has already changed is left alone.
--   - The species the site knows by key are put in the sheet's order, ten
--     apart. A species an Admin added (no key) keeps its place number.
--
-- "Received as" (grower_copies.received_as, copy_receipts.received_as) was a
-- fixed list in the code (Collections\CopyReceipt::RECEIVED_AS). It becomes
-- the system list 'received_as', kept under Admin > Lists. The columns go on
-- storing a choice's key (option_items.system_key: 'division'), so an Admin
-- can reword a label without touching a stored row; a choice an Admin adds
-- is given a key made from its label (Fields\OptionListService). The
-- choices: Division, Seedling, Seed, Unique Plant (new), Unsure.
-- "Tissue culture" is not carried over. No stored row used it on
-- 2026-12-10; should one now, the CHECK below fails and the migration stops
-- with nothing changed.

CREATE TEMP TABLE migration_0042_check (
    tissue_culture_rows INTEGER NOT NULL CHECK (tissue_culture_rows = 0)
);
INSERT INTO migration_0042_check (tissue_culture_rows)
SELECT (SELECT COUNT(*) FROM grower_copies WHERE received_as = 'tissue_culture')
     + (SELECT COUNT(*) FROM copy_receipts WHERE received_as = 'tissue_culture');
DROP TABLE migration_0042_check;

-- ---- Species ---------------------------------------------------------------

CREATE TEMP TABLE migration_0042_species (label TEXT NOT NULL, system_key TEXT NOT NULL, sort_order INTEGER NOT NULL);
INSERT INTO migration_0042_species (label, system_key, sort_order) VALUES
    ('Alata', 'alata', 10),
    ('Flava', 'flava', 20),
    ('Leucophylla', 'leucophylla', 30),
    ('Minor', 'minor', 40),
    ('Psittacina', 'psittacina', 50),
    ('Purpurea', 'purpurea', 60),
    ('Purpurea Purpurea', 'purpurea_purpurea', 70),
    ('Purpurea Venosa', 'purpurea_venosa', 80),
    ('Purpurea Montana', 'purpurea_montana', 90),
    ('Purpurea Rosea', 'purpurea_rosea', 100),
    ('Rubra', 'rubra', 110),
    ('Rubra Jonesii', 'rubra_jonesii', 120),
    ('Rubra Alabamensis', 'alabamensis', 130),
    ('Oreophila', 'oreophila', 140);

UPDATE option_items
SET label = 'Rubra Alabamensis', updated_at = strftime('%Y-%m-%d %H:%M:%S', 'now')
WHERE system_key = 'alabamensis' AND label = 'Alabamensis'
  AND list_id = (SELECT id FROM option_lists WHERE system_key = 'species');

-- A new form an Admin already typed in by hand takes its key.
UPDATE option_items
SET system_key = (SELECT s.system_key FROM migration_0042_species s WHERE s.label = option_items.label COLLATE NOCASE)
WHERE system_key IS NULL
  AND list_id = (SELECT id FROM option_lists WHERE system_key = 'species')
  AND label COLLATE NOCASE IN (SELECT label FROM migration_0042_species)
  AND NOT EXISTS (
      SELECT 1 FROM option_items o JOIN migration_0042_species s ON s.system_key = o.system_key
      WHERE o.list_id = option_items.list_id AND s.label = option_items.label COLLATE NOCASE
  );

INSERT INTO option_items (list_id, label, sort_order, system_key, created_at)
SELECT l.id, s.label, s.sort_order, s.system_key, strftime('%Y-%m-%d %H:%M:%S', 'now')
FROM option_lists l
JOIN migration_0042_species s
WHERE l.system_key = 'species'
  AND s.system_key IN ('purpurea_purpurea', 'purpurea_venosa', 'purpurea_montana', 'purpurea_rosea', 'rubra_jonesii')
  AND NOT EXISTS (SELECT 1 FROM option_items i WHERE i.list_id = l.id AND i.system_key = s.system_key);

UPDATE option_items
SET sort_order = (SELECT s.sort_order FROM migration_0042_species s WHERE s.system_key = option_items.system_key)
WHERE list_id = (SELECT id FROM option_lists WHERE system_key = 'species')
  AND system_key IN (SELECT system_key FROM migration_0042_species);

DROP TABLE migration_0042_species;

-- ---- Received as -----------------------------------------------------------

INSERT INTO option_lists (name, description, system_key, created_at)
VALUES (
    'Received as',
    'What arrived when a grower received a plant. Used by the site itself (the collection record and its later receipts).',
    'received_as',
    strftime('%Y-%m-%d %H:%M:%S', 'now')
);

INSERT INTO option_items (list_id, label, sort_order, system_key, created_at)
SELECT l.id, c.label, c.sort_order, c.system_key, strftime('%Y-%m-%d %H:%M:%S', 'now')
FROM option_lists l
JOIN (
    SELECT 'Division' AS label, 'division' AS system_key, 10 AS sort_order
    UNION ALL SELECT 'Seedling', 'seedling', 20
    UNION ALL SELECT 'Seed', 'seed', 30
    UNION ALL SELECT 'Unique Plant', 'unique_plant', 40
    UNION ALL SELECT 'Unsure', 'unsure', 50
) c
WHERE l.system_key = 'received_as';
