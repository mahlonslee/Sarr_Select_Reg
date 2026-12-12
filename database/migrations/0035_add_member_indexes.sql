-- 0035: Indexes for "what has this member added, written and photographed".
--
-- The Growers pages (D149, D151, D153) ask, for one member at a time, whether
-- the member has anything public under their name, and how much:
--
--   the records they added      created_by of directional_crosses,
--                               seed_crosses, growouts and plants
--   their reports               reports.created_by
--   their photos                photos.uploaded_by
--
-- (The plants they hold already have idx_grower_copies_user.) Without these
-- indexes each question reads a whole table. The question is asked for every
-- member's name a page shows as a link (Growers\GrowerLinks), so with many
-- photos every such page was slow.
--
-- Only indexes: no row and no column changes.

CREATE INDEX idx_directional_crosses_created_by ON directional_crosses (created_by);
CREATE INDEX idx_seed_crosses_created_by        ON seed_crosses (created_by);
CREATE INDEX idx_growouts_created_by            ON growouts (created_by);
CREATE INDEX idx_plants_created_by              ON plants (created_by);
CREATE INDEX idx_reports_created_by             ON reports (created_by);
CREATE INDEX idx_photos_uploaded_by             ON photos (uploaded_by);
