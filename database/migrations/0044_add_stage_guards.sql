-- 0044: Database guards on the stage columns (D161 point 12; REVIEW_QUEUE_PLAN.md item 2.1).
--
-- plants.stage and plant_stage_history.from_stage / to_stage hold values of
-- Plants\Stage ('individual', 'candidate', 'select', 'cultivar',
-- 'registered_cultivar'). Until now only the code kept them right (0014 and
-- 0015 have no CHECK on them). These triggers refuse an INSERT or UPDATE that
-- would store any other value, so a bug or a hand edit cannot put a plant in
-- a stage the site does not know.
--
-- Triggers, not CHECK constraints: adding a CHECK means rebuilding the table,
-- and plants is referenced by many tables; a safe rebuild needs foreign keys
-- switched off, which a migration cannot do (each runs in one transaction and
-- may not contain PRAGMA). The triggers give the same protection.
--
-- stage_requests.from_stage / to_stage already have CHECKs (0029).
--
-- KEEP IN STEP: the list below must match Plants\Stage::cases().
-- tests/Plants/StageGuardTest.php reads it from the database and fails when
-- they differ. A new stage therefore needs a new migration that drops and
-- re-creates these four triggers with the longer list.

CREATE TRIGGER plants_stage_guard_insert
BEFORE INSERT ON plants
WHEN NEW.stage NOT IN ('individual', 'candidate', 'select', 'cultivar', 'registered_cultivar')
BEGIN
    SELECT RAISE(ABORT, 'plants.stage: not a known stage');
END;

CREATE TRIGGER plants_stage_guard_update
BEFORE UPDATE OF stage ON plants
WHEN NEW.stage NOT IN ('individual', 'candidate', 'select', 'cultivar', 'registered_cultivar')
BEGIN
    SELECT RAISE(ABORT, 'plants.stage: not a known stage');
END;

CREATE TRIGGER plant_stage_history_stage_guard_insert
BEFORE INSERT ON plant_stage_history
WHEN NEW.from_stage NOT IN ('individual', 'candidate', 'select', 'cultivar', 'registered_cultivar')
  OR NEW.to_stage   NOT IN ('individual', 'candidate', 'select', 'cultivar', 'registered_cultivar')
BEGIN
    SELECT RAISE(ABORT, 'plant_stage_history: not a known stage');
END;

CREATE TRIGGER plant_stage_history_stage_guard_update
BEFORE UPDATE OF from_stage, to_stage ON plant_stage_history
WHEN NEW.from_stage NOT IN ('individual', 'candidate', 'select', 'cultivar', 'registered_cultivar')
  OR NEW.to_stage   NOT IN ('individual', 'candidate', 'select', 'cultivar', 'registered_cultivar')
BEGIN
    SELECT RAISE(ABORT, 'plant_stage_history: not a known stage');
END;
