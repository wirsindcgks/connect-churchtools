<?php

/**
 * Anmeldung ohne Passwort fuer die Browsertests des Backends: gibt die beiden
 * Cookies des ersten Benutzers der Wegwerf-Installation als JSON aus.
 *
 *   php tests-browser/admin-cookie.php <wordpress-verzeichnis> <adresse>
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' || $argc < 3) {
    exit(1);
}

[, $ctp_dir, $ctp_url] = $argv;

$_SERVER['HTTP_HOST'] = (string) parse_url($ctp_url, PHP_URL_HOST) . ':' . (string) parse_url($ctp_url, PHP_URL_PORT);

require $ctp_dir . '/wp-load.php';

// Stellt eine Sitzung aus - nie in einer echten Installation.
if (!defined('DB_FILE') || DB_FILE !== 'integration.sqlite') {
    fwrite(STDERR, "admin-cookie.php laeuft nur gegen eine Installation aus bin/integration-setup.sh.\n");
    exit(1);
}

$ctp_expires = time() + HOUR_IN_SECONDS;
$ctp_token = WP_Session_Tokens::get_instance(1)->create($ctp_expires);

echo wp_json_encode([
    [AUTH_COOKIE, wp_generate_auth_cookie(1, $ctp_expires, 'auth', $ctp_token)],
    [LOGGED_IN_COOKIE, wp_generate_auth_cookie(1, $ctp_expires, 'logged_in', $ctp_token)],
]);
