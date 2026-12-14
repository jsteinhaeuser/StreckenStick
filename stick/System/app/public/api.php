<?php
/**
 * StreckenStick – Schnittstelle fuer die Oberflaeche. Aufruf: api.php?a=<aktion>
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

foreach (['sprache', 'basis', 'fahrten', 'karte', 'mail', 'pdf', 'export'] as $teil) {
    require __DIR__ . '/../lib/' . $teil . '.php';
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function antwort(array $d, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

function fehler(string $text, int $status = 400): never
{
    antwort(['fehler' => $text], $status);
}

function eingabe(): array
{
    static $d = null;
    if ($d === null) {
        $d = json_decode((string) file_get_contents('php://input'), true);
        $d = is_array($d) ? $d : [];
    }
    return $d;
}

function nur_post(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_X_FAHRTENBUCH'] ?? '') !== '1') {
        fehler(t('Ungültige Anfrage.'), 400);
    }
}

function nur_angemeldet(): void
{
    if (!ist_angemeldet()) {
        fehler(t('Nicht angemeldet.'), 401);
    }
}

function lebenszeichen(): void
{
    @file_put_contents(daten_ordner() . DIRECTORY_SEPARATOR . '.kontakt', (string) time());
}

function filter_aus(array $q): array
{
    $f = [];
    foreach (['von', 'bis'] as $k) {
        if (!empty($q[$k]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $q[$k])) {
            $f[$k] = (string) $q[$k];
        }
    }
    foreach (['fahrzeug_id', 'kategorie_id'] as $k) {
        if (!empty($q[$k])) {
            $f[$k] = (int) $q[$k];
        }
    }
    return $f;
}

function alle_daten(): array
{
    return [
        'einstellungen' => einstellungen_oeffentlich(),
        'fahrzeuge' => fahrzeuge(),
        'kategorien' => kategorien(),
        'favoriten' => favoriten(),
        'orte' => orte(),
        'fahrten' => fahrten_liste([], false),
        'sicherungen' => array_slice(sicherungen(), 0, 10),
        'sicherung_geladen' => einstellung('sicherung_geladen'),
        'sicherung_faellig' => sicherung_faellig(),
        'abschluesse' => abschluesse(),
    ];
}

function datei_senden(string $inhalt, string $typ, string $name): never
{
    header('Content-Type: ' . $typ);
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . strlen($inhalt));
    echo $inhalt;
    exit;
}

/**
 * Sprache, Einheit, Waehrung und Laender der Adresssuche pruefen und speichern.
 * Bei der Einrichtung werden fehlende Werte mit Standards belegt.
 */
function regionale_einstellungen(array $in, bool $einrichtung): void
{
    $pruef = [
        'sprache' => [fn($w) => sprache_gueltig($w), 'de'],
        'einheit' => [fn($w) => in_array($w, EINHEITEN, true), 'km'],
        'waehrung' => [fn($w) => isset(WAEHRUNGEN[$w]), 'EUR'],
    ];
    foreach ($pruef as $k => [$ok, $standard]) {
        $w = isset($in[$k]) ? (string) $in[$k] : null;
        if ($w !== null && !$ok($w)) {
            fehler(t('Ungültiger Wert für {feld}.', ['feld' => $k]));
        }
        if ($w !== null || $einrichtung) {
            einstellung_setzen($k, $w ?? $standard);
        }
    }
    if ($einrichtung && isset($in['karte_laender']) && preg_match('/^[a-z]{2}(,[a-z]{2})*$/', (string) $in['karte_laender'])) {
        einstellung_setzen('karte_laender', (string) $in['karte_laender']);
    }
    if (isset($in['sprache'])) {
        sprache((string) $in['sprache']);
    }
}

const EXPORT_TYPEN = [
    'pdf'  => ['application/pdf', 'export_pdf'],
    'csv'  => ['text/csv; charset=utf-8', 'export_csv'],
    'ods'  => ['application/vnd.oasis.opendocument.spreadsheet', 'export_ods'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'export_xlsx'],
];

/** Sprache und Zeitzone fuer diese Anfrage: Sprache der Oberflaeche (Kopfzeile), sonst die gespeicherte. */
function anfrage_einstellen(): void
{
    $s = strtolower((string) ($_SERVER['HTTP_X_SPRACHE'] ?? ''));
    sprache(sprache_gueltig($s) ? $s : einstellung('sprache', 'de'));
    $zone = (string) ($_SERVER['HTTP_X_ZEITZONE'] ?? '');
    if ($zone === '' || !in_array($zone, DateTimeZone::listIdentifiers(), true)) {
        $zone = einstellung('zeitzone');
    } elseif ($zone !== einstellung('zeitzone')) {
        einstellung_setzen('zeitzone', $zone); // auch fuer das Startprogramm (Namen der Sicherungen)
    }
    if ($zone !== '' && in_array($zone, DateTimeZone::listIdentifiers(), true)) {
        date_default_timezone_set($zone);
    }
}

