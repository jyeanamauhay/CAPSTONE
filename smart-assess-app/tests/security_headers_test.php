<?php
declare(strict_types=1);

/*
 * Security headers (web/security-headers.php) on real responses from the PHP
 * built-in server: the public legal pages (no database) and the API.
 *  - X-Frame-Options SAMEORIGIN and CSP frame-ancestors 'self' (clickjacking);
 *  - X-Content-Type-Options nosniff, Referrer-Policy, Permissions-Policy;
 *  - no X-Powered-By header (the PHP version is not advertised);
 *  - Strict-Transport-Security only on HTTPS (checked by reading the source,
 *    because the built-in server has no HTTPS).
 *
 *   php tests/security_headers_test.php
 *
 * Exit code 0 when every check passes, 1 otherwise.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$web = dirname(__DIR__) . '/web';
$port = 18000 + random_int(0, 999);
$log = sys_get_temp_dir() . '/sa-headers-test-' . bin2hex(random_bytes(3)) . '.log';
$server = proc_open(
    [PHP_BINARY, '-d', 'expose_php=1', '-S', '127.0.0.1:' . $port, '-t', $web],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
    $pipes,
    $web,
    ['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_NAME' => 'none', 'DB_USER' => 'none', 'PATH' => (string) getenv('PATH')]
);
register_shutdown_function(static function () use ($server, $log): void {
    proc_terminate($server);
    @unlink($log);
});
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failures += $ok ? 0 : 1;
};

/** Lower-case header name => value, for one GET request. */
$headers = static function (string $path) use ($port): array {
    $context = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]);
    @file_get_contents('http://127.0.0.1:' . $port . $path, false, $context);
    $out = [];
    foreach ($http_response_header ?? [] as $line) {
        if (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $out[strtolower(trim($name))] = trim($value);
        }
    }
    return $out;
};

foreach (['/terms.php', '/privacy-policy.php', '/api.php?action=no_such_action'] as $path) {
    $h = $headers($path);
    $check(($h['x-frame-options'] ?? '') === 'SAMEORIGIN', $path . ': X-Frame-Options SAMEORIGIN');
    $check(str_contains($h['content-security-policy'] ?? '', "frame-ancestors 'self'"), $path . ": CSP frame-ancestors 'self'");
    $check(($h['x-content-type-options'] ?? '') === 'nosniff', $path . ': X-Content-Type-Options nosniff');
    $check(isset($h['referrer-policy'], $h['permissions-policy']), $path . ': Referrer-Policy and Permissions-Policy');
    $check(!isset($h['x-powered-by']), $path . ': no X-Powered-By (PHP version hidden)');
    $check(!isset($h['strict-transport-security']), $path . ': no HSTS over plain HTTP');
}

$source = (string) file_get_contents($web . '/security-headers.php');
$check(str_contains($source, "header('Strict-Transport-Security: max-age=31536000')") && str_contains($source, "\$_SERVER['HTTPS']"),
    'HSTS is sent on HTTPS requests');

echo $failures === 0 ? "All security header checks passed.\n" : "{$failures} security header check(s) failed.\n";
exit($failures === 0 ? 0 : 1);
