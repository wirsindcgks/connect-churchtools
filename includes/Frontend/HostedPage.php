<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

use ChurchToolsPlugin\Settings;

/**
 * Die Technik einer Einzelansicht unter einer Elternseite, ohne Wissen davon,
 * was sie zeigt: `/<pfad-der-seite>/<slug>/` wird zum *Inhalt* dieser Seite.
 * WordPress rendert eine ganz normale Seite, hier wird nur ihr Inhalt und ihre
 * Überschrift ausgetauscht. Eine Instanz je Art (Termine: EventDetailPage).
 */
final class HostedPage
{
    /**
     * Das Element, auf das die aufgerufene Adresse zeigt, sobald
     * resolveRequest() es aufgelöst hat — die Filter darunter (Inhalt,
     * Überschrift, Dokumenttitel, Canonical) brauchen es alle, und es dafür
     * viermal nachzuschlagen wäre viermal dieselbe Abfrage.
     *
     * @var array<string, mixed>|null
     */
    private ?array $item = null;

    /**
     * @param string   $slugVar          Die Abfragevariable, die den Slug trägt.
     * @param string   $contentShortcode Der Platzhalter, der auf der Elternseite
     *                                   an die Stelle ihres eigenen Inhalts
     *                                   tritt. Ein Shortcode und nicht fertiges
     *                                   Markup, weil er dadurch jeden Weg
     *                                   übersteht, auf dem ein Theme oder ein
     *                                   Seitenbaukasten den Inhalt verarbeitet —
     *                                   und weil `shortcode_unautop()` ihn dann
     *                                   von dem <p> befreit, das `wpautop()`
     *                                   sonst darum legt.
     * @param \Closure(): int                          $configuredPageId Der rohe Einstellungswert.
     * @param \Closure(array<string, mixed>): string   $urlFor           Die Adresse eines Elements.
     * @param \Closure(array<string, mixed>): string   $render           Das Markup eines Elements.
     */
    public function __construct(
        private readonly string $slugVar,
        private readonly string $contentShortcode,
        private readonly \Closure $configuredPageId,
        private readonly \Closure $urlFor,
        private readonly \Closure $render
    ) {
    }

    /**
     * Ob eine Seite als Elternseite taugt: veröffentlicht, und weder Start-
     * noch Beitragsseite. Die erste Hälfte ist wichtiger, als sie klingt: Wird
     * die Elternseite in den Papierkorb gelegt, fielen sonst alle Adressen auf
     * eine Seite, die es nicht mehr gibt.
     *
     * Startseite und Beitragsseite scheiden aus demselben Grund in zwei
     * Schärfegraden aus. Die Startseite hat als Pfad ihren Slug, als Adresse
     * aber `/`. Die Regel `^([^/]+)/?$`, die daraus entstünde, stünde mit
     * `top` vor *allem* — sie fischte jede Adresse der obersten Ebene ab, bevor
     * WordPress sie zu sehen bekommt. Ein Fehler, der die ganze Website beträfe
     * und nicht nur diese Ansicht.
     *
     * Die Beitragsseite ist die mildere Fassung desselben: Steht die
     * Permalink-Struktur auf `/blog/%postname%/`, läge unsere Regel über jedem
     * einzelnen Beitrag.
     */
    public static function isUsablePage(int $pageId): bool
    {
        return $pageId > 0
            && get_post_status($pageId) === 'publish'
            && $pageId !== (int) get_option('page_on_front')
            && $pageId !== (int) get_option('page_for_posts');
    }

