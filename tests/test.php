<?php
/**
 * StreckenStick – automatischer Gesamttest.
 *
 * Startet das Startprogramm (System/start.php) mit einem leeren, temporaeren Datenordner und ohne Browser,
 * spielt ueber die Schnittstelle Einrichtung, Anmeldung, Fahrten, Exporte, Import, Sicherung und Beenden durch.
 * Aufruf: php tests/test.php     Rueckgabewert 0 = alles gut, 1 = Fehler
 * Braucht die PHP-Erweiterungen pdo_sqlite, mbstring, zip und openssl.
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz
 */
declare(strict_types=1);

$system = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'stick' . DIRECTORY_SEPARATOR . 'System';
$daten = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'streckenstick-test-' . bin2hex(random_bytes(4));
mkdir($daten);

final class Ergebnis
{
    public static int $fehler = 0;
    public static int $gezaehlt = 0;
}

function pruefe(bool $ok, string $text): void
{
    Ergebnis::$gezaehlt++;
    echo ($ok ? '  ok    ' : '  FEHLER ') . $text . PHP_EOL;
    if (!$ok) {
        Ergebnis::$fehler++;
    }
}

function ordner_loeschen(string $d): void
{
    if (!is_dir($d)) {
        return;
    }
    foreach (scandir($d) as $e) {
        if ($e !== '.' && $e !== '..') {
            $p = $d . DIRECTORY_SEPARATOR . $e;
            is_dir($p) ? ordner_loeschen($p) : @unlink($p);
        }
    }
    @rmdir($d);
}

foreach (['pdo_sqlite', 'mbstring', 'zip', 'openssl'] as $ext) {
    if (!extension_loaded($ext)) {
        fwrite(STDERR, "PHP-Erweiterung $ext fehlt.\n");
        exit(1);
    }
}

/* ------------------------------------------------------------ Startprogramm starten */

echo "Startprogramm starten …\n";
$umgebung = getenv();
$umgebung['FB_DATEN'] = $daten;
$umgebung['FB_KEIN_BROWSER'] = '1';
$umgebung['FB_SPRACHE'] = 'de';
$ausgabe = $daten . DIRECTORY_SEPARATOR . 'start-ausgabe.txt';
$start = proc_open([PHP_BINARY, $system . DIRECTORY_SEPARATOR . 'start.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $ausgabe, 'w'], 2 => ['file', $ausgabe, 'a']], $rohre, $system, $umgebung);
if (!is_resource($start)) {
    fwrite(STDERR, "Startprogramm konnte nicht gestartet werden.\n");
    exit(1);
}
$port = 0;
for ($i = 0; $i < 100 && $port === 0; $i++) {
    usleep(100_000);
    clearstatcache();
    if (is_file("$daten/.laeuft") && str_contains((string) @file_get_contents($ausgabe), 'läuft')) {
        $port = (int) file_get_contents("$daten/.laeuft");
    }
}
if ($port === 0) {
    echo (string) @file_get_contents($ausgabe);
    proc_terminate($start);
    fwrite(STDERR, "Webserver ist nicht gestartet.\n");
    exit(1);
}
pruefe(true, "Webserver läuft auf Port $port");

/* ------------------------------------------------------------ HTTP-Hilfen */

$cookie = '';

/** @return array{status:int, json:array<string,mixed>, roh:string, kopf:array<int,string>} */
function anfrage(string $aktion, ?array $json = null, array $extra = []): array
{
    global $port, $cookie;
    $kopf = ['X-Fahrtenbuch: 1'];
    if ($cookie !== '') {
        $kopf[] = 'Cookie: ' . $cookie;
    }
    $opt = ['method' => $json === null && !isset($extra['inhalt']) ? 'GET' : 'POST', 'ignore_errors' => true, 'timeout' => 30];
    if ($json !== null) {
        $kopf[] = 'Content-Type: application/json';
        $opt['content'] = json_encode($json);
    }
    if (isset($extra['inhalt'])) {
        $kopf[] = 'Content-Type: ' . $extra['typ'];
        $opt['content'] = $extra['inhalt'];
    }
    if (isset($extra['sprache'])) {
        $kopf[] = 'X-Sprache: ' . $extra['sprache'];
    }
    if (isset($extra['host'])) {
        $kopf[] = 'Host: ' . $extra['host'];
    }
    if (!empty($extra['ohne_kennung'])) {
        $kopf = array_values(array_filter($kopf, fn($k) => !str_starts_with($k, 'X-Fahrtenbuch')));
    }
    $opt['header'] = implode("\r\n", $kopf);
    $pfad = $extra['pfad'] ?? '/api.php?a=' . $aktion;
    $roh = (string) @file_get_contents("http://127.0.0.1:$port$pfad", false, stream_context_create(['http' => $opt]));
    $antwortKopf = http_get_last_response_headers() ?? [];
    $status = (int) (explode(' ', $antwortKopf[0] ?? 'HTTP/1.1 0')[1] ?? 0);
    foreach ($antwortKopf as $z) {
        if (preg_match('/^Set-Cookie:\s*(fbs_sitzung=[^;]*)/i', $z, $m)) {
            $cookie = str_ends_with($m[1], '=') || str_contains($m[1], 'deleted') ? '' : $m[1];
        }
    }
    $daten = json_decode($roh, true);
    return ['status' => $status, 'json' => is_array($daten) ? $daten : [], 'roh' => $roh, 'kopf' => $antwortKopf];
}

function zip_eintraege(string $inhalt): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'sst');
    file_put_contents($tmp, $inhalt);
    $z = new ZipArchive();
    $namen = [];
    if ($z->open($tmp) === true) {
        for ($i = 0; $i < $z->numFiles; $i++) {
            $namen[$i] = $z->getNameIndex($i);
        }
        $namen['_inhalt'] = (string) $z->getFromName('content.xml') . (string) $z->getFromName('xl/worksheets/sheet1.xml');
        $z->close();
    }
    @unlink($tmp);
    return $namen;
}

