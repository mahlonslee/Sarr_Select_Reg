-- 0040: Later receipts of the same plant, on a collection record (D159,
-- question f, answer (2); PLANT_PAGE_PLAN.md step 6).
--
-- A member keeps one collection record per plant (D38). When more of the same
-- plant arrives later, a second division from another grower for example,
-- each delivery is a line here. The record's own date and source
-- (grower_copies.acquired_date, from_user_id, from_name, received_as,
-- number_received, show_source) stay the first line; these are the lines
-- after it.
--
--   grower_copy_id    the collection record the receipt belongs to.
--   received_date     when it arrived: 'YYYY', 'YYYY-MM' or 'YYYY-MM-DD'
--                     (Core\PartialDate), NULL when not recorded;
--                     received_date_approx 1 when the date is approximate.
--   received_as       what arrived: a key of Collections\CopyReceipt::RECEIVED_AS
--                     ('division', 'seedling', ...), NULL when not recorded. No
--                     CHECK of the words, as in 0039, so a choice can be added
--                     without rebuilding the table.
--   number_received   how many arrived (a whole number above 0), NULL when not
--                     recorded.
--   from_user_id      the member it came from, or
--   from_name         a typed name (a grower without an account, a nursery);
--                     never both (D41), both NULL when not recorded.
--   show_source       1 when the holder lets visitors read who this receipt
--                     came from. 0 to start, as on the record itself: a source
--                     is a person who was not asked. The rule for who reads it
--                     is GrowerCopyService::sourceShownTo().
--
-- A receipt that is taken off is deleted; its values stay in the change log
-- of its collection record. Nothing that exists now changes.

CREATE TABLE copy_receipts (
    id                    INTEGER PRIMARY KEY AUTOINCREMENT,
    grower_copy_id        INTEGER NOT NULL REFERENCES grower_copies (id),
    received_date         TEXT,
    received_date_approx  INTEGER NOT NULL DEFAULT 0 CHECK (received_date_approx IN (0, 1)),
    received_as           TEXT,
    number_received       INTEGER CHECK (number_received IS NULL OR number_received > 0),
    from_user_id          INTEGER REFERENCES users (id),
    from_name             TEXT,
    show_source           INTEGER NOT NULL DEFAULT 0 CHECK (show_source IN (0, 1)),
    created_at            TEXT    NOT NULL,
    updated_at            TEXT,
    CHECK (received_date IS NOT NULL OR received_date_approx = 0),
    CHECK (from_user_id IS NULL OR from_name IS NULL)
);

CREATE INDEX idx_copy_receipts_copy ON copy_receipts (grower_copy_id);
