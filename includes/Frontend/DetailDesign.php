<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Frontend;

/**
 * Configures which fields the single-event detail view (popup/own page, see
 * EventDetailPage) shows and in what order. Simpler counterpart to
 * CardDesign: the detail view renders once per event, not repeated in a
 * list, so the order is applied directly while building the markup
 * (partials/event-detail-content.php loops over ELEMENT_KEYS in order)
 * instead of via CSS flex `order` custom properties.
 *
 * Deliberately no spacer/divider separator support here (unlike CardDesign) —
 * scope cut for the first version of this feature, see plan.md.
 *
 * "share" ist der einzige Schlüssel, der nicht immer etwas ausgibt: Ob der
 * „Teilen"-Knopf erscheint, entscheidet die eigene Einstellung
 * `detail_share_enabled` (Design-Tab), nicht seine Anwesenheit in der
 * Reihenfolge. Er steht trotzdem *fest* im Schlüsselsatz und wird nicht bei
 * Bedarf ein- und ausgetragen — dadurch bleiben Drag&Drop, „Standard
 * wiederherstellen" und die Vorschau in assets/js/admin-design.js unverändert,
 * die alle einen festen Schlüsselsatz voraussetzen. Ein Schlüssel, den es mal
 * gibt und mal nicht, hätte jede dieser drei Mechaniken angefasst.
 */
final class DetailDesign
{
    public const ELEMENT_KEYS = ['media', 'calendar', 'title', 'subtitle', 'tags', 'date', 'time', 'location', 'description', 'signup', 'link', 'share', 'ics', 'subscribe'];
    public const DEFAULT_ORDER = self::ELEMENT_KEYS;

    /**
     * Der Schlüssel, den es vor 1.17.0 noch nicht gab. Steht hier als Konstante,
     * weil ihn drei Stellen kennen müssen: das Anhängen unten, das Überspringen
     * in partials/event-detail-content.php und die Vorschau im Design-Tab.
     */
    public const SHARE_KEY = 'share';

    /**
     * Der Knopf „Importieren" (Datei je Termin, siehe Frontend\Ics).
     * Wie SHARE_KEY ein fester Schluessel mit eigener Einstellung
     * (`detail_ics_enabled`) — aus demselben Grund: Ein Schluessel, den es mal
     * gibt und mal nicht, faenge Drag&Drop, Reset und Vorschau gleichzeitig an.
     */
    public const ICS_KEY = 'ics';

    /**
     * Der Knopf „Abonnieren" (Feed aller Termine, siehe Frontend\EventFeed).
     * Wie SHARE_KEY und ICS_KEY ein fester Schluessel mit eigener Einstellung
     * (`detail_subscribe_enabled`).
     *
     * Bewusst neben „Importieren" und nicht an dessen Stelle: Der eine legt
     * *diesen* Termin ab und weiss danach von keiner Aenderung mehr, der
     * andere spiegelt dauerhaft alle. Zwei Fragen, zwei Antworten - wer nur
     * eine davon anbieten will, schaltet die andere ab.
     */
    public const SUBSCRIBE_KEY = 'subscribe';

    /**
     * Der Knopf „Anmelden" (seit 2.1, siehe Signup\Signup). Wie die drei
     * anderen ein fester Schluessel mit eigener Einstellung
     * (`detail_signup_enabled`); erscheinen tut er nur bei einem Termin mit
     * oeffentlicher Anmeldegruppe.
     */
    public const SIGNUP_KEY = 'signup';

    /**
     * Die Tags am Termin (seit 2.3, siehe Sync\TagList). Fester Schluessel
     * mit eigener Einstellung (`detail_tags_enabled`) wie die Knoepfe;
     * erscheinen tut er nur, wenn der Termin einen angehakten Tag traegt.
     */
    public const TAGS_KEY = 'tags';

    /**
     * Der Knopf „Weitere Informationen" zum Link des Termins (seit 2.11, siehe
     * Sync\EventLink). Fester Schluessel mit eigener Einstellung
     * (`detail_link_enabled`) wie die anderen Knoepfe.
     */
    public const LINK_KEY = 'link';

    /** Die Knoepfe, die gemeinsam in einer Zeile stehen (.ctp-events__actions). */
    public const ACTION_KEYS = [self::SIGNUP_KEY, self::LINK_KEY, self::SHARE_KEY, self::ICS_KEY, self::SUBSCRIBE_KEY];

    /**
     * Verbreitert eine gespeicherte Reihenfolge um Elemente, die nach ihr
     * dazukamen: Jede vor 1.17.0 gespeicherte Reihenfolge kennt "share" nicht, und isValidOrder() prüft
     * auf eine *vollständige* Permutation — ohne das Anhängen fiele damit jede
     * Bestandsseite auf DEFAULT_ORDER zurück und verlöre ihre eingestellte
     * Anordnung. Angehängt wird ans Ende: Der Knopf gehört unter den Termin,
     * nicht zwischen dessen Angaben. Läuft bei jedem Lesen (Settings::get()),
     * nicht als einmalige Migration – dasselbe gilt für jedes künftig neue Element.
     *
     * @param array<int, string> $order
     *
     * @return string[]
     */
    public static function upgradeOrder(array $order): array
    {
        foreach ([self::SHARE_KEY, self::ICS_KEY, self::SUBSCRIBE_KEY] as $spaeterDazu) {
            if (!in_array($spaeterDazu, $order, true)) {
                $order[] = $spaeterDazu;
            }
        }

        // „Anmelden" (2.1) nicht ans Ende, sondern vor den ersten der anderen
        // Knoepfe: Er ist die Hauptsache der Zeile und steht vorn, wie in
        // DEFAULT_ORDER.
        if (!in_array(self::SIGNUP_KEY, $order, true)) {
            $firstAction = null;
            foreach ($order as $index => $key) {
                if (in_array($key, self::ACTION_KEYS, true)) {
                    $firstAction = $index;
                    break;
                }
            }

            array_splice($order, $firstAction ?? count($order), 0, [self::SIGNUP_KEY]);
        }

        // „Weitere Informationen" (2.11) gleich hinter „Anmelden", wie in
        // DEFAULT_ORDER: Beide fuehren zum Termin selbst, die uebrigen
        // Knoepfe tun etwas mit ihm.
        if (!in_array(self::LINK_KEY, $order, true)) {
            array_splice($order, (int) array_search(self::SIGNUP_KEY, $order, true) + 1, 0, [self::LINK_KEY]);
        }

        // Die Tags (2.3) gleich hinter den Untertitel, wie in DEFAULT_ORDER:
        // Sie beschreiben, was der Termin ist, und gehoeren zu Titel und
        // Untertitel, nicht zu den Knoepfen am Ende. Fehlt der Untertitel in
        // der Reihenfolge (kann er nicht, isValidOrder() verlangt ihn - aber
        // upgradeOrder() laeuft vor jener Pruefung), dann hinter den Titel,
        // sonst ans Ende.
        if (!in_array(self::TAGS_KEY, $order, true)) {
            $anchor = array_search('subtitle', $order, true);
            if ($anchor === false) {
                $anchor = array_search('title', $order, true);
            }

            array_splice($order, $anchor === false ? count($order) : (int) $anchor + 1, 0, [self::TAGS_KEY]);
        }

        return $order;
    }

    /**
     * @param string[] $order
     */
    public static function isValidOrder(array $order): bool
    {
        return count($order) === count(self::ELEMENT_KEYS)
            && count($order) === count(array_unique($order))
            && array_diff(self::ELEMENT_KEYS, $order) === [];
    }
}
