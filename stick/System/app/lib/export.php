<?php
/**
 * StreckenStick – Export als PDF, CSV, ODS (LibreOffice) und XLSX (Excel).
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

/** Sammelt alles, was jeder Export braucht. */
function export_daten(array $filter): array
{
    $fahrten = fahrten_liste($filter);
    $erg = auswertung($fahrten);
    $fzIds = array_unique(array_column($fahrten, 'fahrzeug_id'));
    if (!empty($filter['fahrzeug_id'])) {
        $fzIds = [(int) $filter['fahrzeug_id']];
    }
    $fzText = '';
    if (count($fzIds) === 1) {
        foreach (fahrzeuge() as $fz) {
            if ($fz['id'] === (int) reset($fzIds)) {
                $fzText = $fz['bezeichnung'] . ($fz['kennzeichen'] !== '' ? ', ' . t('Kennzeichen') . ' ' . $fz['kennzeichen'] : '');
            }
        }
    } elseif (count($fzIds) === 0 && count(fahrzeuge()) === 1) {
        $fz = fahrzeuge()[0];
        $fzText = $fz['bezeichnung'] . ($fz['kennzeichen'] !== '' ? ', ' . t('Kennzeichen') . ' ' . $fz['kennzeichen'] : '');
    }
    $kategorie = '';
    if (!empty($filter['kategorie_id'])) {
        foreach (kategorien() as $k) {
            if ($k['id'] === (int) $filter['kategorie_id']) {
                $kategorie = $k['name'];
            }
        }
    }
    $von = $filter['von'] ?? '';
    $bis = $filter['bis'] ?? '';
    $zeitraum = match (true) {
        $von !== '' && $bis !== '' => datum_text($von) . ' – ' . datum_text($bis),
        $von !== '' => t('ab {datum}', ['datum' => datum_text($von)]),
        $bis !== '' => t('bis {datum}', ['datum' => datum_text($bis)]),
        default => t('alle Fahrten'),
    };
    $person = array_values(array_filter([
        einstellung('name'),
        trim(einstellung('strasse') . ', ' . trim(einstellung('plz') . ' ' . einstellung('ort')), ', '),
        einstellung('telefon') !== '' ? t('Telefon') . ' ' . einstellung('telefon') : '',
        einstellung('email') !== '' ? t('E-Mail') . ' ' . einstellung('email') : '',
    ]));
    return [
        'fahrten' => $fahrten, 'auswertung' => $erg, 'person' => $person, 'fahrzeug' => $fzText,
        'mehrereFahrzeuge' => count($fzIds) > 1, 'kategorie' => $kategorie, 'zeitraum' => $zeitraum,
        'dateiname' => dateiname(t('Fahrtenbuch') . '_' . ($von !== '' ? $von : t('Beginn')) . '_' . t('bis') . '_' . ($bis !== '' ? $bis : date('Y-m-d'))),
    ];
}

/** Dateiname ohne Zeichen, die Windows oder macOS stoeren (Leerzeichen werden zu _). */
function dateiname(string $n): string
{
    return (string) preg_replace('#[\\\\/:*?"<>|\s]+#u', '_', $n);
}

function tacho_text(array $f): string
{
    return ($f['km_start'] !== null && $f['km_ende'] !== null) ? zahl_text($f['km_start']) . ' – ' . zahl_text($f['km_ende']) : '';
}

/** "Summe: 3 Fahrten, 49,4 km" */
function summe_text(array $e): string
{
    return t('Summe: {fahrten}, {strecke}', [
        'fahrten' => $e['anzahl'] === 1 ? t('1 Fahrt') : t('{n} Fahrten', ['n' => $e['anzahl']]),
        'strecke' => zahl_text($e['km']) . ' ' . t('{e}'),
    ]);
}

/** "Kilometerpauschale 0,30 €/km: 14,82 €" */
function pauschale_text(array $e): string
{
    $p = ['satz' => geld_text($e['pauschale_cent'] / 100) . '/' . t('{e}'), 'betrag' => geld_text((float) $e['betrag'])];
    return einheit() === 'mi' ? t('Meilenpauschale {satz}: {betrag}', $p) : t('Kilometerpauschale {satz}: {betrag}', $p);
}

