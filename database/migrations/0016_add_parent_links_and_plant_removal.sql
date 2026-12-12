-- 0016: Parent links to plant records, and removing or merging plant records.
--
-- Parent links (DECISIONS D9, D28). A parent is always a typed name. It can
-- also point at the plant record of that parent:
--
--   directional_crosses.pod_parent_plant_id      the plant record of the cross's
--   directional_crosses.pollen_parent_plant_id   pod / pollen parent, or NULL
--   plants.pod_parent_plant_id                   the same for a plant entered
--   plants.pollen_parent_plant_id                directly; NULL for a plant from a
--                                                Growout, whose parents and their
--                                                links are those of its cross (D23)
--
-- Links are made by hand, one parent at a time; names are never converted
-- automatically. A link needs a typed name beside it.
--
-- Removing and merging (D27). Nothing is deleted:
--
--   plants.deleted_at      when the record was removed (hidden from lists; its
--                          page says it was removed); NULL for a live record
--   plants.deleted_by      the Moderator or Admin who removed it
--   plants.delete_reason   why; always given
--   plants.merged_into_id  set when the record was removed because it was a second
--                          record of the same plant: the record that was kept. The
--                          removed record's address forwards there.

ALTER TABLE directional_crosses ADD COLUMN pod_parent_plant_id    INTEGER REFERENCES plants (id);
ALTER TABLE directional_crosses ADD COLUMN pollen_parent_plant_id INTEGER REFERENCES plants (id);

ALTER TABLE plants ADD COLUMN pod_parent_plant_id    INTEGER REFERENCES plants (id)
    CHECK (pod_parent_plant_id IS NULL OR pod_parent IS NOT NULL);
ALTER TABLE plants ADD COLUMN pollen_parent_plant_id INTEGER REFERENCES plants (id)
    CHECK (pollen_parent_plant_id IS NULL OR pollen_parent IS NOT NULL);

ALTER TABLE plants ADD COLUMN deleted_at     TEXT;
ALTER TABLE plants ADD COLUMN deleted_by     INTEGER REFERENCES users (id);
ALTER TABLE plants ADD COLUMN delete_reason  TEXT
    CHECK ((deleted_at IS NULL) = (delete_reason IS NULL));
ALTER TABLE plants ADD COLUMN merged_into_id INTEGER REFERENCES plants (id)
    CHECK (merged_into_id IS NULL OR deleted_at IS NOT NULL);

-- For "where is this plant used as a parent?" (the plant page, and merging).
CREATE INDEX idx_directional_crosses_pod_plant    ON directional_crosses (pod_parent_plant_id);
CREATE INDEX idx_directional_crosses_pollen_plant ON directional_crosses (pollen_parent_plant_id);
CREATE INDEX idx_plants_pod_plant                 ON plants (pod_parent_plant_id);
CREATE INDEX idx_plants_pollen_plant              ON plants (pollen_parent_plant_id);
