#!/usr/bin/env bash
# Laedt WP-CLI als feste Release-Version und prueft die Pruefsumme - fuer die
# CI und fuer bin/make-pot.sh.
#
#   bin/wp-cli.sh <zieldatei>
#
# Nicht ueber setup-php (tools: wp-cli): Das holte den jeweils neuesten
# Nightly-Build von github.com/wp-cli/builds; am 2026-10-02 antwortete die
# Adresse mit 503, setup-php meldete nur "Could not setup wp-cli" und lief
# weiter, und der Job scheiterte erst im naechsten Schritt an
# "wp: command not found".
#
# Version und Summe gehoeren zusammen - beim Anheben beide aendern (die Summe
# steht im Release als wp-cli-<version>.phar.sha256).
set -euo pipefail

TARGET=${1:?Zieldatei fehlt}
WP_CLI_VERSION=2.12.0
WP_CLI_SHA256=ce34ddd838f7351d6759068d09793f26755463b4a4610a5a5c0a97b68220d85c

curl -fsSL --retry 3 -o "$TARGET" \
    "https://github.com/wp-cli/wp-cli/releases/download/v${WP_CLI_VERSION}/wp-cli-${WP_CLI_VERSION}.phar" || {
    # Keine ungepruefte Teildatei liegen lassen.
    rm -f "$TARGET"
    echo "WP-CLI ${WP_CLI_VERSION} liess sich nicht laden." >&2
    exit 1
}

# macOS hat oft nur shasum, nicht sha256sum.
if command -v sha256sum >/dev/null 2>&1; then
    SUM=$(sha256sum "$TARGET")
else
    SUM=$(shasum -a 256 "$TARGET")
fi

if [ "${SUM%% *}" != "$WP_CLI_SHA256" ]; then
    rm -f "$TARGET"
    echo "Pruefsumme von WP-CLI ${WP_CLI_VERSION} stimmt nicht, Datei geloescht." >&2
    exit 1
fi
