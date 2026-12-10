<?php
declare(strict_types=1);

/*
 * The password rule (app/services/PasswordPolicy.php) used by client
 * registration, Admin account creation/edit and the user's own profile.
 * Needs no database.
 *
 *   php tests/password_policy_test.php
 *
 * Exit code 0 when every check passes, 1 otherwise.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app/services/PasswordPolicy.php';

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failures += $ok ? 0 : 1;
};

$rejected = [
    'short1' => 'shorter than 12 characters',
    'abcdefghijkl' => 'letters only',
    '123456789012' => 'numbers only',
    'aaaaaaaaaaa1' => 'one repeated character',
    'Password1234' => 'common password with numbers added',
    'P@ssw0rd2026!' => 'common password with symbols added',
    'smartassess2026' => 'the system name',
    'Mabini123456' => 'the town name',
    'abab1212abab' => 'too few different characters',
    'jdelacruz2026' => 'contains the username',
    'Juana2026secure' => 'contains the person\'s first name',
    'mailbox99secure' => 'contains the email name',
    str_repeat('a1', 70) => 'longer than 128 characters',
];
foreach ($rejected as $password => $why) {
    $problem = PasswordPolicy::problem((string) $password, ['jdelacruz', 'mailbox99@example.com', 'Juana Dela Cruz']);
    $check($problem !== null, 'rejects ' . $why . ($problem ? ' — "' . $problem . '"' : ''));
}

$allowed = [
    'Kalabaw-tumakbo-42',
    'mango7 river bench',
    'Lupa at Bahay 2026',
    'ñandú-Batis-9081',
];
foreach ($allowed as $password) {
    $problem = PasswordPolicy::problem((string) $password, ['jdelacruz', 'mailbox99@example.com', 'Juana Dela Cruz']);
    $check($problem === null, 'accepts "' . $password . '"' . ($problem ? ' — but got "' . $problem . '"' : ''));
}

// Short personal words (under 4 characters) are not used, so "Ana" does not block every password with "ana".
$check(PasswordPolicy::problem('bananaSplit88x', ['ana', '', 'Li']) === null, 'ignores personal words shorter than 4 characters');
$check(PasswordPolicy::MIN_LENGTH === 12, 'minimum length is 12');

echo $failures === 0 ? "All password policy checks passed.\n" : "{$failures} password policy check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
