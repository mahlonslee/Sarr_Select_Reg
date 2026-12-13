-- 0050: how long the site keeps an account it never let in, and closing an
-- account at its member's request (D186; Dan's answer of 2026-12-12 to
-- REMAINING_WORK_ESTIMATES.md item 5b and the privacy page, 6f).
--
--   users.approval_changed_at  when an Admin last approved or declined the
--                              account, UTC. NULL for an account no Admin has
--                              decided on (every account made before approval
--                              existed, and every waiting one). A declined
--                              account is cleared Users\AccountRetention::
--                              DECLINED_KEPT after this time.
--   users.erased_at            when the site deleted the account's personal
--                              details, UTC; NULL for every other account.
--                              Set when a declined or waiting account is
--                              cleared (Users\AccountRetention) and when an
--                              Admin closes an account at its member's
--                              request (Users\UserAdminService::close()).
--                              The row itself stays, because the change log
--                              and the member's records point at it.
--
-- Every account that is declined today is given the time of its latest
-- decline in the change log, so its six months start from its real decision.

ALTER TABLE users ADD COLUMN approval_changed_at TEXT;
ALTER TABLE users ADD COLUMN erased_at TEXT;

UPDATE users
   SET approval_changed_at = (
           SELECT MAX(c.created_at)
             FROM change_log c
            WHERE c.entity_type = 'user' AND c.entity_id = users.id AND c.action = 'decline'
       )
 WHERE approval = 'declined';

UPDATE users
   SET approval_changed_at = COALESCE(updated_at, created_at)
 WHERE approval = 'declined' AND approval_changed_at IS NULL;