function erstellt_text(): string
{
    return t('Fahrtenbuch – erstellt am {datum}, {zeit} Uhr', ['datum' => datum_text(date('Y-m-d')), 'zeit' => date('H:i')]);
}

/** Uebersichtsbloecke: [Titel, [Name => [anzahl, km]]] */
function uebersicht_bloecke(array $e, bool $fahrzeugeImmer): array
{
    $monate = [];
    foreach ($e['monate'] as $jm => $w) {
        $monate[monat_text((string) $jm)] = $w;
    }
    $b = [[t('Monat'), $monate], [t('Kategorie'), $e['kategorien']]];
    if ($fahrzeugeImmer || count($e['fahrzeuge']) > 1) {
        $b[] = [t('Fahrzeug'), $e['fahrzeuge']];
    }
    return $b;
}

/* ---------------------------------------------------------------------- PDF */

function export_pdf(array $d): string
{
    $pdf = new EinfachesPdf(t('Fahrtenbuch') . ' ' . $d['zeitraum']);
    $rand = 36.0;
    $breite = EinfachesPdf::BREITE - 2 * $rand;
    $unten = EinfachesPdf::HOEHE - 48;
    $gs = 8.2;
    $zh = 10.2;
    $sp = [[t('Datum'), 54, false]];
    if ($d['mehrereFahrzeuge']) {
        $sp[] = [t('Fahrzeug'), 72, false];
    }
    array_push($sp, [t('Start'), 108, false], [t('Ziel'), 108, false], [t('Tachostand'), 84, false], [t('{e}'), 42, true],
        [t('Kategorie'), 62, false], [t('Zweck'), 150, false]);
    $rest = $breite - array_sum(array_column($sp, 1));
    $sp[] = [t('Notiz'), $rest, false];

    $pdf->neueSeite();
    $pdf->text($rand, $rand, t('Fahrtenbuch'), 16, true);
    $y = $rand + 24;
    // Kopf: links Person, rechts Fahrzeug und Zeitraum
    foreach ($d['person'] as $i => $z) {
        $pdf->text($rand, $y + $i * 12, $z, 9, $i === 0);
    }
    $rechts = array_filter([
        t('Fahrzeug') . ': ' . ($d['fahrzeug'] !== '' ? $d['fahrzeug'] : t('alle')),
        t('Zeitraum') . ': ' . $d['zeitraum'],
        $d['kategorie'] !== '' ? t('Kategorie') . ': ' . $d['kategorie'] : '',
    ]);
    foreach ($rechts as $i => $z) {
        $pdf->text($rand + $breite - 320, $y + $i * 12, $z, 9, false, 320);
    }
    $y += max(count($d['person']), count($rechts)) * 12 + 14;

    $kopf = function (float $y) use ($pdf, $sp, $rand, $breite, $gs): float {
        $pdf->rechteck($rand, $y, $breite, 16, '0.12 0.25 0.69');
        $x = $rand;
        foreach ($sp as [$t, $b, $r]) {
            $pdf->text($x + 3, $y + 4.2, $t, $gs, true, $r ? $b - 6 : null, '1 1 1');
            $x += $b;
        }
        return $y + 16;
    };
    $y = $kopf($y);
    if (!$d['fahrten']) {
        $pdf->text($rand + 4, $y + 8, t('Keine Fahrten in diesem Zeitraum.'), 9);
        $y += 24;
    }
    foreach ($d['fahrten'] as $i => $f) {
        $werte = [datum_text($f['datum'])];
        if ($d['mehrereFahrzeuge']) {
            $werte[] = $f['fahrzeug'];
        }
        array_push($werte, $f['start'], $f['ziel'], tacho_text($f), zahl_text($f['km']), $f['kategorie'], $f['zweck'], $f['notiz']);
        $zellen = [];
        $max = 1;
        foreach ($sp as $k => [, $b]) {
            $zellen[$k] = $pdf->umbrechen((string) $werte[$k], $b - 6, $gs);
            $max = max($max, count($zellen[$k]));
        }
        $h = $max * $zh + 6;
        if ($y + $h > $unten) {
            $pdf->neueSeite();
            $y = $kopf($rand);
        }
        if ($i % 2 === 1) {
            $pdf->rechteck($rand, $y, $breite, $h, '0.96 0.97 0.98');
        }
        $x = $rand;
        foreach ($sp as $k => [, $b, $r]) {
            foreach ($zellen[$k] as $z => $zeile) {
                $pdf->text($x + 3, $y + 3.5 + $z * $zh, $zeile, $gs, false, $r ? $b - 6 : null);
            }
            $x += $b;
        }
        $y += $h;
        $pdf->linie($rand, $y, $rand + $breite, $y);
    }
    $e = $d['auswertung'];
    if ($y + 40 > $unten) {
        $pdf->neueSeite();
        $y = $rand;
    }
    $pdf->text($rand + 3, $y + 7, summe_text($e), 10, true);
    if ($e['betrag'] !== null) {
        $pdf->text($rand + 3, $y + 21, pauschale_text($e), 10, true);
        $y += 14;
    }
    $y += 34;

    // Uebersichten nebeneinander: Monate | Kategorien | (Fahrzeuge)
    $bloecke = uebersicht_bloecke($e, false);
    $hoehe = 18 + 16 + (max(array_map(fn($b) => count($b[1]), $bloecke)) + 1) * 14;
    if ($y + $hoehe > $unten) {
        $pdf->neueSeite();
        $y = $rand;
    }
    $pdf->text($rand, $y, t('Übersicht'), 12, true);
    $y += 20;
    $bb = [110, 46, 62];
    $mitEuro = $e['betrag'] !== null;
    if ($mitEuro) {
        $bb[] = 64;
    }
    $blockBreite = array_sum($bb);
    $x0 = $rand;
    foreach ($bloecke as [$titel, $zeilen]) {
        $yy = $y;
        $pdf->rechteck($x0, $yy, $blockBreite, 16, '0.12 0.25 0.69');
        $pdf->text($x0 + 3, $yy + 4.2, $titel, $gs, true, null, '1 1 1');
        $pdf->text($x0 + $bb[0] + 3, $yy + 4.2, t('Fahrten'), $gs, true, $bb[1] - 6, '1 1 1');
        $pdf->text($x0 + $bb[0] + $bb[1] + 3, $yy + 4.2, t('{e}'), $gs, true, $bb[2] - 6, '1 1 1');
        if ($mitEuro) {
            $pdf->text($x0 + $bb[0] + $bb[1] + $bb[2] + 3, $yy + 4.2, t('Betrag'), $gs, true, $bb[3] - 6, '1 1 1');
        }
        $yy += 16;
        foreach ($zeilen as $name => $w) {
            $pdf->text($x0 + 3, $yy + 3, (string) $name, $gs);
            $pdf->text($x0 + $bb[0] + 3, $yy + 3, (string) $w['anzahl'], $gs, false, $bb[1] - 6);
            $pdf->text($x0 + $bb[0] + $bb[1] + 3, $yy + 3, zahl_text($w['km']), $gs, false, $bb[2] - 6);
            if ($mitEuro) {
                $pdf->text($x0 + $bb[0] + $bb[1] + $bb[2] + 3, $yy + 3, geld_text($w['km'] * $e['pauschale_cent'] / 100), $gs, false, $bb[3] - 6);
            }
            $yy += 14;
            $pdf->linie($x0, $yy, $x0 + $blockBreite, $yy);
        }
        $x0 += $blockBreite + 24;
        if ($x0 + $blockBreite > $rand + $breite) {
            break;
        }
    }
    $y += $hoehe;

    // Unterschrift
    if ($y + 60 > $unten) {
        $pdf->neueSeite();
        $y = $rand + 20;
    }
    $y += 30;
    $pdf->linie($rand, $y, $rand + 220, $y, '0 0 0', 0.8);
    $pdf->linie($rand + 280, $y, $rand + 500, $y, '0 0 0', 0.8);
    $pdf->text($rand, $y + 4, t('Ort, Datum'), 8, false, null, '0.3 0.3 0.3');
    $pdf->text($rand + 280, $y + 4, t('Unterschrift'), 8, false, null, '0.3 0.3 0.3');

    $pdf->fusszeilen(erstellt_text());
    return $pdf->ausgabe();
}

