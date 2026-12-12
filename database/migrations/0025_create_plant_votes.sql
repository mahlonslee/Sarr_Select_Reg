-- 0025: Votes of interest in a plant (table plants, 0014).
--
-- A member can say a plant interests them, one vote per member per plant
-- (D88). The number is shown on the plant's page and counts as evidence when
-- a higher stage is asked for; it decides nothing on its own. A vote can be
-- taken back, which deletes its row: a vote is a preference, not a record.
--
--   plant_votes.plant_id, user_id   who voted for which plant; together unique

CREATE TABLE plant_votes (
    plant_id    INTEGER NOT NULL REFERENCES plants (id),
    user_id     INTEGER NOT NULL REFERENCES users (id),
    created_at  TEXT    NOT NULL,
    PRIMARY KEY (plant_id, user_id)
);
