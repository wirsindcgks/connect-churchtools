<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\DetailDesign;
use PHPUnit\Framework\TestCase;

final class DetailDesignTest extends TestCase
{
    public function testDefaultOrderIsValid(): void
    {
        $this->assertTrue(DetailDesign::isValidOrder(DetailDesign::DEFAULT_ORDER));
    }

    public function testIsValidOrderAcceptsAnyPermutation(): void
    {
        $order = ['description', 'media', 'share', 'signup', 'link', 'ics', 'subscribe', 'title', 'tags', 'calendar', 'location', 'time', 'date', 'subtitle'];

        $this->assertTrue(DetailDesign::isValidOrder($order));
    }

    public function testIsValidOrderRejectsMissingElement(): void
    {
        $order = ['media', 'calendar', 'title', 'subtitle', 'date', 'time', 'location'];

        $this->assertFalse(DetailDesign::isValidOrder($order));
    }

    public function testIsValidOrderRejectsDuplicateElement(): void
    {
        $order = ['media', 'media', 'title', 'subtitle', 'date', 'time', 'location', 'description'];

        $this->assertFalse(DetailDesign::isValidOrder($order));
    }

    public function testIsValidOrderRejectsUnknownElement(): void
    {
        $order = ['media', 'calendar', 'title', 'subtitle', 'date', 'time', 'location', 'unknown'];

        $this->assertFalse(DetailDesign::isValidOrder($order));
    }

    /**
     * Der Fall, der jede Bestandsseite betrifft: Eine vor 1.17.0 gespeicherte
     * Reihenfolge kennt „share" nicht. Ohne das Anhängen fiele sie durch
     * isValidOrder() und die Detailansicht schnappte auf DEFAULT_ORDER zurück —
     * der Betreiber verlöre also seine eingestellte Anordnung, ohne etwas
     * getan zu haben.
     */
    public function testUpgradeOrderAppendsTheShareKeyToAnOrderStoredBeforeItExisted(): void
    {
        $stored = ['description', 'media', 'title', 'calendar', 'location', 'time', 'date', 'subtitle'];

        $this->assertFalse(DetailDesign::isValidOrder($stored), 'Vorbedingung: ohne „share" ist die Reihenfolge unvollständig');

        $upgraded = DetailDesign::upgradeOrder($stored);

        $this->assertSame(array_merge($stored, ['tags', 'signup', 'link', 'share', 'ics', 'subscribe']), $upgraded);
        $this->assertTrue(DetailDesign::isValidOrder($upgraded));
    }

    /**
     * Läuft bei jedem Lesen (Settings::get()), nicht als einmalige
     * Migration — ein zweiter Durchlauf darf deshalb keinen zweiten Knopf
     * erzeugen. Und eine bereits verschobene Position bleibt, wo der Betreiber
     * sie hingezogen hat: Angehängt wird nur, was fehlt.
     */
    public function testUpgradeOrderLeavesAnExistingShareKeyWhereItIs(): void
    {
        $order = ['media', 'calendar', 'title', 'share', 'ics', 'signup', 'link', 'subscribe', 'subtitle', 'date', 'time', 'location', 'description', 'tags'];

        $this->assertSame($order, DetailDesign::upgradeOrder($order));
        $this->assertSame($order, DetailDesign::upgradeOrder(DetailDesign::upgradeOrder($order)));
    }

    /**
     * „Anmelden" (2.1) kommt in eine bestehende Reihenfolge vor den ersten der
     * anderen Knoepfe, nicht ans Ende - auch wenn der Betreiber sie verschoben
     * hat.
     */
    public function testUpgradeOrderPutsSignupBeforeTheFirstButton(): void
    {
        $stored = ['media', 'calendar', 'title', 'ics', 'subscribe', 'subtitle', 'date', 'time', 'location', 'description', 'share'];

        $upgraded = DetailDesign::upgradeOrder($stored);

        $this->assertSame(['media', 'calendar', 'title', 'signup', 'link', 'ics', 'subscribe', 'subtitle', 'tags', 'date', 'time', 'location', 'description', 'share'], $upgraded);
        $this->assertTrue(DetailDesign::isValidOrder($upgraded));
        $this->assertSame($upgraded, DetailDesign::upgradeOrder($upgraded));
    }

    /**
     * Die Tags (2.3) kommen in eine bestehende Reihenfolge direkt hinter den
     * Untertitel - wohin der auch gezogen ist -, nicht ans Ende zu den
     * Knoepfen.
     */
    public function testUpgradeOrderPutsTagsRightAfterTheSubtitle(): void
    {
        $stored = ['subtitle', 'media', 'calendar', 'title', 'date', 'time', 'location', 'description', 'signup', 'share', 'ics', 'subscribe'];

        $upgraded = DetailDesign::upgradeOrder($stored);

        $this->assertSame(['subtitle', 'tags', 'media', 'calendar', 'title', 'date', 'time', 'location', 'description', 'signup', 'link', 'share', 'ics', 'subscribe'], $upgraded);
        $this->assertTrue(DetailDesign::isValidOrder($upgraded));
        $this->assertSame($upgraded, DetailDesign::upgradeOrder($upgraded));
    }

    /**
     * Eine bereits verschobene Position der Tags bleibt, wo sie ist.
     */
    public function testUpgradeOrderLeavesExistingTagsWhereTheyAre(): void
    {
        $order = ['tags', 'media', 'calendar', 'title', 'subtitle', 'date', 'time', 'location', 'description', 'signup', 'link', 'share', 'ics', 'subscribe'];

        $this->assertSame($order, DetailDesign::upgradeOrder($order));
    }

    /**
     * „Weitere Informationen" (2.11) kommt hinter „Anmelden" - wohin der auch
     * gezogen ist.
     */
    public function testUpgradeOrderPutsTheLinkRightAfterSignup(): void
    {
        $stored = ['signup', 'media', 'calendar', 'title', 'subtitle', 'tags', 'date', 'time', 'location', 'description', 'share', 'ics', 'subscribe'];

        $upgraded = DetailDesign::upgradeOrder($stored);

        $this->assertSame(['signup', 'link', ...array_slice($stored, 1)], $upgraded);
        $this->assertTrue(DetailDesign::isValidOrder($upgraded));
        $this->assertSame($upgraded, DetailDesign::upgradeOrder($upgraded));
    }
}
