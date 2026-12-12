-- 0022: Photo votes, view counts and thumbnail framing (table photos, 0020).
--
-- Members vote for photos, one vote per member per photo (D49). A vote can be
-- taken back, which deletes its row: a vote is a preference, not a record.
--
--   photo_votes.photo_id, user_id   who voted for which photo; together unique
--
-- Photos are listed by most votes, then most views (D73).
--
--   photos.view_count   how many times the photo's own page was opened by
--                       someone other than its uploader
--
-- The uploader can choose which square of the picture the thumbnail shows
-- (D51). Until then all three are NULL and the thumbnail is the centre square.
--
--   photos.frame_x      the centre of the square, across the picture: 0 = left edge, 1 = right edge
--   photos.frame_y      the same, down the picture: 0 = top, 1 = bottom
--   photos.frame_zoom   1 = the largest square that fits; 2 = a square half as wide; at most 4

CREATE TABLE photo_votes (
    photo_id    INTEGER NOT NULL REFERENCES photos (id),
    user_id     INTEGER NOT NULL REFERENCES users (id),
    created_at  TEXT    NOT NULL,
    PRIMARY KEY (photo_id, user_id)
);

ALTER TABLE photos ADD COLUMN view_count INTEGER NOT NULL DEFAULT 0;
ALTER TABLE photos ADD COLUMN frame_x REAL CHECK (frame_x IS NULL OR (frame_x >= 0 AND frame_x <= 1));
ALTER TABLE photos ADD COLUMN frame_y REAL CHECK (frame_y IS NULL OR (frame_y >= 0 AND frame_y <= 1));
ALTER TABLE photos ADD COLUMN frame_zoom REAL CHECK (frame_zoom IS NULL OR (frame_zoom >= 1 AND frame_zoom <= 4));
