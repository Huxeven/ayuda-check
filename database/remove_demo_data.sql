-- =====================================================================
--  AYUDA-CHECK: remove the demo programs and the resident accounts
--
--  REMOVES   every program (with its criteria, documents and reviews),
--            every resident account, and everything residents created:
--            applications, uploaded-document records, validation
--            results, FCFS queue entries, verifications, residency
--            verifications and notifications.
--  KEEPS     the Barangay Captain and Barangay Secretary accounts,
--            Organization Settings and the activity log (audit trail).
--
--  THIS CANNOT BE UNDONE. Export a backup first:
--      phpMyAdmin > ayuda_check > Export > Go
--  Then: phpMyAdmin > ayuda_check > Import > this file > Go
--
--  After running it, delete the uploaded files too: empty the folder
--  storage/uploads/ (keep the index.html file inside it).
-- =====================================================================

USE ayuda_check;

-- The queue and verification tables are protected against deletes.
-- Lift the protection only for this cleanup; it is restored below.
DROP TRIGGER IF EXISTS trg_fcfs_queue_block_delete;
DROP TRIGGER IF EXISTS trg_verifications_block_delete;
DROP TRIGGER IF EXISTS trg_residency_block_delete;

-- Records created by residents (children first)
DELETE FROM residency_verifications;
DELETE FROM verifications;
DELETE FROM fcfs_queue;
DELETE FROM validation_results;
DELETE FROM application_documents;
DELETE FROM applications;
DELETE FROM notifications;

-- Programs and their requirements
DELETE FROM program_reviews;
DELETE FROM eligibility_criteria;
DELETE FROM required_documents;
DELETE FROM programs;

-- Resident accounts (the Captain and Secretary stay)
DELETE FROM users WHERE role = 'resident';
DELETE FROM login_attempts WHERE username NOT IN (SELECT username FROM users);

-- Start numbering again: queue No. 1, reference AC-YYYY-00001
UPDATE counters SET value = 0 WHERE name = 'fcfs_queue';
ALTER TABLE residency_verifications AUTO_INCREMENT = 1;
ALTER TABLE verifications AUTO_INCREMENT = 1;
ALTER TABLE fcfs_queue AUTO_INCREMENT = 1;
ALTER TABLE validation_results AUTO_INCREMENT = 1;
ALTER TABLE application_documents AUTO_INCREMENT = 1;
ALTER TABLE applications AUTO_INCREMENT = 1;
ALTER TABLE notifications AUTO_INCREMENT = 1;
ALTER TABLE program_reviews AUTO_INCREMENT = 1;
ALTER TABLE eligibility_criteria AUTO_INCREMENT = 1;
ALTER TABLE required_documents AUTO_INCREMENT = 1;
ALTER TABLE programs AUTO_INCREMENT = 1;
ALTER TABLE users AUTO_INCREMENT = 1;

-- Restore the delete protection
CREATE TRIGGER trg_fcfs_queue_block_delete BEFORE DELETE ON fcfs_queue
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'FCFS queue entries cannot be deleted.';

CREATE TRIGGER trg_verifications_block_delete BEFORE DELETE ON verifications
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Verification records cannot be deleted.';

CREATE TRIGGER trg_residency_block_delete BEFORE DELETE ON residency_verifications
  FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Residency verification records cannot be deleted.';

-- Record the cleanup in the audit trail
INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, created_at)
VALUES (NULL, 'demo_data_removed', 'system', NULL, 'Demo programs and resident accounts removed (database/remove_demo_data.sql).', NOW());

-- Optional: also clear the old activity log for a completely fresh start.
-- DELETE FROM activity_logs;

-- Check: programs and residents should both be 0
SELECT
  (SELECT COUNT(*) FROM programs)                         AS programs_left,
  (SELECT COUNT(*) FROM users WHERE role = 'resident')    AS residents_left,
  (SELECT COUNT(*) FROM users WHERE role <> 'resident')   AS staff_accounts;
