-- =====================================================================
-- Oil Analysis Reporting Platform - Database Schema
-- MariaDB 10.4+ / MySQL 8.0+
-- Charset: utf8mb4 throughout
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- clients: the companies whose equipment is sampled
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `clients`;
CREATE TABLE `clients` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`            VARCHAR(160) NOT NULL,
  `contact_email`   VARCHAR(190) DEFAULT NULL,
  `contact_phone`   VARCHAR(60)  DEFAULT NULL,
  `address`         TEXT         DEFAULT NULL,
  `letterhead_path` VARCHAR(255) DEFAULT NULL COMMENT 'relative to storage/letterhead',
  `logo_path`       VARCHAR(255) DEFAULT NULL,
  `is_active`       TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_clients_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- sites: a client's physical locations (may span provinces / countries)
-- Every unit/asset belongs to one site.
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `sites`;
CREATE TABLE `sites` (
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
-- plants: a subdivision of a site
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `plants`;
CREATE TABLE `plants` (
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
-- sections: a subdivision of a plant. Units/assets belong to a section.
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `sections`;
CREATE TABLE `sections` (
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
-- users: admin / analyst / client_user
-- Access for client_user is driven by access_grants (see below); the
-- legacy client_id pin is kept as a primary-client hint and fallback.
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `client_id`        INT UNSIGNED DEFAULT NULL,
  `email`            VARCHAR(190) NOT NULL,
  `password_hash`    VARCHAR(255) NOT NULL,
  `full_name`        VARCHAR(160) NOT NULL,
  `role`             ENUM('admin','analyst','client_user') NOT NULL DEFAULT 'client_user',
  `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
  `must_change_pw`   TINYINT(1)   NOT NULL DEFAULT 0,
  `totp_secret`      VARCHAR(64)  DEFAULT NULL,
  `totp_enabled`     TINYINT(1)   NOT NULL DEFAULT 0,
  `failed_attempts`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until`     DATETIME     DEFAULT NULL,
  `last_login_at`    DATETIME     DEFAULT NULL,
  `last_login_ip`    VARBINARY(16) DEFAULT NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_users_email` (`email`),
  KEY `idx_users_client` (`client_id`),
  KEY `idx_users_role` (`role`),
  CONSTRAINT `fk_users_client` FOREIGN KEY (`client_id`)
    REFERENCES `clients` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- password_resets
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `password_resets`;
CREATE TABLE `password_resets` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`    INT UNSIGNED NOT NULL,
  `token_hash` CHAR(64)     NOT NULL COMMENT 'sha256 of raw token',
  `expires_at` DATETIME     NOT NULL,
  `used_at`    DATETIME     DEFAULT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_reset_token` (`token_hash`),
  KEY `idx_reset_user` (`user_id`),
  CONSTRAINT `fk_reset_user` FOREIGN KEY (`user_id`)
    REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- assets: the equipment being monitored
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `assets`;
CREATE TABLE `assets` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `client_id`      INT UNSIGNED NOT NULL,
  `site_id`        INT UNSIGNED DEFAULT NULL COMMENT 'sites.id - which location',
  `plant_id`       INT UNSIGNED DEFAULT NULL COMMENT 'plants.id',
  `section_id`     INT UNSIGNED DEFAULT NULL COMMENT 'sections.id - the unit''s section',
  `tag`            VARCHAR(80)  NOT NULL COMMENT 'client-side unit number',
  `description`    VARCHAR(255) DEFAULT NULL,
  `manufacturer`   VARCHAR(120) DEFAULT NULL,
  `model`          VARCHAR(120) DEFAULT NULL,
  `application`    VARCHAR(40)  NOT NULL DEFAULT 'other'
                   COMMENT 'applications.code - editable, not a fixed enum',
  `component_type` VARCHAR(80)  DEFAULT NULL,
  `oil_type`       VARCHAR(120) DEFAULT NULL,
  `oil_grade`      VARCHAR(60)  DEFAULT NULL,
  `sump_capacity_l` DECIMAL(8,2) DEFAULT NULL,
  `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_asset_tag_per_client` (`client_id`,`tag`),
  KEY `idx_assets_app` (`application`),
  KEY `idx_assets_site` (`site_id`),
  KEY `idx_assets_plant` (`plant_id`),
  KEY `idx_assets_section` (`section_id`),
  CONSTRAINT `fk_assets_client` FOREIGN KEY (`client_id`)
    REFERENCES `clients` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_assets_site` FOREIGN KEY (`site_id`)
    REFERENCES `sites` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_assets_plant` FOREIGN KEY (`plant_id`)
    REFERENCES `plants` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_assets_section` FOREIGN KEY (`section_id`)
    REFERENCES `sections` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- samples: one uploaded lab PDF
-- client_id denormalised for cheap tenancy scoping
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `samples`;
CREATE TABLE `samples` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `client_id`       INT UNSIGNED NOT NULL,
  `site_id`         INT UNSIGNED DEFAULT NULL COMMENT 'denormalised from asset for scope filtering',
  `plant_id`        INT UNSIGNED DEFAULT NULL COMMENT 'denormalised from asset',
  `section_id`      INT UNSIGNED DEFAULT NULL COMMENT 'denormalised from asset',
  `asset_id`        INT UNSIGNED DEFAULT NULL,
  `uploaded_by`     INT UNSIGNED DEFAULT NULL,
  `lab_name`        VARCHAR(120) DEFAULT NULL,
  `lab_sample_no`   VARCHAR(80)  DEFAULT NULL,
  `sample_date`     DATE         DEFAULT NULL,
  `received_date`   DATE         DEFAULT NULL,
  `machine_hours`   INT UNSIGNED DEFAULT NULL,
  `oil_hours`       INT UNSIGNED DEFAULT NULL,
  `oil_changed`     TINYINT(1)   NOT NULL DEFAULT 0,
  `original_name`   VARCHAR(255) NOT NULL,
  `stored_name`     VARCHAR(120) NOT NULL COMMENT 'uuid.pdf in storage/uploads',
  `file_size`       INT UNSIGNED NOT NULL DEFAULT 0,
  `file_sha256`     CHAR(64)     DEFAULT NULL,
  `page_count`      SMALLINT UNSIGNED DEFAULT NULL,
  `extracted_text`  MEDIUMTEXT   DEFAULT NULL,
  `extract_method`  ENUM('text','vision','manual') DEFAULT NULL,
  `status`          ENUM('uploaded','extracting','queued','processing',
                         'analysed','failed') NOT NULL DEFAULT 'uploaded',
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_samples_client` (`client_id`),
  KEY `idx_samples_site` (`site_id`),
  KEY `idx_samples_plant` (`plant_id`),
  KEY `idx_samples_section` (`section_id`),
  KEY `idx_samples_asset` (`asset_id`),
  KEY `idx_samples_status` (`status`),
  KEY `idx_samples_hash` (`file_sha256`),
  CONSTRAINT `fk_samples_client` FOREIGN KEY (`client_id`)
    REFERENCES `clients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_samples_site` FOREIGN KEY (`site_id`)
    REFERENCES `sites` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_samples_asset` FOREIGN KEY (`asset_id`)
    REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_samples_user` FOREIGN KEY (`uploaded_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- jobs: async work queue drained by cron/worker.php
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `jobs`;
CREATE TABLE `jobs` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sample_id`    INT UNSIGNED NOT NULL,
  `type`         ENUM('analyse','render_pdf') NOT NULL DEFAULT 'analyse',
  `status`       ENUM('queued','running','done','failed') NOT NULL DEFAULT 'queued',
  `attempts`     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 3,
  `available_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `locked_at`    DATETIME     DEFAULT NULL,
  `locked_by`    VARCHAR(64)  DEFAULT NULL,
  `last_error`   TEXT         DEFAULT NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_jobs_claim` (`status`,`available_at`),
  KEY `idx_jobs_sample` (`sample_id`),
  CONSTRAINT `fk_jobs_sample` FOREIGN KEY (`sample_id`)
    REFERENCES `samples` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- reports: the generated analysis + review workflow
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `reports`;
CREATE TABLE `reports` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `sample_id`        INT UNSIGNED NOT NULL,
  `client_id`        INT UNSIGNED NOT NULL,
  `report_no`        VARCHAR(40)  DEFAULT NULL,
  `severity`         ENUM('normal','monitor','caution','critical') NOT NULL DEFAULT 'normal',
  `analysis_json`    LONGTEXT     DEFAULT NULL COMMENT 'validated structured output',
  `analyst_notes`    TEXT         DEFAULT NULL,
  `pdf_path`         VARCHAR(255) DEFAULT NULL,
  `status`           ENUM('draft','pending_review','approved','released','archived')
                     NOT NULL DEFAULT 'draft',
  `reviewed_by`      INT UNSIGNED DEFAULT NULL,
  `reviewed_at`      DATETIME     DEFAULT NULL,
  `released_at`      DATETIME     DEFAULT NULL,
  -- provenance / audit of the AI call
  `ai_model`         VARCHAR(80)  DEFAULT NULL,
  `prompt_version`   VARCHAR(20)  DEFAULT NULL,
  `raw_response`     LONGTEXT     DEFAULT NULL,
  `tokens_prompt`    INT UNSIGNED DEFAULT NULL,
  `tokens_output`    INT UNSIGNED DEFAULT NULL,
  `text_sha256`      CHAR(64)     DEFAULT NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_report_sample` (`sample_id`),
  UNIQUE KEY `uniq_report_no` (`report_no`),
  KEY `idx_reports_client_status` (`client_id`,`status`),
  KEY `idx_reports_severity` (`severity`),
  CONSTRAINT `fk_reports_sample` FOREIGN KEY (`sample_id`)
    REFERENCES `samples` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reports_client` FOREIGN KEY (`client_id`)
    REFERENCES `clients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reports_reviewer` FOREIGN KEY (`reviewed_by`)
    REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- limits: condemning / caution thresholds.
-- client_id NULL = global default. Client-specific rows override.
-- Evaluation happens in PHP, never in the model.
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `limits`;
CREATE TABLE `limits` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `client_id`      INT UNSIGNED DEFAULT NULL,
  `application`    VARCHAR(40)  NOT NULL
                   COMMENT 'applications.code - editable, not a fixed enum',
  `parameter`      VARCHAR(60)  NOT NULL COMMENT 'Fe, Cu, Si, visc40, tbn, water_pct ...',
  `category`       ENUM('wear_metal','contaminant','additive','fluid_property') NOT NULL,
  `unit`           VARCHAR(20)  NOT NULL DEFAULT 'ppm',
  `direction`      ENUM('upper','lower','band') NOT NULL DEFAULT 'upper',
  `caution_min`    DECIMAL(12,4) DEFAULT NULL,
  `caution_max`    DECIMAL(12,4) DEFAULT NULL,
  `critical_min`   DECIMAL(12,4) DEFAULT NULL,
  `critical_max`   DECIMAL(12,4) DEFAULT NULL,
  `source`         VARCHAR(120) DEFAULT NULL COMMENT 'e.g. ASTM D7720 / OEM manual',
  `notes`          VARCHAR(255) DEFAULT NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_limit` (`client_id`,`application`,`parameter`),
  KEY `idx_limits_lookup` (`application`,`parameter`),
  CONSTRAINT `fk_limits_client` FOREIGN KEY (`client_id`)
    REFERENCES `clients` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- settings: key/value app config editable from the admin UI
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `settings`;
CREATE TABLE `settings` (
  `key_name`   VARCHAR(80)  NOT NULL,
  `value`      TEXT         DEFAULT NULL,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- audit_log
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `audit_log`;
CREATE TABLE `audit_log` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`     INT UNSIGNED DEFAULT NULL,
  `client_id`   INT UNSIGNED DEFAULT NULL,
  `action`      VARCHAR(80)  NOT NULL,
  `entity`      VARCHAR(60)  DEFAULT NULL,
  `entity_id`   INT UNSIGNED DEFAULT NULL,
  `detail`      TEXT         DEFAULT NULL,
  `ip`          VARBINARY(16) DEFAULT NULL,
  `user_agent`  VARCHAR(255) DEFAULT NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_entity` (`entity`,`entity_id`),
  KEY `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- access_grants: hierarchical permission matrix.
-- Each row grants a user access to everything under one node. Inheritance
-- is downward: a client grant covers all its sites/units/samples, a site
-- grant all its units/samples, a unit grant that unit + its samples.
-- Staff (admin/analyst) ignore this table - they see everything.
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `access_grants`;
CREATE TABLE `access_grants` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NOT NULL,
  `scope_type`   ENUM('client','site','plant','section','unit') NOT NULL,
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

-- ---------------------------------------------------------------------
-- rate_limits: throttle logins and uploads
-- ---------------------------------------------------------------------
DROP TABLE IF EXISTS `rate_limits`;
CREATE TABLE `rate_limits` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `bucket`      VARCHAR(120) NOT NULL COMMENT 'e.g. login:1.2.3.4 or upload:user:5',
  `hits`        INT UNSIGNED NOT NULL DEFAULT 1,
  `window_start` DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_bucket` (`bucket`),
  KEY `idx_rl_window` (`window_start`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
