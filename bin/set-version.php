<?php

/**
 * Setzt die Version an allen Stellen: "Version:" und CTP_VERSION in
 * churchtools-plugin.php, "Stable tag:" in readme.txt, danach die
 * Uebersetzungsvorlage (bin/make-pot.sh) und update.json
 * (bin/make-update-json.php).
 *
 * Die Texte bleiben Handarbeit: Der Abschnitt in CHANGELOG.md und der unter
 * "== Changelog ==" in readme.txt muessen vorher stehen. Geprueft wird alles,
 * bevor irgendetwas geschrieben wird - fehlt etwas, bleibt jede Datei, wie sie
 * ist. Die bisherige Version ist erlaubt, damit man nach einer Textkorrektur
 * erneut aufrufen kann.
 *
 * Aufruf: php bin/set-version.php X.Y.Z [wurzel] [--files-only]
 *
 * --files-only laesst die beiden Folgeskripte aus (fuer die Tests).
 */

declare(strict_types=1);

const USAGE = "Aufruf: php bin/set-version.php X.Y.Z [wurzel] [--files-only]\n";

/** @param list<string> $messages */
function abort(array $messages): never
{
    fwrite(STDERR, implode("\n", $messages) . "\n");
    exit(1);
}

$filesOnly = false;
$arguments = [];
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--files-only') {
        $filesOnly = true;
    } elseif (str_starts_with($argument, '-')) {
        fwrite(STDERR, USAGE);
        exit(1);
    } else {
        $arguments[] = $argument;
    }
}

if (count($arguments) < 1 || count($arguments) > 2) {
    fwrite(STDERR, USAGE);
    exit(1);
}

$version = $arguments[0];
if (!preg_match('/^\d+\.\d+\.\d+$/D', $version)) {
    abort(["\"{$version}\" ist keine Version der Form X.Y.Z."]);
}

$root = realpath($arguments[1] ?? dirname(__DIR__));
if ($root === false) {
    abort(['Verzeichnis nicht gefunden.']);
}

$problems = [];

$contents = [];
foreach (['churchtools-plugin.php', 'readme.txt', 'CHANGELOG.md'] as $file) {
    $content = is_readable("{$root}/{$file}") ? file_get_contents("{$root}/{$file}") : false;
    if ($content === false) {
        $problems[] = "{$file} ist nicht lesbar.";
        continue;
    }
    // Vorher pruefen, damit nicht die erste Datei neu ist und die zweite scheitert.
    if ($file !== 'CHANGELOG.md' && !is_writable("{$root}/{$file}")) {
        $problems[] = "{$file} ist nicht beschreibbar.";
    }
    $contents[$file] = $content;
}

if ($problems !== []) {
    abort($problems);
}

/*
 * Die drei Stellen. Jedes Muster muss genau einmal treffen; ersetzt wird nur
 * der Wert, Abstaende und Zeilenenden bleiben.
 */
$places = [
    ['churchtools-plugin.php', '"Version:" im Plugin-Kopf', '/^([ \t]*\*[ \t]*Version:[ \t]*)([^\s]+)/m'],
    ['churchtools-plugin.php', "define('CTP_VERSION', …)", "/(define\(\s*'CTP_VERSION',\s*')([^'\r\n]*)(?=')/"],
    ['readme.txt', '"Stable tag:"', '/^(Stable tag:[ \t]*)([^\s]+)/m'],
];

$updated = $contents;
foreach ($places as [$file, $label, $pattern]) {
    $count = preg_match_all($pattern, $contents[$file], $matches);
    if ($count !== 1) {
        $problems[] = "{$file}: {$label} muss genau einmal vorkommen, gefunden: {$count}.";
        continue;
    }

    if ($label === '"Version:" im Plugin-Kopf' && version_compare($version, $matches[2][0], '<')) {
        $problems[] = "{$version} ist kleiner als die jetzige Version {$matches[2][0]}.";
    }

    $updated[$file] = (string) preg_replace_callback(
        $pattern,
        static fn (array $match): string => $match[1] . $version,
        $updated[$file]
    );
}

