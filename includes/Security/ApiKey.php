<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Security;

/**
 * Woher der ChurchTools-API-Key kommt und ob er brauchbar ist - die eine
 * Stelle, die Sync, Gruppen-Sync, Backend und Hinweise danach fragen.
 *
 * Zwei Quellen, in dieser Rangfolge:
 *
 * 1. Die Konstante `CTP_API_KEY` in wp-config.php oder eine Umgebungsvariable
 *    gleichen Namens. Dann liegt das Geheimnis gar nicht in der Datenbank,
 *    und ein Datenbank-Backup traegt es nicht mit (Sicherheits-Review
 *    2026-09-14).
 * 2. Der verschluesselte Wert in `ctp_settings['api_key']` (siehe Crypto).
 *
 * Ohne Key fragt das Plugin ChurchTools gar nicht - einen anonymen Weg gibt es
 * seit dem 2026-09-14 nicht mehr (Api\Client::send()).
 */
final class ApiKey
{
    public const CONSTANT = 'CTP_API_KEY';

    private const SETTINGS_OPTION = 'ctp_settings';

    /**
     * Der Key aus der Serverkonfiguration, oder ''.
     */
    public static function fromConfig(): string
    {
        if (defined(self::CONSTANT)) {
            $value = constant(self::CONSTANT);

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        $env = getenv(self::CONSTANT);

        return is_string($env) ? trim($env) : '';
    }

    public static function isFromConfig(): bool
    {
        return self::fromConfig() !== '';
    }

    /** Der verschluesselt gespeicherte Wert, wie er in der Option steht. */
    public static function storedCiphertext(): string
    {
        $settings = get_option(self::SETTINGS_OPTION, []);

        return is_array($settings) && is_string($settings['api_key'] ?? null) ? $settings['api_key'] : '';
    }

    /**
     * Ob ueberhaupt ein Key eingerichtet ist - lesbar oder nicht. Die Frage
     * hinter „fehlt" im Backend, im Unterschied zu „nicht lesbar".
     */
    public static function isConfigured(): bool
    {
        return self::isFromConfig() || self::storedCiphertext() !== '';
    }

    /**
     * Der Key im Klartext, oder '' - wenn keiner eingerichtet ist oder der
     * gespeicherte sich nicht entschluesseln laesst.
     */
    public static function current(): string
    {
        $fromConfig = self::fromConfig();

        return $fromConfig !== '' ? $fromConfig : self::decryptStored(self::storedCiphertext());
    }

    public static function isUsable(): bool
    {
        return self::current() !== '';
    }

    /**
     * Hinterlegt, aber nicht mehr lesbar - das Zeichen einer Aenderung von
     * `AUTH_KEY` (Salts rotiert, Server gewechselt, Backup in eine frische
     * Installation). Ein Key aus der Konfiguration kann das nicht sein.
     */
    public static function decryptionFailed(): bool
    {
        return !self::isFromConfig() && self::storedCiphertext() !== '' && self::current() === '';
    }

    /**
     * Gespeichert in der Verschluesselung vor 1.27.0, die 2.0.0 nicht mehr
     * liest. 1.27.0 bis 1.39.0 haben sie bei jedem Update umgeschrieben; uebrig
     * bleibt sie nur auf einer Website, die direkt von einer aelteren Version
     * auf 2.x springt. Dann hilft nur Neu-Eintragen - und das soll die Meldung
     * auch so sagen, statt AUTH_KEY zu verdaechtigen.
     */
    public static function isOutdatedFormat(): bool
    {
        $ciphertext = self::storedCiphertext();

        return !self::isFromConfig() && $ciphertext !== '' && !Crypto::isCiphertext($ciphertext);
    }

    public static function decryptionErrorMessage(): string
    {
        if (self::isOutdatedFormat()) {
            return __('Der gespeicherte API-Key stammt aus einer Version vor 1.27.0 und wird seit 2.0.0 nicht mehr gelesen – bitte unter „Einstellungen → Verbindung“ neu eingeben.', 'churchtools-plugin');
        }

        return __('Der gespeicherte API-Key lässt sich nicht mehr entschlüsseln (z. B. nach einer Änderung von AUTH_KEY) – bitte unter „Einstellungen → Verbindung“ neu eingeben.', 'churchtools-plugin');
    }

    /**
     * Die Meldung, wenn gar kein brauchbarer Key da ist - fuer Laeufe, die
     * sonst still nichts taeten.
     */
    public static function unusableMessage(): string
    {
        return self::decryptionFailed()
            ? self::decryptionErrorMessage()
            : __('Kein API-Key hinterlegt – bitte unter „Einstellungen → Verbindung“ eintragen.', 'churchtools-plugin');
    }

    /**
     * Der gespeicherte Token, entschluesselt - oder '', wenn dabei nichts
     * Brauchbares herauskommt.
     */
    private static function decryptStored(string $ciphertext): string
    {
        $decrypted = Crypto::decrypt($ciphertext);

        return self::isPlausible($decrypted) ? $decrypted : '';
    }

    /**
     * Zweite Sicherung vor dem Authorization-Header: Nur ein druckbarer,
     * kurzer Wert geht an ChurchTools. Bei der authentifizierten
     * Verschluesselung kommt Binaermuell praktisch nicht mehr vor; die Pruefung
     * kostet nichts und haelt den Header sauber, falls doch.
     */
    private static function isPlausible(string $token): bool
    {
        return $token !== '' && strlen($token) <= 512 && ctype_print($token);
    }
}
