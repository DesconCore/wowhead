-- AzerothCore step 2 fix, run after wowhead_r24_titles.sql.
--
-- The old r2 dump created the site titles table with a misspelled
-- French column, `titile_fr`. The code selects `title_fr` for the
-- French locale, so rename the column. The check below makes this
-- safe to run more than once: if the column is already renamed,
-- nothing happens.

SET @wowhead_has_typo := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'wowhead_site_titles'
      AND COLUMN_NAME = 'titile_fr'
);

SET @wowhead_fix_sql := IF(
    @wowhead_has_typo > 0,
    'ALTER TABLE `wowhead_site_titles` CHANGE `titile_fr` `title_fr` text NOT NULL',
    'SELECT ''wowhead_site_titles.title_fr already OK'' AS result'
);

PREPARE wowhead_fix_stmt FROM @wowhead_fix_sql;
EXECUTE wowhead_fix_stmt;
DEALLOCATE PREPARE wowhead_fix_stmt;
