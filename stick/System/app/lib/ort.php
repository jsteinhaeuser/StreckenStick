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
 * @return array{0: ?string, 1: string}
 */
function speicherort_pruefen(string $ordner, string $os, array $env): array
{
    $norm = static fn(string $p): string => rtrim(strtolower(str_replace('/', '\\', $p)), '\\') . '\\';
    $env = array_change_key_case($env, CASE_LOWER);
    if ($os === 'Windows') {
        $o = $norm($ordner);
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
    return [null, ''];
}