try {
    /* -------------------------------------------------------- Schutz */
    echo "Schutz\n";
    $r = anfrage('status');
    pruefe($r['status'] === 200 && $r['json']['eingerichtet'] === false, 'Status: noch nicht eingerichtet');
    pruefe(is_bool($r['json']['aufStick'] ?? null), 'Status: meldet, ob der StreckenStick auf einem Stick läuft');
    pruefe(anfrage('status', null, ['host' => 'boese.example'])['status'] === 403, 'fremder Host wird abgewiesen');
    pruefe(anfrage('logout', [], ['ohne_kennung' => true])['status'] === 400, 'POST ohne Kennung wird abgewiesen');
    pruefe(anfrage('', null, ['pfad' => '/router.php'])['status'] === 404, 'router.php ist nicht abrufbar');
    pruefe(anfrage('', null, ['pfad' => '/%2e%2e/lib/basis.php'])['status'] === 404, 'lib/ ist nicht abrufbar');
    pruefe(anfrage('', null, ['pfad' => '/'])['status'] === 200, 'Startseite wird ausgeliefert');
    pruefe(anfrage('daten')['status'] === 401, 'Daten nur nach Anmeldung');

    /* -------------------------------------------------------- Einrichtung */
    echo "Einrichtung\n";
    $r = anfrage('einrichten', ['person' => ['name' => 'Erika Muster', 'strasse' => 'Hauptstraße 5', 'plz' => '12345',
        'ort' => 'Musterstadt', 'telefon' => '0123 456', 'email' => 'erika@example.org'],
        'fahrzeug' => ['bezeichnung' => 'VW Golf', 'kennzeichen' => 'ab-cd 123', 'tacho_beginn' => '45000'], 'passwort' => 'kurz']);
    pruefe($r['status'] === 400, 'zu kurzes Passwort wird abgewiesen');
    $r = anfrage('einrichten', ['person' => ['name' => 'Erika Muster', 'strasse' => 'Hauptstraße 5', 'plz' => '12345',
        'ort' => 'Musterstadt', 'telefon' => '0123 456', 'email' => 'erika@example.org'],
        'fahrzeug' => ['bezeichnung' => 'VW Golf', 'kennzeichen' => 'ab-cd 123', 'tacho_beginn' => '45000'], 'passwort' => 'geheim123']);
    $code = (string) ($r['json']['wiederherstellungscode'] ?? '');
    pruefe($r['status'] === 200 && preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $code) === 1, 'Einrichtung mit Wiederherstellungs-Code');
    pruefe(anfrage('einrichten', ['person' => ['name' => 'X'], 'passwort' => 'geheim123'])['status'] === 409, 'zweite Einrichtung wird abgewiesen');
    $d = anfrage('daten')['json']['daten'] ?? [];
    pruefe(($d['fahrzeuge'][0]['kennzeichen'] ?? '') === 'AB-CD 123', 'Fahrzeug angelegt, Kennzeichen in Großbuchstaben');
    pruefe(count($d['kategorien'] ?? []) === 4, 'vier Standard-Kategorien');
    $fz = (int) $d['fahrzeuge'][0]['id'];
    $kat = (int) $d['kategorien'][0]['id'];

    /* -------------------------------------------------------- Fahrten */
    echo "Fahrten\n";
    $fahrt = ['datum' => '2026-11-03', 'fahrzeug_id' => $fz, 'kategorie_id' => $kat, 'start' => 'Zuhause', 'ziel' => 'Rathaus',
        'km_start' => '45010', 'km_ende' => '45028,5', 'zweck' => 'Sitzung', 'notiz' => "Zeile 1\nZeile 2"];
    $r = anfrage('fahrt_speichern', ['fahrt' => $fahrt]);
    pruefe(isset($r['json']['luecke']) && !isset($r['json']['ok']), 'Lücke im Tachostand wird gemeldet');
    $r = anfrage('fahrt_speichern', ['fahrt' => $fahrt, 'bestaetigt' => true]);
    pruefe(($r['json']['ok'] ?? false) === true, 'Fahrt nach Bestätigung gespeichert');
    $r = anfrage('fahrt_speichern', ['fahrt' => ['datum' => '2026-12-01', 'fahrzeug_id' => $fz, 'kategorie_id' => $kat,
        'start' => 'Rathaus', 'ziel' => 'Zuhause', 'km_start' => '45028,5', 'km_ende' => '45047', 'zweck' => 'Rückfahrt']]);
    pruefe(($r['json']['ok'] ?? false) === true && !isset($r['json']['luecke']), 'Fahrt ohne Lücke gespeichert');
    $r = anfrage('fahrt_speichern', ['fahrt' => ['datum' => '2026-12-02', 'fahrzeug_id' => $fz, 'start' => 'A', 'ziel' => 'B', 'km' => '0', 'zweck' => 'x']]);
    pruefe($r['status'] === 400, 'ungültige Kilometer werden abgewiesen');
    $r = anfrage('fahrt_speichern', ['fahrt' => ['datum' => '2026-12-05', 'fahrzeug_id' => $fz, 'kategorie_id' => $kat,
        'start' => 'Zuhause', 'ziel' => 'Tafel', 'km' => '12,4', 'zweck' => 'Ausgabe']]);
    pruefe(($r['json']['ok'] ?? false) === true, 'Fahrt mit direkten Kilometern gespeichert');
    $fahrten = $r['json']['daten']['fahrten'] ?? [];
    pruefe(count($fahrten) === 3 && abs(array_sum(array_column($fahrten, 'km')) - 49.4) < 0.01, '3 Fahrten mit zusammen 49,4 km');

    /* -------------------------------------------------------- Einstellungen */
    echo "Einstellungen\n";
    $r = anfrage('einstellungen_speichern', ['pauschale_aktiv' => '1', 'pauschale_cent' => '30']);
    pruefe(($r['json']['daten']['einstellungen']['pauschale_cent'] ?? '') === '30', 'Kilometerpauschale gespeichert');
    pruefe(anfrage('einstellungen_speichern', ['email' => 'keine-adresse'])['status'] === 400, 'ungültige E-Mail wird abgewiesen');
    $r = anfrage('fahrzeug_speichern', ['bezeichnung' => 'Zweitwagen', 'kennzeichen' => 'xy-z 9', 'tacho_beginn' => '1000']);
    pruefe(count($r['json']['daten']['fahrzeuge'] ?? []) === 2, 'zweites Fahrzeug angelegt');
    pruefe(anfrage('kategorie_loeschen', ['id' => $kat])['status'] === 400, 'benutzte Kategorie lässt sich nicht löschen');
    $e = $r['json']['daten']['einstellungen'] ?? [];
    pruefe(($e['sprache'] ?? '') === 'de' && ($e['einheit'] ?? '') === 'km' && ($e['waehrung'] ?? '') === 'EUR', 'Standard: Deutsch, km, Euro');
    pruefe(anfrage('einstellungen_speichern', ['waehrung' => 'XYZ'])['status'] === 400, 'unbekannte Währung wird abgewiesen');
    pruefe(anfrage('einstellungen_speichern', ['sprache' => 'fr'])['status'] === 400, 'unbekannte Sprache wird abgewiesen');

    /* -------------------------------------------------------- Sprachen */
    echo "Sprachen\n";
    require_once $system . '/app/lib/sprache.php';
    require_once __DIR__ . '/texte.php';
    foreach (['en', 'nl', 'sv'] as $sp) {
        $p = texte_pruefen($sp);
        pruefe($p['fehlt'] === [] && $p['platzhalter'] === [], "Übersetzung $sp vollständig, Platzhalter stimmen");
    }
    $r = anfrage('fahrt_speichern', ['fahrt' => ['datum' => '2026-12-02', 'fahrzeug_id' => $fz, 'start' => 'A', 'ziel' => 'B', 'km' => '0', 'zweck' => 'x']], ['sprache' => 'en']);
    pruefe(str_contains((string) ($r['json']['fehler'] ?? ''), 'valid distance'), 'Fehlermeldung auf Englisch (X-Sprache)');
    $r = anfrage('fahrt_speichern', ['fahrt' => ['datum' => '2026-12-02', 'fahrzeug_id' => $fz, 'start' => 'A', 'ziel' => 'B', 'km' => '0', 'zweck' => 'x']], ['sprache' => 'sv']);
    pruefe(str_contains((string) ($r['json']['fehler'] ?? ''), 'giltig sträcka'), 'Fehlermeldung auf Schwedisch');
    $zahlen = [['45.120', ',', 45120.0], ['45.120', '.', 45.12], ['1,500', '.', 1500.0], ['24,5', '.', 24.5], ['24,5', ',', 24.5],
        ['1.234,5', '.', 1234.5], ['1,234.5', ',', 1234.5], ["12\u{00A0}345,6", ',', 12345.6], ['abc', ',', null], ['', ',', null]];
    $ok = true;
    foreach ($zahlen as [$w, $dez, $soll]) {
        $ok = $ok && zahl_lesen($w, $dez) === $soll;
    }
    pruefe($ok, 'Zahlen lesen: Dezimal- und Tausendertrennzeichen aller Sprachen');
    sprache('en');
    pruefe(t('{n} Fahrten', ['n' => 3]) === '3 trips' && datum_text('2026-12-05') === '05/12/2026' && monat_text('2026-11') === 'November 2026', 'Englisch: Text, Datum, Monat');
    sprache('sv');
    pruefe(datum_text('2026-12-05') === '2026-12-05' && zahl_text(1234.5) === "1\u{00A0}234,5", 'Schwedisch: Datum und Zahl');
    sprache('nl');
    pruefe(datum_text('2026-12-05') === '05-12-2026' && geld_text(12.5) === '€ 12,50', 'Niederländisch: Datum und Betrag');
    sprache('de');
    pruefe(geld_text(1234.5) === '1.234,50 €', 'Deutsch: Betrag');

    require_once $system . '/app/lib/mail.php';
    pruefe(smtp_passwort_bereinigen(' abcd efgh ijkl mnop ') === 'abcdefghijklmnop', 'App-Passwort: Leerzeichen der Vierergruppen entfernt');
    pruefe(smtp_passwort_bereinigen('mein geheimes passwort') === 'mein geheimes passwort', 'normales Passwort mit Leerzeichen bleibt erhalten');

    /* -------------------------------------------------------- Exporte */
    echo "Exporte\n";
    $r = anfrage('export&format=pdf');
    pruefe($r['status'] === 200 && str_starts_with($r['roh'], '%PDF-') && str_contains($r['roh'], '%%EOF'), 'PDF-Export');
    $r = anfrage('export&format=csv');
    pruefe(str_starts_with($r['roh'], "\u{FEFF}") && str_contains($r['roh'], 'Erika Muster') && str_contains($r['roh'], 'AB-CD 123')
        && str_contains($r['roh'], 'Pauschale') && !str_contains($r['roh'], 'Ehrenamt;"Fahrtenbuch'), 'CSV-Export mit Kopf und Pauschale');
    $csv = $r['roh'];
    $r = anfrage('export&format=ods');
    $z = zip_eintraege($r['roh']);
    pruefe(($z[0] ?? '') === 'mimetype' && str_contains($z['_inhalt'] ?? '', 'Erika Muster'), 'ODS-Export (mimetype zuerst)');
    $r = anfrage('export&format=xlsx');
    $z = zip_eintraege($r['roh']);
    pruefe(in_array('xl/workbook.xml', $z, true) && str_contains($z['_inhalt'] ?? '', 'Rathaus'), 'XLSX-Export');
    $r = anfrage('export&format=csv&von=2026-12-01&bis=2026-12-31');
    pruefe(!str_contains($r['roh'], 'Sitzung') && str_contains($r['roh'], 'Ausgabe'), 'Export mit Zeitraum filtert');
    pruefe(anfrage('export&format=exe')['status'] === 400, 'unbekanntes Format wird abgewiesen');
    $r = anfrage('drucken&von=2026-01-01&bis=2026-12-31');
    $html = (string) ($r['json']['html'] ?? '');
    pruefe($r['status'] === 200 && str_contains($html, '<table class="dk-fahrten">') && str_contains($html, 'Erika Muster')
        && str_contains($html, 'Summe:') && str_contains($html, 'Unterschrift'), 'Druckansicht mit Kopf, Tabelle, Summe und Unterschrift');
    pruefe(!str_contains($html, '<script'), 'Druckansicht enthält kein Skript');
    $r = anfrage('export&format=csv', null, ['sprache' => 'en']);
    $csvEn = $r['roh'];
    pruefe(str_contains($csvEn, '"Date";"Vehicle";"Registration"') && str_contains($csvEn, '03/11/2026') && str_contains($csvEn, '"Allowance"')
        && str_contains($csvEn, '45,028.5'), 'CSV-Export auf Englisch (Spalten, Datum, Zahlen)');
    $r = anfrage('export&format=pdf', null, ['sprache' => 'nl']);
    pruefe(str_starts_with($r['roh'], '%PDF-'), 'PDF-Export auf Niederländisch');
    anfrage('einstellungen_speichern', ['einheit' => 'mi', 'waehrung' => 'GBP']);
    $r = anfrage('drucken&von=2026-01-01&bis=2026-12-31', null, ['sprache' => 'en']);
    $html = (string) ($r['json']['html'] ?? '');
    pruefe(str_contains($html, 'mi') && str_contains($html, '£') && str_contains($html, 'Mileage allowance'), 'Meilen und Pfund in der Druckansicht');
    $r = anfrage('export&format=csv');
    pruefe(str_contains($r['roh'], '"Meilen"'), 'CSV-Spalte heißt bei Meilen „Meilen“');
    $r = anfrage('export&format=xlsx', null, ['sprache' => 'en']);
    pruefe(str_contains(zip_eintraege($r['roh'])['_inhalt'] ?? '', 'Rathaus'), 'XLSX-Export auf Englisch mit Meilen und Pfund');
    $r = anfrage('einstellungen_speichern', ['einheit' => 'km', 'waehrung' => 'EUR']);
    pruefe(($r['json']['daten']['einstellungen']['einheit'] ?? '') === 'km', 'zurück auf km und Euro');

    require_once $system . '/app/lib/ort.php';
    $win = ['ProgramFiles' => 'C:\\Program Files', 'ProgramFiles(x86)' => 'C:\\Program Files (x86)', 'OneDrive' => 'C:\\Users\\Erika\\OneDrive'];
    pruefe(speicherort_pruefen('C:\\Program Files\\StreckenStick', 'Windows', $win)[0] === 'fehler', 'Ort: Programme wird abgewiesen');
    pruefe(speicherort_pruefen('c:\\program files (x86)\\StreckenStick', 'Windows', $win)[0] === 'fehler', 'Ort: Programme (x86) wird abgewiesen, Groß-/Kleinschreibung egal');
    pruefe(speicherort_pruefen('C:\\Users\\Erika\\OneDrive\\Dokumente\\StreckenStick', 'Windows', $win)[0] === 'warnung', 'Ort: OneDrive gibt eine Warnung');
    pruefe(speicherort_pruefen('C:\\StreckenStick', 'Windows', $win)[0] === null && speicherort_pruefen('E:\\StreckenStick', 'Windows', $win)[0] === null, 'Ort: C:\\StreckenStick und Stick sind in Ordnung');
    pruefe(speicherort_pruefen('C:\\Program Files Extra\\StreckenStick', 'Windows', $win)[0] === null, 'Ort: ähnlicher Ordnername ist kein Fehlalarm');
    pruefe(speicherort_pruefen('/Users/erika/Library/Mobile Documents/com~apple~CloudDocs/StreckenStick', 'Darwin', [])[0] === 'warnung'
        && speicherort_pruefen('/Volumes/STICK/StreckenStick', 'Darwin', [])[0] === null, 'Ort: iCloud Drive warnt, Stick am Mac ist in Ordnung');
    $winTemp = $win + ['TEMP' => 'C:\\Users\\Erika\\AppData\\Local\\Temp', 'LOCALAPPDATA' => 'C:\\Users\\Erika\\AppData\\Local'];
    pruefe(speicherort_pruefen('C:\\Users\\Erika\\AppData\\Local\\Temp\\Temp1_StreckenStick_1.3.1.zip\\StreckenStick', 'Windows', $winTemp)[0] === 'fehler'
        && speicherort_pruefen('c:\\users\\erika\\appdata\\local\\temp\\7zO1234\\StreckenStick', 'Windows', ['LOCALAPPDATA' => 'C:\\Users\\Erika\\AppData\\Local'])[0] === 'fehler',
        'Ort: Start aus dem ZIP (Temp-Ordner) wird abgewiesen');
    pruefe(speicherort_pruefen('C:\\Users\\Erika\\Dokumente\\StreckenStick', 'Windows', $winTemp)[0] === null, 'Ort: Dokumente ohne OneDrive ist in Ordnung');
    $icloud = ['/Users/erika/Desktop', '/Users/erika/Documents'];
    pruefe(speicherort_pruefen('/Users/erika/Documents/StreckenStick', 'Darwin', [], $icloud)[0] === 'warnung'
        && speicherort_pruefen('/Users/erika/Desktop/StreckenStick', 'Darwin', [], $icloud)[0] === 'warnung',
        'Ort: Schreibtisch und Dokumente in iCloud warnen');
    pruefe(speicherort_pruefen('/Users/erika/StreckenStick', 'Darwin', [], $icloud)[0] === null
        && speicherort_pruefen('/Users/erika/Documents-alt/StreckenStick', 'Darwin', [], $icloud)[0] === null
        && speicherort_pruefen('/Users/erika/Documents/StreckenStick', 'Darwin', [], [])[0] === null,
        'Ort: Benutzerordner, ähnlicher Name und Dokumente ohne iCloud sind in Ordnung');
    $home = sys_get_temp_dir() . '/fb_home_' . bin2hex(random_bytes(4));
    mkdir("$home/Documents", 0777, true);
    mkdir("$home/Desktop");
    $ohne = icloud_ordner($home);
    mkdir("$home/Library/Mobile Documents/com~apple~CloudDocs/Documents", 0777, true);
    $mit = icloud_ordner($home);
    pruefe($ohne === [] && count($mit) === 1 && basename(str_replace('\\', '/', $mit[0])) === 'Documents', 'Ort: iCloud-Abgleich von Dokumenten wird erkannt');
    pruefe(auf_wechseldatentraeger('E:\\StreckenStick', 'Windows', ['SystemDrive' => 'C:'])
        && !auf_wechseldatentraeger('C:\\StreckenStick', 'Windows', ['SystemDrive' => 'C:'])
        && !auf_wechseldatentraeger('c:\\Users\\Erika\\StreckenStick', 'Windows', [])
        && !auf_wechseldatentraeger('\\\\server\\daten\\StreckenStick', 'Windows', ['SystemDrive' => 'C:']),
        'Stick erkannt: Windows-Laufwerk E: ja, C: und Netzlaufwerk nein');
    pruefe(auf_wechseldatentraeger('/Volumes/STICK/StreckenStick', 'Darwin', []) && !auf_wechseldatentraeger('/Users/erika/StreckenStick', 'Darwin', [])
        && auf_wechseldatentraeger('/media/erika/STICK/StreckenStick', 'Linux', []) && !auf_wechseldatentraeger('/home/erika/StreckenStick', 'Linux', []),
        'Stick erkannt: Mac /Volumes und Linux /media ja, Benutzerordner nein');
    foreach (["$home/Library/Mobile Documents/com~apple~CloudDocs/Documents", "$home/Library/Mobile Documents/com~apple~CloudDocs",
        "$home/Library/Mobile Documents", "$home/Library", "$home/Documents", "$home/Desktop", $home] as $v) {
        @rmdir($v);
    }

    /* -------------------------------------------------------- Import und Sicherung */
    echo "Import und Sicherung\n";
    $neu = $csv . "06.12.2026;\"VW Golf\";\"AB-CD 123\";\"Zuhause\";\"Kirche\";;;7,5;\"Ehrenamt\";\"Chor\";\"\"\r\n";
    $grenze = 'grenze' . bin2hex(random_bytes(6));
    $inhalt = "--$grenze\r\nContent-Disposition: form-data; name=\"fahrzeug_id\"\r\n\r\n$fz\r\n"
        . "--$grenze\r\nContent-Disposition: form-data; name=\"kategorie_id\"\r\n\r\n\r\n"
        . "--$grenze\r\nContent-Disposition: form-data; name=\"datei\"; filename=\"import.csv\"\r\nContent-Type: text/csv\r\n\r\n$neu\r\n--$grenze--\r\n";
    $r = anfrage('import', null, ['inhalt' => $inhalt, 'typ' => "multipart/form-data; boundary=$grenze"]);
    $e = $r['json']['ergebnis'] ?? [];
    pruefe(($e['importiert'] ?? -1) === 1 && ($e['uebersprungen'] ?? 0) >= 3, 'CSV-Import: 1 neue Fahrt, Doppelte übersprungen');
    $neu = $csvEn . "07/12/2026;\"VW Golf\";\"AB-CD 123\";\"Home\";\"Library\";45,100.0;45,112.5;12.5;\"Volunteering\";\"Books\";\"\"\r\n";
    $inhalt = "--$grenze\r\nContent-Disposition: form-data; name=\"fahrzeug_id\"\r\n\r\n$fz\r\n"
        . "--$grenze\r\nContent-Disposition: form-data; name=\"datei\"; filename=\"import.csv\"\r\nContent-Type: text/csv\r\n\r\n$neu\r\n--$grenze--\r\n";
    $r = anfrage('import', null, ['inhalt' => $inhalt, 'typ' => "multipart/form-data; boundary=$grenze"]);
    $e = $r['json']['ergebnis'] ?? [];
    $fahrten = $r['json']['daten']['fahrten'] ?? [];
    $buch = array_values(array_filter($fahrten, fn($f) => $f['ziel'] === 'Library'));
    pruefe(($e['importiert'] ?? -1) === 1 && count($buch) === 1 && $buch[0]['datum'] === '2026-12-07' && abs($buch[0]['km'] - 12.5) < 0.01
        && abs((float) $buch[0]['km_start'] - 45100) < 0.01, 'CSV-Import einer englischen Datei (Datum, Tausenderkomma)');
    $r = anfrage('sicherung', []);
    $name = (string) ($r['json']['name'] ?? '');
    pruefe($name !== '' && is_file("$daten/Sicherungen/$name"), 'Sicherung angelegt');

    /* -------------------------------------------------------- Sicherung herunterladen */
    echo "Sicherung herunterladen\n";
    $d = anfrage('daten')['json']['daten'] ?? [];
    pruefe(($d['sicherung_faellig'] ?? null) === false && ($d['sicherung_geladen'] ?? null) === '', 'keine Erinnerung direkt nach den ersten Fahrten');
    $r = anfrage('sicherung_laden', []);
    $kopf = implode("\n", $r['kopf']);
    pruefe($r['status'] === 200 && str_starts_with($r['roh'], 'SQLite format 3') && str_contains($kopf, 'StreckenStick_Sicherung_'), 'Sicherung als SQLite-Datei heruntergeladen');
    $d = anfrage('daten')['json']['daten'] ?? [];
    pruefe(($d['sicherung_geladen'] ?? '') !== '' && ($d['sicherung_faellig'] ?? null) === false, 'Zeitpunkt des Downloads gemerkt');
    require_once $system . '/app/lib/basis.php';
    $pdo = new PDO('sqlite:' . db_adresse("$daten/fahrtenbuch.sqlite"));
    $pdo->prepare("UPDATE einstellungen SET wert = ? WHERE schluessel = 'sicherung_geladen'")->execute([date('c', time() - 40 * 86400)]);
    $pdo = null;
    pruefe((anfrage('daten')['json']['daten']['sicherung_faellig'] ?? null) === true, 'Erinnerung nach 40 Tagen ohne Download');
    pruefe(anfrage('sicherung_laden', null)['status'] === 400, 'Download nur per POST');

    /* -------------------------------------------------------- Jahresabschluss */
    echo "Jahresabschluss\n";
    pruefe(anfrage('jahr_abschliessen', ['jahr' => (int) date('Y') + 1])['status'] === 400, 'zukünftiges Jahr kann nicht abgeschlossen werden');
    $f0 = null;
    foreach ($d['fahrten'] ?? [] as $f) {
        if (str_starts_with($f['datum'], '2026')) {
            $f0 = $f;
            break;
        }
    }
    $r = anfrage('jahr_abschliessen', ['jahr' => 2026]);
    pruefe(isset($r['json']['daten']['abschluesse']['2026']), 'Jahr 2026 abgeschlossen');
    $r = anfrage('fahrt_loeschen', ['id' => $f0['id']]);
    $noch = array_filter(anfrage('daten')['json']['daten']['fahrten'] ?? [], fn($f) => $f['id'] === $f0['id']);
    pruefe(isset($r['json']['abgeschlossen']) && count($noch) === 1, 'Löschen im abgeschlossenen Jahr fragt nach, Fahrt bleibt');
    $g = $f0;
    $g['zweck'] = 'Geändert nach Abschluss';
    $r = anfrage('fahrt_speichern', ['fahrt' => $g]);
    pruefe(isset($r['json']['abgeschlossen']), 'Ändern im abgeschlossenen Jahr fragt nach');
    $r = anfrage('fahrt_speichern', ['fahrt' => $g, 'abschluss_ok' => true, 'bestaetigt' => true]);
    pruefe(($r['json']['ok'] ?? false) === true, 'Ändern nach Bestätigung möglich');
    $neu = $csv . "08.12.2026;\"VW Golf\";\"AB-CD 123\";\"Zuhause\";\"Bücherei\";;;3,5;\"Ehrenamt\";\"Bücher\";\"\"\r\n";
    $inhalt = "--$grenze\r\nContent-Disposition: form-data; name=\"fahrzeug_id\"\r\n\r\n$fz\r\n"
        . "--$grenze\r\nContent-Disposition: form-data; name=\"datei\"; filename=\"import.csv\"\r\nContent-Type: text/csv\r\n\r\n$neu\r\n--$grenze--\r\n";
    $e = anfrage('import', null, ['inhalt' => $inhalt, 'typ' => "multipart/form-data; boundary=$grenze"])['json']['ergebnis'] ?? [];
    pruefe(($e['importiert'] ?? -1) === 0 && str_contains(implode(' ', $e['fehler'] ?? []), '2026 ist abgeschlossen'), 'Import lässt das abgeschlossene Jahr aus');
    $r = anfrage('jahr_abschliessen', ['jahr' => 2026, 'aufheben' => true]);
    pruefe(($r['json']['daten']['abschluesse'] ?? null) === [], 'Abschluss aufgehoben');

    /* -------------------------------------------------------- Anmeldung und Passwort */
    echo "Anmeldung und Passwort\n";
    anfrage('logout', []);
    pruefe(anfrage('daten')['status'] === 401, 'nach Abmelden kein Zugriff');
    pruefe(anfrage('login', ['passwort' => 'falsch'])['status'] === 401, 'falsches Passwort abgewiesen');
    pruefe(anfrage('login', ['passwort' => 'geheim123'])['status'] === 200, 'Anmeldung mit richtigem Passwort');
    $r = anfrage('passwort_aendern', ['alt' => 'geheim123', 'neu' => 'neues-pw-1']);
    pruefe($r['status'] === 200 && isset($r['json']['wiederherstellungscode']), 'Passwort geändert, neuer Code');
    $code = (string) $r['json']['wiederherstellungscode'];
    anfrage('logout', []);
    pruefe(anfrage('wiederherstellen', ['art' => 'code', 'code' => 'AAAA-BBBB-CCCC', 'passwort' => 'egal123'])['status'] === 401, 'falscher Wiederherstellungs-Code abgewiesen');
    $r = anfrage('wiederherstellen', ['art' => 'code', 'code' => strtolower(str_replace('-', ' ', $code)), 'passwort' => 'drittes-pw']);
    pruefe($r['status'] === 200, 'Zurücksetzen mit Code (klein, mit Leerzeichen)');
    anfrage('logout', []);
    pruefe(anfrage('login', ['passwort' => 'drittes-pw'])['status'] === 200, 'Anmeldung mit neuem Passwort');
    pruefe(anfrage('mailcode', [])['status'] === 400, 'Mail-Code ohne eingerichteten Versand abgewiesen');

    /* -------------------------------------------------------- Beenden */
    echo "Beenden\n";
    anfrage('beenden', []);
    $ende = false;
    for ($i = 0; $i < 100 && !$ende; $i++) {
        usleep(100_000);
        $ende = !proc_get_status($start)['running'];
    }
    pruefe($ende, 'Startprogramm beendet sich nach "Beenden"');
    clearstatcache();
    pruefe(!is_file("$daten/.laeuft") && !is_file("$daten/.stopp"), 'Markierungsdateien aufgeräumt');
    $log = "$daten/fehler.log";
    pruefe(!is_file($log), 'keine Einträge in fehler.log');
    if (is_file($log)) {
        echo file_get_contents($log);
    }
} finally {
    if (proc_get_status($start)['running']) {
        proc_terminate($start);
    }
    proc_close($start);
    usleep(300_000);
    ordner_loeschen($daten);
}

$f = Ergebnis::$fehler;
$n = Ergebnis::$gezaehlt;
echo PHP_EOL . ($f === 0 ? "Alle $n Prüfungen bestanden." : "$f von $n Prüfungen fehlgeschlagen.") . PHP_EOL;
exit($f === 0 ? 0 : 1);
