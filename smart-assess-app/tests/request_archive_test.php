<?php
declare(strict_types=1);

/*
 * Staff archive and restore of requests (sa_set_request_archived in web/api.php), against a dedicated
 * *_test database. Uses the real function; the Staff session and the audit log are replaced by simple stubs.
 *
 *   SMART_ASSESS_TEST_DB=smart_assess_test DB_NAME=smart_assess_test DB_HOST=127.0.0.1 DB_PORT=3306 \
 *   DB_USER=root SMART_ASSESS_DB_PASS='...' php tests/request_archive_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$dbName = (string) getenv('SMART_ASSESS_TEST_DB');
if ($dbName === '' || !str_ends_with($dbName, '_test')) {
    fwrite(STDERR, "Refusing to run: set SMART_ASSESS_TEST_DB to a dedicated database whose name ends in _test.\n");
    exit(2);
}

$app = dirname(__DIR__);
require $app . '/web/bootstrap.php';
$pdo = sa_db();
if ((string) $pdo->query('SELECT DATABASE()')->fetchColumn() !== $dbName) {
    fwrite(STDERR, "Refusing to run: connected database is not {$dbName}.\n");
    exit(2);
}

$GLOBALS['sa_test_audit'] = [];
if (!function_exists('sa_internal_or_fail')) {
    function sa_internal_or_fail(array $roles): array
    {
        return ['id' => 7, 'name' => 'Staff Tester', 'role' => 'STAFF'];
    }
}
if (!function_exists('sa_audit')) {
    function sa_audit(string $type, ?int $id, string $name, string $action, ?string $target = null): void
    {
        $GLOBALS['sa_test_audit'][] = [$action, $target];
    }
}

$api = (string) file_get_contents($app . '/web/api.php');
$from = strpos($api, 'function sa_set_request_archived(');
$to = strpos($api, "\nfunction sa_update_request_status(");
if ($from === false || $to === false) {
    fwrite(STDERR, "Could not find sa_set_request_archived in web/api.php.\n");
    exit(2);
}
$file = tempnam(sys_get_temp_dir(), 'sa-archive-') . '.php';
file_put_contents($file, '<?php ' . substr($api, $from, $to - $from));
require $file;
@unlink($file);

$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('DROP TABLE IF EXISTS requests');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
$pdo->exec("CREATE TABLE requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    reference_no VARCHAR(20) NOT NULL,
    flow VARCHAR(20) NOT NULL,
    status VARCHAR(30) NOT NULL,
    archived_at DATETIME NULL,
    archived_by_name VARCHAR(150) NULL,
    restored_at DATETIME NULL,
    restored_by_name VARCHAR(150) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("INSERT INTO requests (id, reference_no, flow, status) VALUES
    (1, 'DR-1', 'docreq', 'Received'), (2, 'LT-2', 'landtransfer', 'Processing'), (3, 'DR-3', 'docreq', 'Released')");

$results = [];
$check = static function (string $name, bool $passed, mixed $detail = '') use (&$results): void {
    $results[] = $passed;
    echo ($passed ? 'PASS  ' : 'FAIL  ') . $name . ($passed ? '' : '   ' . json_encode($detail)) . "\n";
};
$row = static fn (int $id): array => $pdo->query("SELECT * FROM requests WHERE id = {$id}")->fetch(PDO::FETCH_ASSOC);
$try = static function (callable $fn): array {
    try {
        return ['ok' => $fn()];
    } catch (SaHttpException $e) {
        return ['status' => $e->statusCode, 'message' => $e->getMessage()];
    }
};

$r = $try(static fn () => sa_set_request_archived(['request_id' => 1], true));
$after = $row(1);
$check('archiving a received request sets archived_at and the Staff name', ($r['ok']['archived'] ?? null) === true
    && $after['archived_at'] !== null && $after['archived_by_name'] === 'Staff Tester', [$r, $after]);
$check('the archive is recorded in the audit log with the reference', in_array(['Request archived', 'DR-1'], $GLOBALS['sa_test_audit'], true), $GLOBALS['sa_test_audit']);
$check('the request keeps its status and all its data', $after['status'] === 'Received' && $after['reference_no'] === 'DR-1');

$again = $try(static fn () => sa_set_request_archived(['request_id' => 1], true));
$check('archiving an archived request is refused (422), nothing changes', ($again['status'] ?? null) === 422 && $row(1)['archived_at'] === $after['archived_at']);

$processing = $try(static fn () => sa_set_request_archived(['request_id' => 2], true));
$check('a request being processed cannot be archived (422) and is left alone',
    ($processing['status'] ?? null) === 422 && $row(2)['archived_at'] === null, $processing);

$byRef = $try(static fn () => sa_set_request_archived(['request_ref' => 'dr-3'], true));
$check('archiving by reference works (a released request can be archived)', ($byRef['ok']['archived'] ?? null) === true && $row(3)['archived_at'] !== null, $byRef);

$restored = $try(static fn () => sa_set_request_archived(['request_id' => 1], false));
$back = $row(1);
$check('restoring clears archived_at and records who restored it',
    ($restored['ok']['archived'] ?? null) === false && $back['archived_at'] === null && $back['restored_by_name'] === 'Staff Tester' && $back['restored_at'] !== null, $back);
$check('the restore is recorded in the audit log', in_array(['Request restored from Archives', 'DR-1'], $GLOBALS['sa_test_audit'], true));

$notArchived = $try(static fn () => sa_set_request_archived(['request_id' => 2], false));
$check('restoring a request that is not archived is refused (422)', ($notArchived['status'] ?? null) === 422);

$missing = $try(static fn () => sa_set_request_archived(['request_id' => 999], true));
$check('an unknown request is not found (404)', ($missing['status'] ?? null) === 404, $missing);

$badId = $try(static fn () => sa_set_request_archived([], true));
$check('a request with no id or reference is refused (422)', ($badId['status'] ?? null) === 422);

$failed = count(array_filter($results, static fn (bool $r): bool => !$r));
echo "\n" . (count($results) - $failed) . ' / ' . count($results) . " passed\n";
exit($failed === 0 ? 0 : 1);
