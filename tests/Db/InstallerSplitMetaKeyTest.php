<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Db;

use ChurchToolsPlugin\Db\Installer;
use ChurchToolsPlugin\Frontend\CardDesign;
use ChurchToolsPlugin\Frontend\DetailDesign;
use PHPUnit\Framework\TestCase;

/**
 * Datum, Uhrzeit und Ort waren bis zur Aufteilung ein Element „meta". Bis
 * 1.39.0 hat Settings::get() das bei jedem Lesen verbreitert; seit 2.0.0
 * schreibt der Installer es einmal in die Option (Installer::widenSplitMetaKey()).
 */
final class InstallerSplitMetaKeyTest extends TestCase
{
    /** Die drei landen dort, wo „meta" stand, und sonst verschiebt sich nichts. */
    public function testMetaIsReplacedInPlaceInBothOrders(): void
    {
        $widened = Installer::widenSplitMetaKey([
            'element_order' => ['meta', 'media', 'calendar', 'title', 'subtitle', 'excerpt'],
            'detail_element_order' => ['media', 'calendar', 'title', 'subtitle', 'meta', 'description', 'share', 'ics', 'subscribe'],
        ]);

        $this->assertSame(
            ['date', 'time', 'location', 'media', 'calendar', 'title', 'subtitle', 'excerpt'],
            $widened['element_order']
        );
        $this->assertTrue(CardDesign::isValidOrder($widened['element_order']));
        $this->assertSame(
            ['media', 'calendar', 'title', 'subtitle', 'date', 'time', 'location', 'description', 'share', 'ics', 'subscribe'],
            $widened['detail_element_order']
        );
        // „signup" kommt erst beim Lesen dazu (DetailDesign::upgradeOrder()).
        $this->assertTrue(DetailDesign::isValidOrder(DetailDesign::upgradeOrder($widened['detail_element_order'])));
    }

    public function testSeparatorsStayWhereTheyAre(): void
    {
        $widened = Installer::widenSplitMetaKey([
            'element_order' => ['media', 'divider-a1', 'title', 'subtitle', 'excerpt', 'calendar', 'meta'],
        ]);

        $this->assertSame(
            ['media', 'divider-a1', 'title', 'subtitle', 'excerpt', 'calendar', 'date', 'time', 'location'],
            $widened['element_order']
        );
    }

    /** Wer die ganze Zeile ausgeblendet hatte, sieht danach nicht plötzlich drei Felder. */
    public function testAHiddenMetaHidesAllThreeParts(): void
    {
        $widened = Installer::widenSplitMetaKey(['hidden_elements' => ['media', 'meta']]);

        $this->assertSame(['media', 'date', 'time', 'location'], $widened['hidden_elements']);
    }

    /** Ohne „meta" bleibt alles, wie es ist - dann schreibt der Installer auch nichts. */
    public function testCurrentSettingsPassThroughUnchanged(): void
    {
        $settings = [
            'instance' => 'musterkirche',
            'element_order' => CardDesign::DEFAULT_ORDER,
            'detail_element_order' => DetailDesign::DEFAULT_ORDER,
            'hidden_elements' => ['media', 'excerpt'],
        ];

        $this->assertSame($settings, Installer::widenSplitMetaKey($settings));
        $this->assertSame([], Installer::widenSplitMetaKey([]));
    }

    public function testOtherSettingsAreKept(): void
    {
        $widened = Installer::widenSplitMetaKey([
            'instance' => 'musterkirche',
            'api_key' => 'ctp2:abc',
            'element_order' => ['meta', 'media', 'calendar', 'title', 'subtitle', 'excerpt'],
        ]);

        $this->assertSame('musterkirche', $widened['instance']);
        $this->assertSame('ctp2:abc', $widened['api_key']);
    }
}
