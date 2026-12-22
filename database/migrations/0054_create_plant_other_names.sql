-- 0054: Other names of a plant (D227; the accepted design "Other names", part A).
--
-- A plant keeps one chosen name (plants.name). Beside it, it can have other
-- names it is found by: the name it had before, the name on a label it is
-- sold under, or a different spelling. Growers see them as "Also known as".
--
--   plant_other_names   one row per other name of a plant
--     plant_id          the plant
--     name              the name, without quotation marks (Core\NameMarks)
--     name_key          its compared form (Plants\PlantName::key()), as plants.name_key
--     kind              earlier, label or spelling (Plants\OtherNameKind)
--     note              a few words about it, such as who sells it so; NULL for none
--     created_by        who added it
--     created_at        when, UTC
--
-- A plant has each name once. Two plants may share one: the site warns.
-- The table starts empty; no existing row changes.

CREATE TABLE plant_other_names (
    id         INTEGER PRIMARY KEY,
    plant_id   INTEGER NOT NULL REFERENCES plants (id),
    name       TEXT    NOT NULL,
    name_key   TEXT    NOT NULL,
    kind       TEXT    NOT NULL CHECK (kind IN ('earlier', 'label', 'spelling')),
    note       TEXT,
    created_by INTEGER NOT NULL REFERENCES users (id),
    created_at TEXT    NOT NULL,
    UNIQUE (plant_id, name_key)
);
CREATE INDEX idx_plant_other_names_key ON plant_other_names (name_key);