/* ------------------------------------------------------------------- Drucken */

/** Dieselbe Auswertung wie im PDF, als HTML-Baustein zum Drucken im Browser. */
function export_druck(array $d): string
{
    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $e = $d['auswertung'];
    $mitEuro = $e['betrag'] !== null;
    $o = '<h1>' . $h(t('Fahrtenbuch')) . '</h1><div class="dk-kopf"><div>';
    foreach ($d['person'] as $i => $z) {
        $o .= $i === 0 ? '<b>' . $h($z) . '</b><br>' : $h($z) . '<br>';
    }
    $o .= '</div><div>' . $h(t('Fahrzeug') . ': ' . ($d['fahrzeug'] !== '' ? $d['fahrzeug'] : t('alle')))
        . '<br>' . $h(t('Zeitraum') . ': ' . $d['zeitraum']);
    if ($d['kategorie'] !== '') {
        $o .= '<br>' . $h(t('Kategorie') . ': ' . $d['kategorie']);
    }
    $o .= '</div></div>';

    // Spalte => CSS-Klasse (z = rechtsbuendig, nw = nicht umbrechen)
    $spalten = ['Datum' => 'nw'];
    if ($d['mehrereFahrzeuge']) {
        $spalten['Fahrzeug'] = '';
    }
    $spalten += ['Start' => '', 'Ziel' => '', 'Tachostand' => 'nw', '{e}' => 'z', 'Kategorie' => '', 'Zweck' => '', 'Notiz' => ''];
    $klassen = array_values($spalten);
    $o .= '<table class="dk-fahrten"><thead><tr>';
    foreach ($spalten as $s => $k) {
        $o .= '<th' . ($k === 'z' ? ' class="z"' : '') . '>' . $h(t($s)) . '</th>';
    }
    $o .= '</tr></thead><tbody>';
    if (!$d['fahrten']) {
        $o .= '<tr><td colspan="' . count($spalten) . '">' . $h(t('Keine Fahrten in diesem Zeitraum.')) . '</td></tr>';
    }
    foreach ($d['fahrten'] as $f) {
        $werte = [datum_text($f['datum'])];
        if ($d['mehrereFahrzeuge']) {
            $werte[] = $f['fahrzeug'];
        }
        array_push($werte, $f['start'], $f['ziel'], tacho_text($f), zahl_text($f['km']), $f['kategorie'], $f['zweck'], $f['notiz']);
        $o .= '<tr>';
        foreach ($werte as $k => $w) {
            $klasse = $klassen[$k] !== '' ? ' class="' . $klassen[$k] . '"' : '';
            $o .= '<td' . $klasse . '>' . nl2br($h((string) $w)) . '</td>';
        }
        $o .= '</tr>';
    }
    $o .= '</tbody></table>';

    $o .= '<p class="dk-summe">' . $h(summe_text($e));
    if ($mitEuro) {
        $o .= '<br>' . $h(pauschale_text($e));
    }
    $o .= '</p>';

    $bloecke = uebersicht_bloecke($e, false);
    $o .= '<div class="dk-block"><h2>' . $h(t('Übersicht')) . '</h2><div class="dk-uebersicht">';
    foreach ($bloecke as [$titel, $zeilen]) {
        $o .= '<table><thead><tr><th>' . $h($titel) . '</th><th class="z">' . $h(t('Fahrten')) . '</th><th class="z">' . $h(t('{e}')) . '</th>'
            . ($mitEuro ? '<th class="z">' . $h(t('Betrag')) . '</th>' : '') . '</tr></thead><tbody>';
        foreach ($zeilen as $name => $w) {
            $o .= '<tr><td>' . $h((string) $name) . '</td><td class="z">' . $w['anzahl'] . '</td><td class="z">' . zahl_text($w['km']) . '</td>'
                . ($mitEuro ? '<td class="z">' . $h(geld_text($w['km'] * $e['pauschale_cent'] / 100)) . '</td>' : '') . '</tr>';
        }
        $o .= '</tbody></table>';
    }
    $o .= '</div></div>';
    $o .= '<div class="dk-unterschrift"><div>' . $h(t('Ort, Datum')) . '</div><div>' . $h(t('Unterschrift')) . '</div></div>';
    $o .= '<p class="dk-fuss">' . $h(erstellt_text()) . '</p>';
    return $o;
}

