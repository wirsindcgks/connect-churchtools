<?php

declare(strict_types=1);

namespace ChurchToolsPlugin\Tests\Support;

use PDO;

/**
 * Der schmalste $wpdb-Ersatz, mit dem sich eine Abfrage von EventRepository
 * wirklich *ausfuehren* laesst - nicht nur ihr SQL-Text vergleichen.
 *
 * Warum ueberhaupt: tests/bootstrap.php verzichtet bewusst auf wp-phpunit und
 * eine Testdatenbank (siehe dessen Docblock), weshalb alles, was $wpdb
 * anfasst, bisher ungetestet blieb - darunter hasEventsBetween(), die
 * Fensterabfrage hinter dem Leer-Antwort-Schutz. Deren Fehler waeren
 * Grenzfehler (eine Grenze zu viel, eine zu wenig, die falsche Spalte), und
 * genau die faengt ein Vergleich auf den erzeugten SQL-Text nicht: Er sagt
 * nur, dass dasteht, was jemand hingeschrieben hat.
 *
 * SQLite reicht dafuer, weil die geprueften Abfragen nur Vergleiche auf
 * "Y-m-d H:i:s"-Zeichenketten (dort lexikografisch = chronologisch, wie in
 * MySQL auf DATETIME), eine IN-Liste und LIMIT verwenden. Kein Ersatz fuer
 * echte Integrationstests und bewusst nicht dazu ausgebaut: Was hier fehlt
 * (ON DUPLICATE KEY UPDATE, Zeitzonen), gehoert in eine echte
 * WordPress-Testumgebung, nicht in eine Nachbildung davon.
 *
 * CONCAT kennen aeltere SQLite-Versionen nicht (deleteOrphans() baut damit
 * seinen Schluessel); es ist deshalb im Konstruktor als Funktion registriert.
 */
final class SqliteWpdb
{
    public string $prefix = 'wp_';

    public string $options = 'wp_options';

    public string $postmeta = 'wp_postmeta';

    public string $posts = 'wp_posts';

    /**
     * Wie das Feld gleichen Namens am echten $wpdb: wie viele Abfragen bisher
     * gelaufen sind. Gezaehlt werden nur die *lesenden und schreibenden*
     * Aufrufe unten, nicht prepare() und nicht das Befuellen ueber seedEvent()
     * - genau die Abfragen also, die der Produktivcode absetzt.
     *
     * Dafuer da, dass eine Zusage wie „eine Abfrage fuer eine ganze Seite"
     * (siehe EventRepository::seriesCounts()) pruefbar ist statt nur
     * behauptet. Das N+1-Muster hat in diesem Plugin schon einmal 55 Abfragen
     * aus 5 gemacht.
     */
    public int $num_queries = 0;

    /** Schreibende Anweisungen mit diesem Text schlagen fehl, wie bei voller Datenbank. */
    public string $rejectContaining = '';

    private PDO $pdo;

    private int $nextEventId = 0;

    public function __construct()
    {
        $concat = static fn (...$parts): string => implode('', array_map('strval', $parts));

        // Ab PHP 8.4 ist sqliteCreateFunction() veraltet; dort liefert Pdo\Sqlite createFunction().
        if (class_exists(\Pdo\Sqlite::class)) {
            $this->pdo = \Pdo\Sqlite::connect('sqlite::memory:');
            $this->pdo->createFunction('CONCAT', $concat);
        } else {
            $this->pdo = new PDO('sqlite::memory:');
            $this->pdo->sqliteCreateFunction('CONCAT', $concat);
        }

        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Nur die Spalten, welche die hier geprueften Abfragen lesen - die
        // uebrigen aus Installer::createTables() wuerden nichts entscheiden.
        // Nur so viel von wp_options, wie Sync\RunLock braucht: der eindeutige
        // Schluessel auf option_name ist dort die ganze Sperre.
        $this->pdo->exec(
            'CREATE TABLE `wp_options` (
                option_id INTEGER PRIMARY KEY AUTOINCREMENT,
                option_name TEXT NOT NULL UNIQUE,
                option_value TEXT NOT NULL,
                autoload TEXT NOT NULL DEFAULT \'yes\'
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE `wp_ctp_events` (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ct_event_id INTEGER NOT NULL,
                ct_calendar_id INTEGER NOT NULL,
                start_date TEXT NOT NULL,
                end_date TEXT NOT NULL,
                attachment_id INTEGER NULL,
                title TEXT NOT NULL DEFAULT \'\',
                base_title TEXT NOT NULL DEFAULT \'\',
                subtitle TEXT NOT NULL DEFAULT \'\',
                location TEXT NOT NULL DEFAULT \'\',
                description TEXT NULL,
                all_day INTEGER NOT NULL DEFAULT 0,
                location_at_church INTEGER NOT NULL DEFAULT 0,
                location_data TEXT NULL,
                image_url TEXT NULL,
                signup_group_id INTEGER NOT NULL DEFAULT 0,
                tag_ids TEXT NOT NULL DEFAULT \'\',
                link_url TEXT NOT NULL DEFAULT \'\',
                created_at TEXT NOT NULL DEFAULT \'\',
                updated_at TEXT NOT NULL DEFAULT \'\'
            )'
        );

        // Nur fuer EventRepository::orphanedAttachmentIds().
        $this->pdo->exec('CREATE TABLE `wp_postmeta` (post_id INTEGER NOT NULL, meta_key TEXT NOT NULL)');

        // Fuer die Einbindungssuche von Admin\SetupChecklist.
        $this->pdo->exec(
            'CREATE TABLE `wp_posts` (
                ID INTEGER PRIMARY KEY AUTOINCREMENT,
                post_status TEXT NOT NULL,
                post_content TEXT NOT NULL
            )'
        );

