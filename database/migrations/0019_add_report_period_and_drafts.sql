-- 0019: Two additions to notes and grow reports (table reports, 0018).
--
-- A grow report covers a period (D55). report_date is its start; the new
-- report_end_date is its end. When one date says it all ("2026", "Jun 2026"),
-- report_end_date stays NULL and that one date is the period. A note has no
-- end date.
--
--   report_end_date         'YYYY', 'YYYY-MM' or 'YYYY-MM-DD'; NULL when not given
--   report_end_date_approx  1 = approximate
--
-- A report can be a draft (D58): seen by its author only, not even by
-- Moderators and Admins, until the author makes it private or public.
--
--   is_draft   1 = a draft. A draft is never public: is_public is then 0.
--              (ALTER TABLE cannot add a table CHECK, so Reports\ReportService
--              keeps the two flags in step.)

ALTER TABLE reports ADD COLUMN report_end_date TEXT;
ALTER TABLE reports ADD COLUMN report_end_date_approx INTEGER NOT NULL DEFAULT 0 CHECK (report_end_date_approx IN (0, 1));
ALTER TABLE reports ADD COLUMN is_draft INTEGER NOT NULL DEFAULT 0 CHECK (is_draft IN (0, 1));