/* ---------------------------------------------------------------------- CSV */

function export_csv(array $d): string
{
    $q = static fn(string $s): string => '"' . str_replace('"', '""', $s) . '"';
    $z = [$q(t('Fahrtenbuch'))];
    foreach ($d['person'] as $p) {
        $z[] = $q($p);
    }
    $z[] = $q(t('Fahrzeug') . ': ' . ($d['fahrzeug'] ?: t('alle')));
    $z[] = $q(t('Zeitraum') . ': ' . $d['zeitraum']);
    $z[] = '';
    $z[] = implode(';', array_map($q, csv_spalten()));
    foreach ($d['fahrten'] as $f) {
        $z[] = implode(';', [
            datum_text($f['datum']), $q($f['fahrzeug']), $q($f['kennzeichen']), $q($f['start']), $q($f['ziel']),
            $f['km_start'] === null ? '' : zahl_text($f['km_start']), $f['km_ende'] === null ? '' : zahl_text($f['km_ende']),
            zahl_text($f['km']), $q($f['kategorie']), $q($f['zweck']), $q(str_replace("\n", ' ', $f['notiz'])),
        ]);
    }
    $e = $d['auswertung'];
    $z[] = ';;;;;;' . $q(t('Summe')) . ';' . zahl_text($e['km']) . ';;;';
    if ($e['betrag'] !== null) {
        $z[] = ';;;;;;' . $q(t('Pauschale')) . ';' . zahl_text((float) $e['betrag'], 2) . ';;;';
    }
    return "\u{FEFF}" . implode("\r\n", $z) . "\r\n";
}

