<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Signup;

use ChurchToolsPlugin\Api\Client;
use ChurchToolsPlugin\Signup\Signup;
use ChurchToolsPlugin\Signup\SignupStore;
use PHPUnit\Framework\TestCase;

/**
 * Die Anmeldung am Termin (2.1): was aus `/publicgroups/{id}` uebernommen
 * wird, welcher Status daraus folgt und was gespeichert bleibt, wenn ein
 * Abruf scheitert.
 */
final class SignupTest extends TestCase
{
    private const BASE = 'https://musterkirche.church.tools';

    protected function setUp(): void
    {
        ctp_test_reset_options();
        ctp_test_reset_http();
        ctp_test_install_wpdb();
        SignupStore::flush();
    }

    /**
     * Mit Key nennt `signUpPersons` den API-Benutzer samt Familie - davon darf
     * nichts gespeichert werden, auch kein Name irgendwo im Ergebnis.
     */
    public function testTakesOnlyNamedGroupFields(): void
    {
        $signup = Signup::normalize($this->publicGroup(), self::BASE);

        $this->assertSame(['id', 'open', 'full', 'waitinglist', 'max_members', 'free_places', 'url'], array_keys($signup));
        $this->assertStringNotContainsString('Mustermann', (string) wp_json_encode($signup));
    }

    /** `frontendUrl` zeigt auf die interne Ansicht - der Knopf fuehrt auf die oeffentliche. */
    public function testLinksToThePublicSignupPage(): void
    {
        $this->assertSame(self::BASE . '/publicgroup/88', Signup::normalize($this->publicGroup(), self::BASE)['url']);
    }

    public function testWithoutMaximumThereAreNoPlaces(): void
    {
        $signup = Signup::normalize($this->publicGroup(), self::BASE);

        $this->assertNull($signup['max_members']);
        $this->assertNull($signup['free_places']);
        $this->assertSame('', Signup::placesLabel($signup));
        $this->assertSame(Signup::STATUS_OPEN, Signup::status($signup));
        $this->assertSame('https://schema.org/InStock', Signup::availability($signup));
    }

    /** Offene Anfragen belegen einen Platz - wie bei den Gruppen. */
    public function testFreePlacesCountRequestsAsTaken(): void
    {
        $signup = Signup::normalize($this->publicGroup(['maxMemberCount' => 20, 'currentMemberCount' => 14, 'requestedSeatsCount' => 3]), self::BASE);

        $this->assertSame(3, $signup['free_places']);
        $this->assertSame('Noch 3 Plätze frei', Signup::placesLabel($signup));
        $this->assertSame('https://schema.org/LimitedAvailability', Signup::availability($signup));
    }

    public function testFullWithWaitinglistStaysOpenForTheWaitinglist(): void
    {
        $signup = Signup::normalize($this->publicGroup([
            'maxMemberCount' => 10,
            'currentMemberCount' => 10,
            'allowWaitinglist' => true,
        ], ['groupIsNotFull' => false]), self::BASE);

        $this->assertSame(Signup::STATUS_WAITINGLIST, Signup::status($signup));
        $this->assertSame('Ausgebucht – Warteliste', Signup::placesLabel($signup));
        $this->assertSame('https://schema.org/LimitedAvailability', Signup::availability($signup));
    }

    public function testFullWaitinglistCountsAsFull(): void
    {
        $signup = Signup::normalize($this->publicGroup([
            'maxMemberCount' => 10,
            'currentMemberCount' => 10,
            'allowWaitinglist' => true,
        ], ['groupIsNotFull' => false, 'groupHasSpaceOnWaitinglist' => false]), self::BASE);

        $this->assertSame(Signup::STATUS_FULL, Signup::status($signup));
        $this->assertSame('Ausgebucht', Signup::placesLabel($signup));
        $this->assertSame('https://schema.org/SoldOut', Signup::availability($signup));
    }

    /** Meldet ChurchTools „voll" ohne Hoechstzahl, gilt das vorsichtigere Urteil. */
    public function testChurchToolsSayingFullWins(): void
    {
        $signup = Signup::normalize($this->publicGroup([], ['groupIsNotFull' => false]), self::BASE);

        $this->assertSame(Signup::STATUS_FULL, Signup::status($signup));
        $this->assertSame('Ausgebucht', Signup::placesLabel($signup));
    }

    /**
     * Jede gruppenbezogene Bedingung schliesst die Anmeldung fuer sich - und
     * eine fehlende Bedingung gilt als nicht erfuellt.
     */
    public function testEveryGroupConditionClosesTheSignup(): void
    {
        foreach (['groupIsPublic', 'groupIsActive', 'groupIsOpenForMembers', 'endDateNotPassed'] as $condition) {
            $closed = Signup::normalize($this->publicGroup([], [$condition => false]), self::BASE);
            $this->assertSame(Signup::STATUS_CLOSED, Signup::status($closed), $condition);
            $this->assertSame('', Signup::availability($closed), $condition);

            $group = $this->publicGroup();
            unset($group['signUpConditions'][$condition]);
            $this->assertSame(Signup::STATUS_CLOSED, Signup::status(Signup::normalize($group, self::BASE)), $condition . ' fehlt');
        }
    }

