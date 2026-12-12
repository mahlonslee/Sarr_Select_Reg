-- 0027: The request a stage change came from (tables plant_stage_history 0015, stage_requests 0026).
--
-- When a Moderator or Admin approves a request, the plant is moved in the
-- same transaction and the stage history entry keeps the request's id (D83).
-- A change made by hand has NULL here, which is how the plant page knows a
-- stage was reached without a request (D113).

ALTER TABLE plant_stage_history ADD COLUMN request_id INTEGER REFERENCES stage_requests (id);

-- The review queue lists open requests and the menu counts them on every page.
CREATE INDEX stage_requests_status ON stage_requests (status);
