<?php
/**
 * StreckenStick – Adresssuche (Nominatim) und Streckenlaenge (OSRM), Daten von OpenStreetMap.
 * Kostenlos und ohne Schluessel, fuer geringe Nutzung gedacht: Ergebnisse werden 90 Tage
 * zwischengespeichert, zwischen zwei Abfragen liegt mindestens eine Sekunde.
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

const KARTE_CACHE_TAGE = 90;

function karte_abruf(string $url): ?array
{
    $schl = hash('sha256', $url);
    $st = db()->prepare('SELECT antwort FROM kartencache WHERE schluessel = ? AND zeit > ?');
    $st->execute([$schl, time() - KARTE_CACHE_TAGE * 86400]);
    $t = $st->fetchColumn();
    if ($t !== false) {
        return json_decode((string) $t, true);
    }
    $letzte = (float) einstellung('karte_letzte', '0');
    $warten = $letzte + 1.1 - microtime(true);
    if ($warten > 0) {
        usleep((int) ($warten * 1e6));
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => 'User-Agent: ' . APP_NAME . '/' . APP_VERSION . " (privat)\r\nAccept-Language: " . sprache() . "\r\n",
            'timeout' => 8,
            'ignore_errors' => true,
        ],
        'ssl' => ['cafile' => ca_datei()],
    ]);
    $roh = @file_get_contents($url, false, $ctx);
    einstellung_setzen('karte_letzte', (string) microtime(true));
    $status = 0;
    foreach (http_get_last_response_headers() ?? [] as $kopf) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $kopf, $m)) {
            $status = (int) $m[1];
        }
    }
    if ($roh === false || $status !== 200) {
        return null;
    }
    $daten = json_decode($roh, true);
    if (!is_array($daten)) {
        return null;
    }
    db()->prepare('INSERT OR REPLACE INTO kartencache (schluessel, antwort, zeit) VALUES (?, ?, ?)')->execute([$schl, $roh, time()]);
    return $daten;
}

/** Zertifikatsliste fuer HTTPS: mitgelieferte Datei, sonst die des Systems. */
function ca_datei(): ?string
{
    $p = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'cacert.pem';
    return is_file($p) ? $p : null;
}

function adressen_suchen(string $text): ?array
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    if (mb_strlen($text) < 3) {
        return [];
    }
    $url = 'https://nominatim.openstreetmap.org/search?' . http_build_query(array_filter([
        'q' => mb_substr($text, 0, 150), 'format' => 'jsonv2', 'addressdetails' => 1, 'limit' => 8,
        'countrycodes' => einstellung('karte_laender') ?: (sprache() === 'de' ? 'de,at,ch' : ''), 'accept-language' => sprache(),
    ], fn($w) => $w !== ''));
    $daten = karte_abruf($url);
    if ($daten === null) {
        return null;
    }
    $liste = [];
    foreach ($daten as $t) {
        if (!isset($t['lat'], $t['lon'])) {
            continue;
        }
        $a = $t['address'] ?? [];
        $ort = $a['city'] ?? $a['town'] ?? $a['village'] ?? $a['municipality'] ?? $a['hamlet'] ?? '';
        $strasse = trim(($a['road'] ?? $a['pedestrian'] ?? '') . ' ' . ($a['house_number'] ?? ''));
        $teile = [];
        $name = trim((string) ($t['name'] ?? ''));
        if ($name !== '' && $name !== ($a['road'] ?? '') && $name !== $ort) {
            $teile[] = $name;
        }
        if ($strasse !== '') {
            $teile[] = $strasse;
        }
        $teile[] = trim(($a['postcode'] ?? '') . ' ' . $ort);
        $bez = implode(', ', array_filter($teile, fn($s) => $s !== '')) ?: (string) ($t['display_name'] ?? '');
        $liste[$bez] = ['name' => mb_substr($bez, 0, 200), 'lat' => (float) $t['lat'], 'lon' => (float) $t['lon']];
    }
    return array_values($liste);
}

/** Streckenlaenge in der eingestellten Einheit (km oder Meilen). */
function strecke_km(float $lat1, float $lon1, float $lat2, float $lon2): ?float
{
    $url = sprintf('https://router.project-osrm.org/route/v1/driving/%.5F,%.5F;%.5F,%.5F?overview=false', $lon1, $lat1, $lon2, $lat2);
    $m = karte_abruf($url)['routes'][0]['distance'] ?? null;
    if (!is_numeric($m)) {
        return null;
    }
    return round($m / (einheit() === 'mi' ? 1609.344 : 1000), 1);
}

function orte(): array
{
    $l = db()->query('SELECT name, lat, lon FROM orte ORDER BY name')->fetchAll();
    foreach ($l as &$o) {
        $o['lat'] = (float) $o['lat'];
        $o['lon'] = (float) $o['lon'];
    }
    return $l;
}

function ort_merken(mixed $o): void
{
    if (!is_array($o)) {
        return;
    }
    $name = text_bereinigen($o['name'] ?? '', 200);
    $lat = $o['lat'] ?? null;
    $lon = $o['lon'] ?? null;
    if ($name === '' || !is_numeric($lat) || !is_numeric($lon) || abs((float) $lat) > 90 || abs((float) $lon) > 180) {
        return;
    }
    db()->prepare('INSERT OR REPLACE INTO orte (name, lat, lon) VALUES (?, ?, ?)')->execute([$name, (float) $lat, (float) $lon]);
}
