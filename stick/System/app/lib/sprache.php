<?php
/**
 * StreckenStick – Sprachen, Zahlen-, Datums- und Geldformat.
 *
 * Der deutsche Text ist zugleich der Schluessel: t('Fahrt speichern') liefert in der eingestellten Sprache
 * die Uebersetzung aus app/public/sprachen/<sprache>.json, fehlt sie, bleibt der deutsche Text stehen.
 * Platzhalter in geschweiften Klammern: {e} Einheit kurz (km/mi), {E} Einheit lang, {w} Waehrungszeichen,
 * dazu eigene wie {n} oder {datum}.
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

const SPRACHEN = ['de' => 'Deutsch', 'en' => 'English', 'nl' => 'Nederlands', 'sv' => 'Svenska'];
const WAEHRUNGEN = ['EUR' => '€', 'GBP' => '£', 'USD' => '$', 'SEK' => 'kr', 'CHF' => 'CHF'];
const EINHEITEN = ['km', 'mi'];

/** Aktuelle Sprache lesen oder setzen (unbekannte Kuerzel werden zu Deutsch). */
function sprache(?string $setzen = null): string
{
    static $s = 'de';
    if ($setzen !== null) {
        $setzen = strtolower(substr(trim($setzen), 0, 2));
        $s = isset(SPRACHEN[$setzen]) ? $setzen : 'de';
    }
    return $s;
}

/** Ist das ein gueltiges Sprachkuerzel? */
function sprache_gueltig(string $k): bool
{
    return isset(SPRACHEN[$k]);
}

/** Inhalt einer Sprachdatei: ['meta' => [...], 'texte' => [...]] */
function sprachdatei(string $sprache): array
{
    static $cache = [];
    if (!isset($cache[$sprache])) {
        $pfad = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'sprachen'
            . DIRECTORY_SEPARATOR . $sprache . '.json';
        $d = is_file($pfad) ? json_decode((string) file_get_contents($pfad), true) : null;
        $cache[$sprache] = [
            'meta' => is_array($d['meta'] ?? null) ? $d['meta'] : [],
            'texte' => is_array($d['texte'] ?? null) ? $d['texte'] : [],
        ];
    }
    return $cache[$sprache];
}

function sprach_meta(string $schluessel): mixed
{
    $m = sprachdatei(sprache())['meta'];
    return $m[$schluessel] ?? sprachdatei('de')['meta'][$schluessel] ?? null;
}

/** Text in der aktuellen Sprache, mit Platzhaltern. */
function t(string $de, array $p = []): string
{
    $s = sprache();
    $text = $s === 'de' ? $de : (string) (sprachdatei($s)['texte'][$de] ?? $de);
    if (!str_contains($text, '{')) {
        return $text;
    }
    $p += einheit_platzhalter();
    return (string) preg_replace_callback('/\{(\w+)\}/u',
        static fn(array $m): string => array_key_exists($m[1], $p) ? (string) $p[$m[1]] : $m[0], $text);
}

/** Einheit und Waehrung aus den Einstellungen (ohne Datenbank: km und Euro). */
function einheit(): string
{
    $e = function_exists('einstellung') ? einstellung('einheit', 'km') : 'km';
    return in_array($e, EINHEITEN, true) ? $e : 'km';
}

function waehrung(): string
{
    $w = function_exists('einstellung') ? einstellung('waehrung', 'EUR') : 'EUR';
    return isset(WAEHRUNGEN[$w]) ? $w : 'EUR';
}

function einheit_platzhalter(): array
{
    $mi = einheit() === 'mi';
    return ['e' => $mi ? 'mi' : 'km', 'E' => $mi ? t('Meilen') : t('Kilometer'), 'w' => WAEHRUNGEN[waehrung()]];
}

/* ------------------------------------------------------------- Formate */

function zahl_text(float $z, int $stellen = 1): string
{
    return number_format($z, $stellen, (string) sprach_meta('dez'), (string) sprach_meta('tsd'));
}

