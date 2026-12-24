#!/usr/bin/env bash
# Legt eine frische WordPress-Installation fuer die Integrationstests an
# (tests-integration/, Sicherheits-Review 2026-09-14, Phase 5.2) - nie die
# eigene Testumgebung, denn die Tests speichern Einstellungen und rufen
# uninstall.php auf. Ohne CTP_DB_HOST mit SQLite, sonst mit MySQL/MariaDB.
#
#   bin/integration-setup.sh <verzeichnis>
#
# Auch die Browsertests (tests-browser/) bauen darauf auf.
#
# Umgebung:
#   CTP_WP_URL          Adresse der Seite (Standard: http://example.test). Wer sie
#                       setzt, richtet fuer die Browsertests ein: ohne WP-Cron
#                       und ohne Abrufe nach aussen.
#   WP_CLI              Aufruf von WP-CLI (Standard: wp), z. B. "php wp-cli.phar"
#   SQLITE_PLUGIN_SRC   vorhandenes sqlite-database-integration-Verzeichnis statt Download
#   CTP_WP_VERSION      WordPress-Version (Standard: die neueste)
#   CTP_DB_HOST         MySQL/MariaDB statt SQLite, Schreibweise wie DB_HOST
#                       (host, host:port oder localhost:/pfad/zum/socket)
#   CTP_DB_NAME, CTP_DB_USER, CTP_DB_PASSWORD
#                       dazu die Datenbank. Sie muss schon da und leer sein: Die
#                       Tests ueberschreiben und deinstallieren.
set -euo pipefail

TARGET=${1:?Zielverzeichnis fehlt}
WP_CLI=${WP_CLI:-wp}
PLUGIN_DIR=$(cd "$(dirname "$0")/.." && pwd)

wp() {
    # `command`, weil WP_CLI standardmaessig selbst `wp` heisst: Ohne das riefe
    # sich diese Funktion endlos selbst auf (im ersten CI-Lauf so passiert -
    # lokal fiel es nicht auf, weil WP_CLI dort auf die .phar zeigte).
    # shellcheck disable=SC2086 # WP_CLI darf aus mehreren Woertern bestehen
    command $WP_CLI --path="$TARGET" "$@"
}

EXTRA_PHP="define( 'WP_DEBUG', true );
define( 'WP_DEBUG_DISPLAY', false );"

if [ -z "${CTP_DB_HOST:-}" ]; then
    EXTRA_PHP="define( 'DB_DIR', __DIR__ . '/wp-content/database/' );
define( 'DB_FILE', 'integration.sqlite' );
$EXTRA_PHP"
fi

if [ -n "${CTP_WP_URL:-}" ]; then
    EXTRA_PHP="$EXTRA_PHP
define( 'DISABLE_WP_CRON', true );
define( 'WP_HTTP_BLOCK_EXTERNAL', true );"
fi

# Vor dem ersten Schreiben: Eine Datenbank mit Tabellen gehoert jemandem. Die
# Zugangsdaten liest PHP aus der Umgebung, damit das Passwort in keiner
# Prozessliste steht.
if [ -n "${CTP_DB_HOST:-}" ]; then
    : "${CTP_DB_NAME:?CTP_DB_NAME fehlt}" "${CTP_DB_USER:?CTP_DB_USER fehlt}"
    export CTP_DB_HOST CTP_DB_NAME CTP_DB_USER CTP_DB_PASSWORD="${CTP_DB_PASSWORD:-}"

    php <<'PHP'
<?php
[$host, $rest] = array_pad(explode(':', getenv('CTP_DB_HOST'), 2), 2, '');
$socket = str_starts_with($rest, '/') ? $rest : null;
$port = $socket === null && $rest !== '' ? (int) $rest : null;

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($host, getenv('CTP_DB_USER'), getenv('CTP_DB_PASSWORD'), getenv('CTP_DB_NAME'), $port, $socket);
    $tables = $db->query('SHOW TABLES')->num_rows;
} catch (mysqli_sql_exception $exception) {
    fwrite(STDERR, 'Datenbank nicht erreichbar: ' . $exception->getMessage() . "\n");
    exit(1);
}

if ($tables > 0) {
    fwrite(STDERR, 'Abbruch: Die Datenbank ' . getenv('CTP_DB_NAME') . " enthaelt schon $tables Tabellen.\n");
    exit(1);
}
PHP
fi

rm -rf "$TARGET"
mkdir -p "$TARGET"

wp core download --skip-content --force ${CTP_WP_VERSION:+--version="$CTP_WP_VERSION"}

mkdir -p "$TARGET/wp-content/plugins" "$TARGET/wp-content/database"

if [ -z "${CTP_DB_HOST:-}" ]; then
    if [ -n "${SQLITE_PLUGIN_SRC:-}" ]; then
        cp -R "$SQLITE_PLUGIN_SRC" "$TARGET/wp-content/plugins/sqlite-database-integration"
    else
        curl -fsSL -o "$TARGET/sqlite.zip" https://downloads.wordpress.org/plugin/sqlite-database-integration.zip
        unzip -q "$TARGET/sqlite.zip" -d "$TARGET/wp-content/plugins"
        rm "$TARGET/sqlite.zip"
    fi

    cp "$TARGET/wp-content/plugins/sqlite-database-integration/db.copy" "$TARGET/wp-content/db.php"

    wp config create --dbname=wordpress --dbuser=unused --dbpass=unused --skip-check --force \
        --extra-php <<<"$EXTRA_PHP"
else
    # Das Passwort kommt erst danach in die Datei, aus demselben Grund wie oben.
    wp config create --dbname="$CTP_DB_NAME" --dbuser="$CTP_DB_USER" --dbhost="$CTP_DB_HOST" \
        --dbpass=ctp-password-placeholder --skip-check --force --extra-php <<<"$EXTRA_PHP"

    php -r '
        $config = file_get_contents($argv[1]);
        $config = str_replace("\x27ctp-password-placeholder\x27", var_export(getenv("CTP_DB_PASSWORD"), true), $config, $count);
        $count === 1 || exit(1);
        file_put_contents($argv[1], $config);
    ' "$TARGET/wp-config.php"
fi

wp core install --url="${CTP_WP_URL:-http://example.test}" --title=Integration --admin_user=admin \
    --admin_password="$(php -r 'echo bin2hex(random_bytes(12));')" --admin_email=admin@example.test --skip-email

ln -s "$PLUGIN_DIR" "$TARGET/wp-content/plugins/churchtools-plugin"
wp plugin activate churchtools-plugin

echo "WordPress fuer Integrationstests liegt in $TARGET"
