-- 0038: A plant's name in parts (D159, answer a, option B).
--
-- Four optional parts, each kept as typed (spaces tidied):
--
--   species_or_hybrid   "flava", "× moorei"
--   variety             "var. atropurpurea"
--   clone_name          "Kimber Red Ruffles" (kept without quotation marks)
--   breeder_code        "MK F195"; never part of the name
--
--   breeder_code_key    the breeder code in compared form (Crosses\ParentName::key),
--                       so the search on /plants finds it like a name.
--
--   name_from_parts     1 when plants.name was put together from the parts
--                       (Plants\PlantName), 0 when it was typed or there is
--                       none. The edit form reads it: a made name leaves the
--                       "Full name" box empty, a typed one fills it.
--
-- plants.name and plants.name_key stay what every page, list and search
-- reads: the full name is stored there each time the record is saved.
--
-- No existing row changes: every plant on record keeps its name, as a typed
-- name (name_from_parts = 0), with the parts empty.

ALTER TABLE plants ADD COLUMN species_or_hybrid TEXT;
ALTER TABLE plants ADD COLUMN variety           TEXT;
ALTER TABLE plants ADD COLUMN clone_name        TEXT;
ALTER TABLE plants ADD COLUMN breeder_code      TEXT;
ALTER TABLE plants ADD COLUMN breeder_code_key  TEXT
    CHECK ((breeder_code IS NULL) = (breeder_code_key IS NULL));
ALTER TABLE plants ADD COLUMN name_from_parts   INTEGER NOT NULL DEFAULT 0
    CHECK (name_from_parts IN (0, 1));
