<?php
/**
 * StreckenStick – prueft beim Start, ob der Ordner an einem geeigneten Ort liegt.
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

/**
 * Liefert ['fehler'|'warnung'|null, Text]. Ohne Dateizugriffe, damit es sich testen laesst.
 *
 * @param string $ordner Ordner des StreckenSticks (enthaelt "System" und "Daten")
 * @param string $os     PHP_OS_FAMILY
 * @param array<string, string> $env Umgebungsvariablen (getenv())
 * @param string[] $icloudOrdner Mac: Ordner, die iCloud abgleicht (siehe icloud_ordner())
 * @return array{0: ?string, 1: string}
 */
function speicherort_pruefen(string $ordner, string $os, array $env, array $icloudOrdner = []): array
{
    $norm = static fn(string $p): string => rtrim(strtolower(str_replace('/', '\\', $p)), '\\') . '\\';
    $env = array_change_key_case($env, CASE_LOWER);
    if ($os === 'Windows') {
        $o = $norm($ordner);
        // Doppelklick in einer geöffneten ZIP-Datei: Windows entpackt nach %TEMP%, dort ist alles bald wieder weg
        $temp = array_filter([$env['temp'] ?? '', $env['tmp'] ?? '',
            ($env['localappdata'] ?? '') !== '' ? $env['localappdata'] . '\\Temp' : '']);
        foreach ($temp as $t) {
            if (str_starts_with($o, $norm($t))) {
                return ['fehler', t('Der StreckenStick wurde direkt aus der ZIP-Datei gestartet. Dabei legt Windows')
                    . PHP_EOL . t('ihn nur vorübergehend ab, und deine Fahrten wären später verschwunden.') . PHP_EOL
                    . t('Bitte die ZIP-Datei zuerst entpacken: Rechtsklick → "Alle extrahieren …", als Ziel')
                    . PHP_EOL . t('z. B. "C:\\StreckenStick" oder einen Stick. Dann von dort starten.')];
            }
        }
        foreach (['programfiles', 'programfiles(x86)', 'programw6432'] as $v) {
            if (($env[$v] ?? '') !== '' && str_starts_with($o, $norm($env[$v]))) {
                return ['fehler', t('Der StreckenStick liegt im Ordner "Programme":') . PHP_EOL . '  ' . $ordner . PHP_EOL
                    . t('Dort darf er seine Daten nicht speichern. Er muss auch nicht installiert werden.') . PHP_EOL
                    . t('Bitte den ganzen Ordner "StreckenStick" z. B. nach "C:\\StreckenStick" oder in "Dokumente"') . PHP_EOL
                    . t('verschieben und von dort starten. Eine Verknüpfung auf dem Desktop ist in Ordnung.')];
            }
        }
        foreach (['onedrive', 'onedriveconsumer', 'onedrivecommercial'] as $v) {
            if (($env[$v] ?? '') !== '' && str_starts_with($o, $norm($env[$v]))) {
                return ['warnung', t('Der StreckenStick liegt in einem OneDrive-Ordner. OneDrive gleicht die Datenbank ab,')
                    . PHP_EOL . t('während sie geöffnet ist. Dabei können Daten verloren gehen oder Konflikt-Kopien entstehen.')
                    . PHP_EOL . t('Besser den ganzen Ordner z. B. nach "C:\\StreckenStick" verschieben.')];
            }
        }
        return [null, ''];
    }
    if ($os === 'Darwin' && preg_match('#/Library/(Mobile Documents|CloudStorage)/#', $ordner) === 1) {
        return ['warnung', t('Der StreckenStick liegt in einem Cloud-Ordner (iCloud Drive, OneDrive o. Ä.). Der Abgleich')
            . PHP_EOL . t('kann die geöffnete Datenbank beschädigen. Besser auf einen Stick oder in einen normalen Ordner legen.')];
    }
    if ($os === 'Darwin') {
        $o = strtolower(rtrim($ordner, '/')) . '/';
        foreach ($icloudOrdner as $i) {
            if ($i !== '' && str_starts_with($o, strtolower(rtrim($i, '/')) . '/')) {
                return ['warnung', t('Der StreckenStick liegt auf dem Schreibtisch oder in "Dokumente", und diese Ordner')
                    . PHP_EOL . t('gleicht iCloud ab. Der Abgleich kann die geöffnete Datenbank beschädigen. Besser den')
                    . PHP_EOL . t('ganzen Ordner in deinen Benutzerordner (neben "Dokumente") oder auf einen Stick legen.')];
            }
        }
    }
    return [null, ''];
}

/**
 * Laeuft der StreckenStick von einem Stick (Wechseldatentraeger) oder von der Festplatte?
 * Windows: anderes Laufwerk als das System (meist C:); Mac: unter /Volumes; Linux: /media, /run/media, /mnt.
 * Eine zweite eingebaute Platte gilt dabei auch als Stick; das schadet nicht (nur der Hinweis "auswerfen").
 *
 * @param array<string, string> $env Umgebungsvariablen (getenv())
 */
function auf_wechseldatentraeger(string $ordner, string $os, array $env): bool
{
    $env = array_change_key_case($env, CASE_LOWER);
    if ($os === 'Windows') {
        if (preg_match('/^([a-z]):/i', $ordner, $m) !== 1) {
            return false; // Netzlaufwerk (\\server\...) o. Ae.
        }
        $system = preg_match('/^([a-z]):/i', (string) ($env['systemdrive'] ?? 'C:'), $s) === 1 ? $s[1] : 'C';
        return strcasecmp($m[1], $system) !== 0;
    }
    if ($os === 'Darwin') {
        return str_starts_with($ordner, '/Volumes/');
    }
    return preg_match('#^/(media|run/media|mnt)/#', $ordner) === 1;
}

/**
 * Mac: Schreibtisch und Dokumente, falls "Schreibtisch- & Dokumente-Ordner" in iCloud eingeschaltet ist.
 * Dann liegen in iCloud Drive Verweise auf ~/Desktop und ~/Documents.
 *
 * @return string[]
 */
function icloud_ordner(string $home): array
{
    $liste = [];
    $drive = $home . '/Library/Mobile Documents/com~apple~CloudDocs';
    foreach (['Desktop', 'Documents'] as $name) {
        if (file_exists("$drive/$name") && is_dir("$home/$name")) {
            $liste[] = realpath("$home/$name") ?: "$home/$name";
        }
    }
    return $liste;
}
