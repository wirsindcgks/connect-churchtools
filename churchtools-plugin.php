<?php

/**
 * Plugin Name:       Connect ChurchTools
 * Plugin URI:        https://github.com/wirsindcgks/connect-churchtools
 * Description:       Termine, Gruppen und Beiträge aus ChurchTools auf der eigenen Website – als Shortcode, Gutenberg-Block oder WPBakery-Element. Unabhängiges Projekt, nicht von der ChurchTools Innovations GmbH.
 * Version:           2.10.1
 * Requires at least: 6.6
 * Requires PHP:      8.3
 * Author:            wirsindcgks
 * Author URI:        https://github.com/wirsindcgks
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       churchtools-plugin
 * Domain Path:       /languages
 */

declare(strict_types=1);

namespace ChurchToolsPlugin;

if (!defined('ABSPATH')) {
    exit;
}

// Must stay in lockstep with the "Version:" header above, the readme.txt
// "Stable tag" and the topmost CHANGELOG.md release — this constant is what
// cache-busts assets/css/*.css and assets/js/*.js on update and what the
// Übersicht tab reports as the installed version. Drifting apart once meant
// browsers kept serving a stale stylesheet after an update (it happened: the
// constant sat at 0.2.0 while the header already read 0.5.0), so
// tests/VersionConsistencyTest.php now asserts all four agree.
define('CTP_VERSION', '2.10.1');
define('CTP_PLUGIN_FILE', __FILE__);
define('CTP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CTP_PLUGIN_URL', plugin_dir_url(__FILE__));

if (file_exists(CTP_PLUGIN_DIR . 'vendor/autoload.php')) {
    require_once CTP_PLUGIN_DIR . 'vendor/autoload.php';
}

// Ohne vendor/ ist das nicht das Release-Paket, sondern der Quelltext (GitHubs
// „Source code (zip)", ein Klon ohne `composer install`). Dann nur ein Hinweis im
// Backend: Jede Klasse des Plugins waere ein schwerer Fehler auf der ganzen
// Website. class_exists() und nicht die Datei, weil auch ein Autoloader der
// Website die Klassen liefern kann.
if (!class_exists(Plugin::class)) {
    add_action('admin_notices', static function (): void {
        if (!current_user_can('activate_plugins')) {
            return;
        }

        printf(
            '<div class="notice notice-error"><p><strong>Connect ChurchTools:</strong> %1$s <a href="%2$s">%3$s</a></p></div>',
            esc_html__('Das Plugin ist unvollständig installiert und deshalb nicht aktiv. Bitte die Datei „churchtools-plugin-vX.Y.Z.zip“ installieren, nicht „Source code (zip)“. Einstellungen und Termine bleiben erhalten, wenn die vorhandene Version dabei ersetzt und nicht gelöscht wird.', 'churchtools-plugin'),
            esc_url('https://github.com/wirsindcgks/connect-churchtools/releases/latest'),
            esc_html__('Zum Download', 'churchtools-plugin')
        );
    });

    return;
}

register_activation_hook(__FILE__, [Db\Installer::class, 'activate']);
register_deactivation_hook(__FILE__, [Db\Installer::class, 'deactivate']);

add_action('plugins_loaded', static function (): void {
    Plugin::instance()->init();
});
