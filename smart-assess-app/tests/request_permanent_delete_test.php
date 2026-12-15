<?php
/**
 * Permanent delete of archived requests and the 30-day auto-purge (web/bootstrap.php).
 * Uses a dedicated *_test database. Only archived requests are removed, with their uploaded files.
 *
 *   SMART_ASSESS_TEST_DB=smart_assess_test DB_NAME=smart_assess_test DB_HOST=127.0.0.1 DB_PORT=3306 \
 *   DB_USER=root SMART_ASSESS_DB_PASS='...' php tests/request_permanent_delete_test.php
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$app = dirname(__DIR__);
require_once $app . '/web/bootstrap.php';

$dbName = (string) getenv('SMART_ASSESS_TEST_DB');
if ($dbName === '' || !str_ends_with($dbName, '_test')) {
    fwrite(STDERR, "Refusing to run: set SMART_ASSESS_TEST_DB to a dedicated database whose name ends in _test.\n");
    exit(2);
}
$pdo = sa_db();
if ((string) $pdo->query('SELECT DATABASE()')->fetchColumn() !== $dbName) {
    fwrite(STDERR, "Refusing to run: connected database is not {$dbName}.\n");
    exit(2);
}

if (!function_exists('sa_has_column')) {
    function sa_has_column(string $table, string $column): bool { return true; }
}

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['request_documents', 'requests', 'audit_log'] as $t) {
    $pdo->exec("DROP TABLE IF EXISTS $t");
}
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$pdo->exec("CREATE TABLE requests (id INT AUTO_INCREMENT PRIMARY KEY, reference_no VARCHAR(20) NOT NULL, archived_at DATETIME NULL) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE request_documents (id INT AUTO_INCREMENT PRIMARY KEY, request_id INT NULL, stored_path VARCHAR(255) NULL,
    CONSTRAINT fk_rd_req FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE) ENGINE=InnoDB");
$pdo->exec("CREATE TABLE audit_log (id INT AUTO_INCREMENT PRIMARY KEY, actor_type VARCHAR(20), actor_id INT NULL, actor_name VARCHAR(150), action VARCHAR(255), target VARCHAR(255)) ENGINE=InnoDB");

$uploads = $app . '/private_uploads/requests';
if (!is_dir($uploads)) {
    mkdir($uploads, 0700, true);
}
$oldFile = 'test-permanent-delete-old.pdf';
$newFile = 'test-permanent-delete-new.pdf';
file_put_contents($uploads . '/' . $oldFile, 'x');
file_put_contents($uploads . '/' . $newFile, 'x');

$pdo->exec("INSERT INTO requests (id, reference_no, archived_at) VALUES
    (1, 'DR-OLD', NOW() - INTERVAL 40 DAY),
    (2, 'LT-RECENT', NOW() - INTERVAL 5 DAY),
    (3, 'DR-ACTIVE', NULL)");
$pdo->exec("INSERT INTO request_documents (request_id, stored_path) VALUES
    (1, 'private_uploads/requests/$oldFile'), (2, 'private_uploads/requests/$newFile')");

$results = [];
$check = function (string $name, bool $ok) use (&$results) { $results[] = [$name, $ok]; echo ($ok ? 'PASS' : 'FAIL') . "  $name\n"; };

sa_purge_expired_archives();
$left = $pdo->query('SELECT reference_no FROM requests ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$check('purge removes requests archived more than 30 days ago', $left === ['LT-RECENT', 'DR-ACTIVE']);
$check('purge keeps requests archived less than 30 days ago and active ones', in_array('LT-RECENT', $left, true) && in_array('DR-ACTIVE', $left, true));
$check('purge removes the uploaded file of the purged request', !is_file($uploads . '/' . $oldFile));
$check('purge keeps the file of a kept request', is_file($uploads . '/' . $newFile));
$check('purge removes the request_documents rows of the purged request', (int) $pdo->query('SELECT COUNT(*) FROM request_documents WHERE request_id = 1')->fetchColumn() === 0);
$check('purge writes an audit entry', (int) $pdo->query("SELECT COUNT(*) FROM audit_log WHERE target = 'DR-OLD'")->fetchColumn() === 1);

$none = sa_delete_archived_requests([3], 'staff', 7, 'Staff Tester', 'Request permanently deleted');
$check('manual delete refuses a request not in Archives', $none === [] && (int) $pdo->query('SELECT COUNT(*) FROM requests WHERE id = 3')->fetchColumn() === 1);

$done = sa_delete_archived_requests([2], 'staff', 7, 'Staff Tester', 'Request permanently deleted');
$check('manual delete removes an archived request', $done === ['LT-RECENT'] && (int) $pdo->query('SELECT COUNT(*) FROM requests WHERE id = 2')->fetchColumn() === 0);
$check('manual delete removes its file', !is_file($uploads . '/' . $newFile));

@unlink($uploads . '/' . $oldFile);
@unlink($uploads . '/' . $newFile);
$failed = count(array_filter($results, fn($r) => !$r[1]));
echo "\n" . (count($results) - $failed) . ' / ' . count($results) . " passed\n";
exit($failed === 0 ? 0 : 1);
