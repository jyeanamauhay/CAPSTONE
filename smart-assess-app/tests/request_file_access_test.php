<?php
declare(strict_types=1);

/*
 * Item 29 (request reference ID security): uploaded IDs and land documents must not be
 * reachable by anyone who is not signed in as Staff.
 *
 *  - Over HTTP (PHP's built-in server, web/ as the document root): anonymous requests to
 *    the document endpoint are refused, whatever the document or reference, and no file
 *    bytes are returned.
 *  - Uploads live in private_uploads/, outside the web document root, so they cannot be
 *    fetched by their path.
 *  - Source checks: the endpoint requires a Staff session (role 2), finds the file by
 *    document ID AND reference number (never by file name), and sends no-store headers.
 *
 * Run: php tests/request_file_access_test.php   (no database needed)
 * Exit code 0 when every check passes, 1 otherwise.
 */

if (PHP_SAPI !== 'cli' || !extension_loaded('curl')) {
    fwrite(STDERR, "Run from the command line with the curl extension.\n");
    exit(2);
}

$project = dirname(__DIR__);
$web = $project . '/web';
$port = 8765 + random_int(0, 500);
$results = [];
$check = static function (string $name, bool $passed, mixed $detail = '') use (&$results): void {
    $results[] = [$passed, $name, $passed ? '' : substr(is_string($detail) ? $detail : (string) json_encode($detail), 0, 300)];
};

// Start a throwaway server on web/ (the same document root the live site uses).
$server = proc_open(
    ['php', '-S', '127.0.0.1:' . $port, '-t', $web],
    [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
    $pipes
);
usleep(800000);

$get = static function (string $path) use ($port): array {
    $ch = curl_init('http://127.0.0.1:' . $port . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => false, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 10]);
    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, $body];
};

$cases = [
    'a valid-looking document and reference' => '/request-file.php?doc=1&ref=DR-2026-AAAAAAAA',
    'a download request' => '/request-file.php?doc=1&ref=DR-2026-AAAAAAAA&download=1',
    'a land transfer reference' => '/request-file.php?doc=7&ref=LT-2026-BBBBBBBB-2',
    'a request with no reference' => '/request-file.php?doc=1',
    'a request with a path-style reference' => '/request-file.php?doc=1&ref=..%2F..%2Fetc%2Fpasswd',
];
foreach ($cases as $label => $path) {
    [$status, $body] = $get($path);
    $check("anonymous visitor is refused for {$label}", $status === 401, "HTTP {$status}");
    $check("no file content is returned for {$label}", !str_contains($body, "\x89PNG") && !str_contains($body, '%PDF') && !str_contains($body, "\xFF\xD8\xFF"), substr($body, 0, 80));
}

// Uploads must not be served from the web root.
[$uploadStatus] = $get('/../private_uploads/requests/anything.jpg');
$check('uploaded files are not reachable by path from the web root', $uploadStatus === 404, "HTTP {$uploadStatus}");
[$uploadStatus2] = $get('/private_uploads/requests/anything.jpg');
$check('private_uploads is not served by the web server', $uploadStatus2 === 404, "HTTP {$uploadStatus2}");

proc_terminate($server);
foreach ($pipes as $pipe) {
    if (is_resource($pipe)) {
        fclose($pipe);
    }
}

// ================= Source checks on the access rules =================
$endpoint = (string) file_get_contents($web . '/request-file.php');
$check('the endpoint requires a signed-in Staff session (role 2)', str_contains($endpoint, 'sa_current_internal()')
    && str_contains($endpoint, "(int) \$user['role_id'] !== 2"));
$check('the file is found by document ID AND reference number', str_contains($endpoint, 'WHERE rd.id = :document_id AND r.reference_no = :reference'));
$check('the endpoint never looks a file up by its name', !preg_match('/\$_GET\[[\'"](?:name|file|path)[\'"]\]/', $endpoint));
$check('the reference format is validated before any lookup', str_contains($endpoint, "preg_match('/^(?:DR|LT)-"));
$check('responses are not cached and sniffing is off', str_contains($endpoint, "header('Cache-Control: no-store, private')")
    && str_contains($endpoint, "header('X-Content-Type-Options: nosniff')"));
$check('each opening by staff is recorded', str_contains($endpoint, 'AiVerification::recordOriginalOpened'));
$check('the uploads folder is read from outside the web root', str_contains($endpoint, "dirname(__DIR__) . '/private_uploads/requests'")
    && !is_dir($web . '/private_uploads'));

$passed = count(array_filter($results, static fn ($r) => $r[0]));
foreach ($results as [$ok, $name, $detail]) {
    echo ($ok ? 'PASS  ' : 'FAIL  ') . $name . ($ok || $detail === '' ? '' : " -- {$detail}") . "\n";
}
echo "\n{$passed} / " . count($results) . " passed\n";
exit($passed === count($results) ? 0 : 1);
