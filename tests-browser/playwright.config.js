/**
 * Browsertests gegen eine Wegwerf-Installation (bin/integration-setup.sh),
 * siehe docs/ARCHITECTURE.md, „Entwicklung".
 *
 *   CTP_WP_DIR    Verzeichnis der Installation (Pflicht)
 *   CTP_WP_URL    Adresse des Testservers (Standard: http://127.0.0.1:8897)
 *   CTP_CHROMIUM  vorhandener Chromium statt des von Playwright geladenen
 */

const path = require('path');
const { defineConfig } = require('@playwright/test');

if (!process.env.CTP_WP_DIR) {
	throw new Error('CTP_WP_DIR fehlt: Verzeichnis aus bin/integration-setup.sh angeben.');
}

const wordpress = path.resolve(process.env.CTP_WP_DIR);
const url = new URL(process.env.CTP_WP_URL || 'http://127.0.0.1:8897');
const quote = (value) => "'" + value.replace(/'/g, "'\\''") + "'";

module.exports = defineConfig({
	testDir: __dirname,
	outputDir: path.join(__dirname, '..', 'test-results'),
	// Der eingebaute PHP-Server arbeitet eine Anfrage nach der anderen ab.
	// PHP_CLI_SERVER_WORKERS bleibt ungesetzt: Die Kindprozesse ueberleben das
	// Beenden.
	workers: 1,
	retries: 0,
	forbidOnly: !!process.env.CI,
	reporter: 'list',
	timeout: 20000,
	use: {
		baseURL: url.origin,
		locale: 'de-DE',
		timezoneId: 'Europe/Berlin',
		launchOptions: process.env.CTP_CHROMIUM ? { executablePath: process.env.CTP_CHROMIUM } : {},
	},
	webServer: {
		// `exec`, damit Playwright den Server selbst beendet und nicht die Shell davor.
		command: [
			'php', quote(path.join(__dirname, 'seed.php')), quote(wordpress), quote(url.origin),
			'&& exec php -S', quote(url.host), '-t', quote(wordpress), quote(path.join(__dirname, 'router.php')),
			// Ohne das Zugriffsprotokoll des Servers; die Meldungen von seed.php bleiben sichtbar.
			'2>/dev/null',
		].join(' '),
		url: url.origin + '/bt-liste/',
		reuseExistingServer: false,
	},
});
