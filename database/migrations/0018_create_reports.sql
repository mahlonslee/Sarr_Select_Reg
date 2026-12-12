-- 0018: Notes and grow reports: dated entries about a grower copy (how this
-- plant does for this grower) or about a Growout (how the batch is doing).
--
-- One kind of record with two labels (D43). What a grow report contains
-- beyond its text is built from the owner's custom fields (record type
-- 'report'), not fixed here.
--
--   grower_copy_id     what it is about: a grower copy, or
--   growout_id         a Growout. Exactly one of the two is set.
--   kind               'note' or 'grow_report' (Reports\ReportKind; the list lives
--                      in the code, so there is no CHECK on it here)
--   report_date        the date it describes: 'YYYY', 'YYYY-MM' or 'YYYY-MM-DD'
--   report_date_approx 1 = approximate ("c. 2025")
--   body               the text; may be empty on a grow report whose custom
--                      fields say it all
--   is_public          1 = everyone may read it; 0 = its author, Moderators and
--                      Admins only (D44)
--   struck_at,         set together when a Moderator or Admin strikes the entry
--   struck_by,         out, with the reason (D42). The row stays; nothing is
--   struck_reason      deleted.
--   created_by         the author

CREATE TABLE reports (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    grower_copy_id      INTEGER REFERENCES grower_copies (id),
    growout_id          INTEGER REFERENCES growouts (id),
    kind                TEXT    NOT NULL,
    report_date         TEXT    NOT NULL,
    report_date_approx  INTEGER NOT NULL DEFAULT 0 CHECK (report_date_approx IN (0, 1)),
    body                TEXT,
    is_public           INTEGER NOT NULL DEFAULT 1 CHECK (is_public IN (0, 1)),
    struck_at           TEXT,
    struck_by           INTEGER REFERENCES users (id),
    struck_reason       TEXT,
    created_by          INTEGER NOT NULL REFERENCES users (id),
    created_at          TEXT    NOT NULL,
    updated_at          TEXT,
    -- About a copy or about a Growout, never both and never neither.
    CHECK ((grower_copy_id IS NULL) <> (growout_id IS NULL)),
    -- Struck out means all three are set, with a reason.
    CHECK ((struck_at IS NULL) = (struck_by IS NULL)),
    CHECK ((struck_at IS NULL) = (struck_reason IS NULL)),
    CHECK (struck_reason IS NULL OR struck_reason <> '')
);

CREATE INDEX idx_reports_grower_copy ON reports (grower_copy_id);
CREATE INDEX idx_reports_growout ON reports (growout_id);
