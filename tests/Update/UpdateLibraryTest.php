<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Update;

use ChurchToolsPlugin\Update\GitHubUpdateChecker;
use PHPUnit\Framework\TestCase;

/**
 * Ueber plugin-update-checker bekommt jede Installation ihre Updates. Bringt
 * eine neue Hauptversion der Bibliothek einen anderen Namensraum mit (`v5` ->
 * `v6`), findet GitHubUpdateChecker die Fabrik nicht mehr und schaltet sich
 * still ab - ohne diesen Test bliebe die CI gruen.
 */
final class UpdateLibraryTest extends TestCase
{
    public function testImportedFactoryIsLoadedByComposer(): void
    {
        $this->assertTrue(
            GitHubUpdateChecker::libraryLoaded(),
            'Die Fabrik von plugin-update-checker ist unter dem importierten Namen nicht geladen - '
            . 'nach einem Hauptversionssprung den Namensraum in GitHubUpdateChecker anpassen.'
        );
    }
}
