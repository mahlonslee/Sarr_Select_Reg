-- 0034: A member chooses whether they are on the Growers page (D149 choice 5, D151).
--
--   users.list_on_growers   1  the member may be listed on /growers
--                           0  the member has switched the listing off on
--                              My account ("List me on the Growers page")
--
-- Every account that exists today, and every new one, gets 1: listed unless
-- the member turns it off, the same rule as a holder's name (D40).
--
-- The switch alone lists nobody. The Growers page also asks that the account
-- can sign in (approved and not blocked) and that it already has something
-- public under its name; those rules are in Growers\GrowerRepository.

ALTER TABLE users ADD COLUMN list_on_growers INTEGER NOT NULL DEFAULT 1 CHECK (list_on_growers IN (0, 1));