/** Spaltenkoepfe der Fahrtenliste in CSV und Tabellen (der Import erkennt sie in allen Sprachen). */
function csv_spalten(): array
{
    return [t('Datum'), t('Fahrzeug'), t('Kennzeichen'), t('Start'), t('Ziel'), t('Tacho Start'), t('Tacho Ende'),
        einheit() === 'mi' ? t('Meilen') : t('Kilometer'), t('Kategorie'), t('Zweck'), t('Notiz')];
}

/* --------------------------------------------- Tabellen fuer ODS und XLSX */

/**
 * Liefert die Tabellenblaetter: name => ['breiten' => [...], 'zeilen' => [[zelle, ...], ...]]
 * Zelle: ['v' => Wert, 't' => 's'|'n'|'d'|'e' (Euro), 'f' => fett]
 */
function export_blaetter(array $d): array
{
    $s = static fn($v, bool $f = false) => ['v' => (string) $v, 't' => 's', 'f' => $f];
    $n = static fn($v, bool $f = false) => ['v' => $v, 't' => 'n', 'f' => $f];
    $eur = static fn($v, bool $f = false) => ['v' => $v, 't' => 'e', 'f' => $f];
    $e = $d['auswertung'];
    $mitEuro = $e['betrag'] !== null;

    $z = [[$s(t('Fahrtenbuch'), true)]];
    foreach ($d['person'] as $p) {
        $z[] = [$s($p)];
    }
    $z[] = [$s(t('Fahrzeug') . ': ' . ($d['fahrzeug'] ?: t('alle')))];
    $z[] = [$s(t('Zeitraum') . ': ' . $d['zeitraum'])];
    $z[] = [];
    $z[] = array_map(fn($t) => $s($t, true), csv_spalten());
    foreach ($d['fahrten'] as $f) {
        $z[] = [['v' => $f['datum'], 't' => 'd', 'f' => false], $s($f['fahrzeug']), $s($f['kennzeichen']), $s($f['start']),
            $s($f['ziel']), $f['km_start'] === null ? $s('') : $n($f['km_start']), $f['km_ende'] === null ? $s('') : $n($f['km_ende']),
            $n($f['km']), $s($f['kategorie']), $s($f['zweck']), $s($f['notiz'])];
    }
    $z[] = [$s(''), $s(''), $s(''), $s(''), $s(''), $s(''), $s(t('Summe'), true), $n($e['km'], true)];
    if ($mitEuro) {
        $z[] = [$s(''), $s(''), $s(''), $s(''), $s(''), $s(''), $s(t('Pauschale'), true), $eur($e['betrag'], true)];
    }

    $u = [];
    $titel = [t('Fahrten'), t('{E}')];
    if ($mitEuro) {
        $titel[] = t('Betrag');
    }
    foreach (uebersicht_bloecke($e, true) as [$gruppe, $werte]) {
        $u[] = array_map(fn($t) => $s($t, true), [$gruppe, ...$titel]);
        foreach ($werte as $name => $w) {
            $zeile = [$s($name), $n($w['anzahl']), $n(round($w['km'], 1))];
            if ($mitEuro) {
                $zeile[] = $eur(round($w['km'] * $e['pauschale_cent'] / 100, 2));
            }
            $u[] = $zeile;
        }
        $u[] = [];
    }
    $summe = [$s(t('Gesamt'), true), $n($e['anzahl'], true), $n($e['km'], true)];
    if ($mitEuro) {
        $summe[] = $eur($e['betrag'], true);
    }
    $u[] = $summe;

    return [
        t('Fahrten') => ['breiten' => [11, 16, 12, 30, 30, 11, 11, 10, 14, 36, 36], 'zeilen' => $z],
        t('Übersicht') => ['breiten' => [22, 10, 12, 12], 'zeilen' => $u],
    ];
}