        // Fuer Db\LogRepository (siehe LogRepositoryTest) - dieselben Spalten
        // wie Db\Installer::createLogTable(), id statt AUTO_INCREMENT als
        // INTEGER PRIMARY KEY (SQLite-Aequivalent).
        $this->pdo->exec(
            'CREATE TABLE `wp_ctp_log` (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                logged_at TEXT NOT NULL,
                level TEXT NOT NULL,
                area TEXT NOT NULL,
                message TEXT NOT NULL,
                context TEXT NULL
            )'
        );
    }

    /**
     * Legt eine Protokollzeile direkt an, ohne ueber Log/LogRepository zu
     * gehen - fuer Tests, die einen bestimmten Zeitstempel brauchen (etwa
     * LogRepository::prune() an der Altersgrenze), statt immer die aktuelle
     * Zeit zu bekommen wie insert() sie schreibt.
     */
    public function seedLogEntry(
        string $loggedAt,
        string $level = 'info',
        string $area = 'events',
        string $message = 'Testeintrag',
        string $context = ''
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO `wp_ctp_log` (logged_at, level, area, message, context) VALUES (?, ?, ?, ?, ?)'
        );

        $statement->execute([$loggedAt, $level, $area, $message, $context]);
    }

    public function countLogRows(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(1) FROM `wp_ctp_log`')->fetchColumn();
    }

    /**
     * Legt eine Vorkommnis-Zeile an. $ctEventId ist nur dort interessant, wo
     * eine Terminserie mehrere Zeilen haben soll (Bildzuordnung), sonst
     * bekommt jede Zeile ihre eigene.
     */
    public function seedEvent(
        int $calendarId,
        string $startDate,
        string $endDate,
        ?int $attachmentId = null,
        ?int $ctEventId = null,
        array $text = []
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO `wp_ctp_events`
                (ct_event_id, ct_calendar_id, start_date, end_date, attachment_id, title, subtitle, location, updated_at, tag_ids)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $statement->execute([
            $ctEventId ?? ++$this->nextEventId,
            $calendarId,
            $startDate,
            $endDate,
            $attachmentId,
            $text['title'] ?? '',
            $text['subtitle'] ?? '',
            $text['location'] ?? '',
            // Wann der Abgleich die Zeile zuletzt angefasst hat - die Angabe,
            // die als <lastmod> in der Termin-Sitemap steht (EventSitemap).
            $text['updated_at'] ?? '',
            // Die Tags in der Form der Spalte (Sync\TagList::encodeIds()).
            $text['tag_ids'] ?? '',
        ]);
    }

    /**
     * Wie $wpdb->esc_like(): maskiert die LIKE-Metazeichen, damit ein Suchwort
     * mit "%" oder "_" als Text und nicht als Muster gilt.
     *
     * Nur da, damit die Suchabfrage hier überhaupt laufen kann - *ob* die
     * Maskierung wirkt, lässt sich mit SQLite nicht pruefen: MySQL nimmt den
     * Backslash in LIKE von sich aus als Escape-Zeichen, SQLite nur mit einem
     * ESCAPE-Zusatz, den die Abfrage (richtigerweise) nicht mitbringt. Ein
     * Test darauf würde hier also das Gegenteil dessen belegen, was in
     * Produktion passiert.
     */
    public function esc_like(string $text): string
    {
        return addcslashes($text, '_%\\');
    }

    /**
     * Legt eine Zeile mit beliebigen Spalten an - fuer Abfragen, die mehr
     * vergleichen als seedEvent() kennt (EventRepository::unchangedSince()).
     *
     * @param array<string, int|string|null> $columns
     */
    public function seedRow(array $columns): void
    {
        $names = implode(', ', array_keys($columns));
        $marks = implode(', ', array_fill(0, count($columns), '?'));

        $this->pdo->prepare("INSERT INTO `wp_ctp_events` ({$names}) VALUES ({$marks})")
            ->execute(array_values($columns));
    }

    /** Der eindeutige Schluessel der echten Tabelle - nur fuer Tests, die einen Abgleich speichern. */
    public function addOccurrenceKey(): void
    {
        $this->pdo->exec('CREATE UNIQUE INDEX ct_event_occurrence ON `wp_ctp_events` (ct_event_id, start_date)');
    }

    public function countRows(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(1) FROM `wp_ctp_events`')->fetchColumn();
    }

    /**
     * Setzt die Platzhalter ein wie $wpdb->prepare(): %i als Bezeichner, %s
     * zitiert, %d als Ganzzahl. Bewusst kein Nachbau der Sonderfaelle von
     * WordPress (%%, Platzhalter in Zeichenketten) - keine der geprueften
     * Abfragen enthaelt so etwas.
     */
    public function prepare(string $query, ...$args): string
    {
        $index = 0;

        return (string) preg_replace_callback(
            '/%[isd]/',
            function (array $match) use ($args, &$index): string {
                $value = $args[$index] ?? null;
                $index++;

                return match ($match[0]) {
                    '%i' => '`' . str_replace('`', '``', (string) $value) . '`',
                    '%d' => (string) (int) $value,
                    default => $this->pdo->quote((string) $value),
                };
            },
            $query
        );
    }

    public function seedPost(string $content, string $status = 'publish'): void
    {
        $this->pdo->prepare('INSERT INTO `wp_posts` (post_status, post_content) VALUES (?, ?)')
            ->execute([$status, $content]);
    }

    /**
     * @return string|null
     */
    public function get_var(string $query)
    {
        $this->num_queries++;

        // Nur fuer die Suche in wp_posts: MySQL nimmt den Backslash in LIKE von
        // sich aus als Escape-Zeichen, SQLite nur mit ESCAPE (siehe esc_like()).
        if (str_contains($query, '`wp_posts`')) {
            $query = (string) preg_replace("/LIKE ('(?:[^']|'')*')/", "LIKE $1 ESCAPE '\\'", $query);
        }
        $value = $this->pdo->query($query)->fetchColumn();

        return $value === false ? null : (string) $value;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function get_results(string $query, string $output = 'OBJECT'): array
    {
        $this->num_queries++;

        return $this->pdo->query($query)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null */
    public function get_row(string $query, string $output = 'OBJECT'): ?array
    {
        return $this->get_results($query, $output)[0] ?? null;
    }

    /** @return array<int, string> */
    public function get_col(string $query): array
    {
        $this->num_queries++;

        return array_map('strval', $this->pdo->query($query)->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Wie $wpdb->query(): false, wenn die Datenbank die Anweisung ablehnt.
     *
     * @return int|false
     */
    public function query(string $query)
    {
        $this->num_queries++;

        if ($this->rejectContaining !== '' && str_contains($query, $this->rejectContaining)) {
            return false;
        }

        // Der Upsert des Abgleichs in der Schreibweise von SQLite.
        if (str_contains($query, 'ON DUPLICATE KEY UPDATE')) {
            [$insert, $update] = explode('ON DUPLICATE KEY UPDATE', $query, 2);
            $query = $insert . 'ON CONFLICT (ct_event_id, start_date) DO UPDATE SET'
                . preg_replace('/= VALUES\((\w+)\)/', '= excluded.$1', $update);
        }

        // MySQL schreibt INSERT IGNORE, SQLite INSERT OR IGNORE - dieselbe Bedeutung.
        $query = (string) preg_replace('/^\s*INSERT IGNORE\b/i', 'INSERT OR IGNORE', $query);

        return $this->pdo->exec($query);
    }
}
