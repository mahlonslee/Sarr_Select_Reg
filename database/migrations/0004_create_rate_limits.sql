-- 0004: rate-limit events (abuse protection).
--
-- Records attempts such as failed sign-ins or new registrations, so the site
-- can slow down password guessing and spam sign-ups. key_hash is a SHA-256
-- hash of the email address or visitor IP: the address itself is never stored.
-- Rows older than one day are deleted automatically (Core\RateLimiter).

CREATE TABLE rate_limits (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    action     TEXT NOT NULL,          -- e.g. 'sign_in_failed', 'register'
    key_hash   TEXT NOT NULL,
    created_at TEXT NOT NULL
);

CREATE INDEX idx_rate_limits_lookup ON rate_limits (action, key_hash, created_at);
