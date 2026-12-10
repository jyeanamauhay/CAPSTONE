<?php
declare(strict_types=1);

/*
 * Sign-in lockout (app/services/LoginThrottle.php):
 *  - 5 failed sign-ins on one account lock it for 15 minutes, even for the
 *    correct password; other accounts are not affected;
 *  - 20 failed sign-ins from one connection lock that connection;
 *  - a successful sign-in clears the account's failures;
 *  - failures older than 15 minutes no longer count;
 *  - client and internal accounts with the same name are counted apart.
 *
 * Runs on an in-memory SQLite copy of request_draft_rate (MySQL date syntax is
 * translated), so it needs no database server. The api.php wiring is covered
 * by reading the source.
 *
 *   php tests/login_throttle_test.php
 *
 * Exit code 0 when every check passes, 1 otherwise.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "pdo_sqlite is required.\n");
    exit(2);
}

final class SaHttpException extends RuntimeException
{
    public function __construct(public readonly int $statusCode, string $message = '', public readonly ?string $errorCode = null)
    {
        parent::__construct($message);
    }
}

/** SQLite PDO that understands the one MySQL date expression LoginThrottle uses. */
final class MysqlDatePdo extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $query = preg_replace_callback(
            '/DATE_SUB\(NOW\(\), INTERVAL (\d+) MINUTE\)/',
            static fn (array $m): string => "datetime('now', '-{$m[1]} minutes')",
            $query
        );
        return parent::prepare($query, $options);
    }
}

require_once dirname(__DIR__) . '/app/services/LoginThrottle.php';
ini_set('error_log', sys_get_temp_dir() . '/sa-login-throttle-test.log');

$pdo = new MysqlDatePdo('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("CREATE TABLE request_draft_rate (
    id INTEGER PRIMARY KEY AUTOINCREMENT, client_hash CHAR(64) NOT NULL, bucket VARCHAR(20) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)");

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failures += $ok ? 0 : 1;
};
$locked = static function (LoginThrottle $t, string $portal, string $login): bool {
    try {
        $t->assertAllowed($portal, $login);
        return false;
    } catch (SaHttpException $e) {
        return $e->statusCode === 429 && $e->errorCode === 'login_locked';
    }
};

$ip = new LoginThrottle($pdo, '203.0.113.10');
for ($i = 1; $i <= 4; $i++) {
    $ip->recordFailure('internal', 'staff.one');
}
$check(!$locked($ip, 'internal', 'staff.one'), '4 failures: still allowed');
$ip->recordFailure('internal', 'staff.one');
$check($locked($ip, 'internal', 'staff.one'), '5 failures: account locked (429, code login_locked)');
$check($locked(new LoginThrottle($pdo, '198.51.100.7'), 'internal', 'STAFF.ONE '), 'lock follows the account to another connection, any letter case');
$check(!$locked($ip, 'internal', 'staff.two'), 'another account is not locked');
$check(!$locked($ip, 'client', 'staff.one'), 'a client account with the same name is counted apart');

// Old failures stop counting.
$pdo->exec("UPDATE request_draft_rate SET created_at = datetime('now', '-16 minutes')");
$check(!$locked($ip, 'internal', 'staff.one'), 'failures older than 15 minutes no longer count');

// Success clears the account's failures.
for ($i = 1; $i <= 4; $i++) {
    $ip->recordFailure('client', 'ana@example.com');
}
$ip->recordSuccess('client', 'ana@example.com');
$ip->recordFailure('client', 'ana@example.com');
$check(!$locked($ip, 'client', 'ana@example.com'), 'a successful sign-in resets the account count');

// One connection guessing across many accounts.
$pdo->exec('DELETE FROM request_draft_rate');
$spray = new LoginThrottle($pdo, '192.0.2.55');
for ($i = 1; $i <= 20; $i++) {
    $spray->recordFailure('internal', 'user' . $i);
}
$check($locked($spray, 'internal', 'never.tried'), '20 failures from one connection lock that connection');
$check(!$locked(new LoginThrottle($pdo, '192.0.2.56'), 'internal', 'never.tried'), 'other connections are not locked');

$stored = $pdo->query('SELECT client_hash FROM request_draft_rate')->fetchAll(PDO::FETCH_COLUMN);
$check(!in_array('user1', $stored, true) && !in_array('192.0.2.55', $stored, true), 'usernames and IP addresses are stored only as hashes');

// The API uses it on both sign-in forms, and checks passwords with the policy.
$api = (string) file_get_contents(dirname(__DIR__) . '/web/api.php');
$check(substr_count($api, '->assertAllowed(') === 2 && substr_count($api, '->recordFailure(') === 2
    && substr_count($api, '->recordSuccess(') === 2, 'client and internal sign-in both use the lockout');
$check(substr_count($api, 'sa_assert_password_allowed(') === 5, 'all four password-setting actions use the password policy');
$check(!preg_match('/strlen\(\$(new)?[pP]assword\) < 10/', $api), 'no 10-character password check is left');

echo $failures === 0 ? "All login lockout checks passed.\n" : "{$failures} login lockout check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
