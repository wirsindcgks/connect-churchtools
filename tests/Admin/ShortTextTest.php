<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\SettingsPage;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Hoechstens ein erklaerender Satz je Einstellung - und die Hinweise zu
 * Datenschutz und Datenverlust, die trotzdem bleiben muessen. Angaben, die sich
 * mit den Daten aendern (Beispieladresse, Stand), tragen `ctp-note` statt
 * `description` und zaehlen nicht.
 */
final class ShortTextTest extends TestCase
{
    private const FRAME = 'contains(concat(" ", normalize-space(@class), " "), " ctp-frame ")';
    private const PANEL = 'contains(concat(" ", normalize-space(@class), " "), " ctp-panel ")';

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_attachments();
        ctp_test_install_wpdb();
        $GLOBALS['ctp_test_caps'] = ['manage_options'];
        $GLOBALS['ctp_test_posts'] = [];
        $GLOBALS['ctp_test_settings'] = ['sections' => [], 'fields' => []];
        ctp_test_set_option('ctp_settings', [
            'calendars' => [1 => ['name' => 'Gottesdienste', 'enabled' => true, 'is_public' => false, 'color' => '#336699', 'default_image_id' => 0]],
            'resources' => [7 => ['name' => 'Saal', 'enabled' => true, 'sort_key' => 1]],
            'tags' => [7 => ['name' => 'Familie', 'enabled' => true, 'color' => 'blue']],
        ]);
        ctp_test_set_option('ctp_group_settings', [
            'show_places' => true,
            'homepages' => [3 => ['name' => 'Kleingruppen', 'hash' => 'abc', 'enabled' => true]],
        ]);
        ctp_test_set_option('ctp_post_settings', ['enabled' => true]);
        (new SettingsPage())->registerSettings();
    }

    protected function tearDown(): void
    {
        unset($_GET['page'], $_GET['tab'], $_GET['section']);
    }

    /** @return array<string, array{string, string, string}> */
    public static function forms(): array
    {
        $tabs = [
            'calendars' => 'events', 'tags' => 'events', 'rooms' => 'events', 'sync' => 'events',
            'groups' => 'groups', 'group_sync' => 'groups', 'group_pages' => 'groups',
            'post_sync' => 'posts', 'post_pages' => 'posts',
            'connection' => 'settings', 'updates' => 'settings',
        ];
        $forms = [];
        foreach ($tabs as $tab => $area) {
            $forms[$tab] = [$area, $tab, ''];
        }
        foreach (['style', 'tile', 'detail', 'list'] as $section) {
            $forms['design ' . $section] = ['settings', 'design', $section];
        }

        return $forms;
    }

    /** @return array<string, array{string, string, string}> */
    public static function everyPage(): array
    {
        return self::forms() + [
            'status' => ['', 'status', ''],
            'events' => ['events', 'events', ''],
            'embed' => ['events', 'embed', ''],
            'group_list' => ['groups', 'group_list', ''],
            'group_embed' => ['groups', 'group_embed', ''],
            'post_list' => ['posts', 'post_list', ''],
            'post_embed' => ['posts', 'post_embed', ''],
            'log' => ['settings', 'log', ''],
        ];
    }

    #[DataProvider('forms')]
    public function testOneSentencePerSettingAtMost(string $area, string $tab, string $section): void
    {
        $xpath = $this->render($area, $tab, $section);
        $seen = [];

        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " description ")]') as $description) {
            $this->assertInstanceOf(DOMElement::class, $description);
            $text = trim((string) preg_replace('/\s+/', ' ', $description->textContent));
            $sentences = preg_match_all('/[.!?](?=\s|$)/', str_replace('z. B.', 'zB', $text));
            $this->assertLessThanOrEqual(1, $sentences, $text);

            // Das naechste Gehaeuse: die Tabellenzelle, sonst die Karte.
            $box = $description->parentNode;
            while ($box instanceof DOMElement && $box->tagName !== 'td'
                && ! str_contains(' ' . $box->getAttribute('class') . ' ', ' ctp-panel ')) {
                $box = $box->parentNode;
            }
            $key = $box === null ? '' : (string) $box->getNodePath();
            $this->assertArrayNotHasKey($key, $seen, 'Zwei Erklaerungen an einer Stelle: ' . ($seen[$key] ?? '') . ' / ' . $text);
            $seen[$key] = $text;
        }

        $this->assertGreaterThan(0, $xpath->query('//div[' . self::PANEL . ']')->length);
    }

    /** Auf jeder Seite liegt jede Karte in genau einem gemeinsamen Rahmen, die Speicherleiste darunter. */
    #[DataProvider('everyPage')]
    public function testEveryCardSitsInTheOneFrameAndTheSaveBarBelowIt(string $area, string $tab, string $section): void
    {
        $xpath = $this->render($area, $tab, $section);

        $this->assertSame(1, $xpath->query('//div[' . self::FRAME . ']')->length);
        $this->assertSame(0, $xpath->query('//div[' . self::PANEL . '][not(ancestor::div[' . self::FRAME . '])]')->length);
        $this->assertSame(0, $xpath->query('//div[' . self::FRAME . ']//*[contains(@class, "ctp-save-bar")]')->length);
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function warnings(): array
    {
        return [
            'Treffpunkte' => ['groups', 'group_sync', '', 'Wird öffentlich sichtbar, auch bei Hauskreisen in Privatwohnungen.'],
            'Namen aus dem Dienstplan' => ['events', 'sync', '', 'Namen aus dem Dienstplan werden damit öffentlich, auch in ChurchTools verborgene.'],
            'Beitraege ausschalten' => ['posts', 'post_sync', '', 'Beim Ausschalten entfernt der nächste Abgleich alle Beiträge samt Bildern.'],
            'Kalender ausschalten' => ['events', 'calendars', '', 'Termine ausgeschalteter Kalender entfernt der nächste Abgleich.'],
            'Homepages ausschalten' => ['groups', 'groups', '', 'Gruppen ausgeschalteter Homepages entfernt der nächste Abgleich samt Bildern.'],
            'Google Maps' => ['settings', 'design', 'detail', 'Daten gehen erst beim Klick an Google.'],
        ];
    }

    #[DataProvider('warnings')]
    public function testPrivacyAndDataLossWarningsStay(string $area, string $tab, string $section, string $warning): void
    {
        $this->assertStringContainsString($warning, (string) $this->render($area, $tab, $section)->document->textContent);
    }

    private function render(string $area, string $tab, string $section): DOMXPath
    {
        $_GET['page'] = $area === '' ? 'churchtools-plugin' : 'churchtools-plugin-' . $area;
        $_GET['tab'] = $tab;
        if ($section !== '') {
            $_GET['section'] = $section;
        }

        ob_start();
        (new SettingsPage())->renderPage();
        $html = (string) ob_get_clean();

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }
}