function xml(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

/* ---------------------------------------------------------------------- ODS */

function export_ods(array $d): string
{
    $blaetter = export_blaetter($d);
    $tabellen = '';
    foreach ($blaetter as $name => $b) {
        $tabellen .= '<table:table table:name="' . xml($name) . '">';
        foreach ($b['breiten'] as $i => $w) {
            $tabellen .= '<table:table-column table:style-name="sp' . $i . '_' . md5($name) . '"/>';
        }
        foreach ($b['zeilen'] as $zeile) {
            $tabellen .= '<table:table-row>' . ($zeile ? '' : '<table:table-cell/>');
            foreach ($zeile as $c) {
                $stil = $c['f'] ? ' table:style-name="fett"' : '';
                $tabellen .= match ($c['t']) {
                    'n' => '<table:table-cell' . ($c['f'] ? ' table:style-name="zahlfett"' : ' table:style-name="zahl"')
                        . ' office:value-type="float" office:value="' . $c['v'] . '"><text:p>' . zahl_text((float) $c['v']) . '</text:p></table:table-cell>',
                    'e' => '<table:table-cell' . ($c['f'] ? ' table:style-name="eurofett"' : ' table:style-name="euro"')
                        . ' office:value-type="currency" office:currency="' . waehrung() . '" office:value="' . $c['v'] . '"><text:p>'
                        . geld_text((float) $c['v']) . '</text:p></table:table-cell>',
                    'd' => '<table:table-cell table:style-name="datum" office:value-type="date" office:date-value="' . $c['v']
                        . '"><text:p>' . datum_text($c['v']) . '</text:p></table:table-cell>',
                    default => '<table:table-cell' . $stil . ' office:value-type="string"><text:p>'
                        . xml($c['v']) . '</text:p></table:table-cell>',
                };
            }
            $tabellen .= '</table:table-row>';
        }
        $tabellen .= '</table:table>';
    }
    $spalten = '';
    foreach ($blaetter as $name => $b) {
        foreach ($b['breiten'] as $i => $w) {
            $spalten .= '<style:style style:name="sp' . $i . '_' . md5($name) . '" style:family="table-column">'
                . '<style:table-column-properties style:column-width="' . round($w * 0.19, 2) . 'cm"/></style:style>';
        }
    }
    $ns = 'xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0" '
        . 'xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0" xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0" '
        . 'xmlns:fo="urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0" xmlns:number="urn:oasis:names:tc:opendocument:xmlns:datastyle:1.0"';
    $inhalt = '<?xml version="1.0" encoding="UTF-8"?><office:document-content ' . $ns . ' office:version="1.2"><office:automatic-styles>'
        . ods_datumsstil()
        . '<number:number-style style:name="Nzahl"><number:number number:decimal-places="1" number:min-decimal-places="1" number:min-integer-digits="1" number:grouping="true"/></number:number-style>'
        . ods_waehrungsstil()
        . '<style:style style:name="fett" style:family="table-cell"><style:text-properties fo:font-weight="bold"/></style:style>'
        . '<style:style style:name="datum" style:family="table-cell" style:data-style-name="Ndatum"/>'
        . '<style:style style:name="zahl" style:family="table-cell" style:data-style-name="Nzahl"/>'
        . '<style:style style:name="zahlfett" style:family="table-cell" style:data-style-name="Nzahl"><style:text-properties fo:font-weight="bold"/></style:style>'
        . '<style:style style:name="euro" style:family="table-cell" style:data-style-name="Neuro"/>'
        . '<style:style style:name="eurofett" style:family="table-cell" style:data-style-name="Neuro"><style:text-properties fo:font-weight="bold"/></style:style>'
        . $spalten . '</office:automatic-styles><office:body><office:spreadsheet>' . $tabellen
        . '</office:spreadsheet></office:body></office:document-content>';
    $manifest = '<?xml version="1.0" encoding="UTF-8"?><manifest:manifest xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0" manifest:version="1.2">'
        . '<manifest:file-entry manifest:full-path="/" manifest:media-type="application/vnd.oasis.opendocument.spreadsheet"/>'
        . '<manifest:file-entry manifest:full-path="content.xml" manifest:media-type="text/xml"/></manifest:manifest>';
    return zip_bauen([
        ['mimetype', 'application/vnd.oasis.opendocument.spreadsheet', false],
        ['META-INF/manifest.xml', $manifest, true],
        ['content.xml', $inhalt, true],
    ]);
}

/** Datumsformat fuer ODS nach dem Muster der Sprache (TT.MM.JJJJ, JJJJ-MM-TT, ...). */
function ods_datumsstil(): string
{
    $teile = ['TT' => '<number:day number:style="long"/>', 'MM' => '<number:month number:style="long"/>',
        'JJJJ' => '<number:year number:style="long"/>'];
    $x = '';
    foreach (preg_split('/(TT|MM|JJJJ)/', (string) sprach_meta('datum'), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $t) {
        $x .= $teile[$t] ?? '<number:text>' . xml($t) . '</number:text>';
    }
    return '<number:date-style style:name="Ndatum">' . $x . '</number:date-style>';
}

/** Waehrungsformat fuer ODS: Zeichen vor oder hinter dem Betrag, wie geld_text(). */
function ods_waehrungsstil(): string
{
    $zahl = '<number:number number:decimal-places="2" number:min-decimal-places="2" number:min-integer-digits="1" number:grouping="true"/>';
    [$vorn, $hinten] = geld_teile();
    $zeichen = static fn(string $z): string => '<number:currency-symbol>' . xml($z) . '</number:currency-symbol>';
    return '<number:currency-style style:name="Neuro">'
        . ($vorn !== '' ? $zeichen(trim($vorn)) . ($vorn !== trim($vorn) ? '<number:text> </number:text>' : '') : '')
        . $zahl
        . ($hinten !== '' ? ($hinten !== trim($hinten) ? '<number:text> </number:text>' : '') . $zeichen(trim($hinten)) : '')
        . '</number:currency-style>';
}

/** Was geld_text() vor und hinter die Zahl schreibt, z. B. ['', ' €'] oder ['£', ''] */
function geld_teile(): array
{
    $t = geld_text(1.0);
    $zahl = zahl_text(1.0, 2);
    $i = (int) strpos($t, $zahl);
    return [substr($t, 0, $i), substr($t, $i + strlen($zahl))];
}

/* --------------------------------------------------------------------- XLSX */

function xlsx_spalte(int $i): string
{
    $s = '';
    for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
        $s = chr(65 + ($i - 1) % 26) . $s;
    }
    return $s;
}

function export_xlsx(array $d): string
{
    $blaetter = export_blaetter($d);
    // Stile: 0 normal, 1 fett, 2 Datum, 3 Zahl 0,0, 4 Zahl fett, 5 Euro, 6 Euro fett
    [$vorn, $hinten] = geld_teile();
    $geldFormat = ($vorn !== '' ? '&quot;' . xml($vorn) . '&quot;' : '') . '#,##0.00' . ($hinten !== '' ? '&quot;' . xml($hinten) . '&quot;' : '');
    $stile = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="3"><numFmt numFmtId="164" formatCode="' . xml((string) sprach_meta('xlsx_datum')) . '"/><numFmt numFmtId="165" formatCode="#,##0.0"/>'
        . '<numFmt numFmtId="166" formatCode="' . $geldFormat . '"/></numFmts>'
        . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="7"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="165" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
        . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '<xf numFmtId="166" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/></cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Standard" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    $dateien = [];
    $sheets = '';
    $rels = '';
    $types = '';
    $nr = 0;
    foreach ($blaetter as $name => $b) {
        $nr++;
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>';
        foreach ($b['breiten'] as $i => $w) {
            $x .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $x .= '</cols><sheetData>';
        foreach ($b['zeilen'] as $r => $zeile) {
            $x .= '<row r="' . ($r + 1) . '">';
            foreach ($zeile as $i => $c) {
                $ref = xlsx_spalte($i) . ($r + 1);
                $x .= match ($c['t']) {
                    'n' => '<c r="' . $ref . '" s="' . ($c['f'] ? 4 : 3) . '"><v>' . $c['v'] . '</v></c>',
                    'e' => '<c r="' . $ref . '" s="' . ($c['f'] ? 6 : 5) . '"><v>' . $c['v'] . '</v></c>',
                    'd' => '<c r="' . $ref . '" s="2"><v>' . excel_datum($c['v']) . '</v></c>',
                    default => $c['v'] === '' ? '' : '<c r="' . $ref . '" s="' . ($c['f'] ? 1 : 0) . '" t="inlineStr"><is><t xml:space="preserve">'
                        . xml($c['v']) . '</t></is></c>',
                };
            }
            $x .= '</row>';
        }
        $x .= '</sheetData></worksheet>';
        $dateien[] = ["xl/worksheets/sheet$nr.xml", $x, true];
        $sheets .= '<sheet name="' . xml($name) . '" sheetId="' . $nr . '" r:id="rId' . $nr . '"/>';
        $rels .= '<Relationship Id="rId' . $nr . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $nr . '.xml"/>';
        $types .= '<Override PartName="/xl/worksheets/sheet' . $nr . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $rels .= '<Relationship Id="rId' . ($nr + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
    return zip_bauen([
        ['[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>', true],
        ['_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>', true],
        ['xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheets . '</sheets></workbook>', true],
        ['xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>', true],
        ['xl/styles.xml', $stile, true],
        ...$dateien,
    ]);
}

function excel_datum(string $iso): int
{
    return (int) ((strtotime($iso . ' 00:00:00 UTC') - strtotime('1899-12-30 00:00:00 UTC')) / 86400);
}

/** Baut ein ZIP im Speicher. Eintrag: [name, inhalt, komprimieren] */
function zip_bauen(array $eintraege): string
{
    $tmp = tempnam(sys_get_temp_dir(), 'fbz');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('ZIP konnte nicht erstellt werden.');
    }
    foreach ($eintraege as [$name, $inhalt, $komprimieren]) {
        $zip->addFromString($name, $inhalt);
        if (!$komprimieren) {
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }
    }
    $zip->close();
    $daten = (string) file_get_contents($tmp);
    @unlink($tmp);
    return $daten;
}
