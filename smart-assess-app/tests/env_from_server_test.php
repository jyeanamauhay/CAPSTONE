<?php
declare(strict_types=1);

/*
 * bootstrap.php copies the app's own .htaccess SetEnv settings from $_SERVER into getenv()
 * (Hostinger's LiteSpeed stopped passing them to getenv()), and never a client header.
 * No database, no network.
 */
$_SERVER['SMART_ASSESS_DB_PASS'] = 'from-server';
$_SERVER['DB_HOST'] = 'db.example';
$_SERVER['IPROG_API_TOKEN'] = 'token';
$_SERVER['HTTP_DB_HOST'] = 'from-a-client-header';
$_SERVER['DB_PASSWORD'] = 'not-an-app-setting';
putenv('SMART_ASSESS_DB_PASS');
putenv('DB_HOST');
putenv('IPROG_API_TOKEN');
putenv('DB_USER=already-set');
$_SERVER['DB_USER'] = 'should-not-replace';

require dirname(__DIR__) . '/web/bootstrap.php';

$checks = [
    'the DB password is copied' => getenv('SMART_ASSESS_DB_PASS') === 'from-server',
    'DB_HOST is copied' => getenv('DB_HOST') === 'db.example',
    'the SMS token is copied' => getenv('IPROG_API_TOKEN') === 'token',
    'a client header (HTTP_*) is never copied' => getenv('HTTP_DB_HOST') === false,
    'a name outside the app settings is never copied' => getenv('DB_PASSWORD') === false,
    'a real environment value is kept' => getenv('DB_USER') === 'already-set',
];
$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS  ' : 'FAIL  ') . $name . "\n";
    $failed += $passed ? 0 : 1;
}
echo (count($checks) - $failed) . ' / ' . count($checks) . " passed\n";
exit($failed === 0 ? 0 : 1);
