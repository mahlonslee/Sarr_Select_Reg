-- A fingerprint (SHA-256) of each migration file as it was when applied, so a
-- file edited afterwards is noticed (Core\Migrator refuses to go on).
-- NULL until the Migrator records it: files applied before this one get theirs
-- at the end of the run that applies this file.
ALTER TABLE schema_migrations ADD COLUMN checksum TEXT;
