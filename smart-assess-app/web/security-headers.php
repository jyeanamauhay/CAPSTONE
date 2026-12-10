<?php
declare(strict_types=1);

/**
 * Security headers for every PHP page (public, internal, API, files):
 * - X-Frame-Options and CSP frame-ancestors: only SMART ASSESS itself may show
 *   its pages in a frame (the in-page document viewer), so no other site can
 *   load the portal in a hidden frame (clickjacking).
 * - nosniff: browsers use the declared Content-Type and never guess one.
 * - CSP base-uri, form-action and object-src: no injected <base>, no form
 *   posting to another site, no plug-ins. Scripts and styles are not
 *   restricted here because the pages use inline scripts.
 * - Strict-Transport-Security (HTTPS only): browsers use HTTPS for a year.
 * - X-Powered-By is removed so the PHP version is not advertised.
 * A page may still replace a header with a stricter one (request-file.php does).
 */
function sa_send_security_headers(): void
{
    if (headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; form-action 'self'; object-src 'none'");
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

if (PHP_SAPI !== 'cli') {
    sa_send_security_headers();
}
