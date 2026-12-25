-- 0057: The generation of a cross: F1, F2, a backcross and so on (D209, D230).
--
-- It is recorded once, on the Directional Cross, because all seed of one cross
-- is of one generation. A plant from a Growout shows its cross's; a plant
-- entered directly has its own.
--
--   generation    a value of Plants\Generation, or NULL for "Not recorded".
--   backcross_to  for a backcross, which of the two parents on the record it
--                 goes back to: 'pod' or 'pollen'; NULL when not said. It names
--                 a side, not a plant, so the parent's name and link are used
--                 as they are and nothing is stored twice.
--
-- Every existing record starts as NULL; no record is changed.
--
-- The rules between columns are CHECKs. The list of generations is kept by
-- triggers, for the reason given in 0044: a new choice must not mean making
-- the plants table again.
--
-- KEEP IN STEP: the list in the four triggers must match
-- Plants\Generation::cases(), and the backcrosses in the two CHECKs must match
-- Generation::isBackcross(). tests/Plants/GenerationGuardTest.php fails when
-- they differ.

ALTER TABLE directional_crosses ADD COLUMN generation TEXT;

-- A self has one parent, so there is no other to go back to (D98).
ALTER TABLE directional_crosses ADD COLUMN backcross_to TEXT
    CHECK (backcross_to IS NULL OR (
        backcross_to IN ('pod', 'pollen')
        AND is_self = 0
        AND generation IS NOT NULL AND generation IN ('bc1', 'bc2', 'bc3_or_later')
    ));

-- A plant from a Growout follows its cross, as it does for its parents (D23).
ALTER TABLE plants ADD COLUMN generation TEXT
    CHECK (generation IS NULL OR growout_id IS NULL);

ALTER TABLE plants ADD COLUMN backcross_to TEXT
    CHECK (backcross_to IS NULL OR (
        backcross_to IN ('pod', 'pollen')
        AND pod_parent IS NOT NULL
        AND generation IS NOT NULL AND generation IN ('bc1', 'bc2', 'bc3_or_later')
    ));

CREATE TRIGGER directional_crosses_generation_guard_insert
BEFORE INSERT ON directional_crosses
WHEN NEW.generation NOT IN ('f1', 'f2', 'f3', 'f4_or_later', 'bc1', 'bc2', 'bc3_or_later', 'other')
BEGIN
    SELECT RAISE(ABORT, 'directional_crosses.generation: not a known generation');
END;

CREATE TRIGGER directional_crosses_generation_guard_update
BEFORE UPDATE OF generation ON directional_crosses
WHEN NEW.generation NOT IN ('f1', 'f2', 'f3', 'f4_or_later', 'bc1', 'bc2', 'bc3_or_later', 'other')
BEGIN
    SELECT RAISE(ABORT, 'directional_crosses.generation: not a known generation');
END;

CREATE TRIGGER plants_generation_guard_insert
BEFORE INSERT ON plants
WHEN NEW.generation NOT IN ('f1', 'f2', 'f3', 'f4_or_later', 'bc1', 'bc2', 'bc3_or_later', 'other')
BEGIN
    SELECT RAISE(ABORT, 'plants.generation: not a known generation');
END;

CREATE TRIGGER plants_generation_guard_update
BEFORE UPDATE OF generation ON plants
WHEN NEW.generation NOT IN ('f1', 'f2', 'f3', 'f4_or_later', 'bc1', 'bc2', 'bc3_or_later', 'other')
BEGIN
    SELECT RAISE(ABORT, 'plants.generation: not a known generation');
END;
