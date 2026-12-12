-- 0024: The name drawn into a watermarked photo, kept with the photo (D78).
--
-- The watermark is drawn into the picture files when the photo is uploaded.
-- A thumbnail is made anew when it is framed (D51), and then needs the same
-- name again, even if the member has since changed their display name.
--
--   watermark_name   the name in the watermark; NULL when the photo has none
--
-- Photos uploaded before this column existed get their uploader's display
-- name as it is now, which is the best record there is.

ALTER TABLE photos ADD COLUMN watermark_name TEXT;

UPDATE photos
SET watermark_name = (SELECT display_name FROM users WHERE users.id = photos.uploaded_by)
WHERE watermarked = 1;
