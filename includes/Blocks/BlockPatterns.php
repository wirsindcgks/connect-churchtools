<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Blocks;

use ChurchToolsPlugin\Posts\PostSettings;

/**
 * Vorlagen im Block-Editor: fertige Zusammenstellungen der drei Bloecke. Keine
 * eigene Option - deshalb auch kein Gegenstueck in WPBakery.
 */
final class BlockPatterns
{
    private const CATEGORY = 'churchtools';

    public function register(): void
    {
        // Nach den Bloecken, die auf der Vorgabe-Prioritaet haengen.
        add_action('init', [$this, 'registerPatterns'], 20);
    }

    public function registerPatterns(): void
    {
        register_block_pattern_category(self::CATEGORY, ['label' => 'ChurchTools']);

        foreach (self::patterns(PostSettings::isEnabled()) as $name => $pattern) {
            register_block_pattern($name, $pattern + ['categories' => [self::CATEGORY]]);
        }
    }

    /**
     * @return array<string, array{title: string, description: string, keywords: list<string>, content: string}>
     */
    public static function patterns(bool $postsEnabled): array
    {
        $multipleHomepages = __('Bei mehreren aktiven Homepages die passende im Block auswählen.', 'churchtools-plugin');

        $start = [
            self::heading(__('Nächster Termin', 'churchtools-plugin')),
            self::block('event-list', ['layout' => 'upcoming', 'limit' => 4, 'align' => 'wide']),
            self::heading(__('Unsere Gruppen', 'churchtools-plugin')),
            self::block('group-list', ['columns' => 3, 'align' => 'wide']),
        ];

        if ($postsEnabled) {
            $start[] = self::heading(__('Neuigkeiten', 'churchtools-plugin'));
            $start[] = self::block('post-list', ['limit' => 3, 'align' => 'wide']);
        }

        return [
            'churchtools-plugin/startseite' => [
                'title' => __('ChurchTools: Startseite', 'churchtools-plugin'),
                'description' => __('Die nächsten Termine und die Gruppen auf einer Seite.', 'churchtools-plugin') . ' ' . $multipleHomepages,
                'keywords' => ['churchtools', __('Startseite', 'churchtools-plugin'), __('Termine', 'churchtools-plugin')],
                'content' => implode("\n\n", $start),
            ],
            'churchtools-plugin/terminseite' => [
                'title' => __('ChurchTools: Terminseite', 'churchtools-plugin'),
                'description' => __('Terminliste mit Eventfinder, Suche und Monatstrennern.', 'churchtools-plugin'),
                'keywords' => ['churchtools', __('Termine', 'churchtools-plugin'), __('Kalender', 'churchtools-plugin')],
                'content' => self::block('event-list', ['layout' => 'list', 'eventfinder' => true, 'search' => true, 'monthDividers' => true]),
            ],
            'churchtools-plugin/gruppenseite' => [
                'title' => __('ChurchTools: Gruppenseite', 'churchtools-plugin'),
                'description' => __('Gruppen mit Gruppenfinder und Suche.', 'churchtools-plugin') . ' ' . $multipleHomepages,
                'keywords' => ['churchtools', __('Gruppen', 'churchtools-plugin')],
                'content' => self::block('group-list', ['finder' => true, 'search' => true, 'align' => 'wide']),
            ],
        ];
    }

    private static function heading(string $text): string
    {
        return "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">" . esc_html($text) . "</h2>\n<!-- /wp:heading -->";
    }

    /** @param array<string, int|string|bool> $attributes */
    private static function block(string $name, array $attributes): string
    {
        return '<!-- wp:churchtools-plugin/' . $name . ' ' . wp_json_encode($attributes) . ' /-->';
    }
}
