-- =====================================================================
--  AYUDA-CHECK: Automated Cash Assistance Eligibility Checker
--  Complete importable database (MySQL 5.7+/8.x or MariaDB 10.4+ / XAMPP)
--
--  Import with phpMyAdmin (Import tab) or:
--      mysql -u root -p < database/ayuda_check.sql
--
--  ERD entities preserved: USERS, PROGRAMS, ELIGIBILITY_CRITERIA,
--  REQUIRED_DOCUMENTS, APPLICATIONS, APPLICATION_DOCUMENTS,
--  VALIDATION_RESULTS, FCFS_QUEUE, VERIFICATIONS.
--  Supporting tables: program_reviews, notifications, activity_logs,
--  login_attempts, counters.
--
--  Re-importing this file drops and recreates every table (demo reset).
-- =====================================================================

CREATE DATABASE IF NOT EXISTS ayuda_check
  DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ayuda_check;

SET NAMES utf8mb4;
SET time_zone = '+08:00';
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS residency_verifications;
DROP TABLE IF EXISTS organization_settings;
DROP TABLE IF EXISTS login_attempts;
DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS counters;
DROP TABLE IF EXISTS verifications;
DROP TABLE IF EXISTS fcfs_queue;
DROP TABLE IF EXISTS validation_results;
DROP TABLE IF EXISTS application_documents;
DROP TABLE IF EXISTS applications;
DROP TABLE IF EXISTS required_documents;
DROP TABLE IF EXISTS eligibility_criteria;
DROP TABLE IF EXISTS program_reviews;
DROP TABLE IF EXISTS programs;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- USERS (ERD) - residents, secretary, barangay captain
-- ---------------------------------------------------------------------
CREATE TABLE users (
  user_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name      VARCHAR(150) NOT NULL,
  first_name     VARCHAR(60)  NULL,
  middle_name    VARCHAR(60)  NULL,
  last_name      VARCHAR(60)  NULL,
  username       VARCHAR(50)  NOT NULL,
  email          VARCHAR(120) NULL,
  password_hash  VARCHAR(255) NOT NULL,
  role           ENUM('resident','secretary','captain') NOT NULL DEFAULT 'resident',
  address        VARCHAR(255) NULL,
  barangay       VARCHAR(100) NULL,
  municipality   VARCHAR(100) NULL,
  province       VARCHAR(100) NULL,
  contact_no     VARCHAR(20)  NULL,
  birthdate      DATE         NULL,
  gender         VARCHAR(20)  NULL,
  civil_status   VARCHAR(30)  NULL,
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  last_login_at  DATETIME     NULL,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME     NULL,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_users_username (username),
  KEY idx_users_role (role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- PROGRAMS (ERD) - encoded by Secretary, approved by Captain
-- status: draft -> pending_approval -> published | returned
-- "Open/Upcoming/Closed" is derived from start_date/end_date.
-- ---------------------------------------------------------------------
CREATE TABLE programs (
  program_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  encoded_by          INT UNSIGNED NOT NULL,
  approved_by         INT UNSIGNED NULL,
  title               VARCHAR(150) NOT NULL,
  category            VARCHAR(80)  NOT NULL DEFAULT 'Financial Assistance',
  description         TEXT         NOT NULL,
  assistance_details  TEXT         NULL,
  amount              DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  slots               INT UNSIGNED NULL,
  residency_requirement ENUM('none','coverage','document') NOT NULL DEFAULT 'none',
  start_date          DATE         NULL,
  end_date            DATE         NULL,
  status              ENUM('draft','pending_approval','returned','published') NOT NULL DEFAULT 'draft',
  captain_remarks     TEXT         NULL,
  submitted_at        DATETIME     NULL,
  approved_at         DATETIME     NULL,
  created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at          DATETIME     NULL,
  PRIMARY KEY (program_id),
  KEY idx_programs_status (status),
  KEY idx_programs_period (start_date, end_date),
  CONSTRAINT fk_programs_encoded_by FOREIGN KEY (encoded_by) REFERENCES users (user_id),
  CONSTRAINT fk_programs_approved_by FOREIGN KEY (approved_by) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supporting: full approval history (submitted / approved / returned)
CREATE TABLE program_reviews (
  review_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id   INT UNSIGNED NOT NULL,
  user_id      INT UNSIGNED NOT NULL,
  action       ENUM('submitted','approved','returned') NOT NULL,
  remarks      TEXT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (review_id),
  KEY idx_reviews_program (program_id),
  CONSTRAINT fk_reviews_program FOREIGN KEY (program_id) REFERENCES programs (program_id) ON DELETE CASCADE,
  CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- residency_requirement: none | coverage (declared address must be inside the
--   organization's service coverage) | document (coverage + a residency-proof
--   document whose OCR text shows the same address). Residency is only
--   VERIFIED by the Secretary (residency_verifications).
-- ELIGIBILITY_CRITERIA (ERD)
-- field_name: age | monthly_income | barangay | household_size |
--             civil_status | gender | sector | employment_status
-- operator:   equals | not_equals | at_least | at_most |
--             greater_than | less_than | one_of
-- ---------------------------------------------------------------------
CREATE TABLE eligibility_criteria (
  criteria_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id      INT UNSIGNED NOT NULL,
  field_name      VARCHAR(50)  NOT NULL,
  operator        VARCHAR(20)  NOT NULL,
  required_value  VARCHAR(150) NOT NULL,
  sort_order      SMALLINT     NOT NULL DEFAULT 0,
  PRIMARY KEY (criteria_id),
  KEY idx_criteria_program (program_id),
  CONSTRAINT fk_criteria_program FOREIGN KEY (program_id) REFERENCES programs (program_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- REQUIRED_DOCUMENTS (ERD)
-- keywords: comma-separated words, at least one must be found by OCR
-- check_name: 1 = the applicant's name must appear on the document
-- ---------------------------------------------------------------------
CREATE TABLE required_documents (
  req_doc_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id     INT UNSIGNED NOT NULL,
  document_name  VARCHAR(120) NOT NULL,
  description    VARCHAR(255) NULL,
  keywords       VARCHAR(255) NULL,
  check_name     TINYINT(1)   NOT NULL DEFAULT 1,
  is_residency_proof TINYINT(1) NOT NULL DEFAULT 0,
  detail_checks  TEXT         NULL COMMENT 'JSON list of details the document must show (school year, semester, issue date, ...)',
  sort_order     SMALLINT     NOT NULL DEFAULT 0,
  PRIMARY KEY (req_doc_id),
  KEY idx_reqdocs_program (program_id),
  CONSTRAINT fk_reqdocs_program FOREIGN KEY (program_id) REFERENCES programs (program_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- APPLICATIONS (ERD)
-- status: draft | needs_correction | in_queue | approved | waitlisted |
--         not_endorsed | closed_incomplete
-- compliant_at = date/time the application FIRST reached 100% compliance
-- (FCFS basis). It can never change once set (see trigger below).
-- ---------------------------------------------------------------------
CREATE TABLE applications (
  application_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference_no       VARCHAR(20)  NULL,
  resident_id        INT UNSIGNED NOT NULL,
  program_id         INT UNSIGNED NOT NULL,
  status             ENUM('draft','needs_correction','in_queue','approved','waitlisted','not_endorsed','closed_incomplete') NOT NULL DEFAULT 'draft',
  compliance_pct     DECIMAL(5,2) NOT NULL DEFAULT 0.00,
  passed_checks      SMALLINT     NOT NULL DEFAULT 0,
  total_checks       SMALLINT     NOT NULL DEFAULT 0,
  validation_runs    INT          NOT NULL DEFAULT 0,
  first_name         VARCHAR(60)  NOT NULL,
  middle_name        VARCHAR(60)  NULL,
  last_name          VARCHAR(60)  NOT NULL,
  birthdate          DATE         NULL,
  gender             VARCHAR(20)  NULL,
  civil_status       VARCHAR(30)  NULL,
  contact_no         VARCHAR(20)  NULL,
  barangay           VARCHAR(100) NULL,
  municipality       VARCHAR(100) NULL,
  province           VARCHAR(100) NULL,
  address            VARCHAR(255) NULL,
  monthly_income     DECIMAL(12,2) NULL,
  household_size     SMALLINT     NULL,
  sector             VARCHAR(60)  NULL,
  employment_status  VARCHAR(40)  NULL,
  final_result       ENUM('approved','waitlisted','not_approved') NULL,
  result_at          DATETIME     NULL,
  created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at         DATETIME     NULL,
  submitted_at       DATETIME     NULL,
  last_validated_at  DATETIME     NULL,
  compliant_at       DATETIME     NULL,
  PRIMARY KEY (application_id),
  UNIQUE KEY uq_app_resident_program (resident_id, program_id),
  UNIQUE KEY uq_app_reference (reference_no),
  KEY idx_app_status (status),
  KEY idx_app_program (program_id),
  KEY idx_app_compliant_at (compliant_at),
  CONSTRAINT fk_app_resident FOREIGN KEY (resident_id) REFERENCES users (user_id),
  CONSTRAINT fk_app_program FOREIGN KEY (program_id) REFERENCES programs (program_id),
  CONSTRAINT chk_app_compliance CHECK (compliance_pct >= 0 AND compliance_pct <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- APPLICATION_DOCUMENTS (ERD) - one current file per required document
-- ocr_confidence is stored as a percentage (0-100), computed from the
-- per-line PaddleOCR.js scores saved in ocr_lines.
-- ---------------------------------------------------------------------
CREATE TABLE application_documents (
  app_doc_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id  INT UNSIGNED NOT NULL,
  req_doc_id      INT UNSIGNED NOT NULL,
  original_name   VARCHAR(255) NOT NULL,
  stored_name     VARCHAR(100) NOT NULL,
  file_path       VARCHAR(255) NOT NULL,
  mime_type       VARCHAR(60)  NOT NULL,
  file_size       INT UNSIGNED NOT NULL,
  file_hash       CHAR(64)     NOT NULL,
  ocr_status      ENUM('pending','completed','failed') NOT NULL DEFAULT 'pending',
  ocr_text        MEDIUMTEXT   NULL,
  ocr_confidence  DECIMAL(5,2) NULL,
  ocr_lines       MEDIUMTEXT   NULL,
  ocr_line_count  INT          NOT NULL DEFAULT 0,
  ocr_engine      VARCHAR(150) NULL,
  ocr_ms          INT          NULL,
  ocr_quality     VARCHAR(255) NULL,
  ocr_error       VARCHAR(255) NULL,
  uploaded_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ocr_at          DATETIME     NULL,
  PRIMARY KEY (app_doc_id),
  UNIQUE KEY uq_appdoc (application_id, req_doc_id),
  KEY idx_appdoc_req (req_doc_id),
  CONSTRAINT fk_appdoc_app FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE,
  CONSTRAINT fk_appdoc_req FOREIGN KEY (req_doc_id) REFERENCES required_documents (req_doc_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- VALIDATION_RESULTS (ERD) - one row per check per validation run
-- check_type 'criterion' links criteria_id, 'document' links req_doc_id
-- ---------------------------------------------------------------------
CREATE TABLE validation_results (
  result_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id     INT UNSIGNED NOT NULL,
  run_no             INT          NOT NULL DEFAULT 1,
  check_type         ENUM('criterion','document','residency') NOT NULL,
  criteria_id        INT UNSIGNED NULL,
  req_doc_id         INT UNSIGNED NULL,
  requirement_label  VARCHAR(150) NOT NULL,
  expected_value     VARCHAR(150) NULL,
  found_value        VARCHAR(255) NULL,
  ocr_confidence     DECIMAL(5,2) NULL,
  result_status      ENUM('verified','missing','unreadable','mismatch','needs_correction','not_met') NOT NULL,
  passed             TINYINT(1)   NOT NULL DEFAULT 0,
  remarks            VARCHAR(255) NULL,
  checked_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (result_id),
  KEY idx_vr_app_run (application_id, run_no),
  CONSTRAINT fk_vr_app FOREIGN KEY (application_id) REFERENCES applications (application_id) ON DELETE CASCADE,
  CONSTRAINT fk_vr_criteria FOREIGN KEY (criteria_id) REFERENCES eligibility_criteria (criteria_id) ON DELETE SET NULL,
  CONSTRAINT fk_vr_reqdoc FOREIGN KEY (req_doc_id) REFERENCES required_documents (req_doc_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- FCFS_QUEUE (ERD) - append-only. Only 100%-compliant applications.
-- queue_no comes from the locked 'fcfs_queue' counter row, so numbers
-- follow the order in which applications first reached 100%.
-- ---------------------------------------------------------------------
CREATE TABLE fcfs_queue (
  queue_id        INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id  INT UNSIGNED NOT NULL,
  program_id      INT UNSIGNED NOT NULL,
  queue_no        INT UNSIGNED NOT NULL,
  queued_at       DATETIME     NOT NULL,
  PRIMARY KEY (queue_id),
  UNIQUE KEY uq_queue_application (application_id),
  UNIQUE KEY uq_queue_no (queue_no),
  KEY idx_queue_queued_at (queued_at),
  CONSTRAINT fk_queue_app FOREIGN KEY (application_id) REFERENCES applications (application_id),
  CONSTRAINT fk_queue_program FOREIGN KEY (program_id) REFERENCES programs (program_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- VERIFICATIONS (ERD) - Secretary's human verification + endorsement.
-- Append-only: one record per application, never edited or deleted.
-- ---------------------------------------------------------------------
CREATE TABLE verifications (
  verification_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id   INT UNSIGNED NOT NULL,
  secretary_id     INT UNSIGNED NOT NULL,
  queue_no         INT UNSIGNED NOT NULL,
  decision         ENUM('endorsed','not_endorsed') NOT NULL,
  remarks          TEXT         NOT NULL,
  recommendation   TEXT         NULL,
  final_result     ENUM('approved','waitlisted','not_approved') NOT NULL,
  verified_at      DATETIME     NOT NULL,
  PRIMARY KEY (verification_id),
  UNIQUE KEY uq_verification_app (application_id),
  KEY idx_verif_verified_at (verified_at),
  CONSTRAINT fk_verif_app FOREIGN KEY (application_id) REFERENCES applications (application_id),
  CONSTRAINT fk_verif_secretary FOREIGN KEY (secretary_id) REFERENCES users (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supporting: locked sequence counters (row-level lock = safe concurrency)
CREATE TABLE counters (
  name   VARCHAR(40)  NOT NULL,
  value  INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supporting: in-app notifications
CREATE TABLE notifications (
  notification_id  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id          INT UNSIGNED NOT NULL,
  title            VARCHAR(150) NOT NULL,
  message          VARCHAR(500) NOT NULL,
  link             VARCHAR(255) NULL,
  type             VARCHAR(20)  NOT NULL DEFAULT 'info',
  is_read          TINYINT(1)   NOT NULL DEFAULT 0,
  created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (notification_id),
  KEY idx_notif_user (user_id, is_read),
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supporting: audit trail of every important action
CREATE TABLE activity_logs (
  log_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NULL,
  action       VARCHAR(60)  NOT NULL,
  entity_type  VARCHAR(40)  NULL,
  entity_id    INT UNSIGNED NULL,
  details      TEXT         NULL,
  ip_address   VARCHAR(45)  NULL,
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (log_id),
  KEY idx_logs_entity (entity_type, entity_id),
  KEY idx_logs_created (created_at),
  CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users (user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supporting: brute-force protection for the login form
CREATE TABLE login_attempts (
  attempt_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(50)  NOT NULL,
  ip_address    VARCHAR(45)  NOT NULL,
  success       TINYINT(1)   NOT NULL DEFAULT 0,
  attempted_at  DATETIME     NOT NULL,
  PRIMARY KEY (attempt_id),
  KEY idx_attempts_user (username, attempted_at),
  KEY idx_attempts_ip (ip_address, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Supporting: organization identity (one row; each barangay runs its own installation)
CREATE TABLE organization_settings (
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

-- Supporting: human residency verification by the Secretary (append-only)
CREATE TABLE residency_verifications (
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

-- ---------------------------------------------------------------------
-- Integrity triggers: FCFS order and verification records cannot be
-- altered, even directly in phpMyAdmin.
-- ---------------------------------------------------------------------
CREATE TRIGGER trg_fcfs_queue_block_update BEFORE UPDATE ON fcfs_queue
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'FCFS queue entries cannot be modified.';

CREATE TRIGGER trg_fcfs_queue_block_delete BEFORE DELETE ON fcfs_queue
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'FCFS queue entries cannot be deleted.';

CREATE TRIGGER trg_verifications_block_update BEFORE UPDATE ON verifications
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Verification records cannot be modified.';

CREATE TRIGGER trg_verifications_block_delete BEFORE DELETE ON verifications
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Verification records cannot be deleted.';

CREATE TRIGGER trg_residency_block_update BEFORE UPDATE ON residency_verifications
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Residency verification records cannot be modified.';

CREATE TRIGGER trg_residency_block_delete BEFORE DELETE ON residency_verifications
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Residency verification records cannot be deleted.';

DELIMITER $$
CREATE TRIGGER trg_applications_lock_compliant_at BEFORE UPDATE ON applications
FOR EACH ROW
BEGIN
  IF OLD.compliant_at IS NOT NULL AND (NEW.compliant_at IS NULL OR NEW.compliant_at <> OLD.compliant_at) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The first full-compliance timestamp cannot be changed.';
  END IF;
END$$
DELIMITER ;

-- =====================================================================
--  SEED DATA
--  Demo accounts (change passwords after the defense):
--    captain    / Captain@2026
--    secretary  / Secretary@2026
--    juan, maria, pedro, ana, jose, liza  / Resident@2026
--  No applications are seeded: every application, OCR result, queue
--  entry and verification is produced by actually using the system.
--  The organization identity below is DEMO data. The Barangay Captain
--  changes it under Organization Settings; nothing in the code depends on it.
-- =====================================================================

INSERT INTO counters (name, value) VALUES ('fcfs_queue', 0);

INSERT INTO users (user_id, full_name, first_name, middle_name, last_name, username, email, password_hash, role, address, barangay, municipality, province, contact_no, birthdate, gender, civil_status, created_at) VALUES
(1, 'Ricardo M. Abellana', 'Ricardo', 'Montejo', 'Abellana', 'captain', 'captain@molobolo.gov.ph', '$2y$10$SRkmcFDiJwwmiZ55aUgmCOQA55Oz5JKuIUTFZXnlPzLflWK51yuTK', 'captain', 'Barangay Hall, Molobolo, Tuburan, Cebu', 'Molobolo', 'Tuburan', 'Cebu', '+63 917 100 0001', '1971-03-14', 'Male', 'Married', NOW()),
(2, 'Lorna P. Villaflor', 'Lorna', 'Pacaña', 'Villaflor', 'secretary', 'secretary@molobolo.gov.ph', '$2y$10$ivwUnw.RLQWmfNDQhM.nwOBEj34.SY4jVfzT3EYji8iXEeqPiP7bq', 'secretary', 'Barangay Hall, Molobolo, Tuburan, Cebu', 'Molobolo', 'Tuburan', 'Cebu', '+63 917 100 0002', '1985-08-02', 'Female', 'Married', NOW()),
(3, 'Juan Santos Dela Cruz', 'Juan', 'Santos', 'Dela Cruz', 'juan', 'juan@example.com', '$2y$10$W.lM2pzjWfH2UU/4PndHJeAITZPafLGlZhnDXMz.JyNAqhks3wJtK', 'resident', 'Purok 3, Sitio Lantawan', 'Molobolo', 'Tuburan', 'Cebu', '+63 917 555 0142', '1992-05-14', 'Male', 'Married', NOW()),
(4, 'Maria Lopez Reyes', 'Maria', 'Lopez', 'Reyes', 'maria', 'maria@example.com', '$2y$10$W.lM2pzjWfH2UU/4PndHJeAITZPafLGlZhnDXMz.JyNAqhks3wJtK', 'resident', 'Purok 1, Sitio Centro', 'Molobolo', 'Tuburan', 'Cebu', '+63 917 555 0143', '1988-11-02', 'Female', 'Single', NOW()),
(5, 'Pedro Alonzo Santos', 'Pedro', 'Alonzo', 'Santos', 'pedro', 'pedro@example.com', '$2y$10$W.lM2pzjWfH2UU/4PndHJeAITZPafLGlZhnDXMz.JyNAqhks3wJtK', 'resident', 'Purok 5, Sitio Bato', 'Molobolo', 'Tuburan', 'Cebu', '+63 917 555 0144', '1979-01-23', 'Male', 'Married', NOW()),
(6, 'Ana Marie Lim', 'Ana', 'Marie', 'Lim', 'ana', 'ana@example.com', '$2y$10$W.lM2pzjWfH2UU/4PndHJeAITZPafLGlZhnDXMz.JyNAqhks3wJtK', 'resident', 'Purok 2, Sitio Ilaya', 'Molobolo', 'Tuburan', 'Cebu', '+63 917 555 0145', '1995-07-30', 'Female', 'Single', NOW()),
(7, 'Jose Bautista Ramos', 'Jose', 'Bautista', 'Ramos', 'jose', 'jose@example.com', '$2y$10$W.lM2pzjWfH2UU/4PndHJeAITZPafLGlZhnDXMz.JyNAqhks3wJtK', 'resident', 'Purok 4, Sitio Tabok', 'Molobolo', 'Tuburan', 'Cebu', '+63 917 555 0146', '1960-09-12', 'Male', 'Widowed', NOW()),
(8, 'Liza Cabrera Cruz', 'Liza', 'Cabrera', 'Cruz', 'liza', 'liza@example.com', '$2y$10$W.lM2pzjWfH2UU/4PndHJeAITZPafLGlZhnDXMz.JyNAqhks3wJtK', 'resident', 'Purok 6, Sitio Lawis', 'Molobolo', 'Tuburan', 'Cebu', '+63 917 555 0147', '2009-04-18', 'Female', 'Single', NOW());

-- Programs: two open (published), one awaiting the Captain, one draft,
-- one returned for revision. Periods are relative to the import date
-- so the demo always has programs that are currently open.
INSERT INTO programs (program_id, encoded_by, approved_by, title, category, description, assistance_details, amount, slots, residency_requirement, start_date, end_date, status, captain_remarks, submitted_at, approved_at, created_at, updated_at) VALUES
(1, 2, 1, 'Emergency Cash Assistance Program 2026', 'Financial Assistance',
 'One-time cash aid for low-income households affected by calamities and economic hardship. Applications are accepted only within the application period.',
 'One-time cash release at the Barangay Hall after final results are posted. Bring the original copies of all uploaded documents.',
 3000.00, 50, 'document', CURDATE() - INTERVAL 5 DAY, CURDATE() + INTERVAL 20 DAY, 'published', 'Approved. Proceed with publication.',
 NOW() - INTERVAL 9 DAY, NOW() - INTERVAL 8 DAY, NOW() - INTERVAL 10 DAY, NOW() - INTERVAL 8 DAY),
(2, 2, 1, 'Livelihood Support Grant', 'Livelihood Assistance',
 'Start-up cash grant for unemployed or self-employed residents who want to begin or restore a small livelihood.',
 'Released in one tranche. Limited to 2 beneficiaries for this cycle (pilot).',
 5000.00, 2, 'coverage', CURDATE() - INTERVAL 10 DAY, CURDATE() + INTERVAL 8 DAY, 'published', NULL,
 NOW() - INTERVAL 13 DAY, NOW() - INTERVAL 12 DAY, NOW() - INTERVAL 14 DAY, NOW() - INTERVAL 12 DAY),
(3, 2, NULL, 'Senior Citizen Cash Aid', 'Social Pension Support',
 'Quarterly cash aid for senior citizens of the barangay who are not receiving any other pension.',
 'PHP 2,500 per qualified senior citizen.',
 2500.00, NULL, 'document', CURDATE() + INTERVAL 5 DAY, CURDATE() + INTERVAL 30 DAY, 'pending_approval', NULL,
 NOW() - INTERVAL 1 DAY, NULL, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 1 DAY),
(4, 2, NULL, 'Back-to-School Assistance', 'Educational Assistance',
 'Cash assistance for school supplies of children of low-income families.',
 NULL,
 1500.00, NULL, 'coverage', NULL, NULL, 'draft', NULL,
 NULL, NULL, NOW() - INTERVAL 1 DAY, NOW() - INTERVAL 1 DAY),
(5, 2, NULL, 'PWD Cash Aid', 'Financial Assistance',
 'Cash aid for registered persons with disability (PWD) in the barangay.',
 'PHP 2,000 per qualified PWD.',
 2000.00, NULL, 'document', CURDATE() + INTERVAL 12 DAY, CURDATE() + INTERVAL 40 DAY, 'returned',
 'Please add the PWD ID as a required document and set a beneficiary limit based on the approved budget.',
 NOW() - INTERVAL 4 DAY, NULL, NOW() - INTERVAL 6 DAY, NOW() - INTERVAL 3 DAY);

INSERT INTO program_reviews (program_id, user_id, action, remarks, created_at) VALUES
(1, 2, 'submitted', NULL, NOW() - INTERVAL 9 DAY),
(1, 1, 'approved', 'Approved. Proceed with publication.', NOW() - INTERVAL 8 DAY),
(2, 2, 'submitted', NULL, NOW() - INTERVAL 13 DAY),
(2, 1, 'approved', NULL, NOW() - INTERVAL 12 DAY),
(3, 2, 'submitted', NULL, NOW() - INTERVAL 1 DAY),
(5, 2, 'submitted', NULL, NOW() - INTERVAL 4 DAY),
(5, 1, 'returned', 'Please add the PWD ID as a required document and set a beneficiary limit based on the approved budget.', NOW() - INTERVAL 3 DAY);

INSERT INTO eligibility_criteria (program_id, field_name, operator, required_value, sort_order) VALUES
(1, 'age', 'at_least', '18', 1),
(1, 'monthly_income', 'less_than', '10000', 2),
(2, 'age', 'at_least', '18', 1),
(2, 'employment_status', 'one_of', 'Unemployed, Self-employed', 2),
(3, 'age', 'at_least', '60', 1),
(4, 'household_size', 'at_least', '3', 1),
(5, 'sector', 'equals', 'Person with Disability (PWD)', 1);

INSERT INTO required_documents (program_id, document_name, description, keywords, check_name, is_residency_proof, sort_order) VALUES
(1, 'Valid ID', 'Any government-issued ID showing your full name.', 'republic, philippines, identification, license, card, id no', 1, 0, 1),
(1, 'Certificate of Indigency', 'Issued by the Barangay within the last 6 months.', 'indigency, indigent', 1, 0, 2),
(1, 'Proof of Residency', 'Barangay certificate of residency.', 'residency, resident, residing', 1, 1, 3),
(2, 'Valid ID', 'Any government-issued ID showing your full name.', 'republic, philippines, identification, license, card, id no', 1, 0, 1),
(2, 'Proof of Residency', 'Barangay certificate of residency.', 'residency, resident, residing', 1, 1, 2),
(3, 'Senior Citizen ID', 'OSCA-issued senior citizen ID.', 'senior, osca, citizen', 1, 0, 1),
(3, 'Proof of Residency', 'Barangay certificate of residency.', 'residency, resident, residing', 1, 1, 2),
(4, 'Certificate of Indigency', 'Issued by the Barangay within the last 6 months.', 'indigency, indigent', 1, 0, 1),
(4, 'School Enrollment Form', 'Current school year enrollment form or certificate.', 'enrollment, enrolment, school', 0, 0, 2),
(5, 'Proof of Residency', 'Barangay certificate of residency.', 'residency, resident, residing', 1, 1, 1);

-- DEMO organization identity (edit under Organization Settings)
INSERT INTO organization_settings (setting_id, org_name, municipality, province, service_coverage, office_address, contact_phone, contact_email, accepted_residency_documents, updated_by, updated_at) VALUES
(1, 'Barangay Molobolo', 'Tuburan', 'Cebu', 'Molobolo', 'Barangay Hall, Molobolo, Tuburan, Cebu', '+63 917 100 0000', 'barangay.molobolo@example.com',
 'Certificate of Residency\nBarangay Clearance\nValid ID with current address', 1, NOW());
