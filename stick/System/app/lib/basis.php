<?php
/**
 * StreckenStick – Grundfunktionen: Pfade, Datenbank, Einstellungen, Anmeldung.
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

const APP_NAME    = 'StreckenStick';
const APP_VERSION = '1.0.0';
const APP_AUTOR   = 'Jörg Steinhäuser';
const SESSION_COOKIE = 'fbs_sitzung';
const SESSION_DAUER  = 30 * 86400;

date_default_timezone_set('Europe/Berlin');
mb_internal_encoding('UTF-8');

/** Ordner "Daten" auf dem Stick (vom Starter per Umgebungsvariable gesetzt). */
function daten_ordner(): string
{
    $d = getenv('FB_DATEN');
    if ($d === false || $d === '') {
        $d = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'Daten';
    }
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
    return $d;
}

/**
 * Adresse der Datenbank fuer PDO.
 * macOS: Der exFAT-Treiber (FSKit) unterstuetzt die ueblichen POSIX-Dateisperren von SQLite nicht richtig,
 * jeder zweite Schreibvorgang scheitert mit "attempt to write a readonly database". Deshalb auf macOS
 * die Sperr-Variante "unix-flock"; flock-Sperren gibt das System auch nach einem Absturz frei.
 * "unix-flock" gibt es in SQLite nur auf Apple-Systemen, Windows und Linux nutzen die Standard-Sperre.
 */
