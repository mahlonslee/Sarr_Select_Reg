-- 0052: The proposals an Admin has struck on Admin > Varieties from names
-- (batch K3, D195; WALKTHROUGH_FIX_PLAN.md section 10.6).
--
-- The page proposes a variety for each species share recorded without one,
-- read from the plant's name (Plants\VarietyMatcher). An Admin ticks the
-- right proposals, which set the variety, and strikes the wrong ones. A
-- struck proposal is kept here so that it is not proposed again; "Propose
-- again" on the page deletes its row. Nothing else reads this table.
--
--   variety_match_strikes   one row per plant, species and variety struck
--     plant_id              the plant whose name was read
--     species_item_id       the share's species (option_items, list 'species')
--     variety_item_id       the variety that was proposed and struck
--                           (option_items, list 'varieties')
--     struck_by             the Admin who struck it
--     struck_at             when, UTC
--
-- Additive only: no existing row changes.

CREATE TABLE variety_match_strikes (
    id              INTEGER PRIMARY KEY,
    plant_id        INTEGER NOT NULL REFERENCES plants (id),
    species_item_id INTEGER NOT NULL REFERENCES option_items (id),
    variety_item_id INTEGER NOT NULL REFERENCES option_items (id),
    struck_by       INTEGER NOT NULL REFERENCES users (id),
    struck_at       TEXT    NOT NULL,
    UNIQUE (plant_id, species_item_id, variety_item_id)
);
