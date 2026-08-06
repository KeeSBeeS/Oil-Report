-- =====================================================================
-- Migration: Site tier + hierarchical permission matrix
-- Adds:  sites, assets.site_id, samples.site_id, access_grants
-- Backfills a default site per client, attaches existing assets/samples,
-- and converts every pinned client_user into a client-level grant so
-- existing access is preserved exactly.
--
-- Safe to run ONCE on an existing database. Uses IF NOT EXISTS / INSERT
-- IGNORE so a re-run does no harm, but foreign-key ADDs are not guarded -
-- if a re-run errors on an existing constraint, that is expected and can
-- be ignored.
--
-- MariaDB 10.4+ / MySQL 8.0+.  Import from phpMyAdmin or:
--   mysql -u USER -p DBNAME < 2026_08_05_hierarchy_permissions.sql
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- sites: a client's physical locations (a client may have many, across
-- provinces or countries). Each unit/asset belongs to one site.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sites` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `client_id`    INT UNSIGNED NOT NULL,
  `name`         VARCHAR(160) NOT NULL,
  `code`         VARCHAR(40)  DEFAULT NULL COMMENT 'optional short site code',
  `country`      VARCHAR(80)  DEFAULT NULL,
  `region`       VARCHAR(120) DEFAULT NULL COMMENT 'province / state',
  `city`         VARCHAR(120) DEFAULT NULL,
  `address`      TEXT         DEFAULT NULL,
  `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_site_name_per_client` (`client_id`,`name`),
  KEY `idx_sites_client` (`client_id`),
  CONSTRAINT `fk_sites_client` FOREIGN KEY (`client_id`)
    REFERENCES `clients` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- assets.site_id : which site the unit lives at
-- ---------------------------------------------------------------------
ALTER TABLE `assets`
  ADD COLUMN IF NOT EXISTS `site_id` INT UNSIGNED DEFAULT NULL AFTER `client_id`;
ALTER TABLE `assets`
  ADD KEY IF NOT EXISTS `idx_assets_site` (`site_id`);

-- ---------------------------------------------------------------------
-- samples.site_id : denormalised from the unit for cheap scope filtering
-- ---------------------------------------------------------------------
ALTER TABLE `samples`
  ADD COLUMN IF NOT EXISTS `site_id` INT UNSIGNED DEFAULT NULL AFTER `client_id`;
ALTER TABLE `samples`
  ADD KEY IF NOT EXISTS `idx_samples_site` (`site_id`);

-- ---------------------------------------------------------------------
-- access_grants: THE permission matrix.
-- One row grants a user access to everything under a node in the
-- hierarchy. scope_type says which tier, scope_id is that row's id in
-- clients / sites / assets. Inheritance is downward and implicit:
--   client grant  -> all sites + units + samples of that client
--   site grant    -> all units + samples at that site
--   unit grant    -> that unit + its samples
-- access_level is reserved for a future 'manage' capability; today every
-- grant is read/view access.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `access_grants` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NOT NULL,
  `scope_type`   ENUM('client','site','unit') NOT NULL,
  `scope_id`     INT UNSIGNED NOT NULL COMMENT 'clients.id / sites.id / assets.id',
  `access_level` ENUM('view','manage') NOT NULL DEFAULT 'view',
  `granted_by`   INT UNSIGNED DEFAULT NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_grant` (`user_id`,`scope_type`,`scope_id`),
  KEY `idx_grant_user` (`user_id`),
  KEY `idx_grant_node` (`scope_type`,`scope_id`),
  CONSTRAINT `fk_grant_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_grant_grantor` FOREIGN KEY (`granted_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- BACKFILL
-- =====================================================================

-- 1) One default "Main Site" per client that has none yet.
INSERT INTO `sites` (`client_id`, `name`, `country`)
SELECT c.`id`, 'Main Site', 'South Africa'
  FROM `clients` c
 WHERE NOT EXISTS (SELECT 1 FROM `sites` s WHERE s.`client_id` = c.`id`);

-- 2) Attach every unattached unit to its client's earliest site.
UPDATE `assets` a
  JOIN (SELECT `client_id`, MIN(`id`) AS site_id FROM `sites` GROUP BY `client_id`) ds
    ON ds.`client_id` = a.`client_id`
   SET a.`site_id` = ds.`site_id`
 WHERE a.`site_id` IS NULL;

-- 3) Denormalise site_id onto existing samples from their unit.
UPDATE `samples` s
  JOIN `assets` a ON a.`id` = s.`asset_id`
   SET s.`site_id` = a.`site_id`
 WHERE s.`site_id` IS NULL AND a.`site_id` IS NOT NULL;

-- 4) Preserve current access: every active client_user pinned to a client
--    becomes a client-level view grant. (Their old users.client_id pin
--    still works as a fallback, but this makes the new model authoritative.)
INSERT IGNORE INTO `access_grants` (`user_id`, `scope_type`, `scope_id`, `access_level`)
SELECT u.`id`, 'client', u.`client_id`, 'view'
  FROM `users` u
 WHERE u.`role` = 'client_user' AND u.`client_id` IS NOT NULL;

SET FOREIGN_KEY_CHECKS = 1;
