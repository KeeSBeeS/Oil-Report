-- =====================================================================
-- Seed data
-- Default admin login:  admin@example.com  /  ChangeMe!2026
-- CHANGE THIS IMMEDIATELY AFTER FIRST LOGIN.
-- =====================================================================

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
-- Demo client
-- ---------------------------------------------------------------------
INSERT INTO `clients` (`id`,`name`,`contact_email`,`is_active`) VALUES
  (1,'Demo Client (Pty) Ltd','ops@democlient.co.za',1);

-- A default site for the demo client (units are assigned to sites).
INSERT INTO `sites` (`id`,`client_id`,`name`,`country`,`is_active`) VALUES
  (1,1,'Main Site','South Africa',1);

-- ---------------------------------------------------------------------
-- Admin user. Hash below is password_hash('ChangeMe!2026', PASSWORD_DEFAULT)
-- Regenerate your own with:  php -r "echo password_hash('yourpw', PASSWORD_DEFAULT);"
-- ---------------------------------------------------------------------
INSERT INTO `users`
  (`id`,`client_id`,`email`,`password_hash`,`full_name`,`role`,`is_active`,`must_change_pw`)
VALUES
  (1, NULL, 'admin@example.com',
   '$2y$12$It3VZ1MytNW/5KJ.QC3NQ.iWXN9fMiz1i0mP0BUsfp545Y0krECdG',
   'System Administrator','admin',1,1);

-- ---------------------------------------------------------------------
-- Application settings
-- ---------------------------------------------------------------------
INSERT INTO `settings` (`key_name`,`value`) VALUES
  ('company_name','Your Lubrication Services'),
  ('company_email','reports@yourcompany.co.za'),
  ('company_phone','+27 00 000 0000'),
  ('report_prefix','OA'),
  ('report_next_no','1001'),
  ('require_review','1'),
  ('ai_model','gpt-4o'),
  ('prompt_version','v1.0');

-- =====================================================================
-- LIMITS
-- Global defaults (client_id NULL). These are widely-used starting
-- points drawn from common industry practice and OEM guidance.
-- --------------------------------------------------------------------
-- IMPORTANT: these are GENERIC baselines, not authoritative condemning
-- limits for your equipment. Per ASTM D7720, limits should be derived
-- statistically from your own fleet population, or taken from the OEM
-- manual. Review and override every value before production use.
-- =====================================================================

-- ---------- DIESEL ENGINE ----------
INSERT INTO `limits`
 (`client_id`,`application`,`parameter`,`category`,`unit`,`direction`,
  `caution_max`,`critical_max`,`caution_min`,`critical_min`,`source`,`notes`) VALUES
 (NULL,'diesel_engine','Fe','wear_metal','ppm','upper',   60,  100, NULL,NULL,'Generic baseline','Liners, rings, camshaft'),
 (NULL,'diesel_engine','Cu','wear_metal','ppm','upper',   30,   60, NULL,NULL,'Generic baseline','Bearings, bushings, cooler'),
 (NULL,'diesel_engine','Pb','wear_metal','ppm','upper',   25,   50, NULL,NULL,'Generic baseline','Bearing overlay'),
 (NULL,'diesel_engine','Cr','wear_metal','ppm','upper',   15,   25, NULL,NULL,'Generic baseline','Ring plating'),
 (NULL,'diesel_engine','Al','wear_metal','ppm','upper',   20,   40, NULL,NULL,'Generic baseline','Pistons'),
 (NULL,'diesel_engine','Sn','wear_metal','ppm','upper',   12,   25, NULL,NULL,'Generic baseline','Bearing overlay'),
 (NULL,'diesel_engine','Ni','wear_metal','ppm','upper',    8,   15, NULL,NULL,'Generic baseline','Valve/turbo alloys'),
 (NULL,'diesel_engine','Si','contaminant','ppm','upper',   20,   40, NULL,NULL,'Generic baseline','Dirt ingress - check air filtration'),
 (NULL,'diesel_engine','Na','contaminant','ppm','upper',   30,   60, NULL,NULL,'Generic baseline','Coolant indicator'),
 (NULL,'diesel_engine','K','contaminant','ppm','upper',    20,   40, NULL,NULL,'Generic baseline','Coolant indicator'),
 (NULL,'diesel_engine','water_pct','contaminant','%','upper', 0.10, 0.25, NULL,NULL,'ASTM D6304 practice','Free/emulsified water'),
 (NULL,'diesel_engine','fuel_dilution_pct','contaminant','%','upper', 3.0, 5.0, NULL,NULL,'Generic baseline','Injector/pump leakage'),
 (NULL,'diesel_engine','soot_pct','contaminant','%','upper', 2.0,  3.0, NULL,NULL,'Generic baseline','Combustion efficiency'),
 (NULL,'diesel_engine','visc100','fluid_property','cSt','band', NULL,NULL,NULL,NULL,'ASTM D445','±10% caution / ±20% critical vs new oil'),
 (NULL,'diesel_engine','tbn','fluid_property','mgKOH/g','lower', NULL,NULL, 4.0, 2.5,'ASTM D2896','Reserve alkalinity'),
 (NULL,'diesel_engine','oxidation','fluid_property','Abs/cm','upper', 20,  30, NULL,NULL,'ASTM E2412','FTIR oxidation'),
 (NULL,'diesel_engine','nitration','fluid_property','Abs/cm','upper', 20,  30, NULL,NULL,'ASTM E2412','FTIR nitration');

