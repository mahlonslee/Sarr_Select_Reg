-- 0039: How a plant was received, on the collection record (D159, answers e and f).
--
--   received_as       what arrived: 'division', 'seedling', 'seed',
--                     'tissue_culture' or 'unsure'; NULL when not recorded.
--                     The choices and their words are in
--                     Collections\CopyReceipt, which checks them; there is no
--                     CHECK here so that a choice can be added without
--                     rebuilding the table.
--
--   number_received   how many were received (a whole number above 0), NULL
--                     when not recorded. Not how many are alive now: the
--                     clones listed in the record say that (D38).
--
--   show_source       1 when the holder lets visitors read who the plant was
--                     received from (from_user_id or from_name). 0 to start:
--                     a source is a person who was not asked. The holder,
--                     Moderators and Admins read the source either way
--                     (GrowerCopyService::sourceShownTo()).
--
-- No existing value changes: every collection record on record keeps its
-- date and source, with the two new facts empty and show_source 0.

ALTER TABLE grower_copies ADD COLUMN received_as     TEXT;
ALTER TABLE grower_copies ADD COLUMN number_received INTEGER
    CHECK (number_received IS NULL OR number_received > 0);
ALTER TABLE grower_copies ADD COLUMN show_source     INTEGER NOT NULL DEFAULT 0
    CHECK (show_source IN (0, 1));
