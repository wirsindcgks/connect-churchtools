<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Admin;

use ChurchToolsPlugin\Admin\DesignTab;
use ChurchToolsPlugin\Admin\SettingsPage;
use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Frontend\CardDesign;
use ChurchToolsPlugin\Frontend\DesignPreset;
use ChurchToolsPlugin\Frontend\LiveBadge;
use ChurchToolsPlugin\Security\ApiKey;
use ChurchToolsPlugin\Security\Crypto;
use ChurchToolsPlugin\Settings;
use ChurchToolsPlugin\Sync\CalendarList;
use ChurchToolsPlugin\Sync\ChurchAddress;
use ChurchToolsPlugin\Sync\ResourceList;
use ChurchToolsPlugin\Sync\RoomLookup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class SettingsPageTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        $GLOBALS['ctp_test_posts'] = [];
        unset($_GET['page'], $_GET['tab'], $_GET['section']);
    }

    /**
     * Jeder Tab braucht sein Symbol: Die Navigation rendert
     * `dashicons-<icon>` aus tabIcons() zum Schlüssel aus tabs(), und ein
     * fehlender Eintrag ergibt kein fehlendes Symbol, sondern ein leeres
     * Kästchen an dessen Stelle. Beim Anlegen des Tabs „Einbinden" war genau
     * das die Stelle, die man vergisst.
     */
    public function testEveryTabHasAnIcon(): void
    {
        $tabs = array_keys($this->invokePrivate('tabs'));
        $icons = $this->invokePrivate('tabIcons');

        $this->assertContains('embed', $tabs, 'Der Tab „Einbinden" trägt die Shortcode-Referenz.');
        $this->assertSame([], array_diff($tabs, array_keys($icons)), 'Tabs ohne Symbol.');
        $this->assertSame([], array_diff(array_keys($icons), $tabs), 'Symbole ohne Tab.');
    }

    private function invokePrivate(string $method): array
    {
        return (new ReflectionMethod(SettingsPage::class, $method))->invoke(null);
    }

    private function currentTab(): string
    {
        return (new ReflectionMethod(SettingsPage::class, 'currentTab'))->invoke(null);
    }

    /**
     * Links im WordPress-Menue stehen die Bereiche (Nutzerentscheidung
     * 2026-09-14: „links im Menue eine Uebersicht und Einstiegspunkte fuer
     * Events bzw. Gruppen", Design unter „Einstellungen"; seit 2026-10-07 dazu
     * die Beitraege als eigenes Thema). Der Test haelt die Liste fest, damit
     * sie nicht beim naechsten Reiter unbemerkt mitwaechst - die Regel vom
     * 2026-09-08 („maximal die Hauptpunkte") gilt weiter.
     */
    public function testTheLeftMenuCarriesTheMainAreas(): void
    {
        ctp_test_reset_menu();
        (new SettingsPage())->addMenuPage();

        $this->assertSame([
            'churchtools-plugin',
            'churchtools-plugin-events',
            'churchtools-plugin-groups',
            'churchtools-plugin-posts',
            'churchtools-plugin-settings',
        ], array_column(ctp_test_submenu('churchtools-plugin'), 'slug'));
    }

    /**
     * Der *erste* Untereintrag muss den blanken Seiten-Slug tragen. Sobald ein
     * Menuepunkt Untereintraege hat, verlinkt er selbst nicht mehr auf sich,
     * sondern auf den ersten davon (wp-admin/menu-header.php:
     * `admin.php?page={$submenu_items[0][2]}`) - ein Klick auf „ChurchTools"
     * soll weiter auf die Uebersicht fuehren.
     */
    public function testTheFirstMenuEntryCarriesThePlainSlug(): void
    {
        ctp_test_reset_menu();
        (new SettingsPage())->addMenuPage();

        $eintraege = ctp_test_submenu('churchtools-plugin');

        $this->assertNotSame([], $eintraege);
        $this->assertSame('churchtools-plugin', $eintraege[0]['slug']);
    }

    /**
     * Jeder Reiter gehoert zu genau einem Bereich. Ein Reiter ohne Bereich
     * waere nur ueber eine alte Adresse erreichbar, einer in zwei Bereichen
     * haette zwei Adressen, von denen tabUrl() nur eine kennt.
     */
    public function testEveryTabBelongsToExactlyOneArea(): void
    {
        $areaTabs = (new \ReflectionClass(SettingsPage::class))->getConstant('AREA_TABS');
        $zugeordnet = array_merge(...array_values($areaTabs));
        $tabs = array_keys($this->invokePrivate('tabs'));

        $this->assertSame(array_keys($this->invokePrivate('areas')), array_keys($areaTabs));
        $this->assertSame($zugeordnet, array_unique($zugeordnet), 'Ein Reiter steht in zwei Bereichen.');
        $this->assertEqualsCanonicalizing($tabs, $zugeordnet);
    }

    /**
     * Die Reihe eines Bereichs ist fuer hoechstens sechs Knoepfe gemessen
     * (siehe .ctp-tabs in admin.css; seit 2.3 mit „Tags" sechs). Ein sechster laeuft nicht ueber, bricht
     * aber schon bei mittlerer Breite in zwei Reihen um - dann die Schwelle
     * neu messen und diese Grenze mit anheben.
     */
    public function testNoAreaHasMoreTabsThanTheRowIsMeasuredFor(): void
    {
        $areaTabs = (new \ReflectionClass(SettingsPage::class))->getConstant('AREA_TABS');

        foreach ($areaTabs as $area => $tabs) {
            $this->assertLessThanOrEqual(6, count($tabs), sprintf('Der Bereich „%s" hat mehr Reiter, als die Reiterreihe traegt.', $area));
        }
    }

    /**
     * Termine und Gruppen haben dieselbe Reihe: Liste, Auswahl,
     * Synchronisation, Einbinden. Die Raeume gibt es nur bei den Terminen
     * (Nutzerwunsch 2026-09-15: „Das Plugin soll sich egal ob Events oder
     * Gruppen gleich verhalten").
     */
    public function testEventsAndGroupsShareTheSameTabSequence(): void
    {
        $areaTabs = (new \ReflectionClass(SettingsPage::class))->getConstant('AREA_TABS');
        $labels = $this->invokePrivate('tabs');

        // Raeume und Tags (2.3) gibt es nur bei den Terminen.
        $events = array_values(array_diff($areaTabs['events'], ['rooms', 'tags']));
        $this->assertSame(['events', 'calendars', 'sync', 'embed'], $events);
        $this->assertSame(['group_list', 'groups', 'group_sync', 'group_pages', 'group_embed'], $areaTabs['groups']);
        $this->assertSame($labels['sync'], $labels['group_sync']);
        $this->assertSame($labels['embed'], $labels['group_embed']);
    }

    /**
     * Die Beitraege folgen derselben Reihe, ohne Auswahl-Reiter: Was
     * oeffentlich ist, entscheidet ChurchTools, und der Schalter steht unter
     * „Synchronisation".
     */
    public function testPostsFollowTheSameTabSequenceWithoutASelection(): void
    {
        $areaTabs = (new \ReflectionClass(SettingsPage::class))->getConstant('AREA_TABS');
        $labels = $this->invokePrivate('tabs');

        $this->assertSame(['post_list', 'post_sync', 'post_pages', 'post_embed'], $areaTabs['posts']);
        $this->assertSame($labels['sync'], $labels['post_sync']);
        $this->assertSame($labels['embed'], $labels['post_embed']);
    }

    /**
     * „Daten behalten" gilt fuer Termine und Gruppen und steht deshalb unter
     * „Einstellungen → Updates", nicht mehr unter „Events → Synchronisation".
     */
    public function testKeepDataOnUninstallSitsWithThePluginWideSettings(): void
    {
        $GLOBALS['ctp_test_settings'] = [];
        (new SettingsPage())->registerSettings();

        $ids = static fn (string $page): array => array_column(ctp_test_settings_fields($page), 'id');

        $this->assertNotContains('keep_data_on_uninstall', $ids('churchtools-plugin_sync'));
        $this->assertSame(['keep_data_on_uninstall'], $ids('churchtools-plugin_uninstall'));
    }

    public function testLastSyncToneFollowsTheSameRuleForEventsAndGroups(): void
    {
        $this->assertSame('error', SettingsPage::lastSyncTone(true, '2026-09-15 10:00:00'));
        $this->assertSame('ok', SettingsPage::lastSyncTone(false, '2026-09-15 10:00:00'));
        $this->assertSame('', SettingsPage::lastSyncTone(false, ''));
    }

    public function testTabUrlPointsAtThePageOfTheTabsArea(): void
    {
        $this->assertStringContainsString('page=churchtools-plugin-settings', SettingsPage::tabUrl('design', ['section' => 'list']));
        $this->assertStringContainsString('section=list', SettingsPage::tabUrl('design', ['section' => 'list']));
        $this->assertStringContainsString('page=churchtools-plugin-groups', SettingsPage::tabUrl('group_embed'));
        $this->assertStringContainsString('page=churchtools-plugin&', SettingsPage::tabUrl('status'));
    }

    /**
     * Ein Reiter aus einem anderen Bereich wird nicht angezeigt - sonst stuende
     * unter „Gruppen" mit `&tab=design` das Design, und das Menue links
     * behauptete etwas anderes als die Seite.
     */
    public function testATabFromAnotherAreaFallsBackToTheFirstTabOfTheArea(): void
    {
        $_GET['page'] = 'churchtools-plugin-groups';
        $_GET['tab'] = 'design';
        $this->assertSame('group_list', $this->currentTab(), 'Rueckfall ist der erste Reiter des Bereichs, die Gruppenliste.');

        $_GET['tab'] = 'group_embed';
        $this->assertSame('group_embed', $this->currentTab());

        $_GET['page'] = 'fremdes-plugin';
        $this->assertSame('status', $this->currentTab(), 'Unbekannte Seite: Uebersicht.');
    }

    /** Jede Bereichsseite traegt Symbol und Unterzeile, keine faellt auf die der Uebersicht zurueck. */
    public function testEveryAreaHasItsOwnHeader(): void
    {
        $method = new ReflectionMethod(SettingsPage::class, 'areaHeader');
        $zeilen = [];

        foreach (array_keys($this->invokePrivate('areas')) as $area) {
            $header = $method->invoke(null, $area);
            $this->assertNotSame('', $header['icon']);
            $zeilen[] = $header['tagline'];
        }

        $this->assertSame($zeilen, array_unique($zeilen));
    }

    /**
     * Jeder Bereich des Design-Tabs muss auch Felder haben: Die Navigation
     * baut sich aus designSections(), die Inhalte holt DesignTab::render() dagegen
     * aus `PAGE_SLUG . '_design_' . $section`. Ein Bereich ohne passende
     * Settings-Seite ergibt keinen Fehler, sondern einen Reiter, der auf eine
     * leere Seite fuehrt — genau die Sorte Luecke, die beim Anlegen des
     * naechsten Bereichs entsteht.
     */
    public function testEveryDesignSectionHasFieldsOfItsOwn(): void
    {
        ctp_test_reset_settings();
        (new SettingsPage())->registerSettings();

        foreach (array_keys(DesignTab::designSections()) as $section) {
            $this->assertNotSame(
                [],
                ctp_test_settings_fields('churchtools-plugin_design_' . $section),
                sprintf('Der Bereich „%s" hat keine Felder.', $section)
            );
        }
    }

    /**
     * Die Texte des Design-Tabs bleiben kurz. Bis 2026-09-11 standen dort 23
     * Beschreibungen mit zusammen 4.549 Zeichen, die laengste 428, der Median
     * 191 - und sie erklaerten, *warum* man etwas einstellt, statt was es tut.
     * Das war der groesste Teil dessen, was der Nutzerbefund „der Design-Tab
     * ist zu voll" meinte. Die Faustregel seitdem: Was das Feld tut, steht am
     * Feld; warum, steht in der Doku.
     *
     * Die Obergrenze ist die eigentliche Absicherung. Beschreibungen wachsen
     * nicht in einem Zug, sondern um einen Halbsatz je Aenderung - ein Vorsatz
     * haelt das nicht auf, ein Test schon. Geprueft wird jeder uebersetzbare
     * Text in den Render-Methoden, die der Design-Tab tatsaechlich aufruft
     * (aus den Settings-Seiten gelesen, nicht von Hand gelistet), dazu die
     * beiden Vorschauen.
     */
    public function testDesignTabTextsStayShort(): void
    {
        $grenze = 160;

        ctp_test_reset_settings();
        (new SettingsPage())->registerSettings();

        $methoden = [DesignTab::class . '::renderDesignPreview', DesignTab::class . '::renderDetailPreview'];
        foreach (array_keys(DesignTab::designSections()) as $section) {
            foreach (ctp_test_settings_callbacks('churchtools-plugin_design_' . $section) as $callback) {
                if (is_array($callback)) {
                    $methoden[] = (is_object($callback[0]) ? get_class($callback[0]) : $callback[0]) . '::' . $callback[1];
                }
            }
        }

        $zuLang = [];
        $geprueft = 0;

        foreach (array_unique($methoden) as $methode) {
            $r = ReflectionMethod::createFromMethodName($methode);
            $quelle = file((string) $r->getFileName());
            $code = implode('', array_slice($quelle, $r->getStartLine() - 1, $r->getEndLine() - $r->getStartLine() + 1));

            preg_match_all("/(?:esc_html_e|esc_html__|esc_attr_e|esc_attr__|__)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/u", $code, $treffer);

            foreach ($treffer[1] as $text) {
                $geprueft++;
                $text = stripslashes($text);
                if (mb_strlen($text) > $grenze) {
                    $zuLang[] = sprintf('%s(): %d Zeichen – %s', $methode, mb_strlen($text), mb_substr($text, 0, 60) . '…');
                }
            }
        }

        $this->assertGreaterThan(20, $geprueft, 'Die Suche nach Texten greift nicht - geprueft wurde fast nichts.');
        $this->assertSame([], $zuLang, "Texte im Design-Tab ueber {$grenze} Zeichen - das Warum gehoert in die Doku.");
    }

    /**
     * Zwei Felder des Design-Tabs hiessen beide „Reihenfolge" — einmal fuer
     * die Kachel, einmal fuer die Detailansicht. Im Fliesstext einer langen
     * Seite war nicht zu sehen, welches welches ist, und der Nutzerbefund vom
     * 2026-09-08 („man findet nichts mehr") hatte darin seine konkreteste
     * Ursache. Die Bereiche trennen sie inzwischen, aber die Namen muessen
     * auch fuer sich stehen: Wer im Browser sucht, findet beide.
     */
    public function testNoTwoDesignFieldsShareALabel(): void
    {
        ctp_test_reset_settings();
        (new SettingsPage())->registerSettings();

        $labels = [];
        foreach (array_keys(DesignTab::designSections()) as $section) {
            foreach (ctp_test_settings_fields('churchtools-plugin_design_' . $section) as $field) {
                $labels[] = $field['title'];
            }
        }

        $this->assertSame(
            [],
            array_keys(array_filter(array_count_values($labels), static fn (int $count): bool => $count > 1)),
            'Zwei Felder des Design-Tabs tragen denselben Namen.'
        );
    }

    /**
     * „Keine" blendet den Aufbau der Detailansicht aus (admin-design.js) —
     * und solange das Klickverhalten im selben Abschnitt stand, verschwanden
     * die Auswahlknoepfe mit ihm. Auf der eigenen Bereichsseite waere danach
     * nichts uebrig, mit dem man zurueckschaltet. Die beiden gehoeren deshalb
     * in getrennte Abschnitte; das Skript blendet nur den zweiten aus.
     */
    public function testTheClickBehaviourSitsApartFromWhatItHides(): void
    {
        ctp_test_reset_settings();
        (new SettingsPage())->registerSettings();

        $sections = [];
        foreach (ctp_test_settings_fields('churchtools-plugin_design_detail') as $field) {
            $sections[$field['id']] = $field['section'];
        }

        $this->assertArrayHasKey('click_behavior', $sections);
        $this->assertArrayHasKey('detail_element_order', $sections);
        $this->assertNotSame(
            $sections['detail_element_order'],
            $sections['click_behavior'],
            'Das Klickverhalten steht im selben Abschnitt wie das, was es ausblendet.'
        );
    }

    /**
     * `section` kommt wie `tab` aus der Adresse und wird genauso behandelt:
     * Was nicht in der Liste steht, faellt auf den ersten Bereich zurueck,
     * statt eine leere Seite zu rendern.
     */
    public function testAnUnknownDesignSectionFallsBackToTheStyleSection(): void
    {
        $_GET['section'] = 'gibt-es-nicht';
        $this->assertSame('style', $this->currentDesignSection());

        $_GET['section'] = 'detail';
        $this->assertSame('detail', $this->currentDesignSection());

        unset($_GET['section']);
        $this->assertSame('style', $this->currentDesignSection());
    }

    private function currentDesignSection(): string
    {
        return DesignTab::currentDesignSection();
    }

    /**
     * `hidden` muss im Backend auch auf Ueberschriften wirken. wp-admins
     * common.css setzt `h1, h2, h3, h4, h5, h6 { display: block }`, und eine
     * Autorenregel schlaegt die `[hidden]`-Regel des Browsers — die
     * ausgeblendete Ueberschrift „Aufbau der Detailansicht" blieb dadurch als
     * Titel ohne Inhalt stehen (im Browser nachgemessen, nicht vermutet).
     */
    public function testHiddenAlsoWorksOnHeadingsInTheAdmin(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/admin.css');

        $this->assertMatchesRegularExpression(
            '/\.ctp-admin \[hidden\]\s*\{[^}]*display:\s*none/',
            $css,
            'Ohne diese Regel bleibt eine mit `hidden` versteckte Ueberschrift im Backend stehen.'
        );
    }

    /**
     * Schliessen-Kreuz und Zurueck-Knopf der Detailvorschau erben ihre Optik
     * aus frontend.css — und damit auch zwei Regeln, die dort richtig sind
     * und hier stoeren. Beide sind im Browser gemessen worden, nicht
     * vermutet:
     *
     *   - `.ctp-events .ctp-events__back { display: inline-flex }` ist gleich
     *     spezifisch wie die allgemeine [hidden]-Regel und wird spaeter
     *     geladen: Der Zurueck-Knopf blieb auch bei „Popup" stehen.
     *   - `.ctp-events__detail > * { flex: 0 0 100% }` gab ihm die volle
     *     Innenbreite als *Inhalts*breite; mit Polsterung und Rahmen wurden
     *     daraus 356px in 320px, also 36px Ueberstand.
     *
     * Beide Gegenregeln brauchen den `.ctp-admin`-Vorsatz als Gewicht — ohne
     * ihn verlieren sie gegen frontend.css.
     */
    public function testThePreviewChromeOutranksTheFrontendStylesheet(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/admin.css');

        $this->assertMatchesRegularExpression(
            '/\.ctp-admin \.ctp-design-preview-chrome\[hidden\]\s*\{[^}]*display:\s*none/',
            $css,
            'Ohne diese Regel steht der Zurueck-Knopf auch im Popup-Modus in der Vorschau.'
        );
        $this->assertMatchesRegularExpression(
            '/\.ctp-admin \.ctp-design-preview-chrome\s*\{[^}]*flex:\s*0 0 auto/',
            $css,
            'Ohne diese Regel fuellt der Zurueck-Knopf die Zeile und laeuft um seine Polsterung ueber.'
        );
    }

    /**
     * Die vier Stil-Karten stehen seit 1.19.0 in einer halbbreiten Spalte des
     * Design-Rasters. `auto-fit` verkleinert die Spaltenzahl nur bei
     * bestimmter Breite — in der Zelle einer form-table ohne Breitenangabe
     * blieben es vier Spalten zu 190px: gemessen 796px Raster in einem 600px
     * breiten Panel, die vierte Karte lag unter der Vorschau. Beide Regeln
     * gehoeren zusammen, eine allein reicht nicht.
     */
    /**
     * Die Spaltenzahl der Reiterreihe kommt aus dem Markup, nicht aus einer
     * festen Zahl im Stylesheet: Jeder Bereich hat eine andere Anzahl Reiter.
     * Bis 2026-09-14 stand dort `repeat(10, …)` fuer die Reihe mit allen
     * Reitern; eine feste Zahl liesse die Reihe mit drei Reitern auf einem
     * Drittel der Breite enden.
     */
    public function testTheTabRowTakesItsColumnCountFromTheArea(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/admin.css');
        $php = (string) file_get_contents(CTP_PLUGIN_DIR . 'includes/Admin/SettingsPage.php');

        $this->assertMatchesRegularExpression('/\.ctp-admin \.ctp-tabs\s*\{[^}]*grid-template-columns:\s*repeat\(var\(--ctp-tab-count\)/', $css);
        $this->assertDoesNotMatchRegularExpression('/\.ctp-admin \.ctp-tabs\s*\{[^}]*grid-template-columns:\s*repeat\((?:[3-9]|\d{2}),/', $css, 'Eine feste Spaltenzahl ueber zwei fuer die Reiterreihe.');
        $this->assertStringContainsString('--ctp-tab-count:<?php echo (int) count($areaTabs); ?>', $php);
    }

    /**
     * Gemessen wird am Platz der Reihe und nicht am Fenster: Die Seitenleiste
     * von WordPress ist 160px oder 36px breit, je nachdem, ob jemand sie
     * eingeklappt hat. Eine @media-Schwelle traefe deshalb je nach Einstellung
     * eine andere Breite.
     */
    public function testTheTabRowMeasuresItsOwnSpace(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/admin.css');

        $this->assertMatchesRegularExpression('/\.ctp-admin \.ctp-tabnav\s*\{[^}]*container-type:\s*inline-size/', $css);
        $this->assertDoesNotMatchRegularExpression('/@media[^{]*\{\s*\.ctp-admin \.ctp-tabs/', $css);
    }

    /**
     * Die Reiterreihe endet an derselben Kante wie die Kacheln darunter und
     * trennt ihre Reiter durch Abstand statt durch Striche - beides
     * Nutzerwuensche vom 2026-09-11 („die gleiche Breite wie die Kacheln
     * unterhalb", „als Trenner hier keine Linien"). Ohne die Breitengrenze lief
     * die Reihe auf einem 1920px-Bildschirm 278px weiter als alles andere.
     */
    public function testTheTabRowEndsWhereTheCardsEndAndHasNoLines(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/admin.css');

        $this->assertMatchesRegularExpression(
            '/\.ctp-admin \.ctp-tabnav\s*\{[^}]*max-width:\s*var\(--ctp-admin-max-width\)/',
            $css,
            'Die Reiterreihe hat nicht die Breitengrenze der Kacheln und Panels.'
        );
        $this->assertMatchesRegularExpression(
            '/\.ctp-status-strip\s*\{[^}]*max-width:\s*var\(--ctp-admin-max-width\)/',
            $css,
            'Die Kacheln haben eine andere Breitengrenze als die Reiterreihe.'
        );

        // Klassische WordPress-Buttons statt Reitern auf einer Linie: Die
        // Linie kam mit .nav-tab-wrapper, die Rahmen je Reiter mit .nav-tab.
        $php = (string) file_get_contents(CTP_PLUGIN_DIR . 'includes/Admin/SettingsPage.php');
        $this->assertDoesNotMatchRegularExpression('/class="nav-tab/', $php, 'Die Reiterreihe benutzt wieder WordPress-Reiter samt ihrer Linie.');

        // Dasselbe fuer die Unter-Reiter des Design-Tabs: Ihre Grundlinie hatte
        // keine Breitengrenze und ragte auf breiten Bildschirmen rechts ueber
        // das Vorschau-Panel hinaus („Diese Linie, die bei Vorschau rechts raus
        // ragt, muss noch weg"). Der aktive Unter-Reiter sitzt seitdem auf der
        // Kante des Panels selbst.
        preg_match('/\.ctp-subtabs\s*\{([^}]*)\}/', $css, $unterreiter);
        $this->assertNotSame([], $unterreiter, 'Keine Regel fuer die Unter-Reiter gefunden.');
        $this->assertDoesNotMatchRegularExpression('/\bborder(?:-bottom)?\s*:/', $unterreiter[1], 'Die Unter-Reiter haben wieder eine Grundlinie.');
        $this->assertMatchesRegularExpression('/max-width:\s*var\(--ctp-admin-max-width\)/', $unterreiter[1], 'Die Unter-Reiter haben keine Breitengrenze.');
    }

    /**
     * „Klassische Buttons ohne die neuen Styles" (Nutzerwunsch 2026-09-11):
     * Farbe, Rahmen, Rundung und der aktive Bereich kommen von WordPress, damit
     * die Reihe aussieht wie jeder andere Button im Backend und dem
     * Farbschema folgt, das jemand in seinem Profil gewaehlt hat. Das Plugin
     * setzt fuer die Buttons der Reihe nur Anordnung - dieser Test merkt, wenn
     * dort wieder eine eigene Gestaltung dazukommt.
     */
    public function testTheTabButtonsKeepTheClassicWordPressLook(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/admin.css');
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);

        preg_match_all('/([^{}]*\.ctp-tabs \.button[^{}]*)\{([^}]*)\}/', $css, $regeln, PREG_SET_ORDER);

        $this->assertNotSame([], $regeln, 'Keine Regeln fuer die Buttons der Reiterreihe gefunden.');
        foreach ($regeln as [, $selektor, $inhalt]) {
            $this->assertDoesNotMatchRegularExpression(
                '/(?:^|;)\s*(?:background|border|color|box-shadow|border-radius)\b/',
                $inhalt,
                'Eigene Gestaltung an den Buttons der Reiterreihe: ' . trim($selektor)
            );
        }
    }

    /**
     * Jede Box beginnt gleich weit unter ihrer Kante - auch die mit einem
     * Formular. settings_fields() setzt dort unsichtbare Felder vor die erste
     * Ueberschrift; mit `:first-child` allein behielt sie dann ihren Abstand,
     * und vier Boxen begannen 53px unter der Kante statt 25px wie alle
     * uebrigen (Nutzerbefund 2026-09-11, gemessen an allen zwoelf Seiten).
     */
    public function testTheFirstHeadingOfEveryBoxStartsAtThePadding(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/admin.css');

        $this->assertMatchesRegularExpression(
            '/\.ctp-panel > input\[type="hidden"\] \+ h2\s*\{[^}]*margin-top:\s*0/',
            $css,
            'Nach den unsichtbaren Formularfeldern behaelt die erste Ueberschrift ihren Abstand.'
        );
    }

    public function testThePresetCardsCannotOutgrowTheirColumn(): void
    {
        $css = (string) file_get_contents(CTP_PLUGIN_DIR . 'assets/css/admin.css');

        $this->assertMatchesRegularExpression(
            '/\.ctp-design-layout \.ctp-preset-grid\s*\{[^}]*grid-template-columns:\s*minmax\(0,/',
            $css,
            'Ohne eine einzelne minmax(0, 1fr)-Spalte bleibt die min-content-Breite des Rasters zu gross.'
        );
        $this->assertMatchesRegularExpression(
            '/\.ctp-design-layout \.ctp-panel \.form-table\s*\{[^}]*width:\s*100%/',
            $css,
            'Ohne Breitenangabe waechst die Tabelle auf die max-content-Breite ihres Inhalts.'
        );
    }

    /**
     * Die Elternseite der Termin-Adressen muss eine veröffentlichte *Seite*
     * sein. Alles andere hätte entweder keine öffentliche Adresse (Entwurf)
     * oder eine, die WordPress selbst schon belegt (Beitrag) — und die
     * Einstellung würde still etwas anderes bedeuten als das, was sie anzeigt.
     */
    public function testDetailPageIdAcceptsAPublishedPage(): void
    {
        ctp_test_set_post(43, 'page', 'publish');

        $this->assertSame(43, SettingsPage::sanitizeSettings(['detail_page_id' => '43'])['detail_page_id']);
    }

    #[DataProvider('unusablePageProvider')]
    public function testDetailPageIdFallsBackToNoneForAnythingElse(string $type, string $status, string $why): void
    {
        ctp_test_set_post(43, $type, $status);

        $this->assertSame(0, SettingsPage::sanitizeSettings(['detail_page_id' => '43'])['detail_page_id'], $why);
    }

    public static function unusablePageProvider(): array
    {
        return [
            'Entwurf' => ['page', 'draft', 'Ein Entwurf hat keine öffentliche Adresse.'],
            'Papierkorb' => ['page', 'trash', 'Eine gelöschte Seite erst recht nicht.'],
            'Beitrag' => ['post', 'publish', 'Ein Beitrag hat schon eine eigene Adressstruktur.'],
        ];
    }

    public function testDetailPageIdFallsBackToNoneForAnIdThatDoesNotExist(): void
    {
        $this->assertSame(0, SettingsPage::sanitizeSettings(['detail_page_id' => '999'])['detail_page_id']);
    }

    /**
     * Die Voreinstellung ist „keine Elternseite": Eine bestehende Installation
     * ändert ihre Termin-Adressen nicht von selbst, nur weil aktualisiert wurde.
     */
    public function testWithoutADetailPageTheSettingStaysAtNone(): void
    {
        $this->assertSame(0, Settings::defaults()['detail_page_id']);
        $this->assertSame(0, SettingsPage::sanitizeSettings([])['detail_page_id']);
    }

    /**
     * parseInstance() is private — reflection over widening its visibility just
     * for tests, since normalizing user-typed instance/URL input is exactly the
     * kind of small pure logic worth pinning down directly.
     */
    private function parseInstance(string $raw): ?string
    {
        return (new ReflectionMethod(SettingsPage::class, 'parseInstance'))->invoke(null, $raw);
    }

    /**
     * "Admins paste a full URL out of habit" is the documented reason this
     * normalization exists (see SettingsPage::parseInstance() docblock).
     */
    #[DataProvider('validInstances')]
    public function testParseInstanceAcceptsNamesAndAddresses(string $raw, string $expected): void
    {
        $this->assertSame($expected, $this->parseInstance($raw));
    }

    public static function validInstances(): array
    {
        return [
            'leer' => ['', ''],
            'nur Leerraum' => ["  \n ", ''],
            'Name' => ['musterkirche', 'musterkirche'],
            'Grossbuchstaben und Rand' => ['  MUSTERKIRCHE  ', 'musterkirche'],
            'Schraegstrich am Ende' => ['musterkirche/', 'musterkirche'],
            'Name mit Schema' => ['https://musterkirche', 'musterkirche'],
            'volle Adresse' => ['musterkirche.church.tools', 'musterkirche'],
            'https' => ['https://musterkirche.church.tools/', 'musterkirche'],
            'http und Grossschreibung' => ['HTTP://Musterkirche.Church.Tools', 'musterkirche'],
            'Pfad' => ['https://musterkirche.church.tools/calendar/1', 'musterkirche'],
            'Anfrage' => ['musterkirche.church.tools?q=churchcal', 'musterkirche'],
            'Anker' => ['musterkirche.church.tools#/calendar', 'musterkirche'],
            'Bindestrich' => ['muster-kirche-2', 'muster-kirche-2'],
            'anderer Host' => ['musterkirche.krz.tools', 'musterkirche.krz.tools'],
            'anderer Host als Adresse' => ['https://Musterkirche.KRZ.tools/calendar?x=1', 'musterkirche.krz.tools'],
            '63 Zeichen' => [str_repeat('a', 63), str_repeat('a', 63)],
        ];
    }

    #[DataProvider('invalidInstances')]
    public function testParseInstanceRejectsEverythingElse(string $raw): void
    {
        $this->assertNull($this->parseInstance($raw));
    }

    public static function invalidInstances(): array
    {
        return [
            'Leerzeichen' => ['muster kirche!'],
            'fremde Domain' => ['example.org'],
            'anderer Host, Domain dahinter' => ['musterkirche.krz.tools.example.org'],
            'anderer Host, Domain davor' => ['musterkirche.evil-krz.tools'],
            'anderer Host, Unterdomain' => ['a.musterkirche.krz.tools'],
            'anderer Host, Benutzer davor' => ['musterkirche.krz.tools@example.org'],
            'anderer Host, Port' => ['musterkirche.krz.tools:8443'],
            'anderer Host, Punkt am Ende' => ['musterkirche.krz.tools.'],
            'nur die andere Domain' => ['krz.tools'],
            'Domain dahinter' => ['musterkirche.church.tools.example.org'],
            'Benutzer davor' => ['user@musterkirche.church.tools'],
            'Port' => ['musterkirche.church.tools:8443'],
            'nur die Domain' => ['church.tools'],
            'Pfad ohne Domain' => ['musterkirche/calendar'],
            'zwei Schraegstriche' => ['musterkirche//'],
            'Bindestrich vorn' => ['-musterkirche'],
            'Bindestrich hinten' => ['musterkirche-'],
            '64 Zeichen' => [str_repeat('a', 64)],
            'Zeilenumbruch im Pfad' => ["musterkirche.church.tools/a\nb"],
        ];
    }

    public function testAFullHostIsStoredAsItIs(): void
    {
        $first = SettingsPage::sanitizeSettings(['instance' => 'https://musterkirche.krz.tools/', 'api_key' => 'token']);
        $second = SettingsPage::sanitizeSettings($first);

        $this->assertSame('musterkirche.krz.tools', $second['instance']);
        $this->assertSame([], ctp_test_settings_errors());
    }

    /** Hinter einem ganzen Host waere „.church.tools" eine falsche Adresse. */
    public function testTheSuffixIsHiddenBehindAFullHost(): void
    {
        $this->assertStringContainsString('<code id="ctp-instance-suffix">', $this->instanceField('musterkirche'));
        $this->assertStringContainsString('<code id="ctp-instance-suffix" hidden>', $this->instanceField('musterkirche.krz.tools'));
    }

    private function instanceField(string $instance): string
    {
        ctp_test_set_option('ctp_settings', ['instance' => $instance]);
        ob_start();
        (new SettingsPage())->renderInstanceField();

        return (string) ob_get_clean();
    }

    public function testAnInvalidInstanceKeepsTheStoredOneAndReportsItOnce(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'sync_days_ahead' => 90]);
        $input = ['instance' => 'example.org', 'sync_days_ahead' => '30'];

        $first = SettingsPage::sanitizeSettings($input);
        // Wie beim allerersten Speichern: Der zweite Durchlauf bekommt die
        // Ausgabe des ersten.
        $second = SettingsPage::sanitizeSettings($first);

        $this->assertSame('musterkirche', $second['instance']);
        $this->assertSame(30, $second['sync_days_ahead']);
        $errors = ctp_test_settings_errors();
        $this->assertCount(1, $errors);
        $this->assertSame(['ctp_settings', 'ctp_instance', 'error'], [$errors[0]['setting'], $errors[0]['code'], $errors[0]['type']]);
        $this->assertStringContainsString('example.org', $errors[0]['message']);
    }

    /** Sonst schickte der naechste Abgleich den gespeicherten Key an die neue Adresse. */
    public function testAnotherInstanceWithoutItsKeyIsNotStored(): void
    {
        $stored = Crypto::encrypt('alter-token');

        // Leeres Feld, fehlendes Feld und der gespeicherte Wert selbst: keine Eingabe.
        foreach ([['api_key' => ''], [], ['api_key' => $stored]] as $key) {
            ctp_test_reset_options();
            ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => $stored]);

            $result = SettingsPage::sanitizeSettings(['instance' => 'andere-gemeinde', 'sync_days_ahead' => '30'] + $key);

            $this->assertSame('musterkirche', $result['instance']);
            $this->assertSame($stored, $result['api_key']);
            $this->assertSame(30, $result['sync_days_ahead']);
            $this->assertCount(1, ctp_test_settings_errors());
            $this->assertStringContainsString('musterkirche', ctp_test_settings_errors()[0]['message']);
        }
    }

    public function testAnotherInstanceWithItsKeyIsStored(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => Crypto::encrypt('alter-token')]);

        $result = SettingsPage::sanitizeSettings(['instance' => 'andere-gemeinde', 'api_key' => 'neuer-token']);

        $this->assertSame('andere-gemeinde', $result['instance']);
        $this->assertSame('neuer-token', Crypto::decrypt($result['api_key']));
        $this->assertSame([], ctp_test_settings_errors());
    }

    /** Der neue Key gehoert zur vertippten Instanz, nicht zur bisherigen. */
    public function testAnInvalidInstanceAlsoDiscardsTheKeyTypedWithIt(): void
    {
        $stored = Crypto::encrypt('alter-token');
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => $stored]);

        $result = SettingsPage::sanitizeSettings(['instance' => 'andere.example.org', 'api_key' => 'neuer-token']);

        $this->assertSame('musterkirche', $result['instance']);
        $this->assertSame($stored, $result['api_key']);
        $this->assertStringContainsString('Auch der eingegebene API-Key', ctp_test_settings_errors()[0]['message']);
    }

    /** Bei der Ersteinrichtung muss niemand den Key ein zweites Mal eingeben. */
    public function testWithoutAStoredInstanceTheKeySurvivesATypo(): void
    {
        $first = SettingsPage::sanitizeSettings(['instance' => 'example.org', 'api_key' => 'neuer-token']);
        $this->assertSame('', $first['instance']);
        $this->assertSame('neuer-token', Crypto::decrypt($first['api_key']));

        ctp_test_set_option('ctp_settings', $first);
        $second = SettingsPage::sanitizeSettings(['instance' => 'musterkirche', 'api_key' => '']);

        $this->assertSame('musterkirche', $second['instance']);
        $this->assertSame($first['api_key'], $second['api_key']);
    }

    /** Der Umweg ueber das leere Feld: leeren, speichern, andere Instanz eintragen. */
    public function testClearingTheInstanceAlsoRemovesItsKey(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => Crypto::encrypt('alter-token')]);

        $cleared = SettingsPage::sanitizeSettings(['instance' => '', 'api_key' => '']);

        $this->assertSame(['', ''], [$cleared['instance'], $cleared['api_key']]);
        $this->assertSame('warning', ctp_test_settings_errors()[0]['type']);

        ctp_test_set_option('ctp_settings', $cleared);
        $next = SettingsPage::sanitizeSettings(['instance' => 'andere-gemeinde', 'api_key' => '']);

        $this->assertSame(['andere-gemeinde', ''], [$next['instance'], $next['api_key']]);
    }

    public function testALargerStoredSyncPeriodDoesNotBlockTheForm(): void
    {
        ctp_test_set_option('ctp_settings', ['sync_days_ahead' => 1000]);

        ob_start();
        (new SettingsPage())->renderSyncDaysAheadField();

        $this->assertStringContainsString('max="1000"', (string) ob_get_clean());
    }

    public function testTheInstanceCanChangeFreelyWithoutAStoredKey(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => '']);

        $this->assertSame('andere-gemeinde', SettingsPage::sanitizeSettings(['instance' => 'andere-gemeinde'])['instance']);
        $this->assertSame([], ctp_test_settings_errors());
    }

    /** Den Key aus wp-config.php kann das Formular nicht mitschicken. */
    public function testAKeyFromTheConfigurationDoesNotBlockAnotherInstance(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche', 'api_key' => Crypto::encrypt('alter-token')]);
        putenv('CTP_API_KEY=key-aus-der-konfiguration');

        try {
            $result = SettingsPage::sanitizeSettings(['instance' => 'andere-gemeinde']);
        } finally {
            putenv('CTP_API_KEY');
        }

        $this->assertSame('andere-gemeinde', $result['instance']);
        // Der daneben gespeicherte gehoerte zur alten Instanz.
        $this->assertSame('', $result['api_key']);
    }

    public function testTheFirstSaveWithAnInvalidInstanceReportsItOnce(): void
    {
        $first = SettingsPage::sanitizeSettings(['instance' => 'example.org']);
        $second = SettingsPage::sanitizeSettings($first);

        $this->assertSame('', $second['instance']);
        $this->assertCount(1, ctp_test_settings_errors());
    }

    public function testAnEmptyInstanceFieldClearsTheStoredOneWithoutAMessage(): void
    {
        ctp_test_set_option('ctp_settings', ['instance' => 'musterkirche']);

        $this->assertSame('', SettingsPage::sanitizeSettings(['instance' => ' '])['instance']);
        $this->assertSame([], ctp_test_settings_errors());
    }

    /** settings_errors() gibt die Meldung ungefiltert aus. */
    public function testTheTypedValueIsEscapedInTheMessage(): void
    {
        SettingsPage::sanitizeSettings(['instance' => '<script>alert(1)</script> a"b & c' . str_repeat('x', 200)]);

        $message = ctp_test_settings_errors()[0]['message'];
        $this->assertStringNotContainsString('<', $message);
        $this->assertStringContainsString('a&quot;b &amp; c', $message);
        $this->assertStringNotContainsString(str_repeat('x', 101), $message);
    }

    /**
     * WP-CLI kennt add_settings_error() nicht. Ein eigener Prozess, weil sich
     * eine einmal angelegte Attrappe nicht wieder entfernen laesst.
     */
    public function testAnInvalidInstanceDoesNotFailWithoutTheSettingsApi(): void
    {
        $script = 'require ' . var_export(dirname(__DIR__) . '/bootstrap.php', true) . ';'
            . 'echo function_exists("add_settings_error") ? "da" : "fehlt", "|",'
            . '\\' . SettingsPage::class . '::sanitizeSettings(["instance" => "example.org"])["instance"], "|ok";';

        $process = proc_open(
            [PHP_BINARY, '-r', $script],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            null,
            getenv() + ['CTP_TEST_WITHOUT_SETTINGS_ERRORS' => '1']
        );
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        $this->assertSame(0, proc_close($process), $output);
        $this->assertSame('fehlt||ok', $output);
    }

    public function testResolveCalendarIdsPassesThroughNumericIds(): void
    {
        ctp_test_set_option('ctp_settings', ['calendars' => []]);

        $this->assertSame([1, 2, 3], Settings::resolveCalendarIds(['1', '2', '3']));
    }

    public function testResolveCalendarIdsResolvesNamesCaseInsensitively(): void
    {
        ctp_test_set_option('ctp_settings', [
            'calendars' => [
                32 => ['name' => 'Gottesdienst', 'enabled' => true, 'color' => '', 'default_image_id' => 0],
                29 => ['name' => 'Royal Rangers', 'enabled' => true, 'color' => '', 'default_image_id' => 0],
            ],
        ]);

        $this->assertSame([32, 29], Settings::resolveCalendarIds(['gottesdienst', 'ROYAL RANGERS']));
    }

    public function testResolveCalendarIdsMixesIdsAndNames(): void
    {
        ctp_test_set_option('ctp_settings', [
            'calendars' => [
                32 => ['name' => 'Gottesdienst', 'enabled' => true, 'color' => '', 'default_image_id' => 0],
            ],
        ]);

        $this->assertSame([99, 32], Settings::resolveCalendarIds(['99', 'Gottesdienst']));
    }

    public function testResolveCalendarIdsIgnoresUnknownNamesAndEmptyRefs(): void
    {
        ctp_test_set_option('ctp_settings', ['calendars' => []]);

        $this->assertSame([], Settings::resolveCalendarIds(['', '  ', 'Nicht Vorhanden']));
    }

    public function testResolveCalendarIdsDeduplicates(): void
    {
        ctp_test_set_option('ctp_settings', [
            'calendars' => [
                32 => ['name' => 'Gottesdienst', 'enabled' => true, 'color' => '', 'default_image_id' => 0],
            ],
        ]);

        $this->assertSame([32], Settings::resolveCalendarIds(['32', 'Gottesdienst']));
    }

    /**
     * A full year, not half of one: the parish calendar runs on an annual cycle,
     * and a 180-day horizon silently cut off its second half - the frontend list
     * simply ended, with nothing to indicate more was coming. Pinned here so
     * changing it stays a deliberate decision rather than a drive-by edit.
     */
    public function testSanitizeSettingsDefaultsSyncDaysAheadToOneYear(): void
    {
        $sanitized = SettingsPage::sanitizeSettings([]);

        $this->assertSame(365, $sanitized['sync_days_ahead']);
        $this->assertSame(Settings::defaults()['sync_days_ahead'], $sanitized['sync_days_ahead']);
    }

    public function testSanitizeSettingsAcceptsCustomSyncDaysAhead(): void
    {
        $sanitized = SettingsPage::sanitizeSettings(['sync_days_ahead' => '30']);

        $this->assertSame(30, $sanitized['sync_days_ahead']);
    }

    /**
     * A sync window of zero (or negative) days would make SyncEngine::run() fetch
     * an inverted/empty date range — floor it at 1, same enforcement pattern as
     * retention_days' max(0, ...) just above it in sanitizeSettings().
     */
    public function testSanitizeSettingsEnforcesMinimumSyncDaysAheadOfOne(): void
    {
        $sanitized = SettingsPage::sanitizeSettings(['sync_days_ahead' => '0']);
        $this->assertSame(1, $sanitized['sync_days_ahead']);

        $sanitized = SettingsPage::sanitizeSettings(['sync_days_ahead' => '-5']);
        $this->assertSame(1, $sanitized['sync_days_ahead']);
    }

    public function testSanitizeSettingsCapsSyncDaysAheadAtTwoYears(): void
    {
        $this->assertSame(730, SettingsPage::sanitizeSettings(['sync_days_ahead' => '730'])['sync_days_ahead']);
        $this->assertSame(730, SettingsPage::sanitizeSettings(['sync_days_ahead' => '731'])['sync_days_ahead']);
        $this->assertSame(730, SettingsPage::sanitizeSettings(['sync_days_ahead' => '99999'])['sync_days_ahead']);
    }

    /** Ein schon gespeicherter groesserer Wert gilt weiter, bis jemand den Reiter speichert. */
    public function testSanitizeSettingsLeavesALargerStoredSyncDaysAheadWhenFieldAbsent(): void
    {
        ctp_test_set_option('ctp_settings', ['sync_days_ahead' => 1000]);

        $this->assertSame(1000, SettingsPage::sanitizeSettings(['instance' => 'musterkirche'])['sync_days_ahead']);
    }

    public function testTheApiKeyFieldLinksToAnExistingStepOfTheGuide(): void
    {
        ob_start();
        (new SettingsPage())->renderApiKeyField();
        $html = (string) ob_get_clean();

        $this->assertStringContainsString('Login-Token anzeigen', $html);
        $this->assertStringContainsString('docs/EINRICHTUNG.md#1-verbindung-herstellen"', $html);

        $guide = (string) file_get_contents(dirname(__DIR__, 2) . '/docs/EINRICHTUNG.md');
        $this->assertStringContainsString("\n### 1. Verbindung herstellen\n", $guide);
    }

    public function testTheApiKeyFieldHidesTheGuideWhenTheKeyComesFromTheServer(): void
    {
        putenv('CTP_API_KEY=aus-der-umgebung');
        try {
            ob_start();
            (new SettingsPage())->renderApiKeyField();
            $html = (string) ob_get_clean();
        } finally {
            putenv('CTP_API_KEY');
        }

        $this->assertStringContainsString(' disabled', $html);
        $this->assertStringNotContainsString('Anleitung mit Bildern', $html);
    }

    public function testSyncDaysAheadFieldCarriesTheMaximum(): void
    {
        ob_start();
        (new SettingsPage())->renderSyncDaysAheadField();

        $this->assertStringContainsString('max="730"', (string) ob_get_clean());
    }

    public function testSanitizeSettingsKeepsExistingSyncDaysAheadWhenFieldAbsent(): void
    {
        ctp_test_set_option('ctp_settings', ['sync_days_ahead' => 90]);

        $sanitized = SettingsPage::sanitizeSettings(['instance' => 'musterkirche']);

        $this->assertSame(90, $sanitized['sync_days_ahead']);
    }

    /**
     * Das Wort fuer laufende Termine ist vorbelegt und nicht leer: Anders als
     * Teilen- und Importieren-Knopf ist es kein Bedienelement, das bestellt
     * werden will, sondern eine Angabe zum Termin wie „Ganztaegig" - die steht
     * auch ungefragt da. Die Zeile haelt die Entscheidung fest, damit ein
     * Wechsel auf „aus" eine bewusste bleibt.
     */
    public function testLiveLabelIsPresetRatherThanOptIn(): void
    {
        $this->assertSame('Jetzt', Settings::defaults()['live_label']);
        $this->assertSame('Jetzt', SettingsPage::sanitizeSettings([])['live_label']);
    }

    public function testSanitizeSettingsAcceptsACustomLiveLabel(): void
    {
        $this->assertSame('Live', SettingsPage::sanitizeSettings(['live_label' => '  Live  '])['live_label']);
    }

    /**
     * Das leere Feld ist der Ausschalter, und genau das ist die Stelle, an der
     * das uebliche Muster dieses Sanitizers („leer heisst nicht abgeschickt")
     * das Gegenteil bewirkt haette: Das Kennzeichen liesse sich dann nie
     * wieder abschalten.
     */
    public function testEmptyLiveLabelActuallyClearsIt(): void
    {
        ctp_test_set_option('ctp_settings', ['live_label' => 'Jetzt']);

        $this->assertSame('', SettingsPage::sanitizeSettings(['live_label' => ''])['live_label']);
    }

    /** Ein Tab, der das Feld nicht rendert, darf es nicht loeschen. */
    public function testLiveLabelSurvivesASubmitFromAnotherTab(): void
    {
        ctp_test_set_option('ctp_settings', ['live_label' => 'Läuft gerade']);

        $this->assertSame('Läuft gerade', SettingsPage::sanitizeSettings(['instance' => 'musterkirche'])['live_label']);
    }

    /** Die Pille teilt sich die Zeile mit dem Terminnamen, siehe LiveBadge. */
    public function testLiveLabelIsCappedAndStrippedOfMarkup(): void
    {
        $sanitized = SettingsPage::sanitizeSettings(['live_label' => '<b>' . str_repeat('a', 80) . '</b>']);

        $this->assertSame(str_repeat('a', LiveBadge::MAX_LABEL_LENGTH), $sanitized['live_label']);
    }

    public function testSanitizeSettingsAcceptsValidDesignPreset(): void
    {
        $sanitized = SettingsPage::sanitizeSettings(['design_preset' => 'warm']);

        $this->assertSame('warm', $sanitized['design_preset']);
    }

    public function testSanitizeSettingsFallsBackToExistingDesignPresetWhenInvalid(): void
    {
        ctp_test_set_option('ctp_settings', ['design_preset' => 'ruhig']);

        $sanitized = SettingsPage::sanitizeSettings(['design_preset' => 'barock']);

        $this->assertSame('ruhig', $sanitized['design_preset']);
    }

    /**
     * Eine Bestandsseite hat den Schlüssel gar nicht gespeichert — sie muss
     * auf dem Standard landen, nicht auf einem leeren Wert, der später als
     * Klassenname im Markup stünde.
     */
    public function testDesignPresetDefaultsToStandardForSitesThatNeverSavedIt(): void
    {
        ctp_test_set_option('ctp_settings', ['corner_style' => 'square']);

        $this->assertSame(DesignPreset::DEFAULT_PRESET, Settings::get()['design_preset']);
    }

    public function testSanitizeSettingsAcceptsValidCornerStyle(): void
    {
        $sanitized = SettingsPage::sanitizeSettings(['corner_style' => 'square']);

        $this->assertSame('square', $sanitized['corner_style']);
    }

    public function testSanitizeSettingsFallsBackToExistingCornerStyleWhenInvalid(): void
    {
        ctp_test_set_option('ctp_settings', ['corner_style' => 'square']);

        $sanitized = SettingsPage::sanitizeSettings(['corner_style' => 'triangular']);

        $this->assertSame('square', $sanitized['corner_style']);
    }

    /**
     * sanitizeElementOrder() is private — reflection over widening visibility
     * just for tests, same rationale as parseInstance() above: it's the
     * one piece of logic in sanitizeSettings() worth pinning down directly,
     * here because it deliberately breaks the file's usual "fall back to the
     * existing stored value" convention (see its docblock in SettingsPage.php).
     */
    private function sanitizeElementOrder(string $raw): array
    {
        $method = new ReflectionMethod(SettingsPage::class, 'sanitizeElementOrder');

        return $method->invoke(null, $raw);
    }

    public function testSanitizeElementOrderAcceptsAValidNonDefaultPermutation(): void
    {
        $this->assertSame(
            ['date', 'time', 'location', 'media', 'title', 'calendar', 'subtitle', 'excerpt'],
            $this->sanitizeElementOrder('date,time,location,media,title,calendar,subtitle,excerpt')
        );
    }

    /**
     * A garbled element_order must snap to the hardcoded default, not to
     * whatever was previously stored — this is the one field in
     * sanitizeSettings() that intentionally doesn't fall back to $existing.
     */
    public function testSanitizeElementOrderFallsBackToDefaultOnDuplicateKey(): void
    {
        $this->assertSame(
            CardDesign::DEFAULT_ORDER,
            $this->sanitizeElementOrder('media,media,title,subtitle,excerpt,date,time,location')
        );
    }

    public function testSanitizeElementOrderFallsBackToDefaultOnMissingKey(): void
    {
        $this->assertSame(
            CardDesign::DEFAULT_ORDER,
            $this->sanitizeElementOrder('media,title,subtitle')
        );
    }

    public function testSanitizeElementOrderFallsBackToDefaultOnUnknownKey(): void
    {
        $this->assertSame(
            CardDesign::DEFAULT_ORDER,
            $this->sanitizeElementOrder('media,title,subtitle,excerpt,meta,color')
        );
    }

    public function testSanitizeElementOrderFallsBackToDefaultOnEmptyString(): void
    {
        $this->assertSame(CardDesign::DEFAULT_ORDER, $this->sanitizeElementOrder(''));
    }

    /**
     * Any number of admin-inserted spacer- or divider-prefixed entries (see
     * CardDesign::SEPARATOR_TYPES) may sit anywhere alongside the fixed keys —
     * this is what lets the Design tab offer "+ Trennlinie"/"+ Abstand".
     */
    public function testSanitizeElementOrderAcceptsInterspersedSeparators(): void
    {
        $raw = 'media,calendar,divider-a1b2,title,subtitle,spacer-c3d4,excerpt,date,time,location';

        $this->assertSame(
            [
                'media', 'calendar', 'divider-a1b2', 'title', 'subtitle',
                'spacer-c3d4', 'excerpt', 'date', 'time', 'location',
            ],
            $this->sanitizeElementOrder($raw)
        );
    }

    /**
     * Characters outside CardDesign's expected key shape (lowercase letters,
     * digits, hyphens — see the regex in sanitizeElementOrder()) are stripped
     * before the permutation check, so one garbage entry from a tampered POST
     * doesn't invalidate an otherwise-valid, non-default order — it's simply
     * dropped, the surrounding valid order is kept as-is.
     */
    public function testSanitizeElementOrderStripsEntriesWithUnexpectedCharacters(): void
    {
        $this->assertSame(
            ['date', 'time', 'location', 'calendar', 'title', 'subtitle', 'excerpt', 'media'],
            $this->sanitizeElementOrder('date,time,location,calendar,title,subtitle,excerpt,media,<script>')
        );
    }

    public function testSanitizeSettingsDefaultsToNoHiddenElements(): void
    {
        $sanitized = SettingsPage::sanitizeSettings([]);

        $this->assertSame([], $sanitized['hidden_elements']);
    }

    public function testSanitizeSettingsAcceptsHiddenElements(): void
    {
        $sanitized = SettingsPage::sanitizeSettings(['hidden_elements' => ['subtitle', 'excerpt']]);

        $this->assertSame(['subtitle', 'excerpt'], $sanitized['hidden_elements']);
    }

    /**
     * renderFieldVisibilityField() prints a hidden "[]" marker before the
     * checkboxes precisely so an all-unchecked submit still posts this as an
     * empty array (present, not absent) — this pins down that the empty-array
     * case actually clears a previously hidden field, rather than being
     * mistaken for "tab not submitted" and falling back to $existing.
     */
    public function testSanitizeSettingsClearsHiddenElementsOnEmptySubmit(): void
    {
        ctp_test_set_option('ctp_settings', ['hidden_elements' => ['time']]);

        $sanitized = SettingsPage::sanitizeSettings(['hidden_elements' => []]);

        $this->assertSame([], $sanitized['hidden_elements']);
    }

    public function testSanitizeSettingsKeepsExistingHiddenElementsWhenFieldAbsent(): void
    {
        ctp_test_set_option('ctp_settings', ['hidden_elements' => ['subtitle']]);

        $sanitized = SettingsPage::sanitizeSettings(['instance' => 'musterkirche']);

        $this->assertSame(['subtitle'], $sanitized['hidden_elements']);
    }

    /**
     * Der Reiter „Tags" (2.3) schickt nur Haken. Name und Farbe kommen nie
     * aus dem Formular, unbekannte IDs fallen heraus, und ein Tag, der erst
     * nach dem Laden der Seite dazukam, behaelt seinen gespeicherten Haken.
     */
    public function testTagsTakeOnlyTheCheckmarkFromTheForm(): void
    {
        ctp_test_set_option('ctp_settings', ['tags' => [
            4 => ['name' => 'Freizeit', 'color' => 'green', 'enabled' => false],
            9 => ['name' => 'Familie', 'color' => 'blue', 'enabled' => true],
        ]]);

        $sanitized = SettingsPage::sanitizeSettings(['tags' => [
            4 => ['enabled' => '1', 'name' => '<script>', 'color' => 'evil'],
            77 => ['enabled' => '1', 'name' => 'erfunden'],
        ]]);

        $this->assertSame([
            4 => ['name' => 'Freizeit', 'color' => 'green', 'enabled' => true],
            9 => ['name' => 'Familie', 'color' => 'blue', 'enabled' => true],
        ], $sanitized['tags']);
    }

    public function testTagsStayWhenAnotherTabIsSaved(): void
    {
        ctp_test_set_option('ctp_settings', ['tags' => [4 => ['name' => 'Freizeit', 'color' => 'green', 'enabled' => true]]]);

        $this->assertSame(
            [4 => ['name' => 'Freizeit', 'color' => 'green', 'enabled' => true]],
            SettingsPage::sanitizeSettings(['instance' => 'musterkirche'])['tags']
        );
    }

    /**
     * Die beiden Schalter im Design-Reiter: standardmaessig an, abschaltbar,
     * und sie ueberleben das Speichern eines anderen Reiters.
     */
    public function testTagSwitchesAreOnByDefaultAndCanBeSwitchedOff(): void
    {
        $this->assertTrue(Settings::defaults()['detail_tags_enabled']);
        $this->assertTrue(Settings::defaults()['card_tags_enabled']);

        $sanitized = SettingsPage::sanitizeSettings(['detail_tags_enabled' => '0', 'card_tags_enabled' => '0']);
        $this->assertFalse($sanitized['detail_tags_enabled']);
        $this->assertFalse($sanitized['card_tags_enabled']);

        $this->assertTrue(SettingsPage::sanitizeSettings([])['card_tags_enabled']);
    }

    /**
     * Seit 2.0.0 verbreitert get() nur noch um spaeter dazugekommene Elemente
     * der Detailansicht; „meta" schreibt einmalig der Installer um
     * (siehe InstallerSplitMetaKeyTest).
     */
    public function testGetStillAppendsLaterDetailElements(): void
    {
        ctp_test_set_option('ctp_settings', [
            'detail_element_order' => ['media', 'calendar', 'title', 'subtitle', 'date', 'time', 'location', 'description'],
        ]);

        $this->assertSame(
            ['media', 'calendar', 'title', 'subtitle', 'tags', 'date', 'time', 'location', 'description', 'signup', 'link', 'share', 'ics', 'subscribe'],
            Settings::get()['detail_element_order']
        );
    }

    /**
     * Der Teilen-Knopf ist ausdrücklich einzuschalten – eine Bestandsseite, die
     * nur aktualisiert, bekommt ihn nicht. Dass er in der Reihenfolge steht,
     * heißt also noch nicht, dass er erscheint.
     */
    public function testShareButtonIsOffUntilItIsSwitchedOn(): void
    {
        $this->assertFalse(Settings::defaults()['detail_share_enabled']);
        $this->assertFalse(SettingsPage::sanitizeSettings([])['detail_share_enabled']);
        $this->assertTrue(SettingsPage::sanitizeSettings(['detail_share_enabled' => '1'])['detail_share_enabled']);
    }

    /** „Weitere Informationen" und der Kartenlink führen von der Website weg: erst einschalten. */
    public function testEventLinkAndMapLinkAreOffUntilTheyAreSwitchedOn(): void
    {
        foreach (['detail_link_enabled', 'map_link_enabled'] as $key) {
            $this->assertFalse(Settings::defaults()[$key], $key);
            $this->assertFalse(SettingsPage::sanitizeSettings([])[$key], $key);
            $this->assertTrue(SettingsPage::sanitizeSettings([$key => '1'])[$key], $key);
            $this->assertFalse(SettingsPage::sanitizeSettings([$key => '0'])[$key], $key);
        }
    }

    /**
     * „Dienste im Termintitel" macht Namen öffentlich und ist deshalb aus,
     * bis jemand es einschaltet; ein Formular ohne das Feld ändert nichts.
     */
    public function testServiceTitlesAreOffUntilTheyAreSwitchedOn(): void
    {
        $this->assertFalse(Settings::defaults()['title_service_additions']);
        $this->assertFalse(SettingsPage::sanitizeSettings([])['title_service_additions']);
        $this->assertTrue(SettingsPage::sanitizeSettings(['title_service_additions' => '1'])['title_service_additions']);
        $this->assertFalse(SettingsPage::sanitizeSettings(['title_service_additions' => '0'])['title_service_additions']);
    }

    /**
     * Ein Formular, das vor der Erweiterung des Schlüsselsatzes gerendert
     * wurde – ein alter Browser-Tab, eine zwischengespeicherte Admin-Seite –,
     * schickt die Reihenfolge ohne „share" ab. Ohne die Verbreiterung im
     * Sanitizer schnappte das auf die Standardanordnung, und der Betreiber
     * verlöre seine eingestellte Anordnung beim Speichern einer ganz anderen
     * Einstellung.
     */
    public function testStaleOrderSubmitKeepsItsArrangementInsteadOfSnappingToTheDefault(): void
    {
        $sanitized = SettingsPage::sanitizeSettings([
            'detail_element_order' => 'description,media,title,calendar,location,time,date,subtitle',
        ]);

        $this->assertSame(
            ['description', 'media', 'title', 'calendar', 'location', 'time', 'date', 'subtitle', 'tags', 'signup', 'link', 'share', 'ics', 'subscribe'],
            $sanitized['detail_element_order']
        );
    }

    public function testSanitizeSettingsDefaultsButtonColorToDisabled(): void
    {
        $sanitized = SettingsPage::sanitizeSettings([]);

        $this->assertFalse($sanitized['button_color_enabled']);
        $this->assertSame('#111827', $sanitized['button_color']);
    }

    public function testSanitizeSettingsAcceptsAButtonColor(): void
    {
        $sanitized = SettingsPage::sanitizeSettings([
            'button_color_enabled' => '1',
            'button_color' => '#FF8800',
        ]);

        $this->assertTrue($sanitized['button_color_enabled']);
        $this->assertSame('#FF8800', $sanitized['button_color']);
    }

    public function testSanitizeSettingsRejectsAMalformedButtonColor(): void
    {
        ctp_test_set_option('ctp_settings', ['button_color' => '#123456']);

        $sanitized = SettingsPage::sanitizeSettings(['button_color' => 'rgb(1,2,3)']);

        $this->assertSame('#123456', $sanitized['button_color']);
    }

    public function testSanitizeSettingsDefaultsMediaAspectRatioToWide(): void
    {
        $sanitized = SettingsPage::sanitizeSettings([]);

        $this->assertSame('wide', $sanitized['media_aspect_ratio']);
    }

    public function testSanitizeSettingsAcceptsValidMediaAspectRatio(): void
    {
        $sanitized = SettingsPage::sanitizeSettings(['media_aspect_ratio' => 'square']);

        $this->assertSame('square', $sanitized['media_aspect_ratio']);
    }

    public function testSanitizeSettingsFallsBackToExistingMediaAspectRatioWhenInvalid(): void
    {
        ctp_test_set_option('ctp_settings', ['media_aspect_ratio' => 'square']);

        $sanitized = SettingsPage::sanitizeSettings(['media_aspect_ratio' => 'panoramic']);

        $this->assertSame('square', $sanitized['media_aspect_ratio']);
    }

    public function testSanitizeSettingsAcceptsAccentColorEnabled(): void
    {
        $sanitized = SettingsPage::sanitizeSettings(['accent_color_enabled' => '1']);

        $this->assertTrue($sanitized['accent_color_enabled']);
    }

    /**
     * Same hidden-input trick as keep_data_on_uninstall — the checkbox posts
     * "0" via a preceding hidden field when unchecked, so this must actually
     * turn the setting off rather than being mistaken for "tab not submitted".
     */
    public function testSanitizeSettingsDisablesAccentColorWhenUnchecked(): void
    {
        ctp_test_set_option('ctp_settings', ['accent_color_enabled' => true]);

        $sanitized = SettingsPage::sanitizeSettings(['accent_color_enabled' => '0']);

        $this->assertFalse($sanitized['accent_color_enabled']);
    }

    public function testSanitizeSettingsAcceptsValidAccentColor(): void
    {
        $sanitized = SettingsPage::sanitizeSettings(['accent_color' => '#ff8800']);

        $this->assertSame('#ff8800', $sanitized['accent_color']);
    }

    public function testSanitizeSettingsFallsBackToExistingAccentColorWhenInvalid(): void
    {
        ctp_test_set_option('ctp_settings', ['accent_color' => '#ff8800']);

        $sanitized = SettingsPage::sanitizeSettings(['accent_color' => 'not-a-color']);

        $this->assertSame('#ff8800', $sanitized['accent_color']);
    }

    /**
     * WordPress ruft den Sanitizer beim allerersten Schreiben einer Option
     * zweimal auf: update_option() sanitisiert, stellt fest, dass es die
     * Option noch nicht gibt, und reicht an add_option() weiter - das
     * sanitisiert erneut (wp-includes/option.php). Der zweite Durchlauf
     * bekommt damit die Ausgabe des ersten zu sehen, hier also einen bereits
     * verschluesselten API-Key.
     *
     * Ohne die Praefix-Abfrage in apiKeyToStore() lag der Token danach doppelt
     * verschluesselt in der Datenbank und jede Anfrage an ChurchTools
     * scheiterte mit „401: No valid token“ - einmal pro Installation, bei der
     * ersten Einrichtung, waehrend „Verbindung testen“ gruen blieb, weil der
     * Test den getippten Wert nimmt und nicht den gespeicherten.
     */
    public function testFirstSaveDoesNotEncryptTheApiKeyTwice(): void
    {
        $first = SettingsPage::sanitizeSettings(['api_key' => 'ein-frisch-eingetragener-token']);
        $second = SettingsPage::sanitizeSettings($first);

        $this->assertTrue(Crypto::isCiphertext($second['api_key']));
        $this->assertSame('ein-frisch-eingetragener-token', Crypto::decrypt($second['api_key']));
    }

    /**
     * Derselbe doppelte Aufruf traf auch die beiden Reihenfolge-Felder: Sie
     * kommen als kommagetrennter String herein und gehen als Liste heraus,
     * die der zweite Durchlauf per (string) zu "Array" machte - eine
     * PHP-Warnung, und die gerade eingestellte Anordnung schnappte auf die
     * Standardanordnung zurueck (siehe orderInput()).
     */
    public function testFirstSaveKeepsTheElementOrder(): void
    {
        $order = 'date,time,location,media,title,calendar,subtitle,excerpt';

        $first = SettingsPage::sanitizeSettings(['element_order' => $order]);
        $second = SettingsPage::sanitizeSettings($first);

        $this->assertSame(explode(',', $order), $second['element_order']);
        $this->assertNotSame(CardDesign::DEFAULT_ORDER, $second['element_order']);
    }

    /**
     * Die Gegenprobe: Das Feld wird nie mit dem gespeicherten Token
     * vorbefuellt (siehe renderApiKeyField()), ein leeres Feld heisst also
     * „unveraendert lassen“ und darf ihn nicht loeschen.
     */
    public function testEmptyApiKeyFieldKeepsTheStoredKey(): void
    {
        $stored = Crypto::encrypt('bereits-gespeicherter-token');
        ctp_test_set_option('ctp_settings', ['api_key' => $stored]);

        $sanitized = SettingsPage::sanitizeSettings(['instance' => 'musterkirche']);

        $this->assertSame($stored, $sanitized['api_key']);
    }

    public function testSinglyEncryptedKeyIsReadUnchanged(): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => Crypto::encrypt('ganz-normaler-token')]);

        $this->assertSame('ganz-normaler-token', ApiKey::current());
        $this->assertFalse(ApiKey::decryptionFailed());
    }

    /**
     * Ein Wert, der sich mit dem aktuellen AUTH_KEY nicht mehr entschluesseln
     * laesst, muss weiterhin als solcher gemeldet werden - das darf kein
     * anderer Fall verschlucken.
     */
    public function testUndecryptableKeyIsStillReportedAsBroken(): void
    {
        ctp_test_set_option('ctp_settings', ['api_key' => base64_encode(random_bytes(48))]);

        $this->assertSame('', ApiKey::current());
        $this->assertTrue(ApiKey::decryptionFailed());
    }

    /**
     * `type` (`church`/`group`/`personal`) ist ChurchTools' aktuelle Angabe
     * zum Kalender und muss den Weg in die Einstellungen finden - ohne sie
     * kann der Hinweis im Tab „Kalender" nicht entstehen. `isPublic`/
     * `isPrivate` sind an der Instanz, gegen die dies verifiziert wurde, als
     * `@deprecated`-Alias von `type` ausgewiesen.
     */
    public function testMergeCalendarsTreatsTypeChurchAsPublic(): void
    {
        $method = new ReflectionMethod(CalendarList::class, 'merge');

        $merged = $method->invoke(null, [], [
            ['id' => 7, 'name' => 'Gottesdienste', 'type' => 'church'],
        ]);

        $this->assertTrue($merged[7]['is_public']);
    }

    /**
     * Ein Gruppen- oder persoenlicher Kalender ist in ChurchTools kein
     * Gemeindekalender - beide Typen zaehlen deshalb als nicht oeffentlich.
     */
    public function testMergeCalendarsTreatsTypeGroupAndPersonalAsNotPublic(): void
    {
        $method = new ReflectionMethod(CalendarList::class, 'merge');

        $merged = $method->invoke(null, [], [
            ['id' => 7, 'name' => 'Gruppe', 'type' => 'group'],
            ['id' => 8, 'name' => 'Persoenlich', 'type' => 'personal'],
        ]);

        $this->assertFalse($merged[7]['is_public']);
        $this->assertFalse($merged[8]['is_public']);
    }

    /**
     * `isPublic` bleibt Rueckfall fuer eine Instanz, die `type` noch nicht
     * liefert (aeltere ChurchTools-Version).
     */
    public function testMergeCalendarsFallsBackToIsPublicWhenTypeIsMissing(): void
    {
        $method = new ReflectionMethod(CalendarList::class, 'merge');

        $merged = $method->invoke(null, [], [
            ['id' => 7, 'name' => 'Intern', 'isPublic' => false],
            ['id' => 8, 'name' => 'Gottesdienste', 'isPublic' => true],
        ]);

        $this->assertFalse($merged[7]['is_public']);
        $this->assertTrue($merged[8]['is_public']);
    }

    /**
     * `type` ist der Nachfolger und muss ein widersprechendes `isPublic`
     * ueberstimmen - sonst waere `type` nur ein zweiter Blick auf dieselbe
     * Antwort statt ihr eigentlicher Ersatz.
     */
    public function testMergeCalendarsPrefersTypeOverIsPublicWhenBothArePresent(): void
    {
        $method = new ReflectionMethod(CalendarList::class, 'merge');

        $merged = $method->invoke(null, [], [
            ['id' => 7, 'name' => 'Gruppe', 'type' => 'group', 'isPublic' => true],
        ]);

        $this->assertFalse($merged[7]['is_public']);
    }

    /**
     * `null` ist keine Aussage. Die Fassung vor dem Umbau las
     * `isPublic ?? true` und liess ein `null` durch; ein `type: null` darf
     * ausserdem kein gueltiges `isPublic` ueberdecken. Die erste Fassung
     * von calendarIsPublic() hat beides falsch gemacht (array_key_exists).
     */
    public function testNullValuesAreNoStatementAboutPublicity(): void
    {
        $method = new ReflectionMethod(CalendarList::class, 'merge');

        $merged = $method->invoke(null, [], [
            ['id' => 7, 'name' => 'Null', 'isPublic' => null],
            ['id' => 8, 'name' => 'Typ null', 'type' => null, 'isPublic' => false],
        ]);

        $this->assertTrue($merged[7]['is_public']);
        $this->assertFalse($merged[8]['is_public']);
    }

    /**
     * Ein Typ, den diese Fassung nicht kennt, ist keine Aussage: kein
     * Hinweis, solange nicht `isPublic` ausdruecklich `false` sagt.
     */
    public function testAnUnknownTypeFallsBackInsteadOfWarning(): void
    {
        $method = new ReflectionMethod(CalendarList::class, 'merge');

        $merged = $method->invoke(null, [], [
            ['id' => 7, 'name' => 'Neu', 'type' => 'resource'],
            ['id' => 8, 'name' => 'Neu, aber intern', 'type' => 'resource', 'isPublic' => false],
        ]);

        $this->assertTrue($merged[7]['is_public']);
        $this->assertFalse($merged[8]['is_public']);
    }

    /**
     * Fehlen beide Felder ganz (aeltere Instanz, geaenderte Antwortform),
     * gilt der Kalender als oeffentlich. Andersherum stuende nach dem
     * naechsten „Kalender laden" auf jedem einzelnen Kalender eine Warnung -
     * und eine Warnung, die immer erscheint, liest bald niemand mehr.
     */
    public function testACalendarWithoutThePublicFlagCountsAsPublic(): void
    {
        $method = new ReflectionMethod(CalendarList::class, 'merge');

        $merged = $method->invoke(null, [], [['id' => 9, 'name' => 'Alt']]);

        $this->assertTrue($merged[9]['is_public']);
    }

    /**
     * Das Speichern des Formulars darf die Angabe nicht verlieren: Es gibt
     * kein Feld dafuer, sie kommt also nur aus $existing.
     */
    public function testSanitizeCalendarsKeepsThePublicFlagAcrossASave(): void
    {
        $method = new ReflectionMethod(SettingsPage::class, 'sanitizeCalendars');

        $existing = [
            7 => ['name' => 'Intern', 'enabled' => true, 'color' => '#123456', 'default_color' => '#123456', 'is_public' => false],
        ];

        $saved = $method->invoke(null, [7 => ['enabled' => '1', 'color' => '#654321']], $existing);

        $this->assertFalse($saved[7]['is_public']);
    }

    /**
     * Gemeldet wird nur, was auch tatsaechlich veroeffentlicht wird: ein
     * angehakter Kalender. Ein nicht angehakter, nicht oeffentlicher Kalender
     * ist kein Widerspruch, sondern der Normalfall.
     */
    public function testOnlyEnabledNonPublicCalendarsAreReported(): void
    {
        ctp_test_set_option('ctp_settings', ['calendars' => [
            7 => ['name' => 'Intern aktiv', 'enabled' => true, 'is_public' => false],
            8 => ['name' => 'Intern inaktiv', 'enabled' => false, 'is_public' => false],
            9 => ['name' => 'Oeffentlich aktiv', 'enabled' => true, 'is_public' => true],
            10 => ['name' => 'Ohne Angabe', 'enabled' => true],
        ]]);

        $this->assertSame([7 => 'Intern aktiv'], CalendarList::nonPublicEnabled());
    }

    /**
     * Der Gebaeudename kommt aus zwei Feldern, die dieselbe Person in
     * dieselbe Instanz getippt hat - an der echten Instanz „GEMEINDEHAUS" an der
     * Gemeindeanschrift gegen „Gemeindehaus" an den Raeumen. Streng verglichen
     * traefe kein einziger Raum, und die Anschrift laege nie an einem Termin.
     */
    public function testRoomsAreMatchedToTheBuildingIgnoringCaseAndSpaces(): void
    {
        ctp_test_set_option('ctp_settings', ['resources' => [
            7 => ['name' => 'Saal', 'location' => 'Gemeindehaus'],
            8 => ['name' => 'Foyer', 'location' => 'GEMEINDE HAUS'],
            9 => ['name' => 'Anbau', 'location' => ' gemeindehaus '],
        ]]);

        $this->assertSame([7, 8, 9], ResourceList::idsInBuilding('GEMEINDEHAUS'));
    }

    /**
     * Normalisiert wird Schreibweise und Leerraum - und kein Schritt weiter:
     * Aus „Haus 2" darf nie „Haus" werden, sonst bekaeme ein Raum im
     * Nebengebaeude die Anschrift des Haupthauses.
     */
    public function testADifferentBuildingIsNotMatched(): void
    {
        ctp_test_set_option('ctp_settings', ['resources' => [
            7 => ['name' => 'Saal', 'location' => 'Haus 2'],
            8 => ['name' => 'Kapelle', 'location' => ''],
        ]]);

        $this->assertSame([], ResourceList::idsInBuilding('Haus'));
    }

    /**
     * Ohne Gebaeudenamen ist nichts zuzuordnen. Die leere Liste heisst dann
     * „keine Aussage moeglich" und nicht „alle Raeume" - die Anschrift an
     * einen Raum zu haengen, von dem niemand weiss, wo er liegt, waere
     * geraten.
     */
    public function testWithoutABuildingNameNoRoomIsMatched(): void
    {
        ctp_test_set_option('ctp_settings', ['resources' => [
            7 => ['name' => 'Saal', 'location' => 'Gemeindehaus'],
        ]]);

        $this->assertSame([], ResourceList::idsInBuilding(''));
        $this->assertSame([], ResourceList::idsInBuilding('   '));
    }

    /**
     * Die Anschrift kommt aus `/api/info` und landet als eigene Option -
     * keine Einstellung, sondern eine Kopie.
     */
    public function testTheChurchAddressIsStoredFromTheApi(): void
    {
        ctp_test_reset_http();
        ctp_test_queue_raw_http('{"version":"3.136.2","address":{"name":"GEMEINDEHAUS","street":"Hauptstraße 1","zip":"75015","city":"Bretten","district":"Ruit","country":"DE","latitude":"49.0368","longitude":"8.7057"}}');

        ChurchAddress::refresh(new Client('https://example.church.tools', 'token'));

        $address = ChurchAddress::get();

        $this->assertSame('GEMEINDEHAUS', $address['name']);
        $this->assertSame('Hauptstraße 1', $address['street']);
        $this->assertSame('Ruit', $address['district']);
        $this->assertSame('49.0368', $address['latitude']);
    }

    /**
     * Dieselbe Regel wie bei Kalendern und Raeumen seit 1.20.1: Eine leere
     * Antwort loescht keinen Bestand. Hier waere der Verlust still - die
     * Anschrift steht nur in strukturierten Daten, niemandem faellt ihr
     * Fehlen auf.
     */
    public function testAnEmptyAnswerKeepsTheStoredChurchAddress(): void
    {
        ctp_test_set_option('ctp_church_address', ['name' => 'GEMEINDEHAUS', 'street' => 'Hauptstraße 1']);
        ctp_test_reset_http();
        ctp_test_queue_raw_http('{"version":"3.136.2","address":null}');

        ChurchAddress::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSame('GEMEINDEHAUS', ChurchAddress::get()['name']);
    }

    /**
     * Eine Anschrift ohne Namen und ohne Strasse traegt fuer diesen Zweck
     * nichts: Ohne Namen ist kein Raum zuzuordnen, ohne Strasse keine
     * Anschrift auszuweisen.
     */
    public function testAnAddressWithoutNameAndStreetIsNotStored(): void
    {
        ctp_test_set_option('ctp_church_address', ['name' => 'GEMEINDEHAUS', 'street' => 'Hauptstraße 1']);
        ctp_test_reset_http();
        ctp_test_queue_raw_http('{"version":"3.136.2","address":{"city":"Bretten"}}');

        ChurchAddress::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSame('GEMEINDEHAUS', ChurchAddress::get()['name']);
    }

    /**
     * Gegenstaende sind nie eine Ortsangabe. Erkannt wird das am Typ und nicht
     * am Namen - die Liste soll kurz sein, ohne dass jemand Technik erst
     * wegsehen muss.
     */
    public function testMergeResourcesKeepsOnlyRooms(): void
    {
        $method = new ReflectionMethod(ResourceList::class, 'merge');

        $merged = $method->invoke(null, [], [
            ['id' => 23, 'name' => 'Grosser Saal', 'resourceTypeId' => 2, 'sortKey' => 5],
            ['id' => 51, 'name' => 'Beamer', 'resourceTypeId' => 1, 'sortKey' => 5],
        ], [2]);

        $this->assertSame([23], array_keys($merged));
        $this->assertSame('Grosser Saal', $merged[23]['name']);
        $this->assertSame(5, $merged[23]['sort_key']);
    }

    /**
     * Eine leere Typenliste darf nicht jeden Raum aussortieren. Sie war der
     * zweite Weg in den Verlust der Raumauswahl: Fand refreshResources() keinen
     * Raumtyp, sollte „alle Typen" gelten - die Ersatzliste entstand aber aus
     * derselben leeren Antwort und erlaubte deshalb nichts.
     */
    public function testAnEmptyTypeListKeepsEveryRoomInsteadOfNone(): void
    {
        $method = new ReflectionMethod(ResourceList::class, 'merge');

        $merged = $method->invoke(null, [
            23 => ['name' => 'Grosser Saal', 'enabled' => true, 'sort_key' => 5],
        ], [
            ['id' => 23, 'name' => 'Grosser Saal', 'resourceTypeId' => 2, 'sortKey' => 5],
        ], []);

        $this->assertSame([23], array_keys($merged));
        $this->assertTrue($merged[23]['enabled']);
    }

    /**
     * Der Kern des Befunds vom 2026-09-08 („Bei dem Update ging wohl die
     * Raumauswahl verloren"): Eine einzige leere Antwort loeschte die ganze
     * Auswahl, und die naechste vollstaendige brachte die Raeume unangehakt
     * zurueck. Der Haken steht nirgends sonst - er ist nicht
     * wiederherstellbar, sondern nur von Hand neu zu setzen.
     */
    public function testAnEmptyAnswerLeavesTheTickedRoomsAlone(): void
    {
        ctp_test_reset_http();
        ctp_test_set_option('ctp_settings', ['resources' => [
            23 => ['name' => 'Grosser Saal', 'enabled' => true, 'sort_key' => 5],
        ]]);

        ctp_test_queue_http([]);
        $result = ResourceList::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSame('empty', $result['status']);
        $this->assertFalse($result['changed']);
        $this->assertSame(
            [23 => ['name' => 'Grosser Saal', 'enabled' => true, 'sort_key' => 5]],
            Settings::get()['resources']
        );
    }

    /**
     * Und der Zeitstempel bleibt dabei stehen. Er ist die einzige Anzeige, an
     * der jemand die veraltete Liste erkennen kann (siehe den Tab „Raeume");
     * ruecke er trotz nicht uebernommener Antwort vor, meldete er das Gegenteil
     * dessen, was geschehen ist.
     */
    public function testAnEmptyAnswerDoesNotRefreshTheFetchedTimestamp(): void
    {
        ctp_test_reset_http();
        ctp_test_set_option('ctp_settings', ['resources' => [
            23 => ['name' => 'Grosser Saal', 'enabled' => true, 'sort_key' => 5],
        ]]);
        ctp_test_set_option('ctp_resources_fetched', '2026-09-01 08:00:00');

        ctp_test_queue_http([]);
        ResourceList::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSame('2026-09-01 08:00:00', get_option('ctp_resources_fetched'));
    }

    /**
     * Der Schutz gilt nur dem Alles-oder-nichts-Fall. Ist noch gar keine Liste
     * gespeichert, ist die leere Antwort der Normalzustand jeder Installation,
     * deren API-Key keine Freigabe fuer Ressourcen hat - daraus einen Fehler zu
     * machen, waere Laerm ueber eine Abwesenheit.
     */
    public function testAnEmptyAnswerIsNormalWhenNothingIsStoredYet(): void
    {
        ctp_test_reset_http();
        ctp_test_queue_http([]);

        $result = ResourceList::refresh(new Client('https://example.church.tools', 'token'));

        $this->assertSame('updated', $result['status']);
        $this->assertSame(0, $result['count']);
    }

    /**
     * Und die vollstaendige Antwort kommt weiterhin an: Ein neuer Raum taucht
     * unangehakt auf, ein in ChurchTools geloeschter faellt samt Haken heraus.
     * Ohne diesen Test hiesse „schuetzt die Auswahl" auch „schreibt nie wieder".
     */
    public function testAFullAnswerStillReplacesTheList(): void
    {
        ctp_test_reset_http();
        ctp_test_set_option('ctp_settings', ['resources' => [
            23 => ['name' => 'Grosser Saal', 'enabled' => true, 'sort_key' => 5],
            99 => ['name' => 'Alter Raum', 'enabled' => true, 'sort_key' => 9],
        ]]);

        ctp_test_queue_http([
            'resourceTypes' => [['id' => 2, 'name' => 'resource.type.room']],
            'resources' => [
                ['id' => 23, 'name' => 'Grosser Saal', 'resourceTypeId' => 2, 'sortKey' => 5],
                ['id' => 24, 'name' => 'Neuer Raum', 'resourceTypeId' => 2, 'sortKey' => 6],
                ['id' => 51, 'name' => 'Beamer', 'resourceTypeId' => 1, 'sortKey' => 1],
            ],
        ]);

        $result = ResourceList::refresh(new Client('https://example.church.tools', 'token'));
        $gespeichert = Settings::get()['resources'];

        $this->assertSame('updated', $result['status']);
        $this->assertTrue($result['changed']);
        $this->assertSame([23, 24], array_keys($gespeichert));
        $this->assertTrue($gespeichert[23]['enabled']);
        $this->assertFalse($gespeichert[24]['enabled']);
    }

    /**
     * Der Haken gehoert dem Betreiber, Name und Sortierschluessel gehoeren
     * ChurchTools: Ein dort umbenannter Raum heisst nach dem Abgleich auch hier
     * neu, ohne seinen Haken zu verlieren.
     */
    public function testMergeResourcesKeepsTheTickAndTakesTheNewName(): void
    {
        $method = new ReflectionMethod(ResourceList::class, 'merge');

        $merged = $method->invoke(null, [
            23 => ['name' => 'Alter Name', 'enabled' => true, 'sort_key' => 99],
        ], [
            ['id' => 23, 'name' => 'Neuer Name', 'resourceTypeId' => 2, 'sortKey' => 5],
        ], [2]);

        $this->assertTrue($merged[23]['enabled']);
        $this->assertSame('Neuer Name', $merged[23]['name']);
        $this->assertSame(5, $merged[23]['sort_key']);
    }

    /**
     * Wie bei den Kalendern: Nur bekannte IDs kommen durch, und Name wie
     * Sortierschluessel stammen aus $existing statt aus dem Formular - sie sind
     * keine Eingabefelder.
     */
    public function testSanitizeResourcesOnlyAcceptsKnownIdsAndKeepsTheirNames(): void
    {
        $method = new ReflectionMethod(SettingsPage::class, 'sanitizeResources');

        $sanitized = $method->invoke(null, [
            23 => ['enabled' => '1', 'name' => 'Untergeschobener Name'],
            99 => ['enabled' => '1'],
        ], [
            23 => ['name' => 'Grosser Saal', 'enabled' => false, 'sort_key' => 5],
        ]);

        $this->assertSame([23], array_keys($sanitized));
        $this->assertTrue($sanitized[23]['enabled']);
        $this->assertSame('Grosser Saal', $sanitized[23]['name']);
        $this->assertSame(5, $sanitized[23]['sort_key']);
    }

    /**
     * Ein abgehakter Raum verschwindet aus der Auswahl - ohne diese Zeile
     * fragte der Sync weiterhin dessen Buchungen ab.
     */
    public function testOnlyTickedResourcesCount(): void
    {
        ctp_test_set_option('ctp_settings', ['resources' => [
            23 => ['name' => 'Grosser Saal', 'enabled' => true, 'sort_key' => 5],
            24 => ['name' => 'Foyer', 'enabled' => false, 'sort_key' => 10],
        ]]);

        $this->assertSame([23], ResourceList::enabledIds());
    }

    /**
     * Der Normalzustand jeder Installation, die diese Funktion nicht benutzt.
     * Er entscheidet mehr als eine leere Liste: SyncEngine::lookUpRooms() fragt
     * dann gar nicht erst nach Buchungen.
     */
    public function testWithoutAnyResourcesTheSelectionIsEmpty(): void
    {
        ctp_test_set_option('ctp_settings', []);

        $this->assertSame([], ResourceList::enabledIds());
    }

    /**
     * Ein leeres Kaestchen sendet nichts. Der Reiter stellt deshalb jedem ein
     * verstecktes `enabled=0` voran - ohne das waere das Abwaehlen des letzten
     * Raums nicht speicherbar, weil `resources` dann ganz fehlte und
     * sanitizeSettings() die alten Haken unveraendert weitertruege.
     */
    public function testUntickingEveryRoomIsSaved(): void
    {
        $method = new ReflectionMethod(SettingsPage::class, 'sanitizeResources');

        $sanitized = $method->invoke(null, [
            23 => ['enabled' => '0'],
            24 => ['enabled' => '0'],
        ], [
            23 => ['name' => 'Grosser Saal', 'enabled' => true, 'sort_key' => 5],
            24 => ['name' => 'Foyer', 'enabled' => true, 'sort_key' => 10],
        ]);

        $this->assertFalse($sanitized[23]['enabled']);
        $this->assertFalse($sanitized[24]['enabled']);
    }

    /**
     * Die Auswahlreihenfolge ist im Modus „alle Raeume nennen" zugleich die
     * Anzeigereihenfolge, deshalb kommt sie in ChurchTools' eigener Ordnung.
     */
    public function testEnabledResourcesComeInChurchToolsOwnOrder(): void
    {
        ctp_test_set_option('ctp_settings', ['resources' => [
            25 => ['name' => 'Kleiner Raum', 'enabled' => true, 'sort_key' => 29],
            23 => ['name' => 'Grosser Saal', 'enabled' => true, 'sort_key' => 5],
            24 => ['name' => 'Foyer', 'enabled' => true, 'sort_key' => 10],
        ]]);

        $this->assertSame([23, 24, 25], ResourceList::enabledIds());
    }

    /** Seit 2.0.0 zaehlt das Kaestchen `rooms_exclusive` aus 1.12.0 nicht mehr. */
    public function testTheOldExclusiveCheckboxNoLongerDecides(): void
    {
        ctp_test_set_option('ctp_settings', ['rooms_exclusive' => true]);
        $this->assertSame(RoomLookup::MODE_SINGLE, ResourceList::mode());
    }

    public function testAStoredModeWinsAndNonsenseFallsBackToTheDefault(): void
    {
        ctp_test_set_option('ctp_settings', ['rooms_mode' => RoomLookup::MODE_ALL]);
        $this->assertSame(RoomLookup::MODE_ALL, ResourceList::mode());

        ctp_test_set_option('ctp_settings', ['rooms_mode' => 'ausgedacht']);
        $this->assertSame(RoomLookup::MODE_SINGLE, ResourceList::mode());
    }

    /**
     * Das Menue-Symbol ist eine data-URI, die WordPress einfaerben kann:
     * svg-painter.js ersetzt die `fill`-Attribute, eine Form ohne eigenes
     * `fill` bliebe schwarz auf dunklem Menue.
     */
    public function testTheMenuIconIsAPaintableSvgDataUri(): void
    {
        $icon = SettingsPage::menuIcon();

        $this->assertStringStartsWith('data:image/svg+xml;base64,', $icon);

        $svg = base64_decode(substr($icon, strlen('data:image/svg+xml;base64,')), true);
        $this->assertIsString($svg);
        $this->assertNotFalse(simplexml_load_string($svg), 'Das Symbol ist kein gueltiges XML.');

        preg_match_all('/<(rect|circle|path)\b[^>]*>/', $svg, $shapes);
        $this->assertNotEmpty($shapes[0]);
        foreach ($shapes[0] as $shape) {
            $this->assertStringContainsString('fill="', $shape);
        }
    }
}
