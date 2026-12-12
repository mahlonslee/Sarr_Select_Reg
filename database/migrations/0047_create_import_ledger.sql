-- 0047: the import ledger (docs/IMPORT_PLAN.md section 4, last line, and section 6, step 3;
-- DECISIONS D163 (11), D165).
--
-- One line for every row of a spreadsheet that tools\import-sheet.php has
-- imported: which file, sheet and row it was, and what it became. It is how
-- the tool knows a row is already in the database, so running the tool twice,
-- or editing an imported note, never imports a row twice. It replaces the
-- first line of the note that the import wrote before step 3.
--
--   file_fingerprint   the workbook's SHA-256 checksum (64 hex digits): the same bytes, the same file
--   file_name          the workbook's file name when imported, for people to read
--   sheet_name         the sheet within the workbook ("Sarracenia")
--   row_number         the row as Excel shows it (the headings are row 1)
--   list_number        the owner's own running number (column A), '' when the cell is empty;
--                      a row whose list number and name are already here is not imported
--                      again, even from an edited copy of the file (Import\ImportLedger)
--   row_name           the Name cell, as typed
--   plant_id           the plant the row made, or joined (rows of one name are one plant, section 3)
--   grower_copy_id     the holder's collection record of that plant
--   copy_receipt_id    the later receipt the row became; NULL for the row that made the record
--   report_id          the row's note; NULL when the row had no words for a note
--   imported_by        the member who ran the import (the holder)
--   imported_at        when, UTC
--
-- A row is written here in the same transaction as the records it made, so
-- the ledger and the records cannot disagree. Lines are never deleted.

CREATE TABLE import_ledger (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    file_fingerprint  TEXT    NOT NULL CHECK (length(file_fingerprint) = 64),
    file_name         TEXT    NOT NULL CHECK (file_name <> ''),
    sheet_name        TEXT    NOT NULL CHECK (sheet_name <> ''),
    row_number        INTEGER NOT NULL CHECK (row_number > 1),
    list_number       TEXT    NOT NULL DEFAULT '',
    row_name          TEXT    NOT NULL CHECK (row_name <> ''),
    plant_id          INTEGER NOT NULL REFERENCES plants (id),
    grower_copy_id    INTEGER NOT NULL REFERENCES grower_copies (id),
    copy_receipt_id   INTEGER REFERENCES copy_receipts (id),
    report_id         INTEGER REFERENCES reports (id),
    imported_by       INTEGER NOT NULL REFERENCES users (id),
    imported_at       TEXT    NOT NULL,
    UNIQUE (file_fingerprint, sheet_name, row_number)
);

CREATE INDEX import_ledger_list_number ON import_ledger (list_number) WHERE list_number <> '';
CREATE INDEX import_ledger_plant ON import_ledger (plant_id);