function db_adresse(string $pfad): string
{
    if (PHP_OS_FAMILY !== 'Darwin') {
        return $pfad;
    }
    return 'file:' . implode('/', array_map('rawurlencode', explode('/', $pfad))) . '?vfs=unix-flock';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = new PDO('sqlite:' . db_adresse(daten_ordner() . DIRECTORY_SEPARATOR . 'fahrtenbuch.sqlite'), null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('PRAGMA foreign_keys = ON');
    schema($pdo);
    return $pdo;
}

function schema(PDO $pdo): void
{
    $pdo->exec('CREATE TABLE IF NOT EXISTS einstellungen (schluessel TEXT PRIMARY KEY, wert TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS fahrzeuge (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        bezeichnung TEXT NOT NULL,
        kennzeichen TEXT NOT NULL DEFAULT \'\',
        tacho_beginn REAL,
        aktiv INTEGER NOT NULL DEFAULT 1)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS kategorien (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        reihenfolge INTEGER NOT NULL DEFAULT 0)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS fahrten (
        id TEXT PRIMARY KEY,
        datum TEXT NOT NULL,
        fahrzeug_id INTEGER NOT NULL REFERENCES fahrzeuge(id),
        kategorie_id INTEGER REFERENCES kategorien(id),
        start TEXT NOT NULL,
        ziel TEXT NOT NULL,
        km_start REAL,
        km_ende REAL,
        km REAL NOT NULL,
        zweck TEXT NOT NULL,
        notiz TEXT NOT NULL DEFAULT \'\',
        erstellt TEXT NOT NULL,
        geaendert TEXT NOT NULL)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_fahrten_datum ON fahrten (datum)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS favoriten (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        start TEXT NOT NULL,
        ziel TEXT NOT NULL,
        km REAL,
        zweck TEXT NOT NULL DEFAULT \'\',
        kategorie_id INTEGER,
        fahrzeug_id INTEGER)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS orte (name TEXT PRIMARY KEY, lat REAL NOT NULL, lon REAL NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS kartencache (schluessel TEXT PRIMARY KEY, antwort TEXT NOT NULL, zeit INTEGER NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS sitzungen (token_hash TEXT PRIMARY KEY, gueltig_bis INTEGER NOT NULL)');

    if ((int) $pdo->query('SELECT COUNT(*) FROM kategorien')->fetchColumn() === 0) {
        $st = $pdo->prepare('INSERT INTO kategorien (name, reihenfolge) VALUES (?, ?)');
        foreach (['Ehrenamt', 'Dienstlich', 'Arbeitsweg', 'Privat'] as $i => $k) {
            $st->execute([$k, $i]);
        }
    }
}

/* ------------------------------------------------------------ Einstellungen */

/** Felder, die die Oberflaeche sehen und aendern darf (keine Geheimnisse). */
const OEFFENTLICHE_EINSTELLUNGEN = [
    'name', 'strasse', 'plz', 'ort', 'telefon', 'email',
    'pauschale_aktiv', 'pauschale_cent',
    'smtp_server', 'smtp_port', 'smtp_sicherheit', 'smtp_benutzer', 'smtp_absender',
    'mail_empfaenger', 'karte_laender',
];

function einstellung(string $k, string $standard = ''): string
{
    $st = db()->prepare('SELECT wert FROM einstellungen WHERE schluessel = ?');
    $st->execute([$k]);
    $w = $st->fetchColumn();
    return $w === false ? $standard : (string) $w;
}

function einstellung_setzen(string $k, string $wert): void
{
    db()->prepare('INSERT INTO einstellungen (schluessel, wert) VALUES (?, ?)
                   ON CONFLICT(schluessel) DO UPDATE SET wert = excluded.wert')->execute([$k, $wert]);
}

function einstellungen_oeffentlich(): array
{
    $r = [];
    foreach (OEFFENTLICHE_EINSTELLUNGEN as $k) {
        $r[$k] = einstellung($k);
    }
    $r['smtp_passwort_gesetzt'] = einstellung('smtp_passwort') !== '';
    $r['mail_eingerichtet'] = mail_eingerichtet();
    return $r;
}

function eingerichtet(): bool
{
    return einstellung('passwort_hash') !== '' && einstellung('name') !== '';
}

function mail_eingerichtet(): bool
{
    return einstellung('smtp_server') !== '' && einstellung('smtp_benutzer') !== ''
        && einstellung('smtp_passwort') !== '' && einstellung('email') !== '';
}

/* ---------------------------------------------------------------- Anmeldung */

function setze_cookie(string $wert, int $ablauf): void
{
    setcookie(SESSION_COOKIE, $wert, [
        'expires' => $ablauf, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict',
    ]);
}

function ist_angemeldet(): bool
{
    $t = $_COOKIE[SESSION_COOKIE] ?? '';
    if (!is_string($t) || !preg_match('/^[a-f0-9]{64}$/', $t)) {
        return false;
    }
    $st = db()->prepare('SELECT 1 FROM sitzungen WHERE token_hash = ? AND gueltig_bis > ?');
    $st->execute([hash('sha256', $t), time()]);
    return (bool) $st->fetchColumn();
}

function sitzung_starten(): void
{
    $t = bin2hex(random_bytes(32));
    db()->prepare('DELETE FROM sitzungen WHERE gueltig_bis < ?')->execute([time()]);
    db()->prepare('INSERT INTO sitzungen (token_hash, gueltig_bis) VALUES (?, ?)')
        ->execute([hash('sha256', $t), time() + SESSION_DAUER]);
    setze_cookie($t, time() + SESSION_DAUER);
}

function abmelden(): void
{
    $t = $_COOKIE[SESSION_COOKIE] ?? '';
    if (is_string($t) && $t !== '') {
        db()->prepare('DELETE FROM sitzungen WHERE token_hash = ?')->execute([hash('sha256', $t)]);
    }
    setze_cookie('', time() - 3600);
}

function passwort_pruefen(string $pw): bool
{
    $hash = einstellung('passwort_hash');
    if ($hash === '' || !password_verify($pw, $hash)) {
        sleep(1);
        return false;
    }
    return true;
}

function passwort_regeln(string $pw): ?string
{
    if (mb_strlen($pw) < 6) {
        return 'Das Passwort muss mindestens 6 Zeichen haben.';
    }
    return null;
}

/** Setzt ein neues Passwort, meldet alle Sitzungen ab und liefert einen neuen Wiederherstellungs-Code. */
function passwort_setzen(string $pw): string
{
    einstellung_setzen('passwort_hash', password_hash($pw, PASSWORD_DEFAULT));
    db()->exec('DELETE FROM sitzungen');
    return wiederherstellungscode_neu();
}

function wiederherstellungscode_neu(): string
{
    $zeichen = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // ohne verwechselbare Zeichen
    $code = '';
    for ($i = 0; $i < 12; $i++) {
        $code .= $zeichen[random_int(0, strlen($zeichen) - 1)];
    }
    $code = implode('-', str_split($code, 4));
    einstellung_setzen('wiederherstellung_hash', password_hash(code_normal($code), PASSWORD_DEFAULT));
    return $code;
}

function code_normal(string $c): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $c) ?? '');
}

function wiederherstellungscode_pruefen(string $code): bool
{
    $hash = einstellung('wiederherstellung_hash');
    if ($hash === '' || !password_verify(code_normal($code), $hash)) {
        sleep(1);
        return false;
    }
    return true;
}

/** 6-stelliger Code per E-Mail, 15 Minuten gueltig, hoechstens 5 Versuche. */
function mailcode_neu(): string
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    einstellung_setzen('mailcode', json_encode([
        'hash' => password_hash($code, PASSWORD_DEFAULT), 'bis' => time() + 900, 'versuche' => 0,
    ]));
    return $code;
}

function mailcode_pruefen(string $code): bool
{
    $d = json_decode(einstellung('mailcode'), true);
    if (!is_array($d) || ($d['bis'] ?? 0) < time() || ($d['versuche'] ?? 9) >= 5) {
        sleep(1);
        return false;
    }
    $ok = password_verify(code_normal($code), (string) $d['hash']);
    if ($ok) {
        einstellung_setzen('mailcode', '');
    } else {
        $d['versuche']++;
        einstellung_setzen('mailcode', json_encode($d));
        sleep(1);
    }
    return $ok;
}

/* ------------------------------------------------------------- Formatierung */

const MONATE = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli',
                'August', 'September', 'Oktober', 'November', 'Dezember'];

function datum_de(string $iso): string
{
    [$j, $m, $t] = explode('-', substr($iso, 0, 10));
    return "$t.$m.$j";
}

function km_de(float $km, int $stellen = 1): string
{
    return number_format($km, $stellen, ',', '.');
}

function euro_de(float $betrag): string
{
    return number_format($betrag, 2, ',', '.') . ' €';
}

function text_bereinigen(mixed $wert, int $max): string
{
    $t = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', (string) ($wert ?? ''))) ?? '');
    return mb_substr($t, 0, $max);
}
