<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\CalendarsTab;
use ChurchToolsPlugin\Admin\SettingsPage;
use ChurchToolsPlugin\Admin\TagsTab;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Die Auswahl der Reiter „Tags" und „Kalender" („Raeume" prueft RoomsPageTest). Geprueft wird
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

    /**
     * Ohne die versteckte 0 *vor* dem Kaestchen liesse sich der letzte Haken
     * nicht abwaehlen; Feldnamen und IDs bleiben, wie sie waren.
     */
    public function testEachTagIsAClickableTileWithItsHiddenZero(): void
    {
        $this->tags('Saal <b>');
        $html = $this->capture([TagsTab::class, 'render']);
        $name = preg_quote('name="ctp_settings[tags][7][enabled]"', '/');

        $this->assertMatchesRegularExpression(
            '/<li>.*?type="hidden"\s+' . $name . '\s+value="0".*?<label for="ctp-tag-7" class="ctp-tile">\s+<input\s+type="checkbox"\s+id="ctp-tag-7"\s+' . $name . '\s+value="1".*?Saal &lt;b&gt;.*?<\/label>\s+<\/li>/s',
            $html
        );
        $this->assertStringNotContainsString('Saal <b>', $html);
    }

    /** @return array<string, array{string, string}> */
    public static function tagColors(): array
    {
        return [
            'eigene Farbe, auch ausgeschaltet' => ['blue', 'ctp-tile__icon ctp-tag-icon--blue ctp-tile__icon--colored"'],
            'ohne Farbe' => ['basic', 'ctp-tile__icon ctp-tag-icon--basic"'],
            'Akzent' => ['accent', 'ctp-tile__icon ctp-tag-icon--accent"'],
            'unbekannt' => ['x" onload="y', 'ctp-tile__icon ctp-tag-icon--basic"'],
        ];
    }

    #[DataProvider('tagColors')]
    public function testTheTagIconCarriesTheColorInsteadOfADot(string $color, string $class): void
    {
        ctp_test_set_option('ctp_settings', ['tags' => [7 => ['name' => 'Saal', 'enabled' => false, 'color' => $color]]]);
        $html = $this->capture([TagsTab::class, 'render']);

        $this->assertStringContainsString('class="' . $class, $html);
        $this->assertStringNotContainsString('swatch', $html);
    }

    public function testCompactTagTilesHaveNoIcon(): void
    {
        $tags = [];
        for ($id = 1; $id <= 13; $id++) {
            $tags[$id] = ['name' => 'Tag ' . $id, 'enabled' => true, 'color' => 'blue'];
        }
        ctp_test_set_option('ctp_settings', ['tags' => $tags]);

        $this->assertStringNotContainsString('ctp-tile__icon', $this->capture([TagsTab::class, 'render']));
    }

    public function testThePreviewShowsOnlyEnabledTags(): void
    {
        ctp_test_set_option('ctp_settings', ['tags' => [
            7 => ['name' => 'Familie', 'color' => 'blue', 'enabled' => true],
            8 => ['name' => 'Technik', 'color' => 'red', 'enabled' => false],
        ]]);
        $html = $this->capture([TagsTab::class, 'render']);

        $this->assertStringContainsString('ctp-events__tag--blue" role="listitem" data-tag="7" >Familie', $html);
        $this->assertStringContainsString('ctp-events__tag--red" role="listitem" data-tag="8" hidden>Technik', $html);
        $this->assertStringContainsString('id="ctp-tag-preview-none" hidden', $html);
        $this->assertStringNotContainsString('name=', substr($html, (int) strpos($html, 'ctp-tag-preview')));
    }

    public function testThePreviewFollowsTheCardTagSetting(): void
    {
        ctp_test_set_option('ctp_settings', [
            'tags' => [7 => ['name' => 'Familie', 'color' => 'blue', 'enabled' => true]],
            'card_tags_enabled' => false,
        ]);
        $html = $this->capture([TagsTab::class, 'render']);

        $this->assertStringContainsString('Auf Kacheln unter „Design“ ausgeschaltet.', $html);
        $this->assertStringNotContainsString('ctp-events__tag ', $html);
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
    public function testTheButtonsAboveTheListAreSecondary(): void
    {
        $this->tags('Saal');
        preg_match_all('/<button type="button" class="([^"]*)" id="ctp-(?:fetch|sync)-/', $this->capture([TagsTab::class, 'render']), $buttons);
        $this->assertSame(['button'], $buttons[1]);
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

    private function tags(string $name): void
    {
        ctp_test_set_option('ctp_settings', ['tags' => [7 => ['name' => $name, 'enabled' => true, 'color' => 'blue']]]);
    }

    private function capture(callable $render): string
    {
        ob_start();
        $render();

        return (string) ob_get_clean();
    }
}
