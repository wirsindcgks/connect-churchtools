<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\AccentColor;
use ChurchToolsPlugin\Frontend\CardDesign;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AccentColorTest extends TestCase
{
    /** @return array<string, array{0: string, 1: string, 2: string}> */
    public static function textProvider(): array
    {
        return [
            'Gelb auf Weiß' => ['#f5c518', '#ffffff', '#876c0d'],
            'Orange auf Weiß' => ['#fb8c00', '#ffffff', '#a15a00'],
            'Rot auf Weiß' => ['#e53935', '#ffffff', '#bc2f2b'],
            'Petrol reicht' => ['#1f5f8b', '#ffffff', '#1f5f8b'],
            'Dunkelblau reicht' => ['#1a237e', '#ffffff', '#1a237e'],
            'Gelb reicht auf Dunkel' => ['#f5c518', '#111111', '#f5c518'],
            'Petrol auf Dunkel heller' => ['#1f5f8b', '#111111', '#5b8aaa'],
            'Dunkelblau auf Dunkel heller' => ['#1a237e', '#111111', '#767bb2'],
        ];
    }

    #[DataProvider('textProvider')]
    public function testTextColour(string $color, string $ground, string $expected): void
    {
        $this->assertSame($expected, AccentColor::textOn($color, $ground));
    }

    /** Über den ganzen Farbraum, auf jeder Tönung bis 18 % (Vorlage „Warm"). */
    public function testEveryColourIsReadableOnEveryTint(): void
    {
        foreach (['#ffffff', '#f6f1e7', '#111111', '#1e293b'] as $ground) {
            foreach (['00', '55', 'aa', 'ff'] as $r) {
                foreach (['00', '55', 'aa', 'ff'] as $g) {
                    foreach (['00', '55', 'aa', 'ff'] as $b) {
                        $color = '#' . $r . $g . $b;
                        $text = AccentColor::textOn($color, $ground);

                        foreach ([0, 0.08, 0.14, 0.18] as $share) {
                            $contrast = AccentColor::contrast($text, self::tint($color, $ground, $share));
                            // Zwischenstufen können durch Runden um Haaresbreite abweichen.
                            $this->assertGreaterThanOrEqual(4.45, $contrast, "{$text} für {$color} auf {$ground}, {$share}");
                        }
                    }
                }
            }
        }
    }

    public function testContrastMatchesTheReferenceValues(): void
    {
        $this->assertEqualsWithDelta(21.0, AccentColor::contrast('#000000', '#ffffff'), 0.001);
        $this->assertEqualsWithDelta(4.48, AccentColor::contrast('#777777', '#ffffff'), 0.01);
    }

    public function testTheStyleNamesATextColourOnlyWhereItIsNeeded(): void
    {
        $this->assertSame('--ctp-accent:#1f5f8b;', AccentColor::style('#1f5f8b'));
        $this->assertSame('--ctp-accent:#f5c518;--ctp-accent-text:#876c0d;', AccentColor::style('#f5c518'));
        $this->assertSame('', AccentColor::style(''));
        $this->assertSame('--ctp-accent:tomato;', AccentColor::style('tomato'), 'Unbekannte Schreibweisen gehen unverändert durch.');
    }

    public function testAFilledButtonGetsAReadableLabel(): void
    {
        $this->assertSame('--ctp-accent:#1f5f8b;', AccentColor::buttonStyle('#1f5f8b'));
        $this->assertStringContainsString('--ctp-accent-on:#111827;', AccentColor::buttonStyle('#f5c518'));
        // Auf diesem Rot reicht weder Weiß noch der übliche dunkle Ton.
        $this->assertStringContainsString('--ctp-accent-on:#000000;', AccentColor::buttonStyle('#e53935'));
        $this->assertGreaterThanOrEqual(4.5, AccentColor::contrast('#000000', '#e53935'));
    }

    /** Auf dunklem Grund ist die Schrift der Knöpfe hell, also darf ihre Fläche nicht weiß bleiben. */
    public function testADarkThemeGetsDarkButtonsAndLighterTags(): void
    {
        $this->assertSame([], AccentColor::groundVariables('#f6f1e7'));
        $dark = AccentColor::groundVariables('#111111');
        $this->assertSame('#111111', $dark['--ctp-button-ground']);
        $this->assertSame('50%', $dark['--ctp-tag-lift']);
        // Der Ersatzwert ist zugleich Schrift und Toenung darunter.
        foreach (['#000000', '#111111', '#1e293b', '#2b2b2b'] as $ground) {
            $accent = AccentColor::groundVariables($ground)['--ctp-accent-default'];
            foreach ([0, 0.18] as $share) {
                $this->assertGreaterThanOrEqual(4.5, AccentColor::contrast($accent, self::tint($accent, $ground, $share)), $ground);
            }
        }
        $this->assertSame('--ctp-accent:#f5c518;', AccentColor::buttonStyle('#f5c518', '#111111'));
        $this->assertSame(
            '--ctp-accent:#1f5f8b;--ctp-accent-text:#5b8aaa;--ctp-accent-on:#ffffff;',
            AccentColor::buttonStyle('#1f5f8b', '#111111')
        );

        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/frontend.css');
        preg_match_all('/--ctp-tag-color: (#[0-9a-f]{6});/', $css, $matches);
        foreach ($matches[1] as $color) {
            $ink = self::tint('#ffffff', $color, 0.5);
            $this->assertGreaterThanOrEqual(4.5, AccentColor::contrast($ink, self::tint($color, '#1e293b', 0.1)), $color);
        }
    }

    public function testTheGroundComesFromTheThemePalette(): void
    {
        $base = static fn (string $color): array => [['slug' => 'contrast', 'color' => '#000000'], ['slug' => 'base', 'color' => $color]];

        $this->assertSame('#111111', AccentColor::groundFromPalette(['theme' => $base('#111')]));
        $this->assertSame('#1e293b', AccentColor::groundFromPalette(['default' => $base('#ffffff'), 'theme' => $base('#1E293B')]));
        $this->assertSame('#ffffff', AccentColor::groundFromPalette(['theme' => $base('oklch(20% 0 0)')]));
        $this->assertSame('#ffffff', AccentColor::groundFromPalette([]));
    }

    public function testTheConfiguredAccentColourFollowsTheSameRule(): void
    {
        $variables = CardDesign::cssVariables(CardDesign::DEFAULT_ORDER, 'rounded', 'wide', '#f5c518');
        $this->assertSame('#876c0d', $variables['--ctp-accent-text']);

        $variables = CardDesign::cssVariables(CardDesign::DEFAULT_ORDER, 'rounded', 'wide', '#1f5f8b');
        $this->assertArrayNotHasKey('--ctp-accent-text', $variables);

        $variables = CardDesign::cssVariables(CardDesign::DEFAULT_ORDER, 'rounded', 'wide', '#1f5f8b', '', '#111111');
        $this->assertSame('#5b8aaa', $variables['--ctp-accent-text']);
    }

    public function testEveryTagColourIsReadableOnItsPill(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/frontend.css');
        $count = preg_match_all('/--ctp-tag-color: (#[0-9a-f]{6});/', $css, $matches);

        $this->assertGreaterThan(15, $count);
        foreach ($matches[1] as $color) {
            $this->assertGreaterThanOrEqual(4.5, AccentColor::contrast($color, self::tint($color, '#ffffff', 0.1)), $color);
        }
    }

    /** Die echte Farbe ist für Flächen und Ränder, als Schrift und Rahmen steht sie nirgends mehr. */
    public function testTheStylesheetNeverWritesInTheRawAccentColour(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/frontend.css');

        $this->assertSame(0, preg_match('/[\s;{](?:color|outline):[^;]*(?<!--ctp-accent-text, )var\(--ctp-accent\)/', $css));
        // Der Rueckfall steht an jeder Verwendung, sonst folgt die Schrift einem Theme nicht, das --ctp-accent innen setzt.
        $this->assertGreaterThan(10, substr_count($css, 'var(--ctp-accent-text, var(--ctp-accent))'));
        $this->assertStringNotContainsString('var(--ctp-accent-text)', $css);

        // Eine Vorlagenkopie im Theme setzt nur --ctp-accent und darf nicht die Schriftfarbe des Containers erben.
        $this->assertStringContainsString(
            '.ctp-events [style*="--ctp-accent:"]:not([style*="--ctp-accent-text:"]) {' . "\n    --ctp-accent-text: initial;",
            $css
        );

        // Der Ersatzwert ohne Theme- und Kalenderfarbe hat niemanden, der ihn nachrechnet.
        $this->assertSame(1, preg_match('/--ctp-accent: var\(--wp--preset--color--primary, var\(--ctp-accent-default, (#[0-9a-f]{6})\)\)/', $css, $default));
        $this->assertSame($default[1], AccentColor::textOn($default[1], '#ffffff'));
        $this->assertSame($default[1], (new \ReflectionClassConstant(AccentColor::class, 'DEFAULT_ACCENT'))->getValue());

        // Stärker als gerechnet darf keine Tönung unter Schrift werden.
        preg_match('/preset-warm \.ctp-events__eyebrow \{[^}]*var\(--ctp-accent\) (\d+)%/', $css, $warm);
        $this->assertSame('18', $warm[1] ?? '');
    }

    private static function tint(string $color, string $ground, float $share): string
    {
        $mixed = '#';
        foreach ([1, 3, 5] as $offset) {
            $mixed .= sprintf('%02x', (int) round(
                hexdec(substr($color, $offset, 2)) * $share + hexdec(substr($ground, $offset, 2)) * (1 - $share)
            ));
        }

        return $mixed;
    }
}