-- ---------- HYDRAULIC ----------
INSERT INTO `limits`
 (`client_id`,`application`,`parameter`,`category`,`unit`,`direction`,
  `caution_max`,`critical_max`,`caution_min`,`critical_min`,`source`,`notes`) VALUES
 (NULL,'hydraulic','Fe','wear_metal','ppm','upper',   20,   40, NULL,NULL,'Generic baseline','Pump/valve wear'),
 (NULL,'hydraulic','Cu','wear_metal','ppm','upper',   15,   30, NULL,NULL,'Generic baseline','Bushings, cooler'),
 (NULL,'hydraulic','Cr','wear_metal','ppm','upper',    8,   15, NULL,NULL,'Generic baseline','Rod plating'),
 (NULL,'hydraulic','Al','wear_metal','ppm','upper',   10,   20, NULL,NULL,'Generic baseline','Pump components'),
 (NULL,'hydraulic','Si','contaminant','ppm','upper',   15,   25, NULL,NULL,'Generic baseline','Dirt - check breathers/seals'),
 (NULL,'hydraulic','water_ppm','contaminant','ppm','upper', 200,  500, NULL,NULL,'ASTM D6304','Karl Fischer'),
 (NULL,'hydraulic','iso_code','contaminant','ISO','upper', NULL,NULL,NULL,NULL,'ISO 4406:2021','Target typically 18/16/13 or cleaner'),
 (NULL,'hydraulic','visc40','fluid_property','cSt','band', NULL,NULL,NULL,NULL,'ASTM D445','±10% caution / ±20% critical vs new oil'),
 (NULL,'hydraulic','an','fluid_property','mgKOH/g','upper', 0.50, 1.00, NULL,NULL,'ASTM D664','Acid number rise over new oil');

-- ---------- GEARBOX ----------
INSERT INTO `limits`
 (`client_id`,`application`,`parameter`,`category`,`unit`,`direction`,
  `caution_max`,`critical_max`,`caution_min`,`critical_min`,`source`,`notes`) VALUES
 (NULL,'gearbox','Fe','wear_metal','ppm','upper',  100,  200, NULL,NULL,'Generic baseline','Gear/bearing wear'),
 (NULL,'gearbox','Cu','wear_metal','ppm','upper',   40,   80, NULL,NULL,'Generic baseline','Bearing cages, bushings'),
 (NULL,'gearbox','Cr','wear_metal','ppm','upper',   15,   30, NULL,NULL,'Generic baseline','Bearing races'),
 (NULL,'gearbox','Si','contaminant','ppm','upper',   25,   50, NULL,NULL,'Generic baseline','Dirt ingress'),
 (NULL,'gearbox','water_ppm','contaminant','ppm','upper', 500, 1000, NULL,NULL,'ASTM D6304','Karl Fischer'),
 (NULL,'gearbox','visc40','fluid_property','cSt','band', NULL,NULL,NULL,NULL,'ASTM D445','±10% caution / ±20% critical vs new oil'),
 (NULL,'gearbox','an','fluid_property','mgKOH/g','upper', 1.00, 2.00, NULL,NULL,'ASTM D664','Acid number');

-- ---------- COMPRESSOR ----------
INSERT INTO `limits`
 (`client_id`,`application`,`parameter`,`category`,`unit`,`direction`,
  `caution_max`,`critical_max`,`caution_min`,`critical_min`,`source`,`notes`) VALUES
 (NULL,'compressor','Fe','wear_metal','ppm','upper',   25,   50, NULL,NULL,'Generic baseline',NULL),
 (NULL,'compressor','Cu','wear_metal','ppm','upper',   20,   40, NULL,NULL,'Generic baseline','Cooler tubes'),
 (NULL,'compressor','Si','contaminant','ppm','upper',   15,   30, NULL,NULL,'Generic baseline','Intake filtration'),
 (NULL,'compressor','water_ppm','contaminant','ppm','upper', 300,  600, NULL,NULL,'ASTM D6304','Condensate carryover'),
 (NULL,'compressor','visc40','fluid_property','cSt','band', NULL,NULL,NULL,NULL,'ASTM D445','±10% / ±20%'),
 (NULL,'compressor','an','fluid_property','mgKOH/g','upper', 0.50, 1.00, NULL,NULL,'ASTM D664','Oxidation by-products');

