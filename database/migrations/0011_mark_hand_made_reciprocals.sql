-- 0011: Remember which reciprocal links a Moderator made by hand (DECISIONS D16).
--
-- The site links A × B with B × A on its own when the parent names match. A
-- Moderator can also link two crosses by hand, usually because the names were
-- typed differently. Editing a parent name used to drop every link; now a
-- link made by hand stays, and only links the site made itself are redone.
--
--   reciprocal_by_hand  1 when the current link was made by hand, else 0.
--                       Set on both crosses of the pair; 0 when there is no link.

ALTER TABLE directional_crosses
    ADD COLUMN reciprocal_by_hand INTEGER NOT NULL DEFAULT 0 CHECK (reciprocal_by_hand IN (0, 1));
