-- 0032: An Admin can issue a temporary password for a member (D146).
--
--   users.must_change_password   1 while the account's password is a temporary
--                                one an Admin issued: the member can sign in
--                                with it, but every page sends them to "Choose
--                                a new password" until they have chosen one.
--                                0 at every other time.
--   users.session_epoch          a counter that starts at 0 and goes up by one
--                                each time an Admin issues a temporary
--                                password. A sign-in remembers the number it
--                                was made under; a sign-in made under an older
--                                number no longer counts (Users\Auth). That is
--                                how the member's browsers that were signed in
--                                at that moment are signed out.
--
-- Every account that exists today gets 0 for both, so nobody is asked for a
-- new password and nobody is signed out by this migration.

ALTER TABLE users ADD COLUMN must_change_password INTEGER NOT NULL DEFAULT 0 CHECK (must_change_password IN (0, 1));
ALTER TABLE users ADD COLUMN session_epoch INTEGER NOT NULL DEFAULT 0;
