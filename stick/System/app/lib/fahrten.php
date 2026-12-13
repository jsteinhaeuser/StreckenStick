<?php
/**
 * StreckenStick – Fahrzeuge, Kategorien, Fahrten, Favoriten, Auswertung, Import.
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

final class Eingabefehler extends RuntimeException {}

/** Zahl aus der Eingabe; Texte wie "45.120" oder "24,5" liest zahl_lesen() mit dem Dezimalzeichen $dez. */
function zahl_oder_null(mixed $w, ?string $dez = null): ?float
{
    if ($w === null || $w === '') {
        return null;
    }
    if (is_int($w) || is_float($w)) {
        return round((float) $w, 1);
    }
    $z = zahl_lesen((string) $w, $dez);
    if ($z === null) {
        throw new Eingabefehler(t('Ungültige Zahl: {wert}', ['wert' => (string) $w]));
    }
    return round($z, 1);
}

function datum_pruefen(mixed $d): string
{
    $d = (string) $d;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
        throw new Eingabefehler(t('Ungültiges Datum.'));
    }
    return $d;
}

/* ---------------------------------------------------------------- Fahrzeuge */

function fahrzeuge(bool $nurAktive = false): array
{
    $sql = 'SELECT id, bezeichnung, kennzeichen, tacho_beginn, aktiv FROM fahrzeuge'
        . ($nurAktive ? ' WHERE aktiv = 1' : '') . ' ORDER BY aktiv DESC, bezeichnung';
    $l = db()->query($sql)->fetchAll();
    foreach ($l as &$f) {
        $f['id'] = (int) $f['id'];
        $f['aktiv'] = (bool) $f['aktiv'];
        $f['tacho_beginn'] = $f['tacho_beginn'] === null ? null : (float) $f['tacho_beginn'];
        $f['letzter_tacho'] = letzter_tacho($f['id']);
    }
    return $l;
}

function fahrzeug_speichern(array $f): int
{
    $bez = text_bereinigen($f['bezeichnung'] ?? '', 80);
    if ($bez === '') {
        throw new Eingabefehler(t('Bitte eine Bezeichnung für das Fahrzeug angeben, z. B. „VW Golf“.'));
    }
    $kz = mb_strtoupper(text_bereinigen($f['kennzeichen'] ?? '', 20));
    $tacho = zahl_oder_null($f['tacho_beginn'] ?? null);
    $aktiv = !isset($f['aktiv']) || $f['aktiv'] ? 1 : 0;
    $id = (int) ($f['id'] ?? 0);
    if ($id > 0) {
        db()->prepare('UPDATE fahrzeuge SET bezeichnung = ?, kennzeichen = ?, tacho_beginn = ?, aktiv = ? WHERE id = ?')
            ->execute([$bez, $kz, $tacho, $aktiv, $id]);
        return $id;
    }
    db()->prepare('INSERT INTO fahrzeuge (bezeichnung, kennzeichen, tacho_beginn, aktiv) VALUES (?, ?, ?, ?)')
        ->execute([$bez, $kz, $tacho, $aktiv]);
    return (int) db()->lastInsertId();
}

function fahrzeug_loeschen(int $id): void
{
    $st = db()->prepare('SELECT COUNT(*) FROM fahrten WHERE fahrzeug_id = ?');
    $st->execute([$id]);
    if ((int) $st->fetchColumn() > 0) {
        throw new Eingabefehler(t('Zu diesem Fahrzeug gibt es Fahrten. Statt zu löschen: als „nicht mehr in Gebrauch“ markieren.'));
    }
    if ((int) db()->query('SELECT COUNT(*) FROM fahrzeuge')->fetchColumn() <= 1) {
        throw new Eingabefehler(t('Mindestens ein Fahrzeug muss bleiben.'));
    }
    db()->prepare('DELETE FROM fahrzeuge WHERE id = ?')->execute([$id]);
}

