<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Admin;

use ChurchToolsPlugin\Security\ApiKey;
use ChurchToolsPlugin\Security\Crypto;
use ChurchToolsPlugin\Settings;

/**
 * Instanz und API-Key, wie sie aus dem Formular kommen: was getestet und was
 * gespeichert wird.
 */
final class ConnectionInput
{
    /**
     * The "Verbindung testen" / "Kalender laden" buttons should test whatever is
     * currently typed into the instance/API-key fields — including a value the
     * admin hasn't clicked "Speichern" for yet — falling back to the stored value
     * only where a field was left empty (mirrors the same "empty means keep
     * existing" rule SettingsSanitizer::sanitize() uses when saving the API key).
     *
     * Mit einer Ausnahme (Sicherheits-Review 2026-09-14): Der gespeicherte Key
     * geht nur an die gespeicherte Instanz. Vorher liess sich eine andere
     * Instanz eintippen und der gespeicherte Key dazunehmen - er ging dann an
     * einen fremden ChurchTools-Host, und wer dort mitliest, hatte ihn.
     * Wer eine andere Instanz testen will, tippt deren Key mit ein.
     *
     * @return array{instance: string, api_key: string, base_url: string, error: string}
     */
    public static function effective(): array
    {
        $stored = Settings::get();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every caller runs check_ajax_referer() before reaching this helper.
        $typed = (string) wp_unslash($_POST['instance'] ?? '');
        $instance = self::parseInstance($typed);
        if ($instance === null) {
            // Kein Rueckfall auf die gespeicherte Instanz: Getestet wuerde
            // sonst eine andere als die eingetippte.
            return [
                'instance' => '',
                'api_key' => '',
                'base_url' => '',
                'error' => self::invalidInstanceMessage($typed),
            ];
        }

        if ($instance === '') {
            $instance = $stored['instance'];
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- see above.
        $apiKey = trim((string) wp_unslash($_POST['api_key'] ?? ''));
        $error = '';

        if ($apiKey === '') {
            if (ApiKey::isConfigured() && $stored['instance'] !== '' && $instance !== $stored['instance']) {
                $error = self::foreignInstanceMessage($stored['instance']);
            } elseif (ApiKey::decryptionFailed()) {
                $error = ApiKey::decryptionErrorMessage();
            } else {
                $apiKey = ApiKey::current();
            }
        }

        if ($error === '' && ($instance === '' || $apiKey === '')) {
            $error = __('Bitte Adresse und API-Key eingeben.', 'churchtools-plugin');
        }

        return [
            'instance' => $instance,
            'api_key' => $error === '' ? $apiKey : '',
            'base_url' => Settings::buildBaseUrl($instance),
            'error' => $error,
        ];
    }

    /**
     * Was gespeichert wird, wenn im Formular ein API-Key steht.
     *
     * Ein bereits verschluesselter Wert wird durchgereicht statt erneut
     * verschluesselt: Beim allerersten Speichern einer Option laeuft dieser
     * Sanitizer zweimal (update_option() sanitisiert und reicht an
     * add_option() weiter, das erneut sanitisiert - siehe Crypto::PREFIX),
     * der zweite Durchlauf bekommt also die Ausgabe des ersten zu sehen. Ohne
     * diese Abfrage lag der Token danach doppelt verschluesselt in der
     * Datenbank, und jede Anfrage an ChurchTools scheiterte mit
     * "401: No valid token" - waehrend "Verbindung testen" gruen blieb, weil
     * der Test den getippten Wert nimmt und nicht den gespeicherten (siehe
     * effective()).
     *
     * Leer heisst weiterhin "bestehenden Wert behalten": Das Feld wird nie mit
     * dem gespeicherten Token vorbefuellt (siehe SettingsPage::renderApiKeyField()), ein
     * Speichern aus einem anderen Tab darf ihn also nicht loeschen.
     */
    private static function apiKeyToStore(string $submitted, string $existing): string
    {
        if ($submitted === '') {
            return $existing;
        }

        return Crypto::isCiphertext($submitted) ? $submitted : Crypto::encrypt($submitted);
    }

    /**
     * Accepts either a bare instance name ("musterkirche") or a full URL a user
     * might paste by habit ("https://musterkirche.church.tools/") and normalizes
     * both to "musterkirche". Unter den uebrigen Domains aus
     * Settings::INSTANCE_DOMAINS bleibt der ganze Host stehen
     * ("musterkirche.krz.tools").
     *
     * Alles andere wird abgelehnt statt zurechtgestutzt: Aus "example.org"
     * machte das Streichen unpassender Zeichen die Instanz "exampleorg", und
     * der naechste Abgleich ging an eine fremde Adresse.
     *
     * @return string|null '' fuer ein leeres Feld, null fuer keinen Instanznamen.
     */
    public static function parseInstance(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        // Ein Pfad darf nur hinter der vollen Adresse stehen, ein nackter Name
        // hoechstens einen Schraegstrich am Ende tragen.
        if (preg_match('~^(?:https?://)?([a-z0-9-]+)/?\z~i', $raw, $matches) === 1) {
            return Settings::instanceFromHost($matches[1] . '.church.tools');
        }

        return preg_match('~^(?:https?://)?([a-z0-9.-]+)(?:[/?#].*)?\z~i', $raw, $matches) === 1
            ? Settings::instanceFromHost($matches[1])
            : null;
    }

    public static function invalidInstanceMessage(string $raw): string
    {
        return sprintf(
            /* translators: %s: what was typed into the instance field */
            __('„%s“ ist keine ChurchTools-Adresse. Sie lautet name.church.tools oder name.krz.tools.', 'churchtools-plugin'),
            mb_substr(sanitize_text_field($raw), 0, 100)
        );
    }

    private static function foreignInstanceMessage(string $storedInstance): string
    {
        return sprintf(
            /* translators: %s: host name of the stored ChurchTools instance */
            __('Der hinterlegte API-Key gehört zu „%s“ und wird an keine andere Adresse geschickt. Für eine andere Adresse bitte deren Key mit eingeben.', 'churchtools-plugin'),
            Settings::instanceHost($storedInstance)
        );
    }

    /**
     * Instanz und Key werden als Paar gespeichert: Ein Key geht nur an die
     * Instanz, fuer die er eingegeben wurde - dieselbe Grenze wie in
     * effective(), sonst haette das Speichern sie umgangen und der
     * naechste Abgleich den Key an die neue Adresse geschickt.
     *
     * - Kein Instanzname: Beides bleibt, auch ein mitgetippter Key gilt nicht
     *   (er gehoert zur vertippten Instanz, nicht zur bisherigen). Ohne
     *   bisherige Instanz ist er unverfaenglich und bleibt erhalten.
     * - Andere Instanz ohne ihren Key: Beides bleibt. Ein Key aus der
     *   Serverkonfiguration ist ausgenommen, ihn kann das Formular nicht
     *   mitschicken; ein daneben gespeicherter entfaellt.
     * - Geleertes Feld: Der gespeicherte Key geht mit, sonst bekaeme ihn die
     *   naechste Instanz, die jemand eintraegt.
     *
     * Beim allerersten Speichern laeuft der Sanitizer zweimal (siehe
     * apiKeyToStore()); der zweite Durchlauf sieht die Ausgabe des ersten und
     * meldet deshalb nicht noch einmal.
     *
     * @return array{instance: string, api_key: string}
     */
    public static function toStore(array $input, array $existing): array
    {
        $kept = ['instance' => $existing['instance'], 'api_key' => $existing['api_key']];
        $submittedKey = trim((string) ($input['api_key'] ?? ''));
        // Der gespeicherte Wert selbst ist keine Eingabe.
        $hasNewKey = $submittedKey !== '' && $submittedKey !== $existing['api_key'];
        $apiKey = self::apiKeyToStore($submittedKey, $existing['api_key']);

        if (!array_key_exists('instance', $input)) {
            return ['instance' => $existing['instance'], 'api_key' => $apiKey];
        }

        $instance = self::parseInstance((string) $input['instance']);

        if ($instance === null) {
            $message = self::invalidInstanceMessage((string) $input['instance']);

            if ($existing['instance'] === '') {
                self::reportConnectionError($message);

                return ['instance' => '', 'api_key' => $apiKey];
            }

            if ($hasNewKey) {
                $message .= ' ' . __('Auch der eingegebene API-Key wurde nicht übernommen.', 'churchtools-plugin');
            }

            self::reportConnectionError($message);

            return $kept;
        }

        $leavesInstance = $existing['instance'] !== '' && $instance !== $existing['instance'];

        if (!$leavesInstance || $hasNewKey || $existing['api_key'] === '') {
            return ['instance' => $instance, 'api_key' => $apiKey];
        }

        if ($instance !== '' && !ApiKey::isFromConfig()) {
            self::reportConnectionError(self::foreignInstanceMessage($existing['instance']));

            return $kept;
        }

        if ($instance === '') {
            self::reportConnectionError(
                __('Die Verbindung ist getrennt: Mit der Instanz wurde auch der gespeicherte API-Key entfernt.', 'churchtools-plugin'),
                'warning'
            );
        }

        return ['instance' => $instance, 'api_key' => ''];
    }

    /**
     * Ausserhalb des Backends (WP-CLI, Cron) gibt es add_settings_error()
     * nicht. settings_errors() gibt die Meldung ungefiltert aus, deshalb hier
     * escaped.
     */
    private static function reportConnectionError(string $message, string $type = 'error'): void
    {
        if (function_exists('add_settings_error')) {
            add_settings_error(SettingsPage::OPTION_KEY, 'ctp_instance', esc_html($message), $type);
        }
    }
}
