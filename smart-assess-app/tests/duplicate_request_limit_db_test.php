<?php
declare(strict_types=1);

/*
 * Database checks for the one-request-per-day rule (sa_duplicate_request_block in web/api.php).
 * Uses ONLY a dedicated test database (name must end in "_test"); it drops and recreates the
 * `requests` table there. The functions are read from web/api.php and loaded on their own, because
 * api.php runs the request handler when it is required.
 *
 *   SMART_ASSESS_TEST_DB=smart_assess_test DB_HOST=127.0.0.1 DB_PORT=3306 \
 *   DB_USER=root SMART_ASSESS_DB_PASS='...' php tests/duplicate_request_limit_db_test.php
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

$api = (string) file_get_contents($app . '/web/api.php');
$begin = "/**\n * The applicant's identity";
$end = "\nfunction sa_submit_request(array \$data): array";
$from = strpos($api, $begin);
$to = strpos($api, $end);
if ($from === false || $to === false) {
    fwrite(STDERR, "Could not find the duplicate-request functions in web/api.php.\n");
    exit(2);
}
$functions = '<?php ' . substr($api, $from, $to - $from);
$file = tempnam(sys_get_temp_dir(), 'sa-dup-') . '.php';
file_put_contents($file, $functions);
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
    first_name VARCHAR(80) NOT NULL,
    middle_name VARCHAR(80) NULL,
    last_name VARCHAR(80) NOT NULL,
    contact_number VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$results = [];
$check = static function (string $name, bool $passed, mixed $detail = '') use (&$results): void {
    $results[] = $passed;
    echo ($passed ? 'PASS  ' : 'FAIL  ') . $name . ($passed ? '' : '   ' . json_encode($detail)) . "\n";
};
$insert = static function (string $ref, string $flow, string $status, string $first, ?string $middle, string $last, string $contact, string $createdAt) use ($pdo): void {
    $pdo->prepare('INSERT INTO requests (reference_no, flow, status, first_name, middle_name, last_name, contact_number, created_at)
                   VALUES (:r, :f, :s, :fn, :mn, :ln, :c, :at)')
        ->execute(['r' => $ref, 'f' => $flow, 's' => $status, 'fn' => $first, 'mn' => $middle, 'ln' => $last, 'c' => $contact, 'at' => $createdAt]);
};
$block = static fn (string $first, ?string $middle, string $last, string $contact): ?string
    => sa_duplicate_request_block(sa_db(), $first, $middle, $last, $contact);
$now = date('Y-m-d H:i:s');
$daysAgo = static fn (int $days): string => date('Y-m-d H:i:s', strtotime("-{$days} days"));

$check('no earlier requests: a new request is allowed', $block('Juan', null, 'Santos', '09172001145') === null);

$insert('DR-1', 'docreq', 'Received', 'Juan', 'Dela', 'Cruz', '+639172001145', $now);
$check('an open request made today blocks the same person with different spelling and number format',
    str_contains((string) $block('JUAN', 'dela  ', ' Cruz', '0917-200-1145'), 'open request (DR-1)'), $block('JUAN', 'dela  ', ' Cruz', '0917-200-1145'));

$check('a different name with the same number is not blocked', $block('Pedro', null, 'Santos', '09172001145') === null);
$check('the same name with a different number is not blocked', $block('Juan', 'Dela', 'Cruz', '09172001146') === null);

$pdo->exec('DELETE FROM requests');
$insert('DR-2', 'landtransfer', 'Processing', 'Ana', null, 'Reyes', '09181234567', $daysAgo(3));
$check('an open request from an earlier day still blocks (not yet released)',
    str_contains((string) $block('Ana', null, 'Reyes', '+63 918 123 4567'), 'open request (DR-2)'));
$check('the limit covers the other request type too (land transfer open, document request now)',
    str_contains((string) $block('Ana', null, 'Reyes', '09181234567'), 'DR-2'));

$pdo->exec('DELETE FROM requests');
$insert('DR-3', 'docreq', 'Released', 'Luz', null, 'Mendoza', '09190000001', $daysAgo(2));
$check('a request released on an earlier day does not block', $block('Luz', null, 'Mendoza', '09190000001') === null);

$pdo->exec('DELETE FROM requests');
$insert('DR-4', 'docreq', 'Released', 'Luz', null, 'Mendoza', '09190000001', $now);
$check('a request released today still blocks a second request today',
    str_contains((string) $block('Luz', null, 'Mendoza', '09190000001'), 'already submitted a request today (DR-4)'));

$pdo->exec('DELETE FROM requests');
$insert('DR-5', 'docreq', 'Rejected', 'Rico', null, 'Lim', '09195550000', $daysAgo(5));
$check('a rejected request is not Released, so it still blocks until it is released',
    str_contains((string) $block('Rico', null, 'Lim', '09195550000'), 'open request (DR-5)'));

$failed = count(array_filter($results, static fn (bool $r): bool => !$r));
echo "\n" . (count($results) - $failed) . ' / ' . count($results) . " passed\n";
exit($failed === 0 ? 0 : 1);
