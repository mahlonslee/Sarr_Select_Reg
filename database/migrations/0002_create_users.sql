-- 0002: user accounts.
--
-- role:
--   grower     keeps their own collection, suggests stage changes
--   moderator  also maintains shared records and reviews requests
--   admin      also manages users, the Field Builder and site settings
--
-- Location is free text the grower writes (e.g. "North Georgia, USA").
-- It is shown publicly only when show_location = 1. The email address is
-- never shown publicly.

CREATE TABLE users (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    display_name    TEXT    NOT NULL,
    email           TEXT    NOT NULL UNIQUE,          -- always stored lower-case
    password_hash   TEXT    NOT NULL,
    role            TEXT    NOT NULL DEFAULT 'grower'
                            CHECK (role IN ('grower', 'moderator', 'admin')),
    location        TEXT,
    show_location   INTEGER NOT NULL DEFAULT 0 CHECK (show_location IN (0, 1)),
    growing_zone    TEXT,                             -- e.g. "USDA 8a"; free text for now
    is_blocked      INTEGER NOT NULL DEFAULT 0 CHECK (is_blocked IN (0, 1)),
    blocked_reason  TEXT,
    created_at      TEXT    NOT NULL,
    updated_at      TEXT,
    last_sign_in_at TEXT
);

CREATE INDEX idx_users_role ON users (role);
