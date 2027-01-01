<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\SettingsPage;
use ChurchToolsPlugin\Sync\ResourceList;
use PHPUnit\Framework\TestCase;

/**
 * Der Bauplan einer Backend-Seite am Reiter „Raeume": Aktion im Kopf, eine
 * Karte je Thema, ein Hauptknopf.
 */
final class RoomsPageTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_attachments();
        ctp_test_install_wpdb();
        $GLOBALS['ctp_test_caps'] = ['manage_options'];
        ctp_test_set_option('ctp_settings', [
            'resources' => [7 => ['name' => 'Saal', 'enabled' => true, 'sort_key' => 1]],
        ]);
        ctp_test_set_option(ResourceList::FETCHED_OPTION, '2026-03-02 10:00:00');
    }

    protected function tearDown(): void
    {
        unset($_GET['page'], $_GET['tab']);
    }

    public function testRoomsAreTwoCardsWithSavingAsTheOnlyMainAction(): void
    {
        $html = $this->renderTab('rooms');

        $this->assertSame(2, substr_count($html, '<div class="ctp-panel">'));
        // Ausser der Speicherleiste (submit_button, hier ein leerer Stub) traegt
        // nur der offene Reiter die Klasse.
        $this->assertSame(0, substr_count($this->withoutTabs($html), 'button-primary'));
        $this->assertStringContainsString('ctp-save-bar', $html);
        $this->assertStringContainsString('name="ctp_settings[rooms_mode]"', $html);
    }

    public function testTheLoadButtonSitsInTheCardNextToItsState(): void
    {
        $html = $this->renderTab('rooms');

        $this->assertStringContainsString('<button type="button" class="button" id="ctp-fetch-resources">', $html);
        $this->assertStringContainsString('Zuletzt geladen: ', $html);
        $this->assertSame(1, substr_count($html, 'class="description"'), 'Hoechstens ein Satz Erklaerung.');
    }

    private function renderTab(string $tab): string
    {
        $_GET['page'] = 'churchtools-plugin-events';
        $_GET['tab'] = $tab;

        ob_start();
        (new SettingsPage())->renderPage();

        return (string) ob_get_clean();
    }

    /** Der offene Reiter traegt `button-primary` und zaehlt hier nicht. */
    private function withoutTabs(string $html): string
    {
        return preg_replace('/<nav class="ctp-tabnav".*?<\/nav>/s', '', $html) ?? '';
    }
}
