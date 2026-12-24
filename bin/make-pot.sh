#!/usr/bin/env bash
# Erzeugt die Uebersetzungsvorlage languages/churchtools-plugin.pot mit
# `wp i18n make-pot`.
#
#   bin/make-pot.sh
#
# Umgebung:
#   WP_CLI              Aufruf von WP-CLI, z. B. "php wp-cli.phar" (Standard:
#                       bin/wp-cli.sh laedt es in ein temporaeres Verzeichnis)
set -euo pipefail

cd "$(dirname "$0")/.."

if [ -n "${WP_CLI:-}" ]; then
    wp() {
        # `command`, weil WP_CLI selbst `wp` heissen darf - siehe
        # bin/integration-setup.sh.
        # shellcheck disable=SC2086 # WP_CLI darf aus mehreren Woertern bestehen
        command $WP_CLI "$@"
    }
else
    TMP=$(mktemp -d)
    trap 'rm -rf "$TMP"' EXIT
    bin/wp-cli.sh "$TMP/wp-cli.phar"
    wp() {
        # Ohne Meldungen: WP-CLI 2.12.0 wirft unter PHP 8.5 sehr viele
        # "Deprecated". Seine eigenen Fehler und der Exit-Code kommen trotzdem an.
        php -d memory_limit=1G -d error_reporting=0 -d display_errors=0 "$TMP/wp-cli.phar" "$@"
    }
fi

wp i18n make-pot . languages/churchtools-plugin.pot \
    --domain=churchtools-plugin \
    --exclude=".claude,blocks/*/build,tests-integration,tests-browser,bin" \
    --file-comment="Copyright (C) $(date -u +%Y) wirsindcgks
This file is distributed under the GPL-2.0-or-later license." \
    --headers='{"Report-Msgid-Bugs-To":"https://github.com/wirsindcgks/connect-churchtools/issues"}'
