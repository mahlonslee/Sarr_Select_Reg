-- 0015: The history of a plant's stage, one row per change (DECISIONS D26).
--
-- plants.stage holds where the plant is now; this table keeps how it got
-- there. A row is added in the same transaction as every change of
-- plants.stage (see Plants\PlantStageService). Rows are only added, never
-- edited or deleted. A new plant starts as 'individual' with no row here:
-- who added it and when is already on the plant itself.
--
--   from_stage, to_stage  values of Plants\Stage ('individual', 'candidate', ...);
--                         the list lives in the code (D25), so there is no CHECK on it
--   note                  why the stage was changed; always required
--   changed_by            the member who made the change
--   changed_at            when, in UTC

CREATE TABLE plant_stage_history (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    plant_id    INTEGER NOT NULL REFERENCES plants (id),
    from_stage  TEXT    NOT NULL,
    to_stage    TEXT    NOT NULL,
    note        TEXT    NOT NULL CHECK (length(trim(note)) > 0),
    changed_by  INTEGER NOT NULL REFERENCES users (id),
    changed_at  TEXT    NOT NULL,
    CHECK (from_stage <> to_stage)
);

CREATE INDEX idx_plant_stage_history_plant ON plant_stage_history (plant_id);