// Nur Aufrufe ueber diesen Rechner selbst zulassen (Schutz gegen fremde Webseiten)
$host = strtolower(preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')) ?? '');
if (!in_array($host, ['127.0.0.1', 'localhost'], true)) {
    fehler('Zugriff nur von diesem Rechner aus. / Access from this computer only.', 403);
}

$a = (string) ($_GET['a'] ?? '');
lebenszeichen();

try {
    anfrage_einstellen();
    switch ($a) {
        case 'ping':
            antwort(['ok' => true]);

        case 'status':
            antwort([
                'eingerichtet' => eingerichtet(),
                'angemeldet' => eingerichtet() && ist_angemeldet(),
                'mailEingerichtet' => eingerichtet() && mail_eingerichtet(),
                'name' => APP_NAME, 'version' => APP_VERSION, 'autor' => APP_AUTOR,
                'ortHinweis' => (string) getenv('FB_ORT_HINWEIS'),
                'aufStick' => getenv('FB_AUF_STICK') !== '0',
                'sprache' => einstellung('sprache'),
            ]);

        case 'einrichten':
            nur_post();
            if (eingerichtet()) {
                fehler(t('Der StreckenStick ist bereits eingerichtet.'), 409);
            }
            $in = eingabe();
            $name = text_bereinigen($in['person']['name'] ?? '', 100);
            if ($name === '') {
                fehler(t('Bitte deinen Namen angeben.'));
            }
            if (($r = passwort_regeln((string) ($in['passwort'] ?? ''))) !== null) {
                fehler($r);
            }
            $mail = text_bereinigen($in['person']['email'] ?? '', 150);
            if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
                fehler(t('Die E-Mail-Adresse sieht nicht gültig aus.'));
            }
            db()->beginTransaction();
            foreach (['name' => 100, 'strasse' => 120, 'plz' => 10, 'ort' => 80, 'telefon' => 40, 'email' => 150] as $k => $max) {
                einstellung_setzen($k, text_bereinigen($in['person'][$k] ?? '', $max));
            }
            regionale_einstellungen($in, true);
            kategorien_uebersetzen();
            if (!fahrzeuge()) {
                fahrzeug_speichern((array) ($in['fahrzeug'] ?? []));
            }
            $code = passwort_setzen((string) $in['passwort']);
            db()->commit();
            sitzung_starten();
            antwort(['ok' => true, 'wiederherstellungscode' => $code]);

        case 'login':
            nur_post();
            if (!passwort_pruefen((string) (eingabe()['passwort'] ?? ''))) {
                fehler(t('Passwort nicht korrekt.'), 401);
            }
            sitzung_starten();
            antwort(['ok' => true]);

        case 'logout':
            nur_post();
            abmelden();
            antwort(['ok' => true]);

        case 'wiederherstellen':
            // Passwort vergessen: mit Wiederherstellungs-Code oder E-Mail-Code ein neues Passwort setzen
            nur_post();
            $in = eingabe();
            $art = (string) ($in['art'] ?? 'code');
            $ok = $art === 'mail' ? mailcode_pruefen((string) ($in['code'] ?? '')) : wiederherstellungscode_pruefen((string) ($in['code'] ?? ''));
            if (!$ok) {
                fehler($art === 'mail' ? t('Der Code ist falsch oder abgelaufen.') : t('Der Wiederherstellungs-Code stimmt nicht.'), 401);
            }
            if (($r = passwort_regeln((string) ($in['passwort'] ?? ''))) !== null) {
                fehler($r);
            }
            $code = passwort_setzen((string) $in['passwort']);
            sitzung_starten();
            antwort(['ok' => true, 'wiederherstellungscode' => $code]);

        case 'mailcode':
            nur_post();
            if (!mail_eingerichtet()) {
                fehler(t('Der E-Mail-Versand ist nicht eingerichtet. Bitte den Wiederherstellungs-Code verwenden.'));
            }
            $code = mailcode_neu();
            mail_senden(einstellung('email'), APP_NAME . ': ' . t('Code zum Zurücksetzen des Passworts'),
                t('Hallo,') . "\n\n" . t('dein Code zum Zurücksetzen des Passworts lautet:') . "\n\n    $code\n\n"
                . t('Er gilt 15 Minuten. Wenn du das nicht angefordert hast, kannst du diese Mail ignorieren.') . "\n\n" . APP_NAME);
            $m = einstellung('email');
            antwort(['ok' => true, 'an' => preg_replace('/(?<=.).(?=[^@]*@)/u', '•', $m)]);

        case 'daten':
            nur_angemeldet();
            antwort(['daten' => alle_daten()]);

        case 'fahrt_speichern':
            nur_post();
            nur_angemeldet();
            $in = eingabe();
            $f = fahrt_pruefen($in['fahrt'] ?? null);
            if (empty($in['abschluss_ok']) && ($h = abschluss_hinweis($f['id'], $f['datum'])) !== null) {
                antwort(['abgeschlossen' => $h]);
            }
            if (empty($in['bestaetigt']) && ($l = tacho_luecke($f)) !== null) {
                antwort(['luecke' => $l]);
            }
            foreach ((array) ($in['orte'] ?? []) as $o) {
                ort_merken($o);
            }
            fahrt_speichern($f);
            antwort(['ok' => true, 'id' => $f['id'], 'daten' => alle_daten()]);

        case 'fahrt_loeschen':
            nur_post();
            nur_angemeldet();
            $in = eingabe();
            $id = (string) ($in['id'] ?? '');
            if (empty($in['abschluss_ok']) && ($h = abschluss_hinweis($id, null)) !== null) {
                antwort(['abgeschlossen' => $h]);
            }
            fahrt_loeschen($id);
            antwort(['ok' => true, 'daten' => alle_daten()]);

        case 'fahrzeug_speichern':
        case 'fahrzeug_loeschen':
        case 'kategorie_speichern':
        case 'kategorie_loeschen':
        case 'favorit_speichern':
        case 'favorit_loeschen':
            nur_post();
            nur_angemeldet();
            $in = eingabe();
            match ($a) {
                'fahrzeug_speichern' => fahrzeug_speichern($in),
                'fahrzeug_loeschen' => fahrzeug_loeschen((int) ($in['id'] ?? 0)),
                'kategorie_speichern' => kategorie_speichern($in),
                'kategorie_loeschen' => kategorie_loeschen((int) ($in['id'] ?? 0)),
                'favorit_speichern' => favorit_speichern($in),
                'favorit_loeschen' => favorit_loeschen((int) ($in['id'] ?? 0)),
            };
            antwort(['ok' => true, 'daten' => alle_daten()]);

        case 'einstellungen_speichern':
            nur_post();
            nur_angemeldet();
            $in = eingabe();
            if (isset($in['email']) && $in['email'] !== '' && !filter_var($in['email'], FILTER_VALIDATE_EMAIL)) {
                fehler(t('Die E-Mail-Adresse sieht nicht gültig aus.'));
            }
            if (array_key_exists('name', $in) && text_bereinigen($in['name'], 100) === '') {
                fehler(t('Der Name darf nicht leer sein.'));
            }
            if (isset($in['pauschale_cent']) && (!is_numeric($in['pauschale_cent']) || $in['pauschale_cent'] < 0 || $in['pauschale_cent'] > 5000)) {
                fehler(t('Ungültige Pauschale.'));
            }
            regionale_einstellungen($in, false);
            foreach (OEFFENTLICHE_EINSTELLUNGEN as $k) {
                if (array_key_exists($k, $in) && !in_array($k, ['sprache', 'einheit', 'waehrung'], true)) {
                    einstellung_setzen($k, text_bereinigen($in[$k], 200));
                }
            }
            if (isset($in['smtp_passwort']) && $in['smtp_passwort'] !== '') {
                einstellung_setzen('smtp_passwort', smtp_passwort_bereinigen((string) $in['smtp_passwort']));
            }
            if (!empty($in['smtp_passwort_loeschen'])) {
                einstellung_setzen('smtp_passwort', '');
            }
            antwort(['ok' => true, 'daten' => alle_daten()]);

        case 'passwort_aendern':
            nur_post();
            nur_angemeldet();
            $in = eingabe();
            if (!passwort_pruefen((string) ($in['alt'] ?? ''))) {
                fehler(t('Das bisherige Passwort stimmt nicht.'), 401);
            }
            if (($r = passwort_regeln((string) ($in['neu'] ?? ''))) !== null) {
                fehler($r);
            }
            $code = passwort_setzen((string) $in['neu']);
            sitzung_starten();
            antwort(['ok' => true, 'wiederherstellungscode' => $code]);

        case 'code_neu':
            nur_post();
            nur_angemeldet();
            if (!passwort_pruefen((string) (eingabe()['passwort'] ?? ''))) {
                fehler(t('Das Passwort stimmt nicht.'), 401);
            }
            antwort(['ok' => true, 'wiederherstellungscode' => wiederherstellungscode_neu()]);

        case 'mail_test':
            nur_post();
            nur_angemeldet();
            mail_senden(einstellung('email'), APP_NAME . ': ' . t('Test-Mail'),
                t('Hallo,') . "\n\n" . t('diese Test-Mail zeigt: Der E-Mail-Versand aus dem StreckenStick funktioniert.') . "\n\n" . APP_NAME);
            antwort(['ok' => true]);

        case 'export':
            nur_angemeldet();
            $format = (string) ($_GET['format'] ?? 'pdf');
            if (!isset(EXPORT_TYPEN[$format])) {
                fehler(t('Unbekanntes Format.'));
            }
            $d = export_daten(filter_aus($_GET));
            [$typ, $fn] = EXPORT_TYPEN[$format];
            datei_senden($fn($d), $typ, $d['dateiname'] . '.' . $format);

        case 'drucken':
            nur_angemeldet();
            antwort(['html' => export_druck(export_daten(filter_aus($_GET)))]);

        case 'export_mail':
            nur_post();
            nur_angemeldet();
            $in = eingabe();
            $format = (string) ($in['format'] ?? 'pdf');
            if (!isset(EXPORT_TYPEN[$format])) {
                fehler(t('Unbekanntes Format.'));
            }
            $an = trim((string) ($in['an'] ?? ''));
            $d = export_daten(filter_aus((array) ($in['filter'] ?? [])));
            [$typ, $fn] = EXPORT_TYPEN[$format];
            mail_senden($an, text_bereinigen($in['betreff'] ?? '', 150) ?: t('Fahrtenbuch'),
                (string) ($in['text'] ?? ''), [['name' => $d['dateiname'] . '.' . $format, 'inhalt' => $fn($d), 'typ' => $typ]]);
            einstellung_setzen('mail_empfaenger', $an);
            antwort(['ok' => true]);

        case 'sicherung':
            nur_post();
            nur_angemeldet();
            antwort(['ok' => true, 'name' => sicherung_erstellen(), 'daten' => alle_daten()]);

        case 'sicherung_laden':
            nur_post();
            nur_angemeldet();
            datei_senden(sicherung_zum_laden(), 'application/vnd.sqlite3', 'StreckenStick_Sicherung_' . date('Y-m-d') . '.sqlite');

        case 'jahr_abschliessen':
            nur_post();
            nur_angemeldet();
            $in = eingabe();
            jahr_abschliessen((int) ($in['jahr'] ?? 0), empty($in['aufheben']));
            antwort(['ok' => true, 'daten' => alle_daten()]);

        case 'import':
            nur_post();
            nur_angemeldet();
            $datei = $_FILES['datei']['tmp_name'] ?? '';
            if ($datei === '' || !is_uploaded_file($datei)) {
                fehler(t('Keine Datei erhalten.'));
            }
            if (filesize($datei) > 5_000_000) {
                fehler(t('Die Datei ist zu groß (höchstens 5 MB).'));
            }
            sicherung_erstellen();
            $erg = csv_importieren((string) file_get_contents($datei), (int) ($_POST['fahrzeug_id'] ?? 0),
                ((int) ($_POST['kategorie_id'] ?? 0)) ?: null);
            antwort(['ok' => true, 'ergebnis' => $erg, 'daten' => alle_daten()]);

        case 'adresse':
            nur_angemeldet();
            $t = adressen_suchen((string) ($_GET['q'] ?? ''));
            if ($t === null) {
                fehler(t('Adresssuche gerade nicht erreichbar (keine Internetverbindung?).'), 502);
            }
            antwort(['treffer' => $t]);

        case 'strecke':
            nur_angemeldet();
            $p = static function (string $s): ?array {
                $t = explode(',', $s);
                return (count($t) === 2 && is_numeric($t[0]) && is_numeric($t[1])) ? [(float) $t[0], (float) $t[1]] : null;
            };
            $von = $p((string) ($_GET['von'] ?? ''));
            $nach = $p((string) ($_GET['nach'] ?? ''));
            if ($von === null || $nach === null) {
                fehler(t('Ungültige Koordinaten.'));
            }
            $km = strecke_km($von[0], $von[1], $nach[0], $nach[1]);
            if ($km === null) {
                fehler(t('Streckenberechnung gerade nicht erreichbar.'), 502);
            }
            antwort(['km' => $km]);

        case 'beenden':
            nur_post();
            if (eingerichtet() && ist_angemeldet()) {
                abmelden();
            }
            @file_put_contents(daten_ordner() . DIRECTORY_SEPARATOR . '.stopp', (string) time());
            antwort(['ok' => true]);

        default:
            fehler(t('Unbekannte Aktion.'), 404);
    }
} catch (Eingabefehler $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    fehler($e->getMessage());
} catch (MailFehler $e) {
    fehler($e->getMessage(), 502);
} catch (Throwable $e) {
    if (db()->inTransaction()) {
        db()->rollBack();
    }
    error_log('StreckenStick: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    fehler(t('Interner Fehler: {text}', ['text' => $e->getMessage()]), 500);
}
