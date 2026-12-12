-- 0006: owner-defined fields (the Field Builder) and their stored values.
--
-- field_definitions: one row per custom field on a kind of record.
--   record_type  which kind of record: directional_cross, seed_cross, growout,
--                plant, grower_copy, report (the list lives in Fields\RecordType;
--                there is no CHECK here so a new kind needs no table rebuild)
--   field_key    stable machine name made from the first label; never changes,
--                so renaming a field's label never breaks stored values
--   input_type   short_text, long_text, whole_number, decimal, yes_no,
--                partial_date, dropdown, multi_select (see Fields\InputType)
--   depends_on_field_id  for a dropdown whose list depends on another list:
--                the field on the same form that supplies the parent choice
--   is_public    0 = shown only to the record's owner, Moderators and Admins
--
-- field_values: the value of one custom field for one record. Which column is
-- used depends on the input type:
--   value_text       short/long text, yes_no ('yes'/'no'), partial_date ('2024', '2024-04', '2024-04-05')
--   value_number     whole_number, decimal
--   value_option_id  dropdown
--   value_approx     partial_date: 1 = approximate ("c. 2024")
--   multi_select choices are rows in field_value_options.

CREATE TABLE field_definitions (
    id                  INTEGER PRIMARY KEY AUTOINCREMENT,
    record_type         TEXT    NOT NULL,
    field_key           TEXT    NOT NULL,
    label               TEXT    NOT NULL,
    help_text           TEXT,
    input_type          TEXT    NOT NULL,
    option_list_id      INTEGER REFERENCES option_lists (id),
    depends_on_field_id INTEGER REFERENCES field_definitions (id),
    section             TEXT,
    sort_order          INTEGER NOT NULL,
    is_required         INTEGER NOT NULL DEFAULT 0 CHECK (is_required IN (0, 1)),
    is_public           INTEGER NOT NULL DEFAULT 1 CHECK (is_public IN (0, 1)),
    is_active           INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at          TEXT    NOT NULL,
    updated_at          TEXT,
    UNIQUE (record_type, field_key)
);

CREATE INDEX idx_field_definitions_type ON field_definitions (record_type, sort_order);

CREATE TABLE field_values (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    field_id        INTEGER NOT NULL REFERENCES field_definitions (id),
    record_id       INTEGER NOT NULL,
    value_text      TEXT,
    value_number    REAL,
    value_option_id INTEGER REFERENCES option_items (id),
    value_approx    INTEGER NOT NULL DEFAULT 0 CHECK (value_approx IN (0, 1)),
    updated_by      INTEGER REFERENCES users (id),
    updated_at      TEXT    NOT NULL,
    UNIQUE (field_id, record_id)
);

CREATE INDEX idx_field_values_record ON field_values (record_id, field_id);
CREATE INDEX idx_field_values_option ON field_values (value_option_id);

CREATE TABLE field_value_options (
    field_value_id INTEGER NOT NULL REFERENCES field_values (id) ON DELETE CASCADE,
    option_item_id INTEGER NOT NULL REFERENCES option_items (id),
    PRIMARY KEY (field_value_id, option_item_id)
);

CREATE INDEX idx_field_value_options_item ON field_value_options (option_item_id);
