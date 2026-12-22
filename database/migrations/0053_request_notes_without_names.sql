-- 0053: the site's own notes on closed requests no longer hold a name (D210).
--
-- When a plant was moved by hand, or its ICPS designation was set or cleared,
-- its open request was closed with a note such as "Placed directly by <name>".
-- The name was part of the text, so it stayed after the account was renamed or
-- closed (D186). The pages now add the name themselves, from decided_by
-- (Stages\StageRequest::decisionNoteShown()), so the page reads as before.
--
-- Only the site gives a request the status 'closed', so no note a person typed
-- is touched. The change log keeps the entries it has.

UPDATE stage_requests SET decision_note = 'Placed directly'
 WHERE status = 'closed' AND decision_note LIKE 'Placed directly by %';

UPDATE stage_requests SET decision_note = 'The ICPS designation was set'
 WHERE status = 'closed' AND decision_note LIKE 'The ICPS designation was set by %';

UPDATE stage_requests SET decision_note = 'The ICPS designation was cleared'
 WHERE status = 'closed' AND decision_note LIKE 'The ICPS designation was cleared by %';
