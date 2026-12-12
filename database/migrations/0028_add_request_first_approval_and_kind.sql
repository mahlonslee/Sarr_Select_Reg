-- 0028: The first of two approvals, and the kind of request (table stage_requests, 0026).
--
-- A request for Registered Cultivar is approved by an Admin alone or by two
-- different Moderators: the first approves, a second confirms (D86; the
-- numbers are settings, D99). Between the two the request stays open and
-- these columns say who gave the first approval. They are emptied when that
-- Moderator takes the approval back (D110).
--
--   first_approved_by, first_approved_at   who gave the first approval and when; NULL when none is standing
--   first_note                             their required note
--
-- A request closed before the second approval (D110) keeps these columns as
-- a record of what happened; the approval has lapsed with the request.
--
--   kind   'stage' for a request to move a plant up a stage (every request so far);
--          'icps' for a Moderator's suggestion to set, change or clear the ICPS
--          designation, which an Admin decides (D100). Nothing writes 'icps'
--          until Phase 7 step 4b.

ALTER TABLE stage_requests ADD COLUMN first_approved_by INTEGER REFERENCES users (id);
ALTER TABLE stage_requests ADD COLUMN first_approved_at TEXT;
ALTER TABLE stage_requests ADD COLUMN first_note TEXT;
ALTER TABLE stage_requests ADD COLUMN kind TEXT NOT NULL DEFAULT 'stage' CHECK (kind IN ('stage', 'icps'));
