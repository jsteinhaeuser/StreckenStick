<?php
/**
 * StreckenStick – Startprogramm fuer Mac und Windows.
 *
 * Startet den eingebauten PHP-Webserver auf einem freien Port nur fuer diesen Rechner (127.0.0.1),
 * oeffnet den Browser und beendet den Server wieder, wenn in der App "Beenden" gewaehlt wird
 * oder der Browser laengere Zeit keinen Kontakt mehr hatte.
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

const OHNE_KONTAKT_MINUTEN = 20;
const WINDOWS = PHP_OS_FAMILY === 'Windows';
const OHNE_SCHREIBRECHT = 'Mögliche Gründe: Der Stick ist schreibgeschützt oder voll, oder der StreckenStick liegt in einem'
    . PHP_EOL . 'geschützten Ordner wie "C:\\Programme". Dann bitte den ganzen Ordner z. B. nach "C:\\StreckenStick" verschieben.';

function sag(string $text = ''): void
{
    echo $text, PHP_EOL;
}

function abbruch(string $text): never
{
    sag();
    sag('FEHLER: ' . $text);
    sag();
    exit(1);
}

function antwortet(int $port): bool
{
    $s = @fsockopen('127.0.0.1', $port, $nr, $txt, 0.5);
    if ($s === false) {
        return false;
    }
    fwrite($s, "GET /api.php?a=ping HTTP/1.0\r\nHost: 127.0.0.1\r\n\r\n");
    stream_set_timeout($s, 2);
    $antwort = (string) fread($s, 512);
    fclose($s);
    return str_contains($antwort, '200');
}

function browser_oeffnen(string $url): void
{
    if (getenv('FB_KEIN_BROWSER') === '1') {
        return; // nur fuer Tests
    }
    if (WINDOWS) {
        pclose(popen('start "" "' . $url . '"', 'r'));
    } elseif (PHP_OS_FAMILY === 'Darwin') {
        exec('open ' . escapeshellarg($url) . ' >/dev/null 2>&1 &');
    } else {
        exec('xdg-open ' . escapeshellarg($url) . ' >/dev/null 2>&1 &');
    }
}

$stick = dirname(__DIR__);
$system = __DIR__;
$app = $system . DIRECTORY_SEPARATOR . 'app';
$daten = getenv('FB_DATEN') ?: $stick . DIRECTORY_SEPARATOR . 'Daten'; // FB_DATEN nur fuer Tests
$laeuft = $daten . DIRECTORY_SEPARATOR . '.laeuft';
$kontakt = $daten . DIRECTORY_SEPARATOR . '.kontakt';
$stopp = $daten . DIRECTORY_SEPARATOR . '.stopp';

sag('==============================================');
sag('  StreckenStick – das Fahrtenbuch zum Mitnehmen');
sag('==============================================');
sag();

// Liegt der StreckenStick an einem ungeeigneten Ort (Programme, OneDrive, iCloud)?
require $app . '/lib/ort.php';
[$ortArt, $ortText] = speicherort_pruefen($stick, PHP_OS_FAMILY, getenv());
if ($ortArt === 'fehler') {
    abbruch($ortText);
}
if ($ortArt === 'warnung') {
    sag('ACHTUNG: ' . $ortText);
    sag();
    putenv('FB_ORT_HINWEIS=' . str_replace(PHP_EOL, ' ', $ortText));
}

if (!is_dir($daten) && !@mkdir($daten, 0775, true)) {
    abbruch('Der Ordner "Daten" kann nicht angelegt werden in:' . PHP_EOL . '  ' . $stick . PHP_EOL . OHNE_SCHREIBRECHT);
}
$probe = $daten . DIRECTORY_SEPARATOR . '.schreibtest';
if (@file_put_contents($probe, 'ok') === false) {
    abbruch('In diesen Ordner kann nicht geschrieben werden:' . PHP_EOL . '  ' . $daten . PHP_EOL . OHNE_SCHREIBRECHT);
}
@unlink($probe);

// Laeuft der StreckenStick schon (zweiter Doppelklick)? Dann nur den Browser oeffnen.
if (is_file($laeuft)) {
    $alterPort = (int) file_get_contents($laeuft);
    if ($alterPort > 0 && antwortet($alterPort)) {
        sag('Der StreckenStick läuft bereits. Der Browser wird geöffnet.');
        browser_oeffnen("http://127.0.0.1:$alterPort/");
        sleep(2);
        exit(0);
    }
}

putenv('FB_DATEN=' . $daten);
date_default_timezone_set('Europe/Berlin');

// Automatische Sicherung beim Start (nur wenn schon Daten vorhanden sind)
if (is_file($daten . DIRECTORY_SEPARATOR . 'fahrtenbuch.sqlite')) {
    try {
        require $app . '/lib/basis.php';
        require $app . '/lib/fahrten.php';
        $name = sicherung_erstellen();
        sag('Sicherung angelegt: Daten/Sicherungen/' . $name);
    } catch (Throwable $e) {
        sag('Hinweis: Die automatische Sicherung hat nicht geklappt (' . $e->getMessage() . ').');
    }
}

// Freien Port suchen
$sock = @stream_socket_server('tcp://127.0.0.1:0', $nr, $txt);
if ($sock === false) {
    abbruch('Kein freier Netzwerk-Port gefunden: ' . $txt);
}
$port = (int) substr(strrchr((string) stream_socket_get_name($sock, false), ':'), 1);
fclose($sock);

@unlink($stopp);
file_put_contents($kontakt, (string) time());
file_put_contents($laeuft, (string) $port);

$php = PHP_BINARY;
$befehl = [
    $php,
    // Das mitgelieferte PHP braucht keine php.ini; ein installiertes PHP (z. B. bei den Tests) schon
    ...(str_starts_with($php, $system) ? ['-n'] : []),
    '-d', 'date.timezone=Europe/Berlin',
    '-d', 'display_errors=0',
    '-d', 'log_errors=1',
    '-d', 'error_log=' . $daten . DIRECTORY_SEPARATOR . 'fehler.log',
    '-d', 'memory_limit=256M',
    '-d', 'upload_max_filesize=6M',
    '-d', 'post_max_size=8M',
    '-d', 'max_execution_time=120',
    '-d', 'default_socket_timeout=20',
    '-d', 'openssl.cafile=' . $system . DIRECTORY_SEPARATOR . 'cacert.pem',
    '-S', '127.0.0.1:' . $port,
    '-t', $app . DIRECTORY_SEPARATOR . 'public',
    $app . DIRECTORY_SEPARATOR . 'router.php',
];
$null = WINDOWS ? 'NUL' : '/dev/null';
$server = proc_open($befehl, [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $rohre, $app);
if (!is_resource($server)) {
    abbruch('Der Webserver konnte nicht gestartet werden.');
}

$bereit = false;
for ($i = 0; $i < 50 && !$bereit; $i++) {
    usleep(200_000);
    $bereit = antwortet($port);
}
if (!$bereit) {
    proc_terminate($server);
    abbruch('Der Webserver antwortet nicht.');
}

$url = "http://127.0.0.1:$port/";
sag('Der StreckenStick läuft. Der Browser wird geöffnet …');
sag();
sag('Falls sich kein Browserfenster öffnet, bitte diese Adresse');
sag('im Browser eingeben:  ' . $url);
sag();
sag('Bitte DIESES FENSTER OFFEN LASSEN, solange du den StreckenStick nutzt.');
sag('Zum Schluss in der App oben rechts auf "Beenden" klicken.');
sag();
browser_oeffnen($url);

$grund = '';
while (true) {
    sleep(2);
    clearstatcache();
    $st = proc_get_status($server);
    if (!$st['running']) {
        $grund = 'Der Webserver wurde unerwartet beendet.';
        break;
    }
    if (is_file($stopp)) {
        $grund = 'In der App wurde "Beenden" gewählt.';
        break;
    }
    $letzter = (int) @file_get_contents($kontakt);
    if ($letzter > 0 && time() - $letzter > OHNE_KONTAKT_MINUTEN * 60) {
        $grund = 'Seit ' . OHNE_KONTAKT_MINUTEN . ' Minuten war das Browserfenster nicht mehr geöffnet.';
        break;
    }
}

sleep(1); // laufende Anfrage (z. B. "Beenden") noch fertig werden lassen
proc_terminate($server);
for ($i = 0; $i < 25 && proc_get_status($server)['running']; $i++) {
    usleep(200_000);
}
proc_close($server);
@unlink($stopp);
@unlink($laeuft);

sag($grund);
sag();
sag('==============================================');
sag('  StreckenStick beendet. Alle Daten sind gespeichert.');
sag('  Den Stick jetzt bitte AUSWERFEN und dann abziehen.');
sag('==============================================');
sag();
