-- 0021: A member's own default for the "add my name as a watermark" box on
-- the photo upload forms (D46, D66). It only sets how the box starts; the
-- member still chooses for each upload.
--
--   watermark_photos   1 = the box starts ticked

ALTER TABLE users ADD COLUMN watermark_photos INTEGER NOT NULL DEFAULT 0 CHECK (watermark_photos IN (0, 1));
