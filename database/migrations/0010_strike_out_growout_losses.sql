-- 0010: Moderators and Admins can strike out a wrong growout loss entry.
--
-- Loss entries are still never edited or deleted. A struck-out entry stays
-- visible (crossed out, with who struck it, when and why) but no longer counts
-- towards the growout's total lost. All three columns are set together.
--
--   struck_by      the Moderator or Admin who struck it out, NULL while it counts
--   struck_at      when, as UTC text 'YYYY-MM-DD HH:MM:SS'
--   struck_reason  why, required when striking out

ALTER TABLE growout_losses ADD COLUMN struck_by INTEGER REFERENCES users (id);
ALTER TABLE growout_losses ADD COLUMN struck_at TEXT;
ALTER TABLE growout_losses ADD COLUMN struck_reason TEXT;
