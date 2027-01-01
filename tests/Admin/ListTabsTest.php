<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\CalendarsTab;
use ChurchToolsPlugin\Admin\RoomsTab;
use ChurchToolsPlugin\Admin\SettingsPage;
use ChurchToolsPlugin\Admin\TagsTab;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Die Auswahllisten der Reiter „Raeume", „Tags" und „Kalender". Geprueft wird
 * das gerenderte Markup.
 */
final class ListTabsTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_attachments();
        ctp_test_install_wpdb();
    }

    /** @return array<string, array{callable(): void, string, string, string}> */
    public static function switchListProvider(): array
    {
        return [
            'Raeume' => [[RoomsTab::class, 'render'], 'resources', 'ctp-resource', 'ctp-rooms-heading'],
            'Tags' => [[TagsTab::class, 'render'], 'tags', 'ctp-tag', 'ctp-tags-list-label'],
        ];
    }

    /**
     * Ohne die versteckte 0 *vor* dem Kaestchen liesse sich der letzte Haken
     * nicht abwaehlen; Feldnamen und IDs bleiben, wie sie waren.
     */
    #[DataProvider('switchListProvider')]
    public function testEachEntryIsASwitchWithItsNameInOneListItem(callable $render, string $key, string $id, string $label): void
    {
        ctp_test_set_option('ctp_settings', [
            $key => [7 => ['name' => 'Saal <b>', 'enabled' => true, 'color' => 'blue', 'sort_key' => 1]],
        ]);

        $html = $this->capture($render);
        $name = 'name="ctp_settings[' . $key . '][7][enabled]"';

        $this->assertStringContainsString('<ul class="ctp-switch-list" role="list" aria-labelledby="' . $label . '">', $html);
        $this->assertStringContainsString('id="' . $label . '"', $html);
        $this->assertMatchesRegularExpression(
            '/<li>.*?type="hidden"\s+' . preg_quote($name, '/') . '\s+value="0".*?type="checkbox"\s+id="' . $id . '-7"\s+' . preg_quote($name, '/') . '\s+value="1".*?<label for="' . $id . '-7".*?Saal &lt;b&gt;.*?<\/li>/s',
            $html
        );
        $this->assertStringNotContainsString('<table', $html);
    }

    /** @return array<string, array{string, string, bool}> */
    public static function colorProvider(): array
    {
        return [
            'gleich' => ['#1F5F8B', '#1f5f8b', true],
            'Farbname' => ['black', 'black', true],
            'abweichend' => ['#ff0000', '#1f5f8b', false],
        ];
    }

    #[DataProvider('colorProvider')]
    public function testResetIsHiddenWhileTheCalendarHasItsDefaultColor(string $color, string $default, bool $hidden): void
    {
        $html = $this->capture(static function () use ($color, $default): void {
            (new ReflectionMethod(CalendarsTab::class, 'renderCalendarCard'))->invoke(
                null,
                3,
                ['name' => 'Jugend', 'color' => $color, 'default_color' => $default, 'default_image_id' => 0, 'enabled' => true],
                ['total' => 2, 'upcoming' => 1]
            );
        });

        preg_match('/<button[^>]*ctp-color-reset[^>]*>/s', $html, $button);
        $this->assertNotSame([], $button);
        $this->assertSame($hidden, preg_match('/\shidden\s*>$/', $button[0]) === 1, $button[0]);
    }

    /** Je Seite ein Hauptknopf: den stellt hier die Speicherleiste. */
    #[DataProvider('switchListProvider')]
    public function testTheButtonsAboveTheListAreSecondary(callable $render, string $key, string $id, string $label): void
    {
        ctp_test_set_option('ctp_settings', [
            $key => [7 => ['name' => 'Saal', 'enabled' => true, 'color' => 'blue', 'sort_key' => 1]],
        ]);

        $html = $this->capture($render);

        preg_match_all('/<button type="button" class="([^"]*)" id="ctp-(?:fetch|sync)-/', $html, $buttons);
        // „Raeume" hat daneben „Jetzt abgleichen" als Textknopf.
        $this->assertSame($key === 'resources' ? ['button', 'button-link'] : ['button'], $buttons[1]);
    }

    public function testWithoutTagsLoadingIsTheMainAction(): void
    {
        $html = $this->capture([TagsTab::class, 'render']);

        $this->assertStringContainsString('class="button button-primary" id="ctp-fetch-tags"', $html);
        $this->assertStringNotContainsString('ctp-save-bar', $html);
    }

    public function testAnActionBarIsPrimaryUnlessToldOtherwise(): void
    {
        $this->assertStringContainsString('class="button button-primary"', $this->capture(static fn () => SettingsPage::renderActionBar('ctp-x', 'X')));
        $this->assertStringContainsString('class="button"', $this->capture(static fn () => SettingsPage::renderActionBar('ctp-x', 'X', '', false)));
    }

    private function capture(callable $render): string
    {
        ob_start();
        $render();

        return (string) ob_get_clean();
    }
}