-- ---------- TURBINE ----------
INSERT INTO `limits`
 (`client_id`,`application`,`parameter`,`category`,`unit`,`direction`,
  `caution_max`,`critical_max`,`caution_min`,`critical_min`,`source`,`notes`) VALUES
 (NULL,'turbine','Fe','wear_metal','ppm','upper',   10,   20, NULL,NULL,'Generic baseline',NULL),
 (NULL,'turbine','Cu','wear_metal','ppm','upper',   10,   20, NULL,NULL,'Generic baseline',NULL),
 (NULL,'turbine','Si','contaminant','ppm','upper',   10,   20, NULL,NULL,'Generic baseline',NULL),
 (NULL,'turbine','water_ppm','contaminant','ppm','upper', 150,  300, NULL,NULL,'ASTM D6304',NULL),
 (NULL,'turbine','iso_code','contaminant','ISO','upper', NULL,NULL,NULL,NULL,'ISO 4406:2021','Target 16/14/11 typical'),
 (NULL,'turbine','visc40','fluid_property','cSt','band', NULL,NULL,NULL,NULL,'ASTM D445','±5% caution / ±10% critical'),
 (NULL,'turbine','an','fluid_property','mgKOH/g','upper', 0.30, 0.50, NULL,NULL,'ASTM D664',NULL),
 (NULL,'turbine','rpvot_pct','fluid_property','%','lower', NULL,NULL, 50,  25,'ASTM D2272','% of new oil RPVOT retained');

-- ---------- TRANSFORMER ----------
INSERT INTO `limits`
 (`client_id`,`application`,`parameter`,`category`,`unit`,`direction`,
  `caution_max`,`critical_max`,`caution_min`,`critical_min`,`source`,`notes`) VALUES
 (NULL,'transformer','water_ppm','contaminant','ppm','upper',  25,   35, NULL,NULL,'IEC 60422 guidance','Moisture in oil'),
 (NULL,'transformer','an','fluid_property','mgKOH/g','upper', 0.15, 0.30, NULL,NULL,'ASTM D974','Acidity'),
 (NULL,'transformer','bdv_kv','fluid_property','kV','lower', NULL,NULL,  40,   30,'ASTM D877/D1816','Breakdown voltage'),
 (NULL,'transformer','ift_mn_m','fluid_property','mN/m','lower',NULL,NULL, 25,   20,'ASTM D971','Interfacial tension');

-- ---------- GAS ENGINE ----------
INSERT INTO `limits`
 (`client_id`,`application`,`parameter`,`category`,`unit`,`direction`,
  `caution_max`,`critical_max`,`caution_min`,`critical_min`,`source`,`notes`) VALUES
 (NULL,'gas_engine','Fe','wear_metal','ppm','upper',   40,   75, NULL,NULL,'Generic baseline',NULL),
 (NULL,'gas_engine','Cu','wear_metal','ppm','upper',   20,   40, NULL,NULL,'Generic baseline',NULL),
 (NULL,'gas_engine','Pb','wear_metal','ppm','upper',   20,   40, NULL,NULL,'Generic baseline',NULL),
 (NULL,'gas_engine','Si','contaminant','ppm','upper',   15,   30, NULL,NULL,'Generic baseline',NULL),
 (NULL,'gas_engine','water_pct','contaminant','%','upper', 0.10, 0.20, NULL,NULL,'ASTM D6304',NULL),
 (NULL,'gas_engine','visc40','fluid_property','cSt','band', NULL,NULL,NULL,NULL,'ASTM D445','±10% / ±20%'),
 (NULL,'gas_engine','tbn','fluid_property','mgKOH/g','lower', NULL,NULL, 2.5,  1.5,'ASTM D2896',NULL),
 (NULL,'gas_engine','an','fluid_property','mgKOH/g','upper', 1.50, 2.50, NULL,NULL,'ASTM D664',NULL),
 (NULL,'gas_engine','nitration','fluid_property','Abs/cm','upper', 25,  40, NULL,NULL,'ASTM E2412',NULL);
