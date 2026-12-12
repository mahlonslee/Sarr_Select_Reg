-- 0020: Photos of grower copies, of notes and grow reports, and of Growouts
-- (D47). Directional Crosses and Seed Crosses get no photos of their own.
--
-- Of each photo the site keeps two JPEG files in storage/photos/, which the
-- web server does not serve: a display copy and a thumbnail (D46). The
-- uploaded original is not kept. Photos\PhotoController sends the files after
-- checking who may see them.
--
--   entity_type,       what the photo is attached to: 'grower_copy', 'report' or
--   entity_id          'growout', and that record's id (Photos\PhotoSubject)
--   clone_id           optional, grower copies only: the one clone of the copy the
--                      photo shows (D60)
--   file_name          a random name; the files are <file_name>.jpg and
--                      <file_name>_thumb.jpg
--   width, height      of the display copy, in pixels
--   watermarked        1 = the uploader's name was drawn into the display copy (D46)
--   caption            optional
--   taken_date         optional, when it was taken: 'YYYY', 'YYYY-MM' or 'YYYY-MM-DD'
--   taken_date_approx  1 = approximate
--   is_public          1 = everyone may see it; 0 = its uploader, Moderators and
--                      Admins only (D44)
--   removed_at,        set together when the photo is taken down (D50). The two
--   removed_by         files are then deleted; this row stays.
--   uploaded_by        the member who uploaded it

CREATE TABLE photos (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    entity_type        TEXT    NOT NULL CHECK (entity_type IN ('grower_copy', 'report', 'growout')),
    entity_id          INTEGER NOT NULL,
    clone_id           INTEGER REFERENCES grower_copy_clones (id),
    file_name          TEXT    NOT NULL UNIQUE,
    width              INTEGER NOT NULL,
    height             INTEGER NOT NULL,
    watermarked        INTEGER NOT NULL DEFAULT 0 CHECK (watermarked IN (0, 1)),
    caption            TEXT,
    taken_date         TEXT,
    taken_date_approx  INTEGER NOT NULL DEFAULT 0 CHECK (taken_date_approx IN (0, 1)),
    is_public          INTEGER NOT NULL DEFAULT 1 CHECK (is_public IN (0, 1)),
    removed_at         TEXT,
    removed_by         INTEGER REFERENCES users (id),
    uploaded_by        INTEGER NOT NULL REFERENCES users (id),
    created_at         TEXT    NOT NULL,
    updated_at         TEXT,
    -- Only a photo of a grower copy can name a clone.
    CHECK (clone_id IS NULL OR entity_type = 'grower_copy'),
    -- Taken down means both are set.
    CHECK ((removed_at IS NULL) = (removed_by IS NULL))
);

-- The photos of one record, for its page.
CREATE INDEX idx_photos_entity ON photos (entity_type, entity_id);
