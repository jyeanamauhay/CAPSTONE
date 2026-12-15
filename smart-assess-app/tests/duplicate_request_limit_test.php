<?php
declare(strict_types=1);

/*
 * One request per applicant per day (Document Request and Land Transfer), and no new request while an
 * earlier one is still open. Checks the identity normalisation directly and that the submit flow runs the
 * check before anything is written. The database behaviour needs a dedicated *_test database and is not
 * covered here.
 *
 *   php tests/duplicate_request_limit_test.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$app = dirname(__DIR__);
$api = (string) file_get_contents($app . '/web/api.php');
$results = [];
$check = static function (string $name, bool $passed, mixed $detail = '') use (&$results): void {
    $results[] = [$passed, $name, $detail];
    echo ($passed ? 'PASS  ' : 'FAIL  ') . $name . ($passed ? '' : '   ' . json_encode($detail)) . "\n";
};
$between = static function (string $source, string $start, string $end): string {
    $from = strpos($source, $start);
    if ($from === false) {
        return '';
    }
    $to = strpos($source, $end, $from + strlen($start));
    return $to === false ? '' : substr($source, $from, $to - $from);
};

$identity = $between($api, "/**\n * The applicant's identity", "/**\n * One request per applicant per day");
$file = tempnam(sys_get_temp_dir(), 'sa-identity-') . '.php';
file_put_contents($file, "<?php\n" . $identity);
require $file;
@unlink($file);

$check('the same name in different letter case and spacing is one identity',
    sa_identity_name('Juan', 'dela  Cruz', 'Santos') === sa_identity_name('JUAN', 'DELA CRUZ', ' santos '));
$check('apostrophes and hyphens do not separate a name', sa_identity_name("O'Neil", '', 'Ana-Marie') === sa_identity_name('ONeil', '', 'AnaMarie'));
$check('a different name is a different identity', sa_identity_name('Juan', '', 'Santos') !== sa_identity_name('Pedro', '', 'Santos'));
$check('the mobile number is compared by its last 10 digits, whatever the prefix or spacing',
    sa_identity_number('+63 917 200 1145') === '9172001145' && sa_identity_number('09172001145') === '9172001145'
    && sa_identity_number('0917-200-1145') === '9172001145');
$check('a different mobile number is a different identity', sa_identity_number('09172001145') !== sa_identity_number('09172001146'));

$submit = $between($api, 'function sa_submit_request(array $data): array', "\nfunction ");
$blockPos = strpos($submit, 'sa_duplicate_request_block(');
$insertPos = strpos($submit, 'INSERT INTO requests');
$check('the submit flow checks for a duplicate before the request is inserted',
    $blockPos !== false && $insertPos !== false && $blockPos < $insertPos);
$check('a refused duplicate is a 422 with a reason and writes nothing',
    str_contains($submit, 'throw new SaHttpException(422, $blockedReason);'));
$check('the duplicate query does not filter by request type, so both flows count', !str_contains($between($api, 'function sa_duplicate_request_block(', "\nfunction "), "flow"));

$failed = array_filter($results, static fn (array $r): bool => !$r[0]);
echo "\n" . (count($results) - count($failed)) . ' / ' . count($results) . " passed\n";
exit($failed === [] ? 0 : 1);