    /**
     * Was aus dem Formular als Elternseite gespeichert wird: eine nutzbare
     * Seite, sonst 0 - ein Entwurf oder Beitrag haette keine oder eine schon
     * belegte Adresse. Die Elternseite einer anderen Art lehnt sie ab und
     * behaelt den bisherigen Wert. Der Sanitizer kann zweimal laufen: Die
     * Ausgabe des ersten Laufs ist der bisherige Wert und meldet nichts mehr.
     *
     * @param array<int, string> $taken Die belegten Elternseiten der anderen
     *                                  Arten, je ID die Meldung; 0 = keine.
     */
    public static function chosenPageId(int $candidate, int $current, array $taken): int
    {
        if ($candidate <= 0 || get_post_type($candidate) !== 'page' || !self::isUsablePage($candidate)) {
            return 0;
        }

        if (!isset($taken[$candidate])) {
            return $candidate;
        }

        // Ausserhalb des Backends (WP-CLI, Cron) gibt es add_settings_error()
        // nicht.
        if ($candidate !== $current && function_exists('add_settings_error')) {
            add_settings_error(Settings::OPTION_KEY, 'ctp_page_taken', esc_html($taken[$candidate]), 'error');
        }

        return $current;
    }

    /**
     * Die Seite, unter deren Adresse die Elemente liegen — 0, solange keine
     * gesetzt ist oder die gesetzte nicht nutzbar ist (siehe isUsablePage()).
     */
    public function pageId(): int
    {
        $pageId = ($this->configuredPageId)();

        return self::isUsablePage($pageId) ? $pageId : 0;
    }

    /**
     * Ob unter dem Slug eine veroeffentlichte Unterseite der Elternseite liegt.
     * Eine, deren Pfad nur zufaellig auf eine Nummer endet, geht vor.
     */
    public function isRealSubpage(string $slug): bool
    {
        $subpage = get_page_by_path((string) get_page_uri($this->pageId()) . '/' . $slug);

        return $subpage !== null && get_post_status($subpage->ID) === 'publish';
    }

    /** Die Adresse der Elternseite, ohne eine die Startseite. */
    public function pageUrl(): string
    {
        $pageId = $this->pageId();

        return $pageId > 0 ? (string) get_permalink($pageId) : home_url('/');
    }

    /**
     * Die sprechende Adresse unter der Elternseite; bei „Plain"-Permalinks die
     * Query-String-Form, denn Rewrite-Regeln greifen dort gar nicht. Nur
     * sinnvoll, solange pageId() eine Seite nennt.
     */
    public function urlForSlug(string $slug): string
    {
        $permalink = (string) get_permalink($this->pageId());

        if (get_option('permalink_structure') === '') {
            return add_query_arg($this->slugVar, $slug, $permalink);
        }

        return trailingslashit($permalink) . $slug . '/';
    }

    /**
     * Meldet die Regel der Elternseite an und gibt den Stempel
     * `<pageId>|<pageUri>` zurück. Der Regelsatz hängt an einer Einstellung und
     * am Slug der Seite — beides kann sich jederzeit ändern, ohne dass dieses
     * Plugin aktualisiert wird. Deshalb gehört der Stempel in den
     * Versionsvergleich des Aufrufers: Wird die Seite gewechselt oder
     * umbenannt, sind die Rewrite-Regeln beim nächsten Request von selbst
     * wieder richtig.
     */
    public function registerRule(): string
    {
        $pageId = $this->pageId();
        $pageUri = $pageId > 0 ? (string) get_page_uri($pageId) : '';

        if ($pageUri !== '') {
            // `[^/]+` statt `.+`: Der Slug ist genau ein Pfadsegment. Mit `.+`
            // würde die Regel auch echte Unterseiten der Elternseite
            // schlucken, und die gehören WordPress.
            add_rewrite_rule(
                '^' . preg_quote($pageUri, '/') . '/([^/]+)/?$',
                'index.php?page_id=' . $pageId . '&' . $this->slugVar . '=$matches[1]',
                'top'
            );
        }

        return $pageId . '|' . $pageUri;
    }

