-- 3.3.0: a catalogue item follows a page template, as a page does. The link and
-- the values of the fields of the template are kept in `cms_item_template`, one
-- row per item, and in its i18n table for the values written per language;
-- `cms_page_type.applies_to` says what a template applies to. It is null on every
-- template there is when this update runs, which reads as pages only.
--
-- Written to be replayable, valid on MySQL and MariaDB: the tables are created
-- when absent, the column after a look at `information_schema`, and a second
-- play changes nothing.

SET @cms_page_type_applies_to_column := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'cms_page_type' AND column_name = 'applies_to'
);

SET @cms_page_type_applies_to_add_column := IF(
    @cms_page_type_applies_to_column = 0,
    'ALTER TABLE `cms_page_type` ADD COLUMN `applies_to` LONGTEXT NULL AFTER `fields`',
    'DO 0'
);

PREPARE cms_page_type_applies_to_statement FROM @cms_page_type_applies_to_add_column;

EXECUTE cms_page_type_applies_to_statement;

DEALLOCATE PREPARE cms_page_type_applies_to_statement;

CREATE TABLE IF NOT EXISTS `cms_item_template`
(
    `id` INTEGER NOT NULL AUTO_INCREMENT,
    `item_type` VARCHAR(16) NOT NULL,
    `item_id` INTEGER NOT NULL,
    `page_type` VARCHAR(50) NOT NULL,
    `draft_fields` LONGTEXT,
    `fields` LONGTEXT,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE INDEX `unq_cms_item_template_item` (`item_type`, `item_id`),
    INDEX `idx_cms_item_template_page_type` (`page_type`)
) ENGINE=InnoDB CHARACTER SET='utf8mb4' COLLATE='utf8mb4_general_ci' ROW_FORMAT=DYNAMIC;

CREATE TABLE IF NOT EXISTS `cms_item_template_i18n`
(
    `id` INTEGER NOT NULL,
    `locale` VARCHAR(5) DEFAULT 'en_US' NOT NULL,
    `draft_translated_fields` LONGTEXT,
    `translated_fields` LONGTEXT,
    PRIMARY KEY (`id`,`locale`),
    CONSTRAINT `cms_item_template_i18n_fk_d17158`
        FOREIGN KEY (`id`)
        REFERENCES `cms_item_template` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET='utf8mb4' COLLATE='utf8mb4_general_ci' ROW_FORMAT=DYNAMIC;
