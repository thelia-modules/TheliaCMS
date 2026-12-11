-- 3.1.0: the content screen shows the requests of a page as a thread, and the
-- model answers each one in a few lines (ADR 23). The ledger keeps that answer
-- in `reply`, null on the rows written before and on a row where the model
-- said nothing, and the ids of the sections the turn changed in
-- `changed_sections` (a JSON list, worked out by the server).
--
-- Written to be replayable, valid on MySQL and MariaDB: each step checks
-- `information_schema` first, and a second play changes nothing. The columns
-- go after `running_claim`, where a new install has them.

SET @cms_reply_column := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cms_page_generation' AND column_name = 'reply'
);

SET @cms_reply_add_column := IF(
    @cms_reply_column = 0,
    'ALTER TABLE `cms_page_generation` ADD COLUMN `reply` TEXT NULL AFTER `running_claim`',
    'DO 0'
);

PREPARE cms_reply_add_column_statement FROM @cms_reply_add_column;

EXECUTE cms_reply_add_column_statement;

DEALLOCATE PREPARE cms_reply_add_column_statement;

SET @cms_changed_sections_column := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cms_page_generation' AND column_name = 'changed_sections'
);

SET @cms_changed_sections_add_column := IF(
    @cms_changed_sections_column = 0,
    'ALTER TABLE `cms_page_generation` ADD COLUMN `changed_sections` LONGTEXT NULL AFTER `reply`',
    'DO 0'
);

PREPARE cms_changed_sections_add_column_statement FROM @cms_changed_sections_add_column;

EXECUTE cms_changed_sections_add_column_statement;

DEALLOCATE PREPARE cms_changed_sections_add_column_statement;
