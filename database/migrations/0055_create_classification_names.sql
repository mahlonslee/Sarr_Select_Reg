-- 0055: Other names of species, varieties and hybrids (D228; the accepted
-- design "Other names", part B).
--
-- Sources do not agree on the names in Sarracenia. The site has its own
-- classification (D193); this table says what others call the same plants,
-- and who says so, so that a grower who uses those names finds them.
--
--   classification_names   one row per name and source
--     name                 the name as the source writes it: 'Sarracenia jonesii'
--     name_key             what a search is compared with
--                          (Plants\ClassificationName::keyOf()): 'jonesii'
--     item_id              the species or variety it is a name of (option_items,
--                          the lists 'species' and 'varieties')
--     with_item_id         for the name of a hybrid, the other parent's species
--                          or variety; NULL for a species or variety. The lower
--                          id is always in item_id, so a pair is written one way
--     source               who uses it. The part before the first comma is
--                          shown: 'Kew, Plants of the World Online, 2026-12-22'
--     note                 what the source takes it for: 'a species'
--     created_by           the Admin who added it; NULL for the names below
--     created_at           when, UTC
--
-- The names below are the starting ones, found by the fixed keys of the
-- species and varieties (0051), as read in the sources on 2026-12-22. An
-- Admin can change or remove each under Admin > Dropdown lists.
--
-- Additive only: no existing row changes, and no plant.

CREATE TABLE classification_names (
    id           INTEGER PRIMARY KEY,
    name         TEXT    NOT NULL,
    name_key     TEXT    NOT NULL,
    item_id      INTEGER NOT NULL REFERENCES option_items (id),
    with_item_id INTEGER REFERENCES option_items (id),
    source       TEXT    NOT NULL,
    note         TEXT,
    created_by   INTEGER REFERENCES users (id),
    created_at   TEXT    NOT NULL,
    CHECK (with_item_id IS NULL OR item_id < with_item_id)
);
CREATE UNIQUE INDEX idx_classification_names_one
    ON classification_names (name_key, item_id, IFNULL(with_item_id, 0), source);
CREATE INDEX idx_classification_names_item ON classification_names (item_id);
CREATE INDEX idx_classification_names_with ON classification_names (with_item_id);

-- The starting names. Each parent is named by its list and its fixed key.
CREATE TEMP TABLE migration_0055_names (
    sort_order INTEGER PRIMARY KEY,
    name       TEXT NOT NULL,
    name_key   TEXT NOT NULL,
    list       TEXT NOT NULL,
    item       TEXT NOT NULL,
    with_list  TEXT,
    with_item  TEXT,
    source     TEXT NOT NULL,
    note       TEXT
);
INSERT INTO migration_0055_names (name, name_key, list, item, with_list, with_item, source, note) VALUES
    ('Sarracenia jonesii', 'jonesii', 'varieties', 'rubra_jonesii', NULL, NULL,
        'Kew, Plants of the World Online, 2026-12-22', 'a species'),
    ('Sarracenia rubra subsp. jonesii', 'rubra jonesii', 'varieties', 'rubra_jonesii', NULL, NULL,
        'McPherson & Schnell, 2011, as quoted in the Carnivorous Plant FAQ', 'a subspecies'),
    ('Sarracenia alabamensis', 'alabamensis', 'varieties', 'rubra_alabamensis', NULL, NULL,
        'Kew, Plants of the World Online, 2026-12-22', 'a species'),
    ('Sarracenia rubra subsp. alabamensis', 'rubra alabamensis', 'varieties', 'rubra_alabamensis', NULL, NULL,
        'McPherson & Schnell, 2011, as quoted in the Carnivorous Plant FAQ', 'a subspecies'),
    ('Sarracenia rosea', 'rosea', 'varieties', 'purpurea_rosea', NULL, NULL,
        'Kew, Plants of the World Online, 2026-12-22', 'a species'),
    ('Sarracenia purpurea var. burkii', 'purpurea burkii', 'varieties', 'purpurea_rosea', NULL, NULL,
        'Kew, Plants of the World Online, 2026-12-22', 'a synonym of Sarracenia rosea'),
    ('Sarracenia × moorei', 'moorei', 'species', 'flava', 'species', 'leucophylla',
        'Kew, Plants of the World Online, 2026-12-22', NULL),
    ('Sarracenia × moorei', 'moorei', 'species', 'flava', 'species', 'leucophylla',
        'Barry Rice, Carnivorous Plant FAQ, 2026-12-22', NULL),
    ('Sarracenia × mitchelliana', 'mitchelliana', 'species', 'leucophylla', 'species', 'purpurea',
        'Kew, Plants of the World Online, 2026-12-22', NULL),
    ('Sarracenia × mitchelliana', 'mitchelliana', 'species', 'leucophylla', 'varieties', 'purpurea_rosea',
        'Barry Rice, Carnivorous Plant FAQ, 2026-12-22', NULL);

INSERT INTO classification_names (name, name_key, item_id, with_item_id, source, note, created_by, created_at)
SELECT n.name, n.name_key,
       CASE WHEN w.id IS NULL THEN i.id ELSE MIN(i.id, w.id) END,
       CASE WHEN w.id IS NULL THEN NULL ELSE MAX(i.id, w.id) END,
       n.source, n.note, NULL, strftime('%Y-%m-%d %H:%M:%S', 'now')
FROM migration_0055_names n
JOIN option_lists il ON il.system_key = n.list
JOIN option_items i ON i.list_id = il.id AND i.system_key = n.item
LEFT JOIN option_lists wl ON wl.system_key = n.with_list
LEFT JOIN option_items w ON w.list_id = wl.id AND w.system_key = n.with_item
WHERE n.with_item IS NULL OR w.id IS NOT NULL
ORDER BY n.sort_order;

DROP TABLE migration_0055_names;
