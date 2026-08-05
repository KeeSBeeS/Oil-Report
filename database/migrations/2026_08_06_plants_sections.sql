-- =====================================================================
-- Migration: Plant + Section tiers (deepen the hierarchy)
--
-- Hierarchy becomes:  Client > Site > Plant > Section > Unit > Sample
-- Adds:  plants, sections tables; assets.plant_id + assets.section_id;
--        samples.plant_id + samples.section_id (denormalised for scoping);
--        access_grants.scope_type gains 'plant' and 'section'.
--
-- Run AFTER 2026_08_05_hierarchy_permissions.sql. Safe to run ONCE on an
-- existing database; existing units keep their site and simply have no plant
-- or section until you assign one. No data is moved or deleted.
--
--   mysql -u USER -p DBNAME < 2026_08_06_plants_sections.sql
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- plants: a subdivision of a site (e.g. a processing plant on a mine)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `plants` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `client_id`  INT UNSIGNED NOT NULL COMMENT 'denormalised from site',
  `site_id`    INT UNSIGNED NOT NULL,
  `name`       VARCHAR(160) NOT NULL,
  `code`       VARCHAR(40)  DEFAULT NULL,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_plant_name_per_site` (`site_id`,`name`),
  KEY `idx_plants_site` (`site_id`),
  KEY `idx_plants_client` (`client_id`),
  CONSTRAINT `fk_plants_site` FOREIGN KEY (`site_id`)
    REFERENCES `sites` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_plants_client` FOREIGN KEY (`client_id`)
    REFERENCES `clients` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- sections: a subdivision of a plant (e.g. crushing, milling, flotation)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sections` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `client_id`  INT UNSIGNED NOT NULL COMMENT 'denormalised from plant',
  `site_id`    INT UNSIGNED NOT NULL COMMENT 'denormalised from plant',
  `plant_id`   INT UNSIGNED NOT NULL,
  `name`       VARCHAR(160) NOT NULL,
  `code`       VARCHAR(40)  DEFAULT NULL,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_section_name_per_plant` (`plant_id`,`name`),
  KEY `idx_sections_plant` (`plant_id`),
  KEY `idx_sections_site` (`site_id`),
  KEY `idx_sections_client` (`client_id`),
  CONSTRAINT `fk_sections_plant` FOREIGN KEY (`plant_id`)
    REFERENCES `plants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_sections_site` FOREIGN KEY (`site_id`)
    REFERENCES `sites` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_sections_client` FOREIGN KEY (`client_id`)
    REFERENCES `clients` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- assets: place a unit within a plant + section
-- ---------------------------------------------------------------------
ALTER TABLE `assets`
  ADD COLUMN IF NOT EXISTS `plant_id`   INT UNSIGNED DEFAULT NULL AFTER `site_id`,
  ADD COLUMN IF NOT EXISTS `section_id` INT UNSIGNED DEFAULT NULL AFTER `plant_id`;
ALTER TABLE `assets` ADD KEY IF NOT EXISTS `idx_assets_plant`   (`plant_id`);
ALTER TABLE `assets` ADD KEY IF NOT EXISTS `idx_assets_section` (`section_id`);

-- ---------------------------------------------------------------------
-- samples: denormalise plant + section for cheap scope filtering
-- ---------------------------------------------------------------------
ALTER TABLE `samples`
  ADD COLUMN IF NOT EXISTS `plant_id`   INT UNSIGNED DEFAULT NULL AFTER `site_id`,
  ADD COLUMN IF NOT EXISTS `section_id` INT UNSIGNED DEFAULT NULL AFTER `plant_id`;
ALTER TABLE `samples` ADD KEY IF NOT EXISTS `idx_samples_plant`   (`plant_id`);
ALTER TABLE `samples` ADD KEY IF NOT EXISTS `idx_samples_section` (`section_id`);

-- ---------------------------------------------------------------------
-- access_grants: allow grants at the two new tiers
-- ---------------------------------------------------------------------
ALTER TABLE `access_grants`
  MODIFY COLUMN `scope_type` ENUM('client','site','plant','section','unit') NOT NULL;

SET FOREIGN_KEY_CHECKS = 1;
