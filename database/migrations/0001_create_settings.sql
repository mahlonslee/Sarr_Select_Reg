-- 0001: site-wide settings.
--
-- A small key/value table for values an Admin can change without code,
-- for example which plant is featured on the Home page.
-- Never edit this file once applied; add a new numbered migration instead.

CREATE TABLE settings (
    setting_key TEXT PRIMARY KEY,
    value       TEXT,
    updated_at  TEXT NOT NULL
);
