-- 0023: A plant's pinned main photo (D48).
--
-- A plant's main photo is normally the photo with the most votes that everyone
-- may see. The person who added the plant, a Moderator or an Admin can pin
-- another one instead.
--
--   plants.main_photo_id   the pinned photo, or NULL for "the most voted".
--                          A pin on a photo that is later made private or taken
--                          down is simply not used (Photos\PhotoService).

ALTER TABLE plants ADD COLUMN main_photo_id INTEGER REFERENCES photos (id);