$quoted = preg_quote($version, '/');

// Der oberste Abschnitt, nicht irgendeiner: Ihn zeigt das Plugin als neuesten.
if (!preg_match('/^## \[.*?(?=^## \[|^\[[^\]\r\n]+\]: |\z)/ms', $contents['CHANGELOG.md'], $section)) {
    $problems[] = 'CHANGELOG.md hat keinen Versionsabschnitt.';
} elseif (!preg_match('/\A## \[' . $quoted . '\] - (\d{4})-(\d{2})-(\d{2})[ \t\r]*$/m', $section[0], $date)) {
    $problems[] = "CHANGELOG.md: Der oberste Abschnitt muss \"## [{$version}] - JJJJ-MM-TT\" heißen.";
} else {
    if (!checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
        $problems[] = "CHANGELOG.md: {$date[1]}-{$date[2]}-{$date[3]} ist kein Datum.";
    }
    // Dieselbe Form, die VersionConsistencyTest in update.json wiederfinden will.
    if (!preg_match('/^- \*\*.+?\*\*/m', $section[0])) {
        $problems[] = "CHANGELOG.md: Der Abschnitt für {$version} hat keinen Eintrag der Form \"- **Kurz.** Text\".";
    }
}

// Nur unter "== Changelog ==": "Upgrade Notice" steht davor und hat gleichnamige Abschnitte.
if (!preg_match('/^== Changelog ==[ \t\r]*$(.*?)(?=^== .+ ==[ \t\r]*$|\z)/ms', $contents['readme.txt'], $changelog)) {
    $problems[] = 'readme.txt hat keinen Abschnitt "== Changelog ==".';
} elseif (!preg_match('/^= ' . $quoted . ' =[ \t\r]*$(.*?)(?=^= |\z)/ms', $changelog[1], $entry)) {
    $problems[] = "readme.txt: Unter \"== Changelog ==\" fehlt der Abschnitt \"= {$version} =\".";
} elseif (!preg_match('/^\* [ \t]*\S/m', $entry[1])) {
    $problems[] = "readme.txt: Der Abschnitt \"= {$version} =\" unter \"== Changelog ==\" hat keine Zeile mit \"* \".";
}

if ($problems !== []) {
    $problems[] = 'Nichts geändert.';
    abort($problems);
}

foreach ($updated as $file => $content) {
    if ($content === $contents[$file]) {
        continue;
    }
    if (file_put_contents("{$root}/{$file}", $content) !== strlen($content)) {
        abort(["{$file} konnte nicht geschrieben werden."]);
    }
}

echo "Version {$version} gesetzt.\n";

if ($filesOnly) {
    exit(0);
}

$commands = [
    escapeshellarg("{$root}/bin/make-pot.sh"),
    escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("{$root}/bin/make-update-json.php") . ' ' . escapeshellarg($root),
];

$retry = 'php ' . escapeshellarg(__FILE__) . " {$version}" . (isset($arguments[1]) ? ' ' . escapeshellarg($root) : '');
foreach ($commands as $command) {
    passthru($command, $status);
    if ($status !== 0) {
        // Der ganze Aufruf, nicht nur der gescheiterte Teil: Sonst bliebe
        // nach einem Fehler in make-pot.sh die alte update.json stehen.
        fwrite(STDERR, "Fehlgeschlagen: {$command}\nDanach alles wiederholen: {$retry}\n");
        exit($status);
    }
}

echo "\nNoch zu tun:\n";
echo "- Stand-Zeile in plan.md anpassen.\n";
echo "- \"Upgrade Notice\" in readme.txt nur, wenn Nutzer etwas wissen oder tun müssen.\n";
echo "- composer test\n";
