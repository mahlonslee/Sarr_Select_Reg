-- 0037: A plant's traits: what is known of it for each trait of a list (D159, answer d).
--
-- Two changes, both optional for every plant:
--
--   The trait list            one more system list (option_lists.system_key =
--                             'traits', see 0036), made here with the four
--                             traits the owner approved. An Admin adds to it,
--                             renames, reorders and retires under Admin >
--                             Dropdown lists; nothing in it is ever deleted.
--                             Its name can be changed; the code finds it by
--                             its key.
--
--   plant_traits              one row for each trait recorded on a plant,
--                             holding which of the six fixed choices applies
--                             (Plants\TraitState): shows, carrier,
--                             possible_66, possible_50, possible_25, unsure.
--                             No row: "Not recorded".
--
-- No existing row changes: no plant has a trait until someone records one.

INSERT INTO option_lists (name, description, system_key, created_at)
VALUES (
    'Plant traits',
    'The traits that can be recorded on a plant. Used by the site itself (the Traits card of a plant).',
    'traits',
    strftime('%Y-%m-%d %H:%M:%S', 'now')
);

INSERT INTO option_items (list_id, label, sort_order, created_at)
SELECT l.id, t.label, t.sort_order, strftime('%Y-%m-%d %H:%M:%S', 'now')
FROM option_lists l
JOIN (
    SELECT 'Anthocyanin-free' AS label, 10 AS sort_order
    UNION ALL SELECT 'Lidless', 20
    UNION ALL SELECT 'Veinless', 30
    UNION ALL SELECT 'Dwarf', 40
) t
WHERE l.system_key = 'traits';

CREATE TABLE plant_traits (
    plant_id      INTEGER NOT NULL REFERENCES plants (id),
    trait_item_id INTEGER NOT NULL REFERENCES option_items (id),
    state         TEXT    NOT NULL CHECK (state IN ('shows', 'carrier', 'possible_66', 'possible_50', 'possible_25', 'unsure')),
    PRIMARY KEY (plant_id, trait_item_id)
);

CREATE INDEX idx_plant_traits_trait ON plant_traits (trait_item_id);
