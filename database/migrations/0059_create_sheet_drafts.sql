-- 0059: the spreadsheets members are importing (My collection > Import a spreadsheet, D233, D235).
--
-- An import takes several pages: upload, match the columns, check the rows,
-- confirm. Between them the sheet's cells and the member's answers wait here.
-- A row lasts as long as the import: it is deleted when the plants are made,
-- when the member cancels or uploads another file, when the account is
-- closed, and otherwise after SheetDraftRepository::KEPT_DAYS. What an import
-- made is in the records themselves and in import_ledger (0047), not here.
--
--   user_id           the member; one import at a time
--   file_name         the file's name, for the member to read
--   file_fingerprint  the file's SHA-256 checksum, for the import ledger; the file itself is not kept
--   tables            JSON: every sheet of the file, its headings and its cells as text
--                     (GrowerSheets\SheetTable)
--   sheet_name        the sheet being imported
--   answers           JSON: which column is what, how dates are written, who reads the
--                     notes (GrowerSheets\SheetAnswers); NULL until the columns are matched
--   problems          JSON: row number => why the row cannot be imported, from the rehearsal
--   choices           JSON: row number => what the member chose for the row
--   updated_at        when it was last changed, UTC
--
-- Additive only: no existing row changes.

CREATE TABLE sheet_drafts (
    user_id           INTEGER PRIMARY KEY REFERENCES users (id),
    file_name         TEXT NOT NULL,
    file_fingerprint  TEXT NOT NULL CHECK (length(file_fingerprint) = 64),
    tables            TEXT NOT NULL,
    sheet_name        TEXT NOT NULL,
    answers           TEXT,
    problems          TEXT NOT NULL DEFAULT '{}',
    choices           TEXT NOT NULL DEFAULT '{}',
    updated_at        TEXT NOT NULL
);
