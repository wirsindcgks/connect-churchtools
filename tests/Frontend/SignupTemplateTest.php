<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Frontend;

use ChurchToolsPlugin\Frontend\DetailDesign;
use ChurchToolsPlugin\Frontend\EventListRenderer;
use ChurchToolsPlugin\Frontend\ReturnAnchor;
use ChurchToolsPlugin\Signup\Signup;
use ChurchToolsPlugin\Signup\SignupStore;
use DOMDocument;
use DOMNodeList;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/**
 * Der Knopf „Anmelden" (2.1) in Detailansicht, Liste und Kacheln - wann er
 * erscheint, wohin er fuehrt und wie er ausgebucht aussieht.
 */
final class SignupTemplateTest extends TestCase
{
    private const URL = 'https://musterkirche.church.tools/publicgroup/88';

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_set_option('date_format', 'j. F Y');
        ctp_test_set_option('time_format', 'H:i');
        ReturnAnchor::reset();
        SignupStore::flush();
    }

    protected function tearDown(): void
    {
        ctp_test_reset_options();
        SignupStore::flush();
    }

    public function testDetailViewLinksToThePublicSignupPage(): void
    {
        $xpath = $this->detail($this->event($this->signup()), true);

        $links = $this->signupLinks($xpath);
        $this->assertCount(1, $links);
        $this->assertSame(self::URL, $links->item(0)->getAttribute('href'));
        // WCAG 2.5.3: Der vorgelesene Name beginnt mit der sichtbaren Beschriftung.
        $this->assertStringStartsWith('Anmelden', $links->item(0)->getAttribute('aria-label'));
        $this->assertStringContainsString('Jugendabend', $links->item(0)->getAttribute('aria-label'));
    }

    /** Der Knopf steht in der gemeinsamen Knopfzeile, vor „Teilen". */
    public function testDetailViewPutsSignupFirstInTheActionRow(): void
    {
        $xpath = $this->detail($this->event($this->signup()), true, true);

        $row = $xpath->query("//*[contains(@class, 'ctp-events__actions')]")->item(0);
        $this->assertNotNull($row);
        $this->assertStringContainsString('ctp-events__signup', $row->firstElementChild->getAttribute('class'));
    }

    public function testDetailViewWithoutTheSettingShowsNothing(): void
    {
        $this->assertCount(0, $this->signupRows($this->detail($this->event($this->signup()), false)));
    }

    public function testEventWithoutSignupShowsNothing(): void
    {
        $this->assertCount(0, $this->signupRows($this->detail($this->event(null), true)));
    }

    /** Ausgebucht ohne Warteliste: kein Ziel mehr, nur der Hinweis. */
    public function testFullSignupHasNoLinkButSaysWhy(): void
    {
        $xpath = $this->detail($this->event($this->signup(['full' => true, 'free_places' => 0, 'max_members' => 10])), true);

        $this->assertCount(0, $this->signupLinks($xpath));
        $this->assertCount(1, $this->signupRows($xpath));
        $this->assertStringContainsString('Ausgebucht', $this->signupRows($xpath)->item(0)->textContent);
    }

    /** Mit Warteliste bleibt der Link - die Anmeldung landet dann dort. */
    public function testWaitinglistKeepsTheLink(): void
    {
        $xpath = $this->detail($this->event($this->signup(['full' => true, 'free_places' => 0, 'max_members' => 10, 'waitinglist' => true])), true);

        $this->assertCount(1, $this->signupLinks($xpath));
        $this->assertStringContainsString('Warteliste', $this->signupRows($xpath)->item(0)->textContent);
    }

    /**
     * In Liste, Kacheln und „Nächster Termin" nur, wenn eingeschaltet - und
     * dann je Termin mit Anmeldung einmal. Bei „upcoming" ist der erste Termin
     * der grosse oben.
     */
    public function testCardsShowSignupOnlyWhenEnabled(): void
    {
        foreach (['list', 'grid', 'upcoming'] as $layout) {
            $this->assertCount(0, $this->signupRows($this->cards($layout, false)), $layout . ' aus');

            ReturnAnchor::reset();
            $links = $this->signupLinks($this->cards($layout, true));
            $this->assertCount(1, $links, $layout . ' an');
            $this->assertSame(self::URL, $links->item(0)->getAttribute('href'));
            ReturnAnchor::reset();
        }
    }

    /** Geschlossene Anmeldungen erreichen die Vorlagen gar nicht erst. */
    public function testSignupForHidesClosedSignups(): void
    {
        ctp_test_set_option(SignupStore::OPTION, [
            88 => array_merge($this->rawSignup(), ['open' => false]),
            89 => array_merge($this->rawSignup(), ['id' => 89, 'max_members' => 10, 'free_places' => 2]),
        ]);

        $this->assertNull(EventListRenderer::signupFor(['signup_group_id' => 88]));
        $this->assertNull(EventListRenderer::signupFor(['signup_group_id' => 0]));
        $this->assertNull(EventListRenderer::signupFor([]));

        $open = EventListRenderer::signupFor(['signup_group_id' => '89']);
        $this->assertSame(Signup::STATUS_OPEN, $open['status']);
        $this->assertSame('Noch 2 Plätze frei', $open['places_label']);
    }

    private function detail(array $event, bool $signupEnabled, bool $shareEnabled = false): DOMXPath
    {
        $order = DetailDesign::DEFAULT_ORDER;
        $detailContext = 'popup';
        $icsEnabled = false;
        $subscribeEnabled = false;
        $liveLabel = '';

        ob_start();
        include CTP_PLUGIN_DIR . 'includes/Frontend/templates/partials/event-detail-content.php';

        return $this->xpath((string) ob_get_clean());
    }

    private function cards(string $layout, bool $cardSignup): DOMXPath
    {
        $events = [$this->event($this->signup()), $this->event(null, 'Teenkreis')];
        $args = [
            'layout' => $layout,
            'columns' => 3,
            'click_behavior' => 'page',
            'hidden_elements' => [],
            'design_style' => '',
            'design_class' => '',
            'design_separators' => '',
            'month_dividers' => false,
            'eventfinder' => false,
            'show_toolbar' => false,
            'paging' => false,
            'card_signup' => $cardSignup,
        ];

        ob_start();
        require CTP_PLUGIN_DIR . 'includes/Frontend/templates/event-' . $layout . '.php';

        return $this->xpath((string) ob_get_clean());
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8" ?>' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }

    private function signupRows(DOMXPath $xpath): DOMNodeList
    {
        return $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' ctp-events__signup ')]");
    }

    private function signupLinks(DOMXPath $xpath): DOMNodeList
    {
        return $xpath->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' ctp-events__signup ')]//a");
    }

    /** @return array<string, mixed> wie aus SignupStore */
    private function rawSignup(): array
    {
        return ['id' => 88, 'open' => true, 'full' => false, 'waitinglist' => false, 'max_members' => null, 'free_places' => null, 'url' => self::URL];
    }

    /** @return array<string, mixed> wie aus EventListRenderer::signupFor() */
    private function signup(array $overrides = []): array
    {
        $signup = array_merge($this->rawSignup(), $overrides);

        return $signup + ['status' => Signup::status($signup), 'places_label' => Signup::placesLabel($signup)];
    }

    /** @return array<string, mixed> */
    private function event(?array $signup, string $title = 'Jugendabend'): array
    {
        return [
            'id' => $title === 'Jugendabend' ? 201 : 202,
            'ct_event_id' => 55,
            'ct_calendar_id' => 3,
            'title' => $title,
            'subtitle' => '',
            'location' => '',
            'location_data' => '',
            'description' => '',
            'start_date' => '2026-12-04 19:00:00',
            'end_date' => '2026-12-04 22:00:00',
            'all_day' => 0,
            'calendar_name' => 'Jugend',
            'calendar_color' => '',
            'image_url' => '',
            'image_is_fallback' => false,
            'image_srcset' => '',
            'image_srcset_full' => '',
            'detail_url' => 'https://example.test/termin/' . strtolower($title),
            'detail_html' => '',
            'series_count' => 1,
            'signup' => $signup,
        ];
    }
}
