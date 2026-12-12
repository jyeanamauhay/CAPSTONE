<?php
declare(strict_types=1);

/*
 * bootstrap.php loads the app's own settings (DB_*, SMART_ASSESS_*, IPROG_*) from $_SERVER and from
 * web/.htaccess SetEnv lines (Hostinger's LiteSpeed passes them only on a process's first request),
 * never a client header or another name, and never over a real environment value.
 * No database, no network.
 */
$_SERVER['SMART_ASSESS_DB_PASS'] = 'from-server';
$_SERVER['HTTP_DB_HOST'] = 'from-a-client-header';
$_SERVER['DB_PASSWORD'] = 'not-an-app-setting';
foreach (['SMART_ASSESS_DB_PASS', 'DB_HOST', 'IPROG_API_TOKEN', 'SMART_ASSESS_GMAIL_DIR', 'SMART_ASSESS_PLAIN'] as $name) {
    putenv($name);
}
putenv('DB_USER=already-set');

require dirname(__DIR__) . '/web/bootstrap.php';

$file = tempnam(sys_get_temp_dir(), 'sa-htaccess-');
file_put_contents($file, implode("\n", [
    '# server-only settings',
    'SetEnv DB_HOST localhost',
    '  SetEnv IPROG_API_TOKEN "quoted token"',
    'SetEnv SMART_ASSESS_GMAIL_DIR /home/u/gmail',
    'SetEnv SMART_ASSESS_PLAIN plain',
    'SetEnv SMART_ASSESS_DB_PASS from-file',
    'SetEnv DB_USER from-file',
    'SetEnv HTTP_X evil',
    'SetEnv PATH /tmp/evil',
    'RewriteEngine On',
]));
sa_load_settings(['SMART_ASSESS_DB_PASS' => 'from-server'], $file);
unlink($file);

$checks = [
    'the DB password is copied from $_SERVER' => getenv('SMART_ASSESS_DB_PASS') === 'from-server',
    'a client header (HTTP_*) is never copied' => getenv('HTTP_DB_HOST') === false,
    'a name outside the app settings is never copied' => getenv('DB_PASSWORD') === false,
    '.htaccess: DB_HOST is read' => getenv('DB_HOST') === 'localhost',
    '.htaccess: a quoted value loses its quotes' => getenv('IPROG_API_TOKEN') === 'quoted token',
    '.htaccess: SMART_ASSESS_* paths and plain values are read' => getenv('SMART_ASSESS_GMAIL_DIR') === '/home/u/gmail' && getenv('SMART_ASSESS_PLAIN') === 'plain',
    '.htaccess: $_SERVER wins over the file for the same name' => getenv('SMART_ASSESS_DB_PASS') === 'from-server',
    'a real environment value is kept' => getenv('DB_USER') === 'already-set',
    '.htaccess: other names are never set' => getenv('HTTP_X') === false && getenv('PATH') !== '/tmp/evil',
];
$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS  ' : 'FAIL  ') . $name . "\n";
    $failed += $passed ? 0 : 1;
}
echo (count($checks) - $failed) . ' / ' . count($checks) . " passed\n";
exit($failed === 0 ? 0 : 1);
