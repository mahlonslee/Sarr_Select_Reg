-- 0049: when each member was last on the site, so that a photo can be marked
-- "new" for them (D182; Dan's answer to W3-15 of the wave 3 browser review).
--
-- The "new" tag beside a photo is shown only to a signed-in member, and only
-- on photos added since their last visit; a visitor sees none. A visit is a
-- run of page openings with no gap longer than Users\MemberVisits::VISIT_GAP.
--
--   user_id            the member
--   last_seen_at       when the member last opened a page, UTC; written at
--                      most once every Users\MemberVisits::WRITE_EVERY
--                      seconds, so most page openings write nothing
--   previous_visit_at  the last page opening of the member's previous visit,
--                      UTC: photos added after it are new to the member.
--                      NULL until the member has had a previous visit.
--
-- Written only by Users\MemberVisitRepository, which Users\MemberVisits
-- calls once for each page a member opens (Core\App::handle()). A member is
-- never deleted, only blocked, so a row is never deleted either.
--
-- Members who have signed in before are given their last sign-in as their
-- last visit, so that their first visit after this migration already marks
-- the photos added since then.

CREATE TABLE member_visits (
    user_id            INTEGER PRIMARY KEY REFERENCES users (id),
    last_seen_at       TEXT    NOT NULL,
    previous_visit_at  TEXT
);

INSERT INTO member_visits (user_id, last_seen_at, previous_visit_at)
SELECT id, last_sign_in_at, NULL
  FROM users
 WHERE last_sign_in_at IS NOT NULL;
