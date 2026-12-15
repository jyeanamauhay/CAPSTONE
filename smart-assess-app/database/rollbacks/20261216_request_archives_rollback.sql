-- Roll back 20261216_request_archives.sql. Safe only while no request is archived: otherwise the
-- archived requests would reappear as active. Refuses if any request is archived. Deletes no request.
SET @archived := (SELECT COUNT(*) FROM requests WHERE archived_at IS NOT NULL);
SET @refuse := IF(@archived > 0, 'SELECT 1 FROM refuse_rollback_while_requests_are_archived', 'SELECT 1');
PREPARE stmt FROM @refuse; EXECUTE stmt; DEALLOCATE PREPARE stmt;
DROP INDEX idx_requests_archived_at ON requests;
ALTER TABLE requests DROP COLUMN restored_by_name, DROP COLUMN restored_at, DROP COLUMN archived_by_name, DROP COLUMN archived_at;