    /**
     * Die Regel `^termine/([^/]+)/?$` steht mit `top` vor den eigenen Regeln
     * von WordPress — sie muss dort stehen, denn die generische Seitenregel
     * darunter fängt ohnehin alles. Damit fängt sie aber auch, was gar keines
     * unserer Elemente ist: eine echte Unterseite `/termine/anmeldung/`, die
     * zweite Seite eines langen Seiteninhalts `/termine/2/`. Ohne diesen Filter
     * hätte das Setzen der Einstellung solche Seiten in eine 404 verwandelt —
     * und zwar still, denn wer die Einstellung setzt, prüft danach seine
     * Termine und nicht seine Unterseiten.
     *
     * Der Filter läuft vor der Abfrage und gibt zurück, was nicht uns gehört:
     * Findet $find unter dem Slug nichts, geht er als Seitenpfad an WordPress
     * zurück, bevor er 404 wird.
     *
     * @param array<string, mixed>                     $vars
     * @param \Closure(string): (array<string, mixed>|null) $find
     *
     * @return array<string, mixed>
     */
    public function resolveRequest(array $vars, \Closure $find): array
    {
        $slug = (string) ($vars[$this->slugVar] ?? '');
        if ($slug === '' || $this->pageId() <= 0) {
            return $vars;
        }

        // Von Hand an eine andere Adresse gehaengt, gilt die Variable nichts.
        if ((int) ($vars['page_id'] ?? 0) !== $this->pageId()) {
            unset($vars[$this->slugVar]);

            return $vars;
        }

        $item = $find($slug);
        if ($item !== null) {
            $this->item = $item;

            return $vars;
        }

        return $this->handBack($slug);
    }

