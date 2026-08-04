-- =====================================================================
-- Migration 002
--
-- Run this ONCE in phpMyAdmin against an existing database, after
-- schema.sql + seed.sql. It is safe to re-run: every statement is
-- guarded or idempotent.
--
-- Adds:
--   1. `applications` table  - applications become editable data, not code
--   2. `samples.application` - per-sample application, set at upload and
--                              correctable on the review page
--   3. ISO-Reliability Partners company details in `settings`
-- =====================================================================

-- ---------------------------------------------------------------------
-- 1. Applications are now editable records
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `applications` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`       VARCHAR(40)  NOT NULL COMMENT 'slug used by limits + assets',
  `label`      VARCHAR(80)  NOT NULL,
  `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_applications_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed with the eight that used to be hardcoded. Existing rows win.
INSERT INTO `applications` (`code`, `label`, `sort_order`) VALUES
  ('diesel_engine', 'Diesel Engine',    10),
  ('gas_engine',    'Gas Engine',       20),
  ('hydraulic',     'Hydraulic System', 30),
  ('gearbox',       'Gearbox',          40),
  ('compressor',    'Compressor',       50),
  ('turbine',       'Turbine',          60),
  ('transformer',   'Transformer',      70),
  ('trunnion',      'Trunnion Bearing', 75),
  ('motor_bearing', 'Motor Bearing',    76),
  ('other',         'Other',            999)
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);

-- ---------------------------------------------------------------------
-- 2. Per-sample application
--    The application is chosen when the sample is uploaded and may be
--    corrected during review. NULL means "inherit from the unit".
-- ---------------------------------------------------------------------
SET @col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'samples' AND COLUMN_NAME = 'application'
);
SET @sql := IF(@col = 0,
  'ALTER TABLE `samples` ADD COLUMN `application` VARCHAR(40) DEFAULT NULL AFTER `asset_id`',
  'DO 0');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Optional label shown per sample, e.g. "Mill 2 Gearbox" when one PDF
-- covers several components.
SET @col2 := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'samples' AND COLUMN_NAME = 'component_label'
);
SET @sql2 := IF(@col2 = 0,
  'ALTER TABLE `samples` ADD COLUMN `component_label` VARCHAR(120) DEFAULT NULL AFTER `application`',
  'DO 0');
PREPARE s2 FROM @sql2; EXECUTE s2; DEALLOCATE PREPARE s2;

-- ---------------------------------------------------------------------
-- 2b. Applications are no longer a fixed ENUM
--     assets.application and limits.application were ENUMs limited to the
--     original eight codes, so saving a unit (or limit) with any newer or
--     custom application raised a database error and a 500. Widen them to
--     VARCHAR so editable applications work. Re-running is harmless.
-- ---------------------------------------------------------------------
ALTER TABLE `assets`
  MODIFY `application` VARCHAR(40) NOT NULL DEFAULT 'other';

ALTER TABLE `limits`
  MODIFY `application` VARCHAR(40) NOT NULL;

-- ---------------------------------------------------------------------
-- 3. Company details (ISO-Reliability Partners) for the report header
-- ---------------------------------------------------------------------
INSERT INTO `settings` (`key_name`, `value`) VALUES
  ('company_name',     'ISO-Reliability Partners (Pty) Ltd'),
  ('company_address1', 'Unit C7/C8 Germiston Motor City'),
  ('company_address2', 'Cnr Jack Street & Refinery Road'),
  ('company_address3', 'Germiston West, Gauteng, 1401, South Africa'),
  ('company_phone',    '+27 10 449 6414'),
  ('company_phone2',   '+27 64 940 3435'),
  ('company_email',    'info@iiso.co.za'),
  ('company_website',  'www.iiso.co.za'),
  ('report_prefix',    'ISO')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);
