-- 0041: A fixed key for a choice the site itself depends on (D160, item 13).
--
-- Each species keeps one colour in the makeup bar, whatever its place in the
-- list and whatever an Admin renames it to. The colour cannot follow the
-- label (Admins rename choices: "Alabamensis" becomes "Rubra Alabamensis")
-- nor the row id (it differs from one database to another), so a choice the
-- site knows by name gets a key here, as option_lists has since 0036.
--
--   system_key   a short fixed word ('flava', 'purpurea_venosa'), NULL for a
--                choice an Admin adds. Unique within its list. The colours
--                are keyed by it in site.css (--species-<key>); a species
--                with no key, or a key with no colour, takes a plain one.
--
-- The nine species of 0036 get their keys from their labels as 0036 wrote
-- them. A species an Admin has already renamed is not matched: it keeps no
-- key and takes the plain colour. The species still to come (Purpurea
-- Purpurea, Venosa, Montana and Rosea, Rubra Jonesii) are added with their
-- keys by the migration that adds them. Nothing else changes.

ALTER TABLE option_items ADD COLUMN system_key TEXT;

CREATE UNIQUE INDEX idx_option_items_system_key ON option_items (list_id, system_key) WHERE system_key IS NOT NULL;

UPDATE option_items
SET system_key = lower(label)
WHERE label IN ('Alata', 'Flava', 'Leucophylla', 'Minor', 'Psittacina', 'Purpurea', 'Rubra', 'Alabamensis', 'Oreophila')
  AND list_id = (SELECT id FROM option_lists WHERE system_key = 'species');