    /**
     * `canSignUp` gilt mit Key fuer den API-Benutzer, nicht fuer Besucher - es
     * darf die Anmeldung weder oeffnen noch schliessen.
     */
    public function testPersonalConditionsDoNotMatter(): void
    {
        $signup = Signup::normalize($this->publicGroup(['canSignUp' => false], ['canSignUp' => false, 'canSignUpAsNewPerson' => false]), self::BASE);

        $this->assertSame(Signup::STATUS_OPEN, Signup::status($signup));
    }

    public function testRejectsAnAnswerWithoutId(): void
    {
        $this->assertNull(Signup::normalize(['name' => 'Ohne ID'], self::BASE));
    }

    /** Die Gruppen nutzen denselben Text wie bisher. */
    public function testGroupPlacesAreUnchanged(): void
    {
        $this->assertSame('10+ Plätze frei', Signup::placesLabel(['max_members' => 60, 'free_places' => 11]));
        $this->assertSame('Noch 1 Platz frei', Signup::placesLabel(['max_members' => 12, 'free_places' => 1]));
        $this->assertSame('Ausgebucht – Warteliste', Signup::placesLabel(['max_members' => 12, 'free_places' => 0, 'waitinglist' => true]));
    }

    /** Eine Abfrage je Gruppe, auch wenn mehrere Vorkommnisse sie nennen; 0 heisst keine. */
    public function testStoreAsksOncePerGroup(): void
    {
        ctp_test_queue_http($this->publicGroup());

        SignupStore::refresh($this->client(), [88, 88, 0], self::BASE);

        $this->assertCount(1, ctp_test_http_calls());
        $this->assertStringEndsWith('/api/publicgroups/88', ctp_test_http_calls()[0]['url']);
        $this->assertSame(self::BASE . '/publicgroup/88', SignupStore::get(88)['url']);
    }

    /** Eine Gruppe, die kein Termin mehr nennt, faellt heraus. */
    public function testStoreForgetsGroupsNoEventNames(): void
    {
        ctp_test_set_option(SignupStore::OPTION, [77 => ['id' => 77]]);
        ctp_test_queue_http($this->publicGroup());

        SignupStore::refresh($this->client(), [88], self::BASE);

        $this->assertNull(SignupStore::get(77));
        $this->assertNotNull(SignupStore::get(88));
    }

    /** Ein gescheiterter Abruf laesst den letzten Stand stehen und protokolliert. */
    public function testStoreKeepsTheLastStateWhenAFetchFails(): void
    {
        ctp_test_set_option(SignupStore::OPTION, [88 => ['id' => 88, 'open' => true, 'full' => false, 'waitinglist' => false, 'max_members' => 10, 'free_places' => 4, 'url' => 'x']]);
        ctp_test_queue_raw_http('Fehler', 500);
        $logged = [];
        add_action('ctp_log', static function (string $level, string $area, string $message) use (&$logged): void {
            $logged[] = $level . ':' . $message;
        }, 10, 3);

        $failed = SignupStore::refresh($this->client(), [88], self::BASE);

        $this->assertSame(1, $failed);
        $this->assertSame(4, SignupStore::get(88)['free_places']);
        $this->assertCount(1, $logged);
        $this->assertStringStartsWith('warning:', $logged[0]);
    }

    /** Ist ChurchTools ganz weg, wird nach dem ersten Fehlschlag nicht weiter gefragt. */
    public function testStoreStopsAskingWhenChurchToolsIsDown(): void
    {
        ctp_test_set_option(SignupStore::OPTION, [88 => ['id' => 88], 89 => ['id' => 89]]);
        ctp_test_queue_raw_http('Bad Gateway', 502);

        $failed = SignupStore::refresh($this->client(), [88, 89], self::BASE);

        $this->assertSame(2, $failed);
        $this->assertCount(1, ctp_test_http_calls());
        $this->assertNotNull(SignupStore::get(89));
    }

    private function client(): Client
    {
        return new Client(self::BASE, 'token');
    }

    /**
     * Die Antwort von `/publicgroups/88` der Testinstanz (2026-12-03), mit Key -
     * gekuerzt, aber mit `signUpPersons` samt Person.
     *
     * @return array<string, mixed>
     */
    private function publicGroup(array $overrides = [], array $conditions = []): array
    {
        return array_replace([
            'id' => 88,
            'name' => 'Jugendabend – 04.12.2026, 19:00',
            'allowWaitinglist' => false,
            'waitinglistMaxPersons' => null,
            'maxMemberCount' => null,
            'currentMemberCount' => 0,
            'requestedSeatsCount' => 0,
            'canSignUp' => true,
            'signUpPersons' => [
                ['person' => ['domainType' => 'person', 'title' => 'Max Mustermann', 'domainIdentifier' => '25'], 'status' => 'NOT_CLICKED'],
            ],
            'signUpConditions' => array_replace([
                'groupIsNotHidden' => true,
                'groupIsActive' => true,
                'groupIsOpenForMembers' => true,
                'groupIsNotFull' => true,
                'groupHasSpaceOnWaitinglist' => true,
                'endDateNotPassed' => true,
                'groupIsPublic' => true,
                'canSignUp' => true,
                'canSignUpAsNewPerson' => true,
            ], $conditions),
            'signUpHeadline' => 'Zu Kleingruppe anmelden',
        ], $overrides);
    }
}
