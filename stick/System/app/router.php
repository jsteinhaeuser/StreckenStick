<?php
/**
 * StreckenStick – Router fuer den eingebauten PHP-Webserver.
 * Liefert nur Dateien aus public/ aus; alles andere ist gesperrt.
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

$pfad = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
if ($pfad === '/' || $pfad === '') {
    $pfad = '/index.html';
}
$basis = __DIR__ . DIRECTORY_SEPARATOR . 'public';
$datei = realpath($basis . $pfad);
if ($datei === false || !str_starts_with($datei, realpath($basis) . DIRECTORY_SEPARATOR) || !is_file($datei)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Nicht gefunden.';
    return true;
}
if (str_ends_with($datei, '.php')) {
    if (basename($datei) !== 'api.php') {
        http_response_code(404);
        return true;
    }
    require $datei;
    return true;
}
$typen = ['html' => 'text/html; charset=utf-8', 'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8',
    'json' => 'application/json; charset=utf-8', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'ico' => 'image/x-icon'];
$endung = strtolower(pathinfo($datei, PATHINFO_EXTENSION));
header('Content-Type: ' . ($typen[$endung] ?? 'application/octet-stream'));
header('Cache-Control: no-cache');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'");
readfile($datei);
return true;
