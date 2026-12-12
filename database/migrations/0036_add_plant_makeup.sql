-- 0036: A plant's makeup: its hybrid class and its share of each species (D159, answer c).
--
-- Three changes, all optional for every plant:
--
--   option_lists.system_key   marks a list the site's own code reads. Such a
--                             list cannot be deleted or retired, and its
--                             choices are retired, never deleted
--                             (Fields\OptionListService). NULL for the lists
--                             an Admin makes for custom fields.
--
--   plants.hybrid_class       chosen by the grower, not worked out from the
--                             shares: pure_species, simple_hybrid or
--                             complex_hybrid (Plants\HybridClass). NULL: not
--                             recorded.
--
--   plant_species_shares      one row for each species of a plant, with its
--                             share in percent (above 0, up to 100; decimals
--                             allowed). A plant's rows may total less than
--                             100 (the rest is "Unknown"), never more: that
--                             rule and "a pure species has one species" are
--                             kept by Plants\PlantMakeupService.
--
-- The species are the choices of one system list, "Sarracenia species", made
-- here with the nine species the owner approved. An Admin adds to it, renames,
-- reorders and retires under Admin > Dropdown lists. Its name can be changed;
-- the code finds it by its key, 'species'.
--
-- No existing row changes: the two new plant values start empty.

ALTER TABLE option_lists ADD COLUMN system_key TEXT;

CREATE UNIQUE INDEX idx_option_lists_system_key ON option_lists (system_key) WHERE system_key IS NOT NULL;

INSERT INTO option_lists (name, description, system_key, created_at)
VALUES (
    'Sarracenia species',
    'The species a plant''s makeup is recorded in. Used by the site itself (the Makeup card of a plant).',
    'species',
    strftime('%Y-%m-%d %H:%M:%S', 'now')
);

INSERT INTO option_items (list_id, label, sort_order, created_at)
SELECT l.id, s.label, s.sort_order, strftime('%Y-%m-%d %H:%M:%S', 'now')
FROM option_lists l
JOIN (
    SELECT 'Alata' AS label, 10 AS sort_order
    UNION ALL SELECT 'Flava', 20
    UNION ALL SELECT 'Leucophylla', 30
    UNION ALL SELECT 'Minor', 40
    UNION ALL SELECT 'Psittacina', 50
    UNION ALL SELECT 'Purpurea', 60
    UNION ALL SELECT 'Rubra', 70
    UNION ALL SELECT 'Alabamensis', 80
    UNION ALL SELECT 'Oreophila', 90
) s
WHERE l.system_key = 'species';

ALTER TABLE plants
    ADD COLUMN hybrid_class TEXT CHECK (hybrid_class IN ('pure_species', 'simple_hybrid', 'complex_hybrid'));

CREATE TABLE plant_species_shares (
    plant_id        INTEGER NOT NULL REFERENCES plants (id),
    species_item_id INTEGER NOT NULL REFERENCES option_items (id),
    percent         REAL    NOT NULL CHECK (percent > 0 AND percent <= 100),
    PRIMARY KEY (plant_id, species_item_id)
);

CREATE INDEX idx_plant_species_shares_species ON plant_species_shares (species_item_id);
