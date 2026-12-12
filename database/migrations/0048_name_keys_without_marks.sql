-- 0048: plant name keys without quotation marks (DECISIONS D166;
-- docs/NAME_MARKS_PLAN.md sections 2 and 7).
--
-- From now on plants.name_key is the key of the plain name, the stored name
-- with its quotation marks taken out (Plants\PlantName::key()), so "Same
-- name", the name rule from Cultivar upward and the search compare names
-- without marks, and a plant moving up a stage never starts or stops matching
-- another. The names themselves do not change: the site's marks stay in
-- plants.name, by stage.
--
-- Only keys holding a mark are rewritten. On the real site that is one plant
-- (SARR-000003, 'sarracenia xmoorei "yellow hornet"'). The marks are taken out
-- here in plain SQL, which cannot judge every mark the way Core\NameMarks
-- does: every double mark and opening single mark goes, and a straight or
-- curly single mark next to a space, a bracket or an end. An apostrophe inside
-- a word stays. tools\check-integrity.php proves afterwards that every key is
-- the one PlantName::key() gives; a key it lists is put right by a later
-- migration, never by hand.
--
-- Nothing else is changed: no name, no updated_at, no change-log line.

UPDATE plants
SET name_key = trim(
    -- 3. Spaces tidied where a mark stood between two.
    replace(replace(
    -- 2. Single marks next to a space or a bracket; one inside a word is an apostrophe.
    replace(replace(replace(replace(replace(replace(replace(replace(
    -- 1. Double marks and opening single marks, wherever they are.
    replace(replace(replace(replace(replace(
        name_key,
        '"', ''), '“', ''), '”', ''), '„', ''), '‘', ''),
        ' ''', ' '), ''' ', ' '), '(''', '('), ''')', ')'),
        ' ’', ' '), '’ ', ' '), '(’', '('), '’)', ')'),
        '  ', ' '), '  ', ' '),
    -- 4. Marks left at either end.
    ' ''’'
)
WHERE name_key GLOB '*["“”„‘’'']*';
