<?php

/**
 * Router fuer den eingebauten PHP-Server (`php -S … -t <wordpress> router.php`):
 * vorhandene Dateien liefert der Server selbst, alles uebrige geht wie mit
 * mod_rewrite an index.php. Ohne `-t` antwortet wp-admin mit 404.
 */

declare(strict_types=1);

// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- local test server only, no WordPress loaded yet.
$ctp_path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- set by the server itself from `-t`.
$ctp_root = rtrim($_SERVER['DOCUMENT_ROOT'], '/');

if ($ctp_path !== '/' && file_exists($ctp_root . $ctp_path)) {
    if (!is_dir($ctp_root . $ctp_path) || file_exists($ctp_root . rtrim($ctp_path, '/') . '/index.php')) {
        return false;
    }
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';

require $ctp_root . '/index.php';