/** Letzter bekannter Tachostand eines Fahrzeugs (aus Fahrten, sonst Anfangsstand). */
function letzter_tacho(int $fahrzeugId, ?string $ausserId = null): ?float
{
    $st = db()->prepare('SELECT km_ende FROM fahrten WHERE fahrzeug_id = ? AND km_ende IS NOT NULL AND id <> ?
                         ORDER BY datum DESC, erstellt DESC LIMIT 1');
    $st->execute([$fahrzeugId, $ausserId ?? '']);
    $w = $st->fetchColumn();
    if ($w !== false) {
        return (float) $w;
    }
    $st = db()->prepare('SELECT tacho_beginn FROM fahrzeuge WHERE id = ?');
    $st->execute([$fahrzeugId]);
    $w = $st->fetchColumn();
    return ($w === false || $w === null) ? null : (float) $w;
}

/* --------------------------------------------------------------- Kategorien */

function kategorien(): array
{
    $l = db()->query('SELECT k.id, k.name, k.reihenfolge, (SELECT COUNT(*) FROM fahrten f WHERE f.kategorie_id = k.id) AS anzahl
                      FROM kategorien k ORDER BY k.reihenfolge, k.name')->fetchAll();
    foreach ($l as &$k) {
        $k['id'] = (int) $k['id'];
        $k['anzahl'] = (int) $k['anzahl'];
    }
    return $l;
}

function kategorie_speichern(array $k): void
{
    $name = text_bereinigen($k['name'] ?? '', 40);
    if ($name === '') {
        throw new Eingabefehler(t('Bitte einen Namen für die Kategorie angeben.'));
    }
    $id = (int) ($k['id'] ?? 0);
    try {
        if ($id > 0) {
            db()->prepare('UPDATE kategorien SET name = ? WHERE id = ?')->execute([$name, $id]);
        } else {
            $max = (int) db()->query('SELECT COALESCE(MAX(reihenfolge), 0) FROM kategorien')->fetchColumn();
            db()->prepare('INSERT INTO kategorien (name, reihenfolge) VALUES (?, ?)')->execute([$name, $max + 1]);
        }
    } catch (PDOException $e) {
        throw new Eingabefehler(t('Diese Kategorie gibt es schon.'));
    }
}

function kategorie_loeschen(int $id): void
{
    $st = db()->prepare('SELECT COUNT(*) FROM fahrten WHERE kategorie_id = ?');
    $st->execute([$id]);
    if ((int) $st->fetchColumn() > 0) {
        throw new Eingabefehler(t('Diese Kategorie wird von Fahrten verwendet und kann nicht gelöscht werden.'));
    }
    db()->prepare('DELETE FROM kategorien WHERE id = ?')->execute([$id]);
    db()->prepare('UPDATE favoriten SET kategorie_id = NULL WHERE kategorie_id = ?')->execute([$id]);
}

/* ------------------------------------------------------------------ Fahrten */

function fahrt_pruefen(mixed $f): array
{
    if (!is_array($f)) {
        throw new Eingabefehler(t('Ungültige Fahrt.'));
    }
    $id = (string) ($f['id'] ?? '');
    if (!preg_match('/^[A-Za-z0-9-]{8,64}$/', $id)) {
        $id = bin2hex(random_bytes(16));
    }
    $fz = (int) ($f['fahrzeug_id'] ?? 0);
    $st = db()->prepare('SELECT 1 FROM fahrzeuge WHERE id = ?');
    $st->execute([$fz]);
    if (!$st->fetchColumn()) {
        throw new Eingabefehler(t('Bitte ein Fahrzeug wählen.'));
    }
    $kat = (int) ($f['kategorie_id'] ?? 0);
    if ($kat > 0) {
        $st = db()->prepare('SELECT 1 FROM kategorien WHERE id = ?');
        $st->execute([$kat]);
        if (!$st->fetchColumn()) {
            $kat = 0;
        }
    }
    $pflicht = static function (string $feld, string $name, int $max) use ($f): string {
        $w = text_bereinigen($f[$feld] ?? '', $max);
        if ($w === '') {
            throw new Eingabefehler(t('{feld} fehlt.', ['feld' => t($name)]));
        }
        return str_replace("\n", ' ', $w);
    };
    $kmStart = zahl_oder_null($f['km_start'] ?? null);
    $kmEnde = zahl_oder_null($f['km_ende'] ?? null);
    if ($kmStart !== null || $kmEnde !== null) {
        if ($kmStart === null || $kmEnde === null || $kmStart < 0 || $kmEnde <= $kmStart) {
            throw new Eingabefehler(t('Tachostand: Ende muss größer als Start sein.'));
        }
        $km = round($kmEnde - $kmStart, 1);
    } else {
        $km = zahl_oder_null($f['km'] ?? null);
    }
    if ($km === null || $km <= 0 || $km > 5000) {
        throw new Eingabefehler(t('Bitte eine gültige Strecke angeben ({von} bis {bis} {e}).',
            ['von' => zahl_text(0.1), 'bis' => zahl_text(5000, 0)]));
    }
    return [
        'id' => $id,
        'datum' => datum_pruefen($f['datum'] ?? ''),
        'fahrzeug_id' => $fz,
        'kategorie_id' => $kat ?: null,
        'start' => $pflicht('start', 'Start', 200),
        'ziel' => $pflicht('ziel', 'Ziel', 200),
        'km_start' => $kmStart,
        'km_ende' => $kmEnde,
        'km' => $km,
        'zweck' => $pflicht('zweck', 'Zweck', 300),
        'notiz' => text_bereinigen($f['notiz'] ?? '', 2000),
    ];
}

function fahrt_speichern(array $f): string
{
    $jetzt = date('c');
    db()->prepare(
        'INSERT INTO fahrten (id, datum, fahrzeug_id, kategorie_id, start, ziel, km_start, km_ende, km, zweck, notiz, erstellt, geaendert)
         VALUES (:id, :datum, :fahrzeug_id, :kategorie_id, :start, :ziel, :km_start, :km_ende, :km, :zweck, :notiz, :erstellt, :geaendert)
         ON CONFLICT(id) DO UPDATE SET datum = excluded.datum, fahrzeug_id = excluded.fahrzeug_id,
            kategorie_id = excluded.kategorie_id, start = excluded.start, ziel = excluded.ziel,
            km_start = excluded.km_start, km_ende = excluded.km_ende, km = excluded.km,
            zweck = excluded.zweck, notiz = excluded.notiz, geaendert = excluded.geaendert'
    )->execute($f + ['erstellt' => $jetzt, 'geaendert' => $jetzt]);
    return $f['id'];
}

/**
 * Lueckenpruefung: passt der Start-Tachostand zum letzten Endstand des Fahrzeugs vor diesem Datum?
 * Liefert einen Hinweistext oder null.
 */
function tacho_luecke(array $f): ?string
{
    if ($f['km_start'] === null) {
        return null;
    }
    $st = db()->prepare('SELECT datum, km_ende FROM fahrten WHERE fahrzeug_id = ? AND km_ende IS NOT NULL AND id <> ?
                           AND datum <= ? ORDER BY datum DESC, erstellt DESC LIMIT 1');
    $st->execute([$f['fahrzeug_id'], $f['id'], $f['datum']]);
    $vor = $st->fetch();
    if ($vor === false) {
        $beginn = letzter_tacho((int) $f['fahrzeug_id'], $f['id']);
        if ($beginn === null || abs($beginn - $f['km_start']) < 0.05) {
            return null;
        }
        $vor = ['datum' => null, 'km_ende' => $beginn];
    }
    $diff = round($f['km_start'] - (float) $vor['km_ende'], 1);
    if (abs($diff) < 0.05) {
        return null;
    }
    $p = ['tacho' => zahl_text((float) $vor['km_ende']), 'diff' => zahl_text(abs($diff))];
    if ($vor['datum']) {
        $p['datum'] = datum_text($vor['datum']);
        return $diff > 0
            ? t('Seit der Fahrt vom {datum} (Tacho {tacho}) fehlen {diff} {e}.', $p)
            : t('Der Start-Tachostand liegt {diff} {e} unter dem Ende der Fahrt vom {datum} ({tacho}).', $p);
    }
    return $diff > 0
        ? t('Seit dem Anfangsstand (Tacho {tacho}) fehlen {diff} {e}.', $p)
        : t('Der Start-Tachostand liegt {diff} {e} unter dem Anfangsstand ({tacho}).', $p);
}

function fahrt_loeschen(string $id): void
{
    db()->prepare('DELETE FROM fahrten WHERE id = ?')->execute([$id]);
}

/** Fahrten mit Filter: von, bis (ISO-Datum), fahrzeug_id, kategorie_id. */
function fahrten_liste(array $filter = [], bool $aufsteigend = true): array
{
    $wo = [];
    $par = [];
    if (!empty($filter['von'])) {
        $wo[] = 'f.datum >= ?';
        $par[] = datum_pruefen($filter['von']);
    }
    if (!empty($filter['bis'])) {
        $wo[] = 'f.datum <= ?';
        $par[] = datum_pruefen($filter['bis']);
    }
    if (!empty($filter['fahrzeug_id'])) {
        $wo[] = 'f.fahrzeug_id = ?';
        $par[] = (int) $filter['fahrzeug_id'];
    }
    if (!empty($filter['kategorie_id'])) {
        $wo[] = 'f.kategorie_id = ?';
        $par[] = (int) $filter['kategorie_id'];
    }
    $r = $aufsteigend ? 'ASC' : 'DESC';
    $sql = 'SELECT f.*, z.bezeichnung AS fahrzeug, z.kennzeichen, k.name AS kategorie
            FROM fahrten f JOIN fahrzeuge z ON z.id = f.fahrzeug_id LEFT JOIN kategorien k ON k.id = f.kategorie_id'
        . ($wo ? ' WHERE ' . implode(' AND ', $wo) : '') . " ORDER BY f.datum $r, f.erstellt $r";
    $st = db()->prepare($sql);
    $st->execute($par);
    $l = $st->fetchAll();
    foreach ($l as &$f) {
        foreach (['km_start', 'km_ende', 'km'] as $k) {
            $f[$k] = $f[$k] === null ? null : (float) $f[$k];
        }
        $f['fahrzeug_id'] = (int) $f['fahrzeug_id'];
        $f['kategorie_id'] = $f['kategorie_id'] === null ? null : (int) $f['kategorie_id'];
        $f['kategorie'] = $f['kategorie'] ?? '';
    }
    return $l;
}

/** Summen fuer einen Zeitraum: gesamt, je Monat, je Kategorie, je Fahrzeug, mit Pauschale. */
function auswertung(array $fahrten): array
{
    $cent = einstellung('pauschale_aktiv') === '1' ? (int) einstellung('pauschale_cent', '30') : 0;
    $erg = ['anzahl' => count($fahrten), 'km' => 0.0, 'monate' => [], 'kategorien' => [], 'fahrzeuge' => [],
            'pauschale_cent' => $cent];
    foreach ($fahrten as $f) {
        $erg['km'] += $f['km'];
        foreach ([['monate', substr($f['datum'], 0, 7)],
                  ['kategorien', $f['kategorie'] !== '' ? $f['kategorie'] : t('ohne Kategorie')],
                  ['fahrzeuge', $f['fahrzeug'] . ($f['kennzeichen'] !== '' ? ' (' . $f['kennzeichen'] . ')' : '')]] as [$gruppe, $schl]) {
            $erg[$gruppe][$schl] ??= ['anzahl' => 0, 'km' => 0.0];
            $erg[$gruppe][$schl]['anzahl']++;
            $erg[$gruppe][$schl]['km'] += $f['km'];
        }
    }
    ksort($erg['monate']);
    $erg['km'] = round($erg['km'], 1);
    $erg['betrag'] = $cent > 0 ? round($erg['km'] * $cent / 100, 2) : null;
    return $erg;
}

/* ---------------------------------------------------------------- Favoriten */

function favoriten(): array
{
    $l = db()->query('SELECT * FROM favoriten ORDER BY name')->fetchAll();
    foreach ($l as &$f) {
        $f['id'] = (int) $f['id'];
        $f['km'] = $f['km'] === null ? null : (float) $f['km'];
        $f['kategorie_id'] = $f['kategorie_id'] === null ? null : (int) $f['kategorie_id'];
        $f['fahrzeug_id'] = $f['fahrzeug_id'] === null ? null : (int) $f['fahrzeug_id'];
    }
    return $l;
}

function favorit_speichern(array $f): void
{
    $start = text_bereinigen($f['start'] ?? '', 200);
    $ziel = text_bereinigen($f['ziel'] ?? '', 200);
    if ($start === '' || $ziel === '') {
        throw new Eingabefehler(t('Für einen Favoriten bitte Start und Ziel angeben.'));
    }
    $name = text_bereinigen($f['name'] ?? '', 60);
    if ($name === '') {
        $name = $start . ' → ' . $ziel;
    }
    $par = [$name, $start, $ziel, zahl_oder_null($f['km'] ?? null), text_bereinigen($f['zweck'] ?? '', 300),
            ((int) ($f['kategorie_id'] ?? 0)) ?: null, ((int) ($f['fahrzeug_id'] ?? 0)) ?: null];
    $id = (int) ($f['id'] ?? 0);
    if ($id > 0) {
        db()->prepare('UPDATE favoriten SET name=?, start=?, ziel=?, km=?, zweck=?, kategorie_id=?, fahrzeug_id=? WHERE id=?')
            ->execute([...$par, $id]);
    } else {
        db()->prepare('INSERT INTO favoriten (name, start, ziel, km, zweck, kategorie_id, fahrzeug_id) VALUES (?,?,?,?,?,?,?)')
            ->execute($par);
    }
}

function favorit_loeschen(int $id): void
{
    db()->prepare('DELETE FROM favoriten WHERE id = ?')->execute([$id]);
}

/* -------------------------------------------------------------------- Import */

/**
 * Importiert Fahrten aus einer CSV-Datei (Export der NAS-Version oder dieser App).
 * Erkannt werden die Spalten ueber die Kopfzeile. Liefert [importiert, uebersprungen, fehler[]].
 */
function csv_importieren(string $inhalt, int $fahrzeugId, ?int $kategorieId): array
{
    $inhalt = preg_replace('/^\xEF\xBB\xBF/', '', $inhalt) ?? '';
    if (!mb_check_encoding($inhalt, 'UTF-8')) {
        $inhalt = mb_convert_encoding($inhalt, 'UTF-8', 'Windows-1252');
    }
    $zeilen = preg_split('/\r\n|\n|\r/', $inhalt) ?: [];
    $namen = import_spaltennamen();
    // Kopfzeile suchen: die Zeile mit einer Zelle "Datum" (oder "Date" usw.)
    $kopf = null;
    $trenner = ';';
    while ($zeilen) {
        $z = array_shift($zeilen);
        $t = substr_count($z, ';') >= substr_count($z, ',') ? ';' : ',';
        $zellen = array_map(fn($s) => mb_strtolower(trim((string) $s)), str_getcsv($z, $t, '"', ''));
        if (array_intersect($zellen, array_keys($namen['datum']))) {
            $trenner = $t;
            $kopf = $zellen;
            break;
        }
    }
    if ($kopf === null) {
        throw new Eingabefehler(t('In der Datei wurde keine Kopfzeile mit „Datum“ gefunden.'));
    }
    $sp = [];
    $dez = ',';
    foreach ($namen as $feld => $varianten) {
        $sp[$feld] = null;
        foreach ($kopf as $i => $k) {
            if (isset($varianten[$k])) {
                $sp[$feld] = $i;
                if ($feld === 'datum') {
                    $dez = $varianten[$k]; // Dezimalzeichen der Sprache, in der die Datei geschrieben ist
                }
                break;
            }
        }
    }
    foreach (['datum' => 'Datum', 'start' => 'Start', 'ziel' => 'Ziel', 'km' => 'Kilometer', 'zweck' => 'Zweck'] as $p => $name) {
        if ($sp[$p] === null) {
            throw new Eingabefehler(t('Spalte „{name}“ fehlt in der Datei.', ['name' => t($name)]));
        }
    }
    $katNachName = [];
    foreach (kategorien() as $k) {
        $katNachName[mb_strtolower($k['name'])] = $k['id'];
    }
    $ok = 0;
    $weg = 0;
    $fehler = [];
    db()->beginTransaction();
    foreach ($zeilen as $nr => $z) {
        if (trim($z) === '') {
            continue;
        }
        $w = str_getcsv($z, $trenner, '"', '');
        $hole = fn(?int $i) => $i === null ? '' : trim((string) ($w[$i] ?? ''));
        $datum = $hole($sp['datum']);
        if (preg_match('#^(\d{1,2})[./-](\d{1,2})[./-](\d{4})$#', $datum, $m)) {
            $datum = sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) {
            $weg++; // Summenzeilen u. Ae.
            continue;
        }
        $kat = $kategorieId;
        $katName = mb_strtolower($hole($sp['kategorie']));
        if ($katName !== '' && isset($katNachName[$katName])) {
            $kat = $katNachName[$katName];
        }
        try {
            $f = fahrt_pruefen([
                'datum' => $datum, 'fahrzeug_id' => $fahrzeugId, 'kategorie_id' => $kat,
                'start' => $hole($sp['start']), 'ziel' => $hole($sp['ziel']),
                'km_start' => zahl_oder_null($hole($sp['km_start']), $dez), 'km_ende' => zahl_oder_null($hole($sp['km_ende']), $dez),
                'km' => zahl_oder_null($hole($sp['km']), $dez), 'zweck' => $hole($sp['zweck']), 'notiz' => $hole($sp['notiz']),
            ]);
            // Doppelte vermeiden: gleiche Fahrt (Datum, Start, Ziel, km, Fahrzeug) schon vorhanden?
            $st = db()->prepare('SELECT 1 FROM fahrten WHERE datum=? AND start=? AND ziel=? AND km=? AND fahrzeug_id=?');
            $st->execute([$f['datum'], $f['start'], $f['ziel'], $f['km'], $f['fahrzeug_id']]);
            if ($st->fetchColumn()) {
                $weg++;
                continue;
            }
            if (isset(abschluesse()[substr($f['datum'], 0, 4)])) {
                throw new Eingabefehler(t('Das Jahr {jahr} ist abgeschlossen.', ['jahr' => substr($f['datum'], 0, 4)]));
            }
            fahrt_speichern($f);
            $ok++;
        } catch (Eingabefehler $e) {
            $fehler[] = t('Zeile {nr}', ['nr' => $nr + 2]) . ': ' . $e->getMessage();
        }
    }
    db()->commit();
    return ['importiert' => $ok, 'uebersprungen' => $weg, 'fehler' => array_slice($fehler, 0, 20)];
}

/**
 * Spaltennamen fuer den Import in allen Sprachen: feld => [name in Kleinbuchstaben => Dezimalzeichen der Sprache].
 * Dazu aeltere Namen (NAS-Version) und kurze Varianten.
 */
function import_spaltennamen(): array
{
    $felder = ['datum' => ['Datum'], 'start' => ['Start'], 'ziel' => ['Ziel'], 'km_start' => ['Tacho Start'],
        'km_ende' => ['Tacho Ende'], 'km' => ['Kilometer', 'Meilen'], 'zweck' => ['Zweck'], 'kategorie' => ['Kategorie'],
        'notiz' => ['Notiz']];
    $extra = ['km_start' => ['km-start', 'km start'], 'km_ende' => ['km-ende', 'km ende'], 'km' => ['km', 'mi'],
        'zweck' => ['zweck / anlass']];
    $alt = sprache();
    $namen = [];
    foreach (array_keys(SPRACHEN) as $sp) {
        sprache($sp);
        $dez = (string) sprach_meta('dez');
        foreach ($felder as $feld => $keys) {
            foreach ($keys as $k) {
                $namen[$feld][mb_strtolower(t($k))] ??= $dez;
            }
        }
    }
    sprache($alt);
    foreach ($extra as $feld => $l) {
        foreach ($l as $n) {
            $namen[$feld][$n] ??= ',';
        }
    }
    return $namen;
}

/** Standard-Kategorien der Ersteinrichtung in die gewaehlte Sprache uebersetzen (nur unbenutzte). */
function kategorien_uebersetzen(): void
{
    $st = db()->prepare('UPDATE kategorien SET name = ? WHERE name = ?
                         AND NOT EXISTS (SELECT 1 FROM fahrten WHERE kategorie_id = kategorien.id)');
    $namen = ['Ehrenamt' => t('Ehrenamt'), 'Dienstlich' => t('Dienstlich'), 'Arbeitsweg' => t('Arbeitsweg'), 'Privat' => t('Privat')];
    foreach ($namen as $de => $name) {
        if ($name !== $de) {
            $st->execute([$name, $de]);
        }
    }
}

/* ---------------------------------------------------------- Datensicherung */

function sicherungen_ordner(): string
{
    $d = daten_ordner() . DIRECTORY_SEPARATOR . 'Sicherungen';
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
    return $d;
}

/** Erstellt eine konsistente Kopie der Datenbank und behaelt die letzten $behalten Stueck. */
function sicherung_erstellen(int $behalten = 10): string
{
    $basis = 'fahrtenbuch_' . date('Y-m-d_His');
    $name = $basis . '.sqlite';
    // Mehrere Sicherungen in derselben Sekunde (z. B. Import und gleich danach "Jetzt sichern")
    for ($n = 2; is_file(sicherungen_ordner() . DIRECTORY_SEPARATOR . $name); $n++) {
        $name = $basis . '_' . $n . '.sqlite';
    }
    $ziel = sicherungen_ordner() . DIRECTORY_SEPARATOR . $name;
    db()->exec('VACUUM INTO ' . db()->quote($ziel));
    $alle = glob(sicherungen_ordner() . DIRECTORY_SEPARATOR . 'fahrtenbuch_*.sqlite') ?: [];
    sort($alle);
    while (count($alle) > $behalten) {
        @unlink(array_shift($alle));
    }
    return $name;
}

function sicherungen(): array
{
    $alle = glob(sicherungen_ordner() . DIRECTORY_SEPARATOR . 'fahrtenbuch_*.sqlite') ?: [];
    rsort($alle);
    return array_map(fn($p) => ['name' => basename($p), 'groesse' => filesize($p), 'zeit' => date('c', filemtime($p))], $alle);
}

/** Erstellt eine frische Sicherung fuer den Download und merkt sich den Zeitpunkt. Liefert den Inhalt. */
function sicherung_zum_laden(): string
{
    $name = sicherung_erstellen();
    $inhalt = (string) file_get_contents(sicherungen_ordner() . DIRECTORY_SEPARATOR . $name);
    einstellung_setzen('sicherung_geladen', date('c'));
    return $inhalt;
}

/**
 * Erinnerung: Die letzte Sicherung auf dem Computer ist mehr als 30 Tage her.
 * Ohne bisherige Sicherung zaehlt die aelteste erfasste Fahrt, damit nicht gleich nach der Einrichtung gemahnt wird.
 */
function sicherung_faellig(): bool
{
    $ref = einstellung('sicherung_geladen');
    if ($ref === '') {
        $ref = (string) db()->query('SELECT MIN(erstellt) FROM fahrten')->fetchColumn();
    }
    $zeit = $ref === '' ? false : strtotime($ref);
    return $zeit !== false && $zeit < time() - 30 * 86400;
}

/* ---------------------------------------------------------- Jahresabschluss */

/** Abgeschlossene Jahre: Jahr => Zeitpunkt des Abschlusses (ISO). */
function abschluesse(): array
{
    $d = json_decode(einstellung('abschluesse'), true);
    return is_array($d) ? $d : [];
}

function jahr_abschliessen(int $jahr, bool $abschliessen): void
{
    if ($jahr < 1990 || $jahr > (int) date('Y')) {
        throw new Eingabefehler(t('Ungültiges Jahr.'));
    }
    $a = abschluesse();
    if ($abschliessen) {
        $a[(string) $jahr] = date('c');
    } else {
        unset($a[(string) $jahr]);
    }
    ksort($a);
    einstellung_setzen('abschluesse', $a ? (string) json_encode($a) : '');
}

/** Hinweis, wenn eine Fahrt (bisheriges oder neues Datum) in einem abgeschlossenen Jahr liegt, sonst null. */
function abschluss_hinweis(string $id, ?string $neuesDatum): ?string
{
    $jahre = [];
    $st = db()->prepare('SELECT datum FROM fahrten WHERE id = ?');
    $st->execute([$id]);
    $alt = $st->fetchColumn();
    if ($alt !== false) {
        $jahre[] = substr((string) $alt, 0, 4);
    }
    if ($neuesDatum !== null) {
        $jahre[] = substr($neuesDatum, 0, 4);
    }
    $a = abschluesse();
    foreach (array_unique($jahre) as $j) {
        if (isset($a[$j])) {
            return t('Das Jahr {jahr} ist abgeschlossen. Fahrten darin sollten nur noch in Ausnahmefällen geändert werden.', ['jahr' => $j]);
        }
    }
    return null;
}
