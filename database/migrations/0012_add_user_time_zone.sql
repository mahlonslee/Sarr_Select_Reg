-- 0012: each person can choose the time zone the site shows times in (DECISIONS D13).
--
-- Times are still stored in UTC everywhere. This only changes how they are shown.
--
--   time_zone  a PHP/IANA time zone name such as 'America/New_York', or NULL for the
--              site default (config app.display_timezone, America/Los_Angeles for now).

ALTER TABLE users ADD COLUMN time_zone TEXT;
