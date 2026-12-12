-- 0043: Each photo keeps its own number of votes (D160, item 24; the speed
-- report agent-reports/2026-12-08-P9-speed.md, choice C).
--
-- Photos are listed by most votes first (D73), and the photo that stands for
-- a plant or a cross is the one with the most votes (D48). Until now the
-- votes were counted from photo_votes for every photo each time a list was
-- built; a member with many thousands of photos made their grower's page slow.
--
--   photos.vote_count   how many rows photo_votes holds for the photo. Kept
--                       right by Photos\PhotoRepository::addVote() and
--                       removeVote(), in the same transaction as the vote
--                       (Photos\PhotoService::setVote()). Nothing else adds
--                       or deletes a vote row: a photo, a plant or a member
--                       is only ever marked removed, never deleted, so their
--                       votes and this number stay as they were.
--
-- The number is filled here from the votes already cast.
--
-- The index serves a member's grower page: their photos, most votes first,
-- read in that order so the first 24 are found without sorting them all
-- (with 15,000 photos by one member: 140 ms became 7 ms). It replaces
-- idx_photos_uploaded_by (0035), which it covers: it starts with the same
-- column. Were both kept, SQLite would pick the old one and sort every photo.

ALTER TABLE photos ADD COLUMN vote_count INTEGER NOT NULL DEFAULT 0 CHECK (vote_count >= 0);

UPDATE photos
   SET vote_count = (SELECT COUNT(*) FROM photo_votes v WHERE v.photo_id = photos.id)
 WHERE id IN (SELECT photo_id FROM photo_votes);

DROP INDEX idx_photos_uploaded_by;
CREATE INDEX idx_photos_uploader_votes ON photos (uploaded_by, vote_count);
