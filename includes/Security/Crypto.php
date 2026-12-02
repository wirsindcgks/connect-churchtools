<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Security;

/**
 * Verschluesselt das eine Geheimnis dieses Plugins, den ChurchTools-API-Key,
 * fuer die Ablage in der Datenbank.
 *
 * Seit dem Sicherheits-Review vom 2026-09-14 mit libsodium
 * (`crypto_secretbox`, XSalsa20-Poly1305): verschluesselt *und*
 * authentifiziert - ein veraenderter Ciphertext entschluesselt sich nicht zu
 * irgendetwas, sondern gar nicht. Die Fassung davor (AES-256-CBC ohne MAC,
 * Praefix `ctp1:` oder keins) liest das Plugin seit 2.0.0 nicht mehr; 1.27.0
 * bis 1.39.0 haben sie bei jedem Update umgeschrieben. Ein solcher Wert gilt
 * als nicht lesbar (ApiKey::isOutdatedFormat()).
 * PHP bringt sodium seit 7.2 mit; wo die Erweiterung fehlt (die lokale
 * XAMPP-Testumgebung ist so ein Fall), stellt WordPress dieselben Funktionen
 * ueber sodium_compat bereit.
 *
 * Zur Einordnung, was das schuetzt: Der Schluessel kommt aus `AUTH_KEY` in
 * wp-config.php. Fliesst nur die Datenbank ab (ein Backup, eine SQL-Injection
 * in einem anderen Plugin), bleibt der Key geheim; wer auch wp-config.php hat,
 * hat beides. Wer das nicht will, legt den Key gar nicht erst in die
 * Datenbank, sondern in die Konstante CTP_API_KEY (siehe ApiKey).
 */
final class Crypto
{
    /**
     * Kennzeichnet einen Ciphertext dieses Plugins, damit ein zweiter
     * Verschluesselungsdurchlauf ueber denselben Wert auffaellt.
     *
     * Anlass ist WordPress selbst: Beim allerersten Schreiben einer Option
     * laeuft ihr Sanitizer zweimal - update_option() sanitisiert, stellt fest,
     * dass es die Option noch gar nicht gibt, und reicht an add_option()
     * weiter, das erneut sanitisiert (wp-includes/option.php). Der zweite
     * Durchlauf sieht damit die Ausgabe des ersten, und ohne dieses Praefix
     * kann SettingsPage::sanitizeSettings() nicht erkennen, dass der API-Key
     * darin bereits verschluesselt ist. Der Token lag danach doppelt
     * verschluesselt in der Datenbank und entschluesselte sich zu base64-Text
     * statt zum Token - ChurchTools antwortete auf jede Anfrage mit
     * "401: No valid token", waehrend der Verbindungstest gruen blieb, weil
     * der den getippten Wert nimmt und nicht den gespeicherten.
     *
     * `ctp2:` ist die sodium-Fassung; die Formen davor liest decrypt() seit
     * 2.0.0 nicht mehr.
     */
    private const PREFIX = 'ctp2:';

    /**
     * Kontext der Schluesselableitung. `AUTH_KEY` benutzt WordPress selbst
     * (fuer die Anmelde-Cookies); ein Hash darueber ohne eigenen Kontext, wie
     * in der alten Fassung, waere derselbe Schluessel, den jedes andere Plugin
     * mit derselben Idee ableitet.
     */
    private const KDF_CONTEXT = 'churchtools-plugin/api-key/v2';

    public static function encrypt(string $plaintext): string
    {
        if ($plaintext === '') {
            return '';
        }

        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = sodium_crypto_secretbox($plaintext, $nonce, self::key());

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Transportkodierung eines Ciphertexts fuer eine Textspalte, keine Verschleierung von Code.
        return self::PREFIX . base64_encode($nonce . $box);
    }

    /**
     * Der Klartext, oder '' - bei einem fremden, veraenderten, mit einem
     * anderen `AUTH_KEY` oder in der Fassung vor 1.27.0 verschluesselten Wert.
     */
    public static function decrypt(string $encoded): string
    {
        if (!self::isCiphertext($encoded)) {
            return '';
        }

        return self::decryptCurrent(substr($encoded, strlen(self::PREFIX)));
    }

    /**
     * Ob dieser Wert von encrypt() stammt.
     *
     * Bewusst ausschliesslich am Praefix erkannt und nicht an einem
     * Probe-Entschluesseln: Ein ChurchTools-Token besteht aus Hex-Zeichen und
     * ist damit selbst gueltiges base64, das mit rund 1:256 zufaellig eine
     * gueltige PKCS7-Fuellung ergibt. Wer daraufhin "ist schon verschluesselt"
     * antwortet, legt diesen Token im Klartext in die Datenbank - ein
     * Fehlalarm hier ist teurer als das doppelte Verschluesseln, das diese
     * Pruefung verhindern soll.
     */
    public static function isCiphertext(string $value): bool
    {
        return str_starts_with($value, self::PREFIX);
    }

    private static function decryptCurrent(string $encoded): string
    {
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- siehe encrypt().
        $data = base64_decode($encoded, true);

        if ($data === false || strlen($data) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return '';
        }

        $nonce = substr($data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $box = substr($data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        try {
            $plaintext = sodium_crypto_secretbox_open($box, $nonce, self::key());
        } catch (\SodiumException) {
            return '';
        }

        return $plaintext === false ? '' : $plaintext;
    }

    private static function key(): string
    {
        return hash_hkdf('sha256', self::secret(), SODIUM_CRYPTO_SECRETBOX_KEYBYTES, self::KDF_CONTEXT);
    }

    private static function secret(): string
    {
        // Derived from the site's own AUTH_KEY salt, so the encrypted value is only
        // decryptable on this WordPress install (e.g. not after copying the DB elsewhere).
        return defined('AUTH_KEY') && AUTH_KEY !== '' ? AUTH_KEY : wp_salt('auth');
    }
}
