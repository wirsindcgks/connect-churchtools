<?php

/**
 * `?ctp_dunkel=1` stellt das Testtheme auf dunklen Grund - ueber dieselbe
 * Palette, aus der das Plugin die Grundfarbe liest (Frontend\AccentColor).
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

// Ohne das schreibt WordPress kein <title>, und die Einzelseiten setzen eins.
add_theme_support('title-tag');

// Nachgeladenes kommt von admin-ajax.php, dort steht der Schalter nur in der Herkunft.
$ctp_referer = (string) filter_input(INPUT_SERVER, 'HTTP_REFERER');

if (filter_input(INPUT_GET, 'ctp_dunkel') === '1' || str_contains($ctp_referer, 'ctp_dunkel=1')) {
    add_filter('wp_theme_json_data_theme', static function ($theme_json) {
        return $theme_json->update_with([
            'version' => 3,
            'settings' => [
                'color' => [
                    'palette' => [
                        ['slug' => 'base', 'name' => 'Base', 'color' => '#111111'],
                        ['slug' => 'contrast', 'name' => 'Contrast', 'color' => '#f5f5f5'],
                    ],
                ],
            ],
        ]);
    });

    add_action('wp_head', static function () {
        echo '<style>body { background: #111111; color: #f5f5f5; } a { color: #9ec5ff; }</style>';
    });
}
