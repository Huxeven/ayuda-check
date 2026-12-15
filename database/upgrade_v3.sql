-- =====================================================================
--  AYUDA-CHECK upgrade v3: document detail checks
--  Adds required_documents.detail_checks, where the Secretary lists what a
--  required document must show besides the name (school year, semester,
--  issue date, expiry, or any text such as the course).
--
--  Additive only: no table is dropped and no record is deleted. Existing
--  programs have no detail checks, so they are validated exactly as before.
--  Safe to run more than once (the column is added only if it is missing).
--
--  phpMyAdmin: select the ayuda_check database > Import > this file > Go
--  Command line: mysql -u root -p ayuda_check < database/upgrade_v3.sql
--  Fresh installs do NOT need this file (ayuda_check.sql already includes it).
-- =====================================================================

SET NAMES utf8mb4;

SET @has_column := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'required_documents' AND COLUMN_NAME = 'detail_checks'
);
SET @ddl := IF(@has_column = 0,
  'ALTER TABLE required_documents ADD COLUMN detail_checks TEXT NULL COMMENT ''JSON list of details the document must show (school year, semester, issue date, ...)'' AFTER is_residency_proof',
  'SELECT ''detail_checks already exists'' AS note');
PREPARE upgrade_stmt FROM @ddl;
EXECUTE upgrade_stmt;
DEALLOCATE PREPARE upgrade_stmt;
