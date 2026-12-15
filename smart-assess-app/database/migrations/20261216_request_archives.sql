-- Archives for requests (Staff). Archiving hides a request from the active lists and keeps it, with its
-- files and history, in Archives, where Staff can restore it. Nothing is deleted.
--
-- Additive and safe to run twice: adds nullable columns to `requests` only when they are missing.
-- Changes, moves or deletes NO existing row.
-- Roll back with database/rollbacks/20261216_request_archives_rollback.sql (kept outside this folder).

SET @has_archived_at := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requests' AND COLUMN_NAME = 'archived_at');
SET @sql := IF(@has_archived_at = 0, 'ALTER TABLE requests ADD COLUMN archived_at DATETIME NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_archived_by := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requests' AND COLUMN_NAME = 'archived_by_name');
SET @sql := IF(@has_archived_by = 0, 'ALTER TABLE requests ADD COLUMN archived_by_name VARCHAR(150) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_restored_at := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requests' AND COLUMN_NAME = 'restored_at');
SET @sql := IF(@has_restored_at = 0, 'ALTER TABLE requests ADD COLUMN restored_at DATETIME NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_restored_by := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requests' AND COLUMN_NAME = 'restored_by_name');
SET @sql := IF(@has_restored_by = 0, 'ALTER TABLE requests ADD COLUMN restored_by_name VARCHAR(150) NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has_index := (SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'requests' AND INDEX_NAME = 'idx_requests_archived_at');
SET @sql := IF(@has_index = 0, 'CREATE INDEX idx_requests_archived_at ON requests (archived_at)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
