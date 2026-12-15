-- =====================================================================
--  AYUDA-CHECK upgrade v2 (run ONCE on an existing v1 database)
--  Adds: Organization Settings, Residency Verification, address fields.
--  Additive only: no table is dropped and no record is deleted.
--
--  phpMyAdmin: select the ayuda_check database > Import > this file > Go
--  Command line: mysql -u root -p ayuda_check < database/upgrade_v2.sql
--  Fresh installs do NOT need this file (ayuda_check.sql already includes it).
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+08:00';

-- Address fields used for residency checks
ALTER TABLE users
  ADD COLUMN municipality VARCHAR(100) NULL AFTER barangay,
  ADD COLUMN province VARCHAR(100) NULL AFTER municipality;

ALTER TABLE applications
  ADD COLUMN municipality VARCHAR(100) NULL AFTER barangay,
  ADD COLUMN province VARCHAR(100) NULL AFTER municipality;

-- Per-program residency requirement (existing programs keep 'none' = unchanged behavior)
ALTER TABLE programs
  ADD COLUMN residency_requirement ENUM('none','coverage','document') NOT NULL DEFAULT 'none' AFTER slots;

-- Marks which required document is the proof of residency
ALTER TABLE required_documents
  ADD COLUMN is_residency_proof TINYINT(1) NOT NULL DEFAULT 0 AFTER check_name;

-- Validation results can now include the automated residency check
ALTER TABLE validation_results MODIFY check_type ENUM('criterion','document','residency') NOT NULL;

-- activity_logs doubles as the audit log; organization changes need longer details
ALTER TABLE activity_logs MODIFY details TEXT NULL;

-- One row per installation (each barangay runs its own database)
CREATE TABLE IF NOT EXISTS organization_settings (
  setting_id                    TINYINT UNSIGNED NOT NULL,
  org_name                      VARCHAR(150) NOT NULL DEFAULT '',
  municipality                  VARCHAR(100) NOT NULL DEFAULT '',
  province                      VARCHAR(100) NOT NULL DEFAULT '',
  service_coverage              TEXT         NULL,
  office_address                VARCHAR(255) NULL,
  contact_phone                 VARCHAR(40)  NULL,
  contact_email                 VARCHAR(120) NULL,
  accepted_residency_documents  TEXT         NULL,
  updated_by                    INT UNSIGNED NULL,
  updated_at                    DATETIME     NULL,
  PRIMARY KEY (setting_id),
  CONSTRAINT chk_org_single_row CHECK (setting_id = 1),
  CONSTRAINT fk_org_updated_by FOREIGN KEY (updated_by) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Empty identity: the Barangay Captain fills it in under Organization Settings
INSERT IGNORE INTO organization_settings (setting_id, org_name, municipality, province, accepted_residency_documents)
VALUES (1, '', '', '', 'Certificate of Residency\nBarangay Clearance\nValid ID with current address');

-- Human residency verification recorded by the Secretary (append-only)
CREATE TABLE IF NOT EXISTS residency_verifications (
  residency_id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id         INT UNSIGNED NOT NULL,
  declared_address       VARCHAR(255) NOT NULL,
  declared_barangay      VARCHAR(100) NULL,
  declared_municipality  VARCHAR(100) NULL,
  declared_province      VARCHAR(100) NULL,
  coverage_result        ENUM('within','outside') NOT NULL,
  ocr_evidence           VARCHAR(255) NULL,
  document_reviewed      VARCHAR(150) NULL,
  result                 ENUM('verified','not_verified') NOT NULL,
  remarks                TEXT NULL,
  verified_by            INT UNSIGNED NOT NULL,
  verified_at            DATETIME NOT NULL,
  PRIMARY KEY (residency_id),
  UNIQUE KEY uq_residency_application (application_id),
  CONSTRAINT fk_residency_app FOREIGN KEY (application_id) REFERENCES applications (application_id),
  CONSTRAINT fk_residency_user FOREIGN KEY (verified_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TRIGGER IF EXISTS trg_residency_block_update;
DROP TRIGGER IF EXISTS trg_residency_block_delete;

CREATE TRIGGER trg_residency_block_update BEFORE UPDATE ON residency_verifications
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Residency verification records cannot be modified.';

CREATE TRIGGER trg_residency_block_delete BEFORE DELETE ON residency_verifications
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Residency verification records cannot be deleted.';
