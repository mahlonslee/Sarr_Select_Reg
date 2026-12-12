-- 0033: An Admin can be asked to approve each new account (D141, D147, D148).
--
--   users.approval   where the account stands with the Admins:
--                      'approved'  the account can be used. Every account is
--                                  made this way unless the setting "New
--                                  accounts wait for an Admin's approval"
--                                  (Admin > Settings) is switched on.
--                      'waiting'   registered while that setting was on, and
--                                  no Admin has decided yet. It cannot sign in.
--                      'declined'  an Admin declined it. It cannot sign in,
--                                  and its email address cannot register
--                                  again. An Admin can still approve it later.
--
-- Every account that exists today gets 'approved', so nobody is kept out by
-- this migration. So does an account made with tools\create-user.php.
-- Blocking (users.is_blocked) is a separate thing and stays as it is.

ALTER TABLE users ADD COLUMN approval TEXT NOT NULL DEFAULT 'approved' CHECK (approval IN ('approved', 'waiting', 'declined'));
