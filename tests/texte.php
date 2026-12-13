<?php
/**
 * StreckenStick – sammelt alle zu uebersetzenden Texte und prueft die Sprachdateien.
 *
 * Quellen: data-t, data-t-ph, data-t-title und data-t-aria in index.html, t('...') in app.js und in den PHP-Dateien.
 * Aufruf: php tests/texte.php [sprache]   listet fehlende und ueberzaehlige Texte (Rueckgabewert 1, wenn etwas fehlt)
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz
 */
declare(strict_types=1);

function texte_app_ordner(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'stick' . DIRECTORY_SEPARATOR . 'System' . DIRECTORY_SEPARATOR . 'app';
}

function texte_norm(string $s): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $s));
}

/** Alle Schluessel (deutsche Texte), sortiert und ohne reine Platzhalter wie "{e}". */
function texte_schluessel(): array
{
    $app = texte_app_ordner();
    $k = [];
    $html = (string) file_get_contents("$app/public/index.html");
    preg_match_all('#<(\w+)\b([^>]*\sdata-t(?=[\s>])[^>]*)>(.*?)</\1>#s', $html, $m);
    foreach ($m[3] as $inhalt) {
        $k[] = texte_norm($inhalt);
    }
    foreach (['data-t-ph' => 'placeholder', 'data-t-title' => 'title', 'data-t-aria' => 'aria-label'] as $marke => $attr) {
        preg_match_all('#<\w+\b[^>]*\s' . $marke . '(?=[\s>])[^>]*>#', $html, $tags);
        foreach ($tags[0] as $tag) {
            if (preg_match('#\s' . $attr . '="([^"]*)"#', $tag, $a)) {
                $k[] = html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
    }
    $dateien = ["$app/public/app.js", "$app/public/api.php", dirname($app) . '/start.php'];
    foreach (glob("$app/lib/*.php") ?: [] as $d) {
        $dateien[] = $d;
    }
    foreach ($dateien as $d) {
        preg_match_all("#\\bt\\(\\s*'((?:[^'\\\\]|\\\\.)*)'#s", (string) file_get_contents($d), $m);
        foreach ($m[1] as $roh) {
            $k[] = str_ends_with($d, '.js')
                ? strtr($roh, ["\\'" => "'", '\\\\' => '\\', '\\n' => "\n"])
                : strtr($roh, ["\\'" => "'", '\\\\' => '\\']);
        }
    }
    $k = array_values(array_unique(array_filter($k, fn($s) => $s !== '' && preg_match('/^\{\w+\}$/', $s) !== 1)));
    sort($k);
    return $k;
}

/** @return array{fehlt: string[], ueber: string[], platzhalter: string[]} */
function texte_pruefen(string $sprache): array
{
    $d = json_decode((string) file_get_contents(texte_app_ordner() . "/public/sprachen/$sprache.json"), true);
    $texte = is_array($d['texte'] ?? null) ? $d['texte'] : [];
    $schluessel = texte_schluessel();
    $platz = [];
    foreach ($schluessel as $s) {
        if (isset($texte[$s])) {
            preg_match_all('/\{\w+\}/', $s, $a);
            preg_match_all('/\{\w+\}/', (string) $texte[$s], $b);
            $fehlend = array_diff(array_unique($a[0]), array_unique($b[0]));
            if ($fehlend) {
                $platz[] = $s . '  (fehlt: ' . implode(' ', $fehlend) . ')';
            }
        }
    }
    return [
        'fehlt' => array_values(array_filter($schluessel, fn($s) => !isset($texte[$s]))),
        'ueber' => array_values(array_diff(array_keys($texte), $schluessel)),
        'platzhalter' => $platz,
    ];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $fehler = 0;
    foreach (isset($argv[1]) ? [$argv[1]] : ['en', 'nl', 'sv'] as $sp) {
        $p = texte_pruefen($sp);
        echo "[$sp] fehlt: " . count($p['fehlt']) . ', überzählig: ' . count($p['ueber']) . ', Platzhalter: ' . count($p['platzhalter']) . PHP_EOL;
        foreach (['fehlt', 'ueber', 'platzhalter'] as $art) {
            foreach ($p[$art] as $s) {
                echo "  $art: " . json_encode($s, JSON_UNESCAPED_UNICODE) . PHP_EOL;
            }
        }
        $fehler += count($p['fehlt']) + count($p['platzhalter']);
    }
    exit($fehler > 0 ? 1 : 0);
}
