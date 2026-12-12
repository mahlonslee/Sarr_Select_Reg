-- 0046: Import step 1 (IMPORT_PLAN.md section 6; D163, item 9; D164).
--
-- Two changes:
--
--   option_items.inheritance   how a trait of the list "Plant traits" passes
--                              from parents to seedlings (Plants\TraitInheritance):
--                              'recessive', 'dominant' or 'incompletely_dominant'.
--                              Set by an Admin under Admin > Dropdown lists and
--                              required there for every trait; NULL for a
--                              choice of any other list. The four traits of
--                              0037 are all set Recessive, as the owner said
--                              (IMPORT_PLAN.md section 9, question 4). Found
--                              by the list's key, not their labels, so a trait
--                              an Admin has renamed is set too.
--
--   plant_traits.state         takes a seventh value, 'not_present' ("Not
--                              present (0%)", Plants\TraitState::NotPresent).
--                              SQLite cannot change a CHECK in place, so the
--                              table is made again with the wider CHECK and
--                              every row copied as it is. Nothing refers to
--                              plant_traits, so dropping the old table breaks
--                              no foreign key.
--
-- No stored state changes: the six old values keep their meaning; only the
-- words shown for them change (in the code).

ALTER TABLE option_items ADD COLUMN inheritance TEXT
    CHECK (inheritance IN ('recessive', 'dominant', 'incompletely_dominant'));

UPDATE option_items
SET inheritance = 'recessive'
WHERE list_id = (SELECT id FROM option_lists WHERE system_key = 'traits');

CREATE TABLE plant_traits_new (
    plant_id      INTEGER NOT NULL REFERENCES plants (id),
    trait_item_id INTEGER NOT NULL REFERENCES option_items (id),
    state         TEXT    NOT NULL CHECK (state IN ('shows', 'carrier', 'possible_66', 'possible_50', 'possible_25', 'not_present', 'unsure')),
    PRIMARY KEY (plant_id, trait_item_id)
);

INSERT INTO plant_traits_new (plant_id, trait_item_id, state)
    SELECT plant_id, trait_item_id, state FROM plant_traits;

DROP TABLE plant_traits;
ALTER TABLE plant_traits_new RENAME TO plant_traits;

CREATE INDEX idx_plant_traits_trait ON plant_traits (trait_item_id);
