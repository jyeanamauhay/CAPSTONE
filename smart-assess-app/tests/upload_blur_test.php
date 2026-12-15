<?php
/**
 * Blur check at upload (web/api.php: sa_image_sharpness, sa_blur_refusal). Runs without a database.
 * Uses the repo's real sample images (web/assets) and generated card images.
 *
 *   php tests/upload_blur_test.php
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$app = dirname(__DIR__);
$api = (string) file_get_contents($app . '/web/api.php');
$from = strpos($api, 'const SA_MIN_IMAGE_SHARPNESS');
$to = strpos($api, 'function sa_validate_upload(');
if ($from === false || $to === false) {
    fwrite(STDERR, "Could not find the blur check in web/api.php.\n");
    exit(2);
}
if (!defined('IMAGETYPE_JPEG')) {
    fwrite(STDERR, "GD is required.\n");
    exit(2);
}
$file = tempnam(sys_get_temp_dir(), 'sa-blur-') . '.php';
file_put_contents($file, '<?php ' . substr($api, $from, $to - $from));
require $file;
@unlink($file);

$work = sys_get_temp_dir() . '/sa-blur-' . getmypid();
@mkdir($work, 0700, true);
$results = [];
$check = function (string $name, bool $ok, $detail = null) use (&$results) {
    $results[] = $ok;
    echo ($ok ? 'PASS' : 'FAIL') . '  ' . $name . ($ok || $detail === null ? '' : '   ' . json_encode($detail)) . "\n";
};

// Generated card: sharp, then blurred by increasing amounts.
$base = imagecreatetruecolor(1000, 630);
$bg = imagecolorallocate($base, 40, 90, 200);
imagefilledrectangle($base, 0, 0, 999, 629, $bg);
$white = imagecolorallocate($base, 255, 255, 255);
$black = imagecolorallocate($base, 10, 10, 10);
imagefilledrectangle($base, 40, 60, 260, 400, $white);
for ($i = 0; $i < 12; $i++) {
    imagestring($base, 5, 300, 80 + $i * 40, "ANA C. BONADO LINE $i 09-01-1960", $white);
}
for ($i = 0; $i < 8; $i++) {
    imagestring($base, 4, 60, 420 + $i * 22, "ADDRESS TEXT LINE NUMBER $i BAGALANGIT", $black);
}
$make = function (int $passes) use ($base, $work) {
    $img = imagecreatetruecolor(1000, 630);
    imagecopy($img, $base, 0, 0, 0, 0, 1000, 630);
    for ($k = 0; $k < $passes; $k++) {
        imagefilter($img, IMG_FILTER_GAUSSIAN_BLUR);
    }
    $path = $work . "/card-blur$passes.png";
    imagepng($img, $path);
    return $path;
};
$sharpPath = $make(0);
$blur3 = $make(3);
$blur8 = $make(8);

$sharp = sa_image_sharpness($sharpPath);
$check('a sharp generated card scores above the threshold', $sharp !== null && $sharp > 40, $sharp);
$check('a sharp generated card is accepted', sa_blur_refusal($sharpPath) === null);
$check('a card blurred three times is refused with a retake message', ($msg = sa_blur_refusal($blur3)) !== null && str_contains($msg, 'too blurry'), sa_image_sharpness($blur3));
$check('a card blurred eight times is refused', sa_blur_refusal($blur8) !== null, sa_image_sharpness($blur8));
$noisy = imagecreatefrompng($blur3);
for ($y = 0; $y < 630; $y++) {
    for ($x = 0; $x < 1000; $x++) {
        $c = imagecolorat($noisy, $x, $y);
        $j = random_int(-40, 40);
        imagesetpixel($noisy, $x, $y, imagecolorallocate($noisy, max(0, min(255, (($c >> 16) & 255) + $j)), max(0, min(255, (($c >> 8) & 255) + $j)), max(0, min(255, ($c & 255) + $j))));
    }
}
$noisyPath = $work . '/card-blur3-noise.png';
imagepng($noisy, $noisyPath);
$check('a blurred card with grain is still refused (noise is not counted as detail)', sa_blur_refusal($noisyPath) !== null, sa_image_sharpness($noisyPath));

$clear = $app . '/web/assets/ID CLear.png';
$blurrySample = $app . '/web/assets/Blurry ID.png';
if (is_file($clear) && is_file($blurrySample)) {
    $check('the repo\'s clear ID sample is accepted', sa_blur_refusal($clear) === null, sa_image_sharpness($clear));
    $check('the repo\'s blurry ID sample is refused', sa_blur_refusal($blurrySample) !== null, sa_image_sharpness($blurrySample));
} else {
    echo "SKIP  repo sample images not found\n";
}

$check('an unreadable file is not refused by the blur check (left to the existing checks)', sa_blur_refusal($work . '/missing.png') === null);
$text = $work . '/not-an-image.jpg';
file_put_contents($text, 'plain text, not an image');
$check('a file that is not an image is not refused by the blur check', sa_blur_refusal($text) === null);

foreach (glob($work . '/*') ?: [] as $f) {
    @unlink($f);
}
@rmdir($work);
$failed = count(array_filter($results, fn($r) => !$r));
echo "\n" . (count($results) - $failed) . ' / ' . count($results) . " passed\n";
exit($failed === 0 ? 0 : 1);
