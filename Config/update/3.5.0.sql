-- 3.5.0: an import brings the images of the site it comes from. The library may
-- change a file it stores (an SVG is cleaned, a video converted), so
-- `cms_imported_media` keeps which image a file received became, by the SHA-256
-- of that file: the same archive imported again adds no image twice.
--
-- Written to be replayable, valid on MySQL and MariaDB: the table is created
-- when absent, and a second play changes nothing.

CREATE TABLE IF NOT EXISTS `cms_imported_media`
(
    `id` INTEGER NOT NULL AUTO_INCREMENT,
    `sha256` VARCHAR(64) NOT NULL,
    `image_id` INTEGER NOT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    PRIMARY KEY (`id`),
    UNIQUE INDEX `unq_cms_imported_media_sha256` (`sha256`)
) ENGINE=InnoDB CHARACTER SET='utf8mb4' COLLATE='utf8mb4_general_ci' ROW_FORMAT=DYNAMIC;
