<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\GroupListRenderer;
use ChurchToolsPlugin\Frontend\PostDetailPage;
use ChurchToolsPlugin\Groups\GroupSettings;
use ChurchToolsPlugin\Groups\GroupSync;
use ChurchToolsPlugin\Posts\PostSettings;
use ChurchToolsPlugin\Posts\PostSync;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GroupListRendererTest extends TestCase
{
    protected function setUp(): void
    {
        ctp_test_reset_options();
        \ChurchToolsPlugin\Frontend\GroupDetailPage::reset();
        $GLOBALS['ctp_test_posts'] = [];
        ctp_test_reset_attachments();
        ctp_test_set_current_time('2026-10-07 12:00:00');
        ctp_test_set_option('date_format', 'd.m.Y');
    }

    public function testPlacesLabel(): void
    {
        $this->assertSame('', GroupListRenderer::placesLabel(['max_members' => null, 'free_places' => null]));
        $this->assertSame('Noch 3 Plätze frei', GroupListRenderer::placesLabel(['max_members' => 12, 'free_places' => 3]));
        $this->assertSame('Noch 10 Plätze frei', GroupListRenderer::placesLabel(['max_members' => 60, 'free_places' => 10]));
        $this->assertSame('10+ Plätze frei', GroupListRenderer::placesLabel(['max_members' => 60, 'free_places' => 11]));
        $this->assertSame('10+ Plätze frei', GroupListRenderer::placesLabel(['max_members' => 60, 'free_places' => 52]));
        $this->assertSame('Noch 1 Platz frei', GroupListRenderer::placesLabel(['max_members' => 12, 'free_places' => 1]));
        $this->assertSame('Ausgebucht', GroupListRenderer::placesLabel(['max_members' => 12, 'free_places' => 0]));
        $this->assertSame(
            'Ausgebucht – Warteliste',
            GroupListRenderer::placesLabel(['max_members' => 12, 'free_places' => 0, 'waitinglist' => true])
        );
    }

    public function testScheduleJoinsWhatIsThere(): void
    {
        $this->assertSame('Donnerstag, 19:30 Uhr', GroupListRenderer::schedule(['weekday' => 'Donnerstag', 'meeting_time' => '19:30 Uhr']));
        $this->assertSame('Samstag', GroupListRenderer::schedule(['weekday' => 'Samstag', 'meeting_time' => '']));
        $this->assertSame('', GroupListRenderer::schedule(['weekday' => '', 'meeting_time' => '']));
    }

    /**
     * Das Bild erscheint nur, wenn die Homepage eins liefert *und* es importiert
     * ist. Ohne Import kein Rueckfall auf die ChurchTools-Adresse.
     */
    public function testImageNeedsBothTheHomepagesUrlAndAnImport(): void
    {
        ctp_test_set_attachment_url(301, 'https://example.org/wp-content/uploads/g44.webp');

        $groups = GroupListRenderer::prepareGroups([
            $this->group(44, 'https://ct/44'),
            $this->group(45, 'https://ct/45'),
            $this->group(269, ''),
        ], [44 => 301, 269 => 301]);

        $this->assertSame('https://example.org/wp-content/uploads/g44.webp', $groups[0]['image_src']);
        $this->assertSame('', $groups[1]['image_src'], 'Nicht importiert: kein Bild, auch nicht das Original.');
        $this->assertSame('', $groups[2]['image_src'], 'Die Homepage zeigt keine Bilder, der Import einer anderen zaehlt hier nicht.');
    }

    /** Hat eine Gruppe ein Bild, bekommen alle die Bildflaeche - die Reihen fluchten. */
    public function testMediaAreaIsSharedByTheWholeListOrByNone(): void
    {
        ctp_test_set_attachment_url(301, 'https://example.org/g44.webp');

        $mixed = GroupListRenderer::prepareGroups([$this->group(44, 'https://ct/44'), $this->group(514, '')], [44 => 301]);
        $none = GroupListRenderer::prepareGroups([$this->group(514, ''), $this->group(253, '')], []);
        $hidden = GroupListRenderer::prepareGroups([$this->group(44, 'https://ct/44')], [44 => 301], ['media']);

        $this->assertSame([true, true], array_column($mixed, 'show_media'));
        $this->assertSame([false, false], array_column($none, 'show_media'));
        $this->assertSame([false], array_column($hidden, 'show_media'));
        $this->assertSame('', $hidden[0]['image_src']);
    }

    public function testHiddenElementsOfTheDesignTabApply(): void
    {
        $group = GroupListRenderer::prepareGroups([$this->group(44, '')], [], ['time', 'excerpt', 'calendar'])[0];

        $this->assertSame('', $group['schedule']);
        $this->assertSame('', $group['excerpt']);
        $this->assertSame('', $group['target_group_label']);
    }

    /**
     * Die Zielgruppe steht als Angabezeile unter der Treffzeit - auch
     * „Jeder". Gruppen ohne Zielgruppe in ChurchTools und
     * Gruppen aus einem aelteren Abgleich bekommen keine Zeile.
     */
    public function testTheTargetGroupIsShownWhereChurchToolsHasOne(): void
    {
        $older = $this->group(514, '');
        unset($older['target_group']);

        $prepared = GroupListRenderer::prepareGroups([$this->group(44, ''), $older], []);

        $this->assertSame(['Jeder', ''], array_column($prepared, 'target_group_label'));
    }

    public function testRenderLinksEachCardToThePublicGroupAndEscapes(): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [
            9 => ['name' => 'Kleingruppen', 'hash' => 'AbC123', 'enabled' => true],
        ]]);
        ctp_test_set_option(GroupSync::DATA_OPTION, [9 => ['fetched' => '', 'empty_runs' => 0, 'groups' => [
            array_merge($this->group(269, ''), [
                'name' => 'Wine <b>&</b> Dine',
                'max_members' => 12,
                'free_places' => 3,
            ]),
        ]]]);

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen', 'columns' => 9]);

        $this->assertStringContainsString('href="https://musterkirche.church.tools/publicgroup/269"', $html);
        $this->assertStringContainsString('Wine &lt;b&gt;&amp;&lt;/b&gt; Dine', $html);
        $this->assertStringContainsString('Noch 3 Plätze frei', $html);
        $this->assertStringContainsString('Donnerstag, 19:30 Uhr', $html);
        $this->assertMatchesRegularExpression('#meta-item--time">.*?Donnerstag, 19:30 Uhr\s*</span>\s*<span class="ctp-events__meta-item ctp-events__meta-item--target-group">\s*<svg [^>]*>.*?</svg>\s*Jeder\s*</span>#s', $html);
        $this->assertStringNotContainsString('ctp-events__eyebrow', $html);
        $this->assertStringContainsString('--ctp-columns:6;', $html, 'Spalten wie bei den Terminen auf 2 bis 6 begrenzt.');
        $this->assertStringNotContainsString('ctp-events__media', $html);
    }

    /**
     * Nutzerwunsch 2026-09-15: laengerer Auszug in der Rasterkachel, mit den
     * Absaetzen und Zeilen aus ChurchTools statt einer zusammengezogenen Zeile.
     */
    public function testTheGridExcerptKeepsParagraphsAndLineBreaks(): void
    {
        $words = implode(' ', array_fill(0, 60, 'Wort'));
        $this->homepageWith([array_merge($this->group(269, ''), ['note' => "Wir lesen gemeinsam.\n\nKontakt:\nPfarrbüro\n\n" . $words])]);

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']);

        $this->assertStringContainsString('<div class="ctp-events__excerpt ctp-groups__excerpt">', $html);
        $this->assertStringContainsString('<p>Wir lesen gemeinsam.</p>', $html);
        $this->assertStringContainsString("<p>Kontakt:<br />\nPfarrbüro</p>", $html);
        $this->assertStringNotContainsString('<p class="ctp-events__excerpt">', $html);

        preg_match('#<div class="ctp-events__excerpt ctp-groups__excerpt">(.*?)</div>#s', $html, $excerpt);
        $this->assertSame(
            GroupListRenderer::GRID_EXCERPT_WORDS,
            str_word_count(strip_tags(str_replace('…', '', $excerpt[1])), 0, 'äöüÄÖÜß'),
            'Gekuerzt wird auf die Wortzahl des Rasters.'
        );
        $this->assertStringContainsString('Wort…</p>', $excerpt[1]);
    }

    /** Liefert eine Instanz HTML, bleibt es bei einer Zeile - kein halbes Element. */
    public function testAnHtmlNoteFallsBackToOneLine(): void
    {
        $html = GroupListRenderer::excerptHtml('<p>Erster Absatz</p><p>Zweiter <strong>Absatz</strong></p>');

        $this->assertSame('<p>Erster Absatz Zweiter Absatz</p>', trim($html));
    }

    /** Ausgeblendeter Auszug und hervorgehobene Ansicht brauchen keinen. */
    public function testNoExcerptWhereItIsHiddenOrTheFullTextIsShown(): void
    {
        $hidden = GroupListRenderer::prepareGroups([$this->group(44, '')], [], ['excerpt'])[0];
        $featured = GroupListRenderer::prepareGroups([$this->group(44, '')], [], [], true)[0];

        $this->assertSame('', $hidden['excerpt_html']);
        $this->assertSame('', $featured['excerpt_html']);
        $this->assertNotSame('', $featured['description_html']);
    }

    public function testRenderShowsTheEmptyStateForAnUnknownHomepage(): void
    {
        $html = (new GroupListRenderer())->render(['homepage' => 'Gibt es nicht']);

        $this->assertStringContainsString('ctp-events__empty', $html);
        $this->assertStringNotContainsString('role="listitem"', $html);
    }

    /**
     * Gruppen-Popup (2026-09-15, loest G4 ab): Die Kachel oeffnet den ganzen
     * Text in einem Dialog auf dieser Website. Der Auslöser ist ein Verweis
     * nach ChurchTools - ohne JavaScript fuehrt er dorthin, wie der Button, und
     * der sagt das weiterhin samt Gruppenname fuer Screenreader.
     */
    public function testTheCardOpensThePopupAndTheButtonLeadsToChurchTools(): void
    {
        $this->homepageWith([$this->group(269, ''), $this->group(514, '')]);

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']);
        $cards = (string) preg_replace('#<template class="ctp-events__detail-template">.*?</template>#s', '', $html);

        $this->assertSame(2, substr_count($cards, '<a class="ctp-events__card-trigger" data-ctp-modal="1" href="https://musterkirche.church.tools/publicgroup/'));
        $this->assertSame(2, substr_count($cards, 'ctp-events__card--clickable'));
        $this->assertSame(2, substr_count($cards, 'class="ctp-events__cta ctp-button"'));
        $this->assertSame(1, substr_count($html, '<dialog class="ctp-events__modal">'), 'Ein Dialog je Liste, wie bei den Terminen.');
        $this->assertSame(2, substr_count($html, '<template class="ctp-events__detail-template">'));

        preg_match_all('/aria-describedby="([^"]+)"/', $html, $described);
        foreach ($described[1] as $id) {
            $this->assertSame(1, substr_count($html, 'id="' . $id . '"'), 'Jeder Button verweist auf genau einen Titel - Kachel und Popup haben eigene Kennungen.');
        }
        $this->assertCount(4, array_unique($described[1]));
    }

    /** Das Popup zeigt den ganzen Text samt Treffzeit, Zielgruppe und Button. */
    public function testThePopupCarriesTheWholeGroup(): void
    {
        $words = implode(' ', array_fill(0, 60, 'Wort'));
        $this->homepageWith([array_merge($this->group(269, ''), ['note' => $words . ' Ende', 'max_members' => 12, 'free_places' => 3])]);

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']);
        preg_match('#<template class="ctp-events__detail-template">(.*?)</template>#s', $html, $popup);

        $this->assertStringContainsString('<h2 class="ctp-events__detail-title"', $popup[1]);
        $this->assertStringContainsString('Noch 3 Plätze frei', $popup[1]);
        $this->assertStringContainsString('Donnerstag, 19:30 Uhr', $popup[1]);
        $this->assertStringContainsString('meta-item--target-group', $popup[1]);
        $this->assertStringContainsString('Wort Ende', $popup[1], 'Im Popup steht der ganze Text.');
        $this->assertStringContainsString('In ChurchTools ansehen', $popup[1]);
    }

    /**
     * Kein eigener „Weiterlesen"-Verweis (Nutzerwunsch 2026-09-15): Das Popup
     * oeffnet die ganze Kachel, ein zweites Ziel darin waere doppelt.
     */
    public function testTheCardHasNoSeparateReadMoreLink(): void
    {
        $words = implode(' ', array_fill(0, 60, 'Wort'));
        $this->homepageWith([array_merge($this->group(269, ''), ['note' => $words])]);

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']);
        $cards = (string) preg_replace('#<template class="ctp-events__detail-template">.*?</template>#s', '', $html);

        $this->assertStringNotContainsString('Weiterlesen', $html);
        $this->assertSame(1, substr_count($cards, 'data-ctp-modal="1"'), 'Nur der Kachel-Auslöser oeffnet das Popup.');
        $this->assertStringContainsString('Wort…</p>', $cards, 'Der gekuerzte Text endet mit Auslassungszeichen.');
    }

    /** G1: einzelne Gruppen nach ID, in der angegebenen Reihenfolge, statt der Homepage. */
    public function testSelectedGroupsAppearInTheGivenOrderInsteadOfTheHomepage(): void
    {
        $this->homepageWith([$this->group(269, ''), $this->group(514, ''), $this->group(83, '')]);

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen', 'groups' => '514, 269']);

        $this->assertStringNotContainsString('Gruppe 83', $html);
        $this->assertLessThan(strpos($html, 'Gruppe 269'), strpos($html, 'Gruppe 514'));
    }

    /**
     * `source` entscheidet, welche Angabe gilt - im WPBakery-Element bleibt die
     * jeweils andere nach dem Umschalten gespeichert und darf nicht mitspielen.
     */
    public function testSourceDecidesWhichStoredSelectionApplies(): void
    {
        $this->homepageWith([$this->group(269, ''), $this->group(514, '')]);
        $renderer = new GroupListRenderer();

        $homepage = $renderer->render(['source' => 'homepage', 'homepage' => 'Kleingruppen', 'groups' => '514']);
        $groups = $renderer->render(['source' => 'groups', 'homepage' => 'Kleingruppen', 'groups' => '514']);

        $this->assertStringContainsString('Gruppe 269', $homepage, 'Homepage gewaehlt: alle ihre Gruppen, gespeicherte Einzelauswahl ignoriert.');
        $this->assertStringNotContainsString('Gruppe 269', $groups);
        $this->assertStringContainsString('Gruppe 514', $groups);
    }

    /** Eine Angabe ohne einzige gueltige ID ist eine misslungene Auswahl, nicht „alle der Homepage". */
    public function testAnUnusableSelectionShowsNothingRatherThanTheWholeHomepage(): void
    {
        $this->homepageWith([$this->group(269, '')]);

        $this->assertSame([], GroupListRenderer::selectGroups('Kleingruppen', 'abc'));
        $this->assertCount(1, GroupListRenderer::selectGroups('Kleingruppen', ''));
    }

    /** G2: grosse Kachel je Gruppe, eigene Vorlage, ohne Spaltenraster. */
    public function testTheFeaturedLayoutUsesItsOwnTemplate(): void
    {
        $this->homepageWith([array_merge($this->group(269, ''), ['note' => ''])]);

        $html = (new GroupListRenderer())->render(['groups' => '269', 'layout' => 'featured']);

        $this->assertStringContainsString('ctp-groups--featured', $html);
        $this->assertStringContainsString('ctp-groups__feature ', $html);
        $this->assertStringNotContainsString('--ctp-columns', $html);
        $this->assertStringContainsString('class="ctp-events__cta ctp-button"', $html);
        $this->assertMatchesRegularExpression('#meta-item--target-group">\s*<svg [^>]*>.*?</svg>\s*Jeder\s*</span>#s', $html);
    }

    /**
     * Die hervorgehobene Kachel oeffnet das Popup wie die Hero-Kachel der
     * Termine (Nutzerwunsch 2026-09-18); der Button fuehrt weiter nach ChurchTools.
     */
    public function testTheFeaturedCardOpensThePopupLikeTheEventHero(): void
    {
        $this->homepageWith([$this->group(269, ''), $this->group(514, '')]);

        $html = (new GroupListRenderer())->render(['groups' => '269,514', 'layout' => 'featured']);
        $cards = (string) preg_replace('#<template class="ctp-events__detail-template">.*?</template>#s', '', $html);

        $this->assertSame(2, substr_count($cards, '<a class="ctp-events__card-trigger" data-ctp-modal="1" href="https://musterkirche.church.tools/publicgroup/'));
        $this->assertSame(2, substr_count($cards, 'ctp-events__hero--clickable'));
        $this->assertSame(2, substr_count($cards, '<div class="ctp-events__cell" role="listitem">'), 'In der Zelle sucht frontend.js das Template.');
        $this->assertSame(2, substr_count($cards, 'class="ctp-events__cta ctp-button"'));
        $this->assertSame(1, substr_count($html, '<dialog class="ctp-events__modal">'));
        $this->assertSame(2, substr_count($html, '<template class="ctp-events__detail-template">'));

        preg_match_all('/aria-describedby="([^"]+)"/', $html, $described);
        foreach ($described[1] as $id) {
            $this->assertSame(1, substr_count($html, 'id="' . $id . '"'));
        }
    }

    /**
     * Hervorgehoben steht der Auszug der Hero-Kachel (20 Woerter, drei Zeilen
     * per CSS), nicht der ganze Text - so bestimmt das Bild die Kachelhoehe
     * wie bei den Terminen (Nutzerwunsch 2026-09-18). Der ganze Text steht im
     * Popup.
     */
    public function testTheFeaturedCardShowsTheHeroExcerptAndThePopupTheWholeText(): void
    {
        $words = implode(' ', array_map(static fn (int $i): string => 'Wort' . $i, range(1, 40)));
        $this->homepageWith([array_merge($this->group(269, ''), ['note' => $words])]);

        $html = (new GroupListRenderer())->render(['groups' => '269', 'layout' => 'featured']);
        $card = (string) preg_replace('#<template class="ctp-events__detail-template">.*?</template>#s', '', $html);
        preg_match('#<template class="ctp-events__detail-template">(.*?)</template>#s', $html, $popup);

        $this->assertStringContainsString('<p class="ctp-events__excerpt">' . GroupListRenderer::featureExcerptHtml($words) . '</p>', $card);
        $this->assertStringContainsString('<p class="ctp-events__excerpt">Wort1 Wort2 ', $card, 'Eine Zeile ohne eigenen <p>-Rahmen darin.');
        $this->assertStringContainsString('Wort20', $card);
        $this->assertStringNotContainsString('Wort21', $card);
        $this->assertStringContainsString('Wort40', $popup[1]);
    }

    public function testAnUnknownLayoutFallsBackToTheGrid(): void
    {
        $this->homepageWith([$this->group(269, '')]);

        $this->assertStringContainsString('ctp-events--grid', (new GroupListRenderer())->render(['homepage' => 'Kleingruppen', 'layout' => 'carousel']));
    }

    public function testAttachPostsAssignsByGroupLimitsToThreeAndKeepsTheOrder(): void
    {
        $groups = GroupListRenderer::attachPosts(
            [$this->group(44, ''), $this->group(45, '')],
            [
                $this->post(5, 'Fuenf', 44), $this->post(4, 'Vier', 31), $this->post(3, 'Drei', 44),
                $this->post(2, 'Zwei', 44), $this->post(1, 'Eins', 44),
            ],
            []
        );

        $this->assertSame(['Fuenf', 'Drei', 'Zwei'], array_column($groups[0]['posts'], 'title'));
        $this->assertSame([], $groups[1]['posts'], 'Gruppe ohne Beitraege.');
    }

    public function testAttachPostsAppliesHiddenImageAndDate(): void
    {
        ctp_test_set_attachment_url(301, 'https://example.org/uploads/a.webp');
        $post = array_merge($this->post(1, 'Flyer', 44), ['images' => ['https://example.test/a']]);

        $shown = GroupListRenderer::attachPosts([$this->group(44, '')], [$post], ['https://example.test/a' => 301])[0]['posts'][0];
        $hidden = GroupListRenderer::attachPosts([$this->group(44, '')], [$post], ['https://example.test/a' => 301], ['media', 'date'])[0]['posts'][0];

        $this->assertSame('https://example.org/uploads/a.webp', $shown['image_src']);
        $this->assertNotSame('', $shown['date_label']);
        $this->assertSame('', $hidden['image_src']);
        $this->assertSame('', $hidden['date_label']);
    }

    public function testThePopupListsPostsAsDetailsAndEscapesThem(): void
    {
        $this->homepageWith([$this->group(44, '')]);
        $this->storePosts([array_merge($this->post(1, 'Kuchen <b>&</b>', 44), ['content' => "Text\n<script>alert(1)</script>"])]);

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']);
        preg_match('#<template class="ctp-events__detail-template">(.*?)</template>#s', $html, $popup);

        $this->assertStringContainsString('<section class="ctp-groups__posts">', $popup[1]);
        $this->assertStringContainsString('Neuigkeiten', $popup[1]);
        $this->assertStringContainsString('<details class="ctp-groups__post">', $popup[1]);
        $this->assertStringContainsString('Kuchen &lt;b&gt;&amp;&lt;/b&gt;', $popup[1]);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringContainsString('Text', $popup[1]);
        $this->assertStringNotContainsString('</script', $html);
    }

    public function testThePopupHasNoPostsSectionWithoutPostsOrWhileSwitchedOff(): void
    {
        $this->homepageWith([$this->group(44, '')]);

        $this->assertStringNotContainsString('ctp-groups__posts', (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']));

        $this->storePosts([$this->post(1, 'Eins', 44), $this->post(2, 'Fremd', 31)]);
        $this->assertStringContainsString('ctp-groups__posts', (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']));
        $this->assertStringNotContainsString('Fremd', (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']));

        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true, 'group_popup' => false]);
        $this->assertStringNotContainsString('ctp-groups__posts', (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']));

        // Ab Werk aus: Sync an, Schalter nie gesetzt.
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true]);
        $this->assertStringNotContainsString('ctp-groups__posts', (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']));

        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => false, 'group_popup' => true]);
        $this->assertStringNotContainsString('ctp-groups__posts', (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']));
    }

    private function storePosts(array $posts): void
    {
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true, 'group_popup' => true]);
        ctp_test_set_option(PostSync::DATA_OPTION, ['fetched' => '2026-10-07 11:00:00', 'empty_runs' => 0, 'posts' => $posts]);
    }

    private function post(int $id, string $title, int $groupId): array
    {
        return [
            'id' => $id,
            'title' => $title,
            'content' => 'Wir treffen uns am Mittwoch.',
            'published' => '2026-10-01 10:00:00',
            'expires' => null,
            'group_id' => $groupId,
            'group_name' => 'Gruppe ' . $groupId,
            'images' => [],
        ];
    }

    /** Ohne Elternseite verhaelt sich „Eigene Seite" wie das Popup, und die Kachel verweist nach ChurchTools. */
    public function testPageWithoutAHostPageActsLikeThePopup(): void
    {
        $this->homepageWith([$this->group(269, '')]);

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen', 'click' => 'page']);

        $this->assertStringContainsString('data-ctp-modal="1" href="https://musterkirche.church.tools/publicgroup/269"', $html);
        $this->assertStringContainsString('<dialog', $html);
    }

    /** Ein Update aendert nichts: ohne Einstellung das Popup, der Verweis nach ChurchTools. */
    #[DataProvider('layouts')]
    public function testWithoutSettingsTheListStaysAsItWas(string $layout): void
    {
        $this->homepageWith([$this->group(269, '')]);
        $args = ['homepage' => 'Kleingruppen', 'layout' => $layout];

        $html = (new GroupListRenderer())->render($args);

        $this->assertStringContainsString('<a class="ctp-events__card-trigger" data-ctp-modal="1" href="https://musterkirche.church.tools/publicgroup/269">', $html);
        $this->assertStringContainsString('<template class="ctp-events__detail-template"><div class="ctp-events__detail ctp-groups__detail', $html);
        $this->assertSame(1, substr_count($html, '<dialog'));
    }

    /** @return array<string, array{string}> */
    public static function layouts(): array
    {
        return ['Raster' => ['grid'], 'hervorgehoben' => ['featured']];
    }

    #[DataProvider('layouts')]
    public function testTheClickBehaviourDecidesLinkPopupOrNothing(string $layout): void
    {
        $this->homepageWith([$this->group(269, '')]);
        $this->withHostPage();
        $render = static fn (string $click): string => (new GroupListRenderer())->render(['homepage' => 'Kleingruppen', 'layout' => $layout, 'click' => $click]);

        $page = $render('page');
        $this->assertStringContainsString('<a class="ctp-events__card-trigger" href="https://beispiel.test/gruppen/gruppe-269-269/', $page);
        $this->assertStringNotContainsString('<template', $page);
        $this->assertStringNotContainsString('<dialog', $page);

        $popup = $render('popup');
        $this->assertStringContainsString('data-ctp-modal="1" href="https://beispiel.test/gruppen/gruppe-269-269/', $popup);
        $this->assertStringContainsString('<dialog', $popup);
        $this->assertStringContainsString('--clickable', $popup);

        $none = $render('none');
        $this->assertStringNotContainsString('ctp-events__card-trigger', $none);
        $this->assertStringNotContainsString('--clickable', $none);
        $this->assertStringNotContainsString('<template', $none);
        $this->assertStringNotContainsString('<dialog', $none);
        $this->assertStringContainsString('class="ctp-events__cta ctp-button"', $none);
    }

    public function testAnUnknownClickValueFollowsTheSetting(): void
    {
        $this->homepageWith([$this->group(269, '')]);
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['click' => 'none'] + get_option(GroupSettings::OPTION_KEY));

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen', 'click' => 'quatsch']);

        $this->assertStringNotContainsString('ctp-events__card-trigger', $html);
    }

    public function testThePageHasAnH1AndThePopupAnH2(): void
    {
        $this->homepageWith([$this->group(269, '')]);

        $page = (new GroupListRenderer())->renderDetail($this->group(269, ''));
        $popup = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']);

        $this->assertStringContainsString('<h1 class="ctp-events__detail-title"', $page);
        $this->assertStringContainsString('ctp-events__detail-text', $page);
        $this->assertStringContainsString('ctp-events--hosted', $page);
        $this->assertStringContainsString('<h2 class="ctp-events__detail-title"', $popup);
        $this->assertStringNotContainsString('ctp-events__detail-text', $popup);
    }

    public function testThePageNamesPlacesOnlyWithShowPlaces(): void
    {
        $group = $this->group(269, '') + ['places' => [['street' => 'Beispielweg 1', 'zip' => '12345', 'city' => 'Musterstadt']]];

        $this->assertStringNotContainsString('Beispielweg', (new GroupListRenderer())->renderDetail($group));

        ctp_test_set_option(GroupSettings::OPTION_KEY, ['show_places' => true]);

        $this->assertStringContainsString('Beispielweg', (new GroupListRenderer())->renderDetail($group));
    }

    public function testNewsStandOnThePageOnlyWhileItIsNotReleased(): void
    {
        $this->homepageWith([$this->group(269, '')]);
        ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true, 'group_popup' => true]);
        ctp_test_set_option(PostSync::DATA_OPTION, ['fetched' => '', 'empty_runs' => 0, 'posts' => [$this->post(1, 'Ausflug', 269)]]);

        $this->assertStringContainsString('ctp-groups__posts', (new GroupListRenderer())->renderDetail($this->group(269, '')));

        ctp_test_set_option(GroupSettings::OPTION_KEY, ['page_index' => true] + get_option(GroupSettings::OPTION_KEY));

        $this->assertStringNotContainsString('ctp-groups__posts', (new GroupListRenderer())->renderDetail($this->group(269, '')));
    }

    public function testNewsStandOnAReleasedGroupPageOnceThePostsAreReleasedToo(): void
    {
        $this->homepageWith([$this->group(269, '')], ['page_index' => true]);
        ctp_test_set_post(60, 'page', 'publish', 'neues');
        ctp_test_set_option(PostSync::DATA_OPTION, ['fetched' => '', 'empty_runs' => 0, 'posts' => [$this->post(1, 'Ausflug', 269)]]);

        foreach ([[60, false, false], [0, true, false], [60, true, true]] as [$pageId, $released, $shown]) {
            ctp_test_set_option(PostSettings::OPTION_KEY, ['enabled' => true, 'group_popup' => true, 'page_id' => $pageId, 'page_index' => $released]);
            PostDetailPage::reset();

            $html = (new GroupListRenderer())->renderDetail($this->group(269, ''));

            $this->assertSame($shown, str_contains($html, 'ctp-groups__posts'), $pageId . '/' . (int) $released);
        }

        PostDetailPage::reset();
    }

    private function withHostPage(): void
    {
        ctp_test_set_post(50, 'page', 'publish', 'gruppen');
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['page_id' => 50] + get_option(GroupSettings::OPTION_KEY));
    }

    private function homepageWith(array $groups, array $settings = []): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [
            9 => ['name' => 'Kleingruppen', 'hash' => 'AbC123', 'enabled' => true],
        ]] + $settings);
        ctp_test_set_option(GroupSync::DATA_OPTION, [9 => ['fetched' => '', 'empty_runs' => 0, 'groups' => $groups]]);
    }

    private function group(int $id, string $imageUrl): array
    {
        return [
            'id' => $id,
            'name' => 'Gruppe ' . $id,
            'note' => 'Treffpunkt: Foyer',
            'image_url' => $imageUrl,
            'weekday' => 'Donnerstag',
            'meeting_time' => '19:30 Uhr',
            'target_group' => 'Jeder',
            'max_members' => null,
            'free_places' => null,
            'waitinglist' => false,
            'url' => 'https://musterkirche.church.tools/publicgroup/' . $id,
        ];
    }

    /** Ab Werk steht nichts Neues da, auch wenn noch Treffpunkte gespeichert sind. */
    public function testStoredPlacesStayHiddenWhileSwitchedOff(): void
    {
        $this->homepageWith([$this->groupWithPlaces(269)]);

        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen', 'search' => true]);

        $this->assertStringNotContainsString('meta-item--location', $html);
        $this->assertStringNotContainsString('Musterweg', $html);
        $this->assertStringNotContainsString('musterweg', $html);
        $this->assertSame(2, substr_count($html, 'class="ctp-events__cta ctp-button"'), 'Button auf Kachel und im Popup.');
    }

    public function testTheCardShowsTheFirstPlaceAndThePopupAll(): void
    {
        foreach (['grid', 'featured'] as $layout) {
            $this->homepageWith([$this->groupWithPlaces(269)], ['show_places' => true]);

            $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen', 'layout' => $layout, 'search' => true]);
            preg_match('#<template class="ctp-events__detail-template">.*?</template>#s', $html, $popup);
            $card = str_replace($popup[0], '', $html);

            $this->assertSame(1, substr_count($card, 'meta-item--location'), $layout);
            $this->assertStringContainsString('Musterweg 1 &lt;b&gt;', $card, $layout);
            $this->assertStringNotContainsString('<b>', $html, $layout);
            $this->assertStringNotContainsString('Zweiter Ort', (string) preg_replace('#data-ctp-group-search="[^"]*"#', '', $card), $layout);
            $this->assertSame(2, substr_count($popup[0], 'meta-item--location'), $layout);
            $this->assertStringContainsString('Zweiter Ort', $popup[0], $layout);

            if ($layout === 'grid') {
                $this->assertMatchesRegularExpression('#data-ctp-group-search="[^"]*zweiter ort#', $card);
            }
        }
    }

    /** Nur im Popup, nur mit Strasse, und nur, wenn beide Schalter an sind. */
    public function testTheMapLinkFollowsTheStreetInThePopup(): void
    {
        $this->homepageWith([$this->groupWithPlaces(269)], ['show_places' => true]);
        $this->assertStringNotContainsString('ctp-events__map-link', (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']));

        ctp_test_set_option('ctp_settings', ['map_link_enabled' => true]);
        $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']);
        preg_match('#<template class="ctp-events__detail-template">.*?</template>#s', $html, $popup);

        $this->assertSame(1, substr_count($popup[0], 'ctp-events__map-link'), 'der zweite Ort hat Koordinaten, aber keine Strasse');
        $this->assertStringContainsString(rawurlencode('Musterweg 1 <b>'), $popup[0]);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringNotContainsString('ctp-events__map-link', str_replace($popup[0], '', $html));

        $this->homepageWith([$this->groupWithPlaces(269)], ['show_places' => false]);
        $this->assertStringNotContainsString('ctp-events__map-link', (new GroupListRenderer())->render(['homepage' => 'Kleingruppen']));
    }

    public function testHidingTheLocationInTheDesignHidesThePlaces(): void
    {
        $group = GroupListRenderer::prepareGroups([$this->groupWithPlaces(269)], [], ['location'], false, true)[0];

        $this->assertSame([], $group['place_labels']);
        $this->assertStringNotContainsString('musterweg', $group['finder_search']);
    }

    public function testTheButtonFollowsTheSettingInBothLayouts(): void
    {
        foreach (['grid', 'featured'] as $layout) {
            foreach (['both' => [1, 1], 'popup' => [0, 1], 'none' => [0, 0]] as $mode => [$onCard, $inPopup]) {
                $this->homepageWith([$this->group(269, '')], ['cta' => $mode]);

                $html = (new GroupListRenderer())->render(['homepage' => 'Kleingruppen', 'layout' => $layout]);
                preg_match('#<template class="ctp-events__detail-template">.*?</template>#s', $html, $popup);
                $card = str_replace($popup[0], '', $html);

                $this->assertSame($onCard, substr_count($card, 'ctp-events__cta ctp-button'), "$layout $mode Kachel");
                $this->assertSame($inPopup, substr_count($popup[0], 'ctp-events__cta ctp-button'), "$layout $mode Popup");
                $this->assertStringContainsString('href="https://musterkirche.church.tools/publicgroup/269"', $card, 'Ohne JavaScript bleibt der Verweis.');
            }
        }
    }

    /** Eine Vorlage im Theme, die das Partial ohne $args['cta'] einbindet, bekommt den Button. */
    public function testTheButtonPartialDefaultsToShown(): void
    {
        $group = $this->group(269, '');
        $titleId = 't';
        $args = [];

        ob_start();
        require CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/group-cta.php';

        $this->assertStringContainsString('ctp-button', (string) ob_get_clean());
    }

    public function testWithoutHomepageAllEnabledHomepagesAreListedOnce(): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [
            9 => ['name' => 'Kleingruppen', 'hash' => 'a', 'enabled' => true],
            6 => ['name' => 'Mitarbeit', 'hash' => 'b', 'enabled' => true],
            1 => ['name' => 'Alt', 'hash' => 'c', 'enabled' => false],
        ]]);
        ctp_test_set_option(GroupSync::DATA_OPTION, [
            6 => ['groups' => [$this->group(514, 'https://ct/514'), $this->group(83, '')]],
            9 => ['groups' => [$this->group(269, ''), $this->group(514, '')]],
            1 => ['groups' => [$this->group(999, '')]],
        ]);

        $groups = GroupListRenderer::selectGroups('', '');

        $this->assertSame([269, 514, 83], array_column($groups, 'id'));
        $this->assertSame('', $groups[1]['image_url'], 'Der erste Eintrag gilt, nicht mischen.');
        $this->assertSame([], GroupListRenderer::selectGroups('Gibt es nicht', ''));
        $this->assertSame([], GroupListRenderer::selectGroups('Alt', ''));
        $this->assertSame([], GroupListRenderer::selectGroups('', '', 'groups'), '„Einzelne Gruppen“ ohne Haken zeigt nicht alles.');

        $html = (new GroupListRenderer())->render([]);
        $this->assertSame(3, substr_count($html, 'role="listitem"'));
    }

    /** Die Filterfreigaben aller beteiligten Homepages gelten. */
    public function testTheFinderOfAllHomepagesUsesTheirFilters(): void
    {
        ctp_test_set_option(GroupSettings::OPTION_KEY, ['homepages' => [
            9 => ['name' => 'A', 'hash' => 'a', 'enabled' => true],
            6 => ['name' => 'B', 'hash' => 'b', 'enabled' => true],
        ]]);
        ctp_test_set_option(GroupSync::DATA_OPTION, [
            9 => ['filters' => [], 'groups' => [$this->group(269, '')]],
            6 => ['filters' => ['weekday'], 'groups' => [array_merge($this->group(514, ''), ['weekday' => 'Freitag'])]],
        ]);

        $html = (new GroupListRenderer())->render(['finder' => true]);

        $this->assertStringContainsString('data-ctp-group-value="Freitag"', $html);
    }

    private function groupWithPlaces(int $id): array
    {
        return array_merge($this->group($id, ''), ['places' => [
            ['street' => 'Musterweg 1 <b>', 'city' => 'Musterstadt'],
            ['name' => 'Zweiter Ort', 'latitude' => '49.1', 'longitude' => '8.2'],
        ]]);
    }
}