/** Betrag mit Waehrungszeichen in der Schreibweise der Sprache, z. B. 12,50 € / £12.50 / € 12,50 */
function geld_text(float $betrag): string
{
    $w = waehrung();
    $zahl = zahl_text($betrag, 2);
    $zeichen = WAEHRUNGEN[$w];
    return match (sprache()) {
        'en' => in_array($w, ['EUR', 'GBP', 'USD'], true) ? $zeichen . $zahl : $w . ' ' . $zahl,
        'nl' => $w === 'SEK' ? $zahl . ' kr' : $zeichen . ' ' . $zahl,
        default => $zahl . ' ' . $zeichen,
    };
}

/** ISO-Datum (JJJJ-MM-TT) in der Schreibweise der Sprache. */
function datum_text(string $iso): string
{
    [$j, $m, $t] = explode('-', substr($iso, 0, 10));
    return strtr((string) sprach_meta('datum'), ['TT' => $t, 'MM' => $m, 'JJJJ' => $j]);
}

/** "2026-11" -> "November 2026" */
function monat_text(string $jm): string
{
    $monate = (array) sprach_meta('monate');
    return ($monate[(int) substr($jm, 5, 2) - 1] ?? substr($jm, 5, 2)) . ' ' . substr($jm, 0, 4);
}

/**
 * Liest eine Zahl, wie Menschen sie tippen: 45.120 / 45,120 / 1.234,5 / 1,234.5 / 24,5 / 24.5.
 * Stehen Punkt und Komma darin, ist das letzte von beiden das Dezimalzeichen. Steht nur eines darin,
 * gilt es als Tausendertrennzeichen, wenn es nicht das Dezimalzeichen der Sprache ist und
 * genau Dreiergruppen folgen (45.120 auf Deutsch, 1,500 auf Englisch).
 */
function zahl_lesen(string $w, ?string $dez = null): ?float
{
    $dez ??= (string) sprach_meta('dez');
    $w = str_replace([' ', "\u{00A0}", "\u{202F}", "'", '’'], '', trim($w));
    if ($w === '') {
        return null;
    }
    $komma = strrpos($w, ',');
    $punkt = strrpos($w, '.');
    if ($komma !== false && $punkt !== false) {
        $w = $komma > $punkt ? str_replace(['.', ','], ['', '.'], $w) : str_replace(',', '', $w);
    } elseif ($komma !== false) {
        $w = ($dez !== ',' && preg_match('/^-?\d{1,3}(,\d{3})+$/', $w)) ? str_replace(',', '', $w) : str_replace(',', '.', $w);
    } elseif ($punkt !== false && $dez !== '.' && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $w)) {
        $w = str_replace('.', '', $w);
    }
    return is_numeric($w) ? (float) $w : null;
}

/** Sprache des Betriebssystems (fuer das Startfenster, bevor es Einstellungen gibt). */
function system_sprache(): string
{
    foreach (['LC_ALL', 'LC_MESSAGES', 'LANG'] as $v) {
        $l = strtolower(substr((string) getenv($v), 0, 2));
        if (sprache_gueltig($l)) {
            return $l;
        }
    }
    if (PHP_OS_FAMILY === 'Windows') {
        $aus = (string) @shell_exec('reg query "HKCU\\Control Panel\\International" /v LocaleName 2>NUL');
        if (preg_match('/LocaleName\s+REG_SZ\s+([a-z]{2})/i', $aus, $m) && sprache_gueltig(strtolower($m[1]))) {
            return strtolower($m[1]);
        }
    }
    if (PHP_OS_FAMILY === 'Darwin') {
        $aus = (string) @shell_exec('defaults read -g AppleLanguages 2>/dev/null');
        if (preg_match('/"?([a-z]{2})[-_"]/i', $aus, $m) && sprache_gueltig(strtolower($m[1]))) {
            return strtolower($m[1]);
        }
    }
    return 'en';
}
