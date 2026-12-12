-- 0031: A photo's view is counted once per visitor per photo per day (D135).
--
-- photos.view_count (0022) stays the number shown and sorted by. This table
-- only remembers who has already been counted today, so that opening the same
-- photo's page again the same day adds nothing.
--
--   photo_views.photo_id      the photo whose page was opened
--   photo_views.visitor_key   who opened it, never as an address:
--                               'member:<users.id>' for a signed-in member;
--                               'visitor:<hash>' for anyone else, where the hash
--                               is made from the visitor's IP address and the
--                               day with the site secret (HMAC-SHA-256), as the
--                               rate limiter's are (0004). The day is part of
--                               what is hashed, so the same address has a
--                               different key each day and cannot be followed
--                               from one day to the next.
--   photo_views.view_day      the UTC day, 'YYYY-MM-DD'
--
-- The three together are the primary key: that is the "once" of the rule.
--
-- Only today's rows are ever looked at. Rows of earlier days are deleted when
-- a view is counted (Photos\PhotoRepository::addViewOnce()), so the table
-- holds about a day of views and never grows. No row is a record of anything:
-- emptying the table loses no count, it only lets today's visitors be counted
-- once more.

CREATE TABLE photo_views (
    photo_id     INTEGER NOT NULL REFERENCES photos (id),
    visitor_key  TEXT    NOT NULL,
    view_day     TEXT    NOT NULL,
    PRIMARY KEY (photo_id, visitor_key, view_day)
);

-- For clearing the rows of earlier days without reading the whole table.
CREATE INDEX photo_views_day ON photo_views (view_day);