    /**
     * @return array<string, mixed>
     */
    public function handBack(string $slug): array
    {
        $uri = (string) get_page_uri($this->pageId());

        // Genau das, was WordPress' eigene Seitenregel
        // `(.?.+?)(?:/([0-9]+))?/?$` aus diesem Pfad gemacht hätte: eine reine
        // Zahl ist die Seitennummer eines langen Inhalts, alles andere ein
        // Seitenpfad. Findet sich darunter nichts, wird es hier zur 404 — wie
        // ohne unsere Regel auch.
        if (ctype_digit($slug)) {
            return ['pagename' => $uri, 'page' => $slug];
        }

        return ['pagename' => $uri . '/' . $slug];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function item(): ?array
    {
        return $this->item;
    }

    public function isActive(): bool
    {
        return $this->item !== null;
    }

    /**
     * Läuft auf `wp`, also nachdem die Abfrage steht und bevor das Template
     * geladen wird: früh genug, um auf 404 zu schalten und Filter zu setzen,
     * spät genug, dass WordPress die Seite bereits aufgelöst hat.
     *
     * @param \Closure(array<string, mixed>): void $onHost
     */
    public function host(\Closure $onHost): void
    {
        $item = $this->item;
        if ($item === null) {
            // Der Slug hat die Regel ausgelöst, aber weder ein Element noch
            // eine echte Seite getroffen (resolveRequest() oben hätte sonst
            // umgeschrieben). Erfundene Adresse also.
            if ((string) get_query_var($this->slugVar) !== '') {
                self::send404();
            }

            return;
        }

        // WordPress schickt eine Seite, deren Adresse nicht ihrem Permalink
        // entspricht, von sich aus per 301 auf den Permalink — und genau das
        // ist diese Adresse. Ohne diese Zeile landete jeder Aufruf sofort
        // wieder auf der Elternseite.
        remove_action('template_redirect', 'redirect_canonical');

        $this->takeOverPageContent();
        add_filter('the_title', [$this, 'filterTitle'], 10, 2);
        add_filter('render_block', [$this, 'filterBlock'], 10, 3);
        add_filter('get_canonical_url', [$this, 'filterCanonicalUrl'], 10, 2);

        $onHost($item);
    }

    /**
     * Tauscht den Inhalt der Elternseite gegen den Platzhalter aus — im
     * Speicher, für diesen einen Request, nie in der Datenbank.
     *
     * Bis 1.5.1 hing das an einem `the_content`-Filter, und auf der Live-Seite
     * (Uncode/WPBakery) reichte das nicht: Der Seitenbaukasten baut seine
     * Zeilen auf einem eigenen Weg aus `post_content` auf, den der Filter nie
     * zu sehen bekam. Ergebnis war eine Seite, auf der erst die gewohnte
     * Terminliste stand und der aufgerufene Termin darunter — man sah der
     * Seite nicht an, dass sie sich geändert hatte. Ein zweiter Filter mehr
     * hätte das nicht behoben, weil das Problem nicht die Zahl der Filter ist,
     * sondern dass es mehrere Wege zum selben Inhalt gibt.
     *
     * `post_content` ist der Punkt, durch den *alle* diese Wege laufen: das
     * klassische `the_content`, `core/post-content` eines Block-Themes und der
     * Zeilenaufbau eines Seitenbaukastens. Wer den Inhalt dort austauscht,
     * muss die Wege nicht mehr einzeln kennen.
     *
     * Gesetzt wird auf allen drei Stellen, an denen WordPress denselben
     * Beitrag hält: In aller Regel ist es dasselbe Objekt, aber „in aller
     * Regel" ist beim globalen `$post` keine Zusicherung, auf die man eine
     * leere Seite setzen möchte.
     */
    private function takeOverPageContent(): void
    {
        global $wp_query, $post;

        $pageId = $this->pageId();
        $placeholder = '[' . $this->contentShortcode . ']';

        $candidates = array_merge(
            [$post, $wp_query->post ?? null, get_post($pageId)],
            $wp_query->posts ?? []
        );

        foreach ($candidates as $candidate) {
            if ($candidate instanceof \WP_Post && $candidate->ID === $pageId) {
                $candidate->post_content = $placeholder;
            }
        }
    }

    /**
     * Der Platzhalter von oben. Steht er versehentlich in einer gewöhnlichen
     * Seite, gibt er nichts aus — er ist keine öffentliche Schnittstelle,
     * sondern die Innenseite dieser Route.
     */
    public function renderContent(): string
    {
        return $this->item === null ? '' : ($this->render)($this->item);
    }

    /**
     * Die Überschrift der Elternseite („Termine") weicht dem Element: Sonst
     * stünde sie als Überschrift erster Ordnung über dessen Überschrift erster
     * Ordnung. Nur im Hauptdurchlauf und nur für diese eine Seite —
     * Menüeinträge und Widgets laufen durch denselben Filter.
     *
     * @param mixed $postId
     */
    public function filterTitle(string $title, $postId = 0): string
    {
        if ($this->item === null || (int) $postId !== $this->pageId()) {
            return $title;
        }

        return in_the_loop() && is_main_query() ? '' : $title;
    }

    /**
     * Dasselbe für Block-Themes. Dort steht die Überschrift nicht als
     * `the_title()` im Template, sondern als eigener Block — und der ruft
     * get_the_title() außerhalb des Loops auf, wo der Filter oben bewusst nicht
     * greift.
     *
     * Der Kontext des Blocks entscheidet mit: Steht auf derselben Seite eine
     * Abfrage-Schleife, die *andere* Beiträge auflistet, tragen deren
     * Titel-Blöcke die ID ihres eigenen Beitrags — die sollen ihre Überschrift
     * behalten. Nur der Titel-Block der Elternseite selbst weicht.
     *
     * @param array<string, mixed> $block
     * @param mixed                $instance WP_Block, sobald WordPress ihn mitgibt.
     */
    public function filterBlock(string $content, array $block, $instance = null): string
    {
        if ($this->item === null || ($block['blockName'] ?? '') !== 'core/post-title') {
            return $content;
        }

        $contextId = (int) ($instance->context['postId'] ?? 0);

        return $contextId === 0 || $contextId === $this->pageId() ? '' : $content;
    }

    /**
     * @param mixed $post WP_Post, sobald WordPress ihn mitgibt.
     */
    public function filterCanonicalUrl(string $canonicalUrl, $post): string
    {
        if ($this->item === null || (int) ($post->ID ?? 0) !== $this->pageId()) {
            return $canonicalUrl;
        }

        return ($this->urlFor)($this->item);
    }

    public static function send404(): void
    {
        global $wp_query;

        $wp_query->set_404();
        status_header(404);
        nocache_headers();
    }
}
