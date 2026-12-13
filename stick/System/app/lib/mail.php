<?php
/**
 * StreckenStick – E-Mail-Versand ueber das eigene Postfach (SMTP), ohne Fremdbibliothek.
 * Unterstuetzt SSL/TLS (meist Port 465) und STARTTLS (meist Port 587), Anmeldung mit AUTH LOGIN.
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

final class MailFehler extends RuntimeException {}

/**
 * @param array<int, array{name:string, inhalt:string, typ:string}> $anhaenge
 */
function mail_senden(string $an, string $betreff, string $text, array $anhaenge = []): void
{
    if (!mail_eingerichtet()) {
        throw new MailFehler(t('Der E-Mail-Versand ist noch nicht eingerichtet (Einstellungen → E-Mail).'));
    }
    if (!filter_var($an, FILTER_VALIDATE_EMAIL)) {
        throw new MailFehler(t('Ungültige Empfänger-Adresse.'));
    }
    $server = einstellung('smtp_server');
    $port = (int) einstellung('smtp_port', '587');
    $sicherheit = einstellung('smtp_sicherheit', 'starttls');
    $benutzer = einstellung('smtp_benutzer');
    $passwort = einstellung('smtp_passwort');
    $absender = einstellung('smtp_absender') ?: einstellung('email');
    $absName = einstellung('name');

    $ssl = ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $server];
    if (($ca = ca_datei()) !== null) {
        $ssl['cafile'] = $ca;
    }
    $ctx = stream_context_create(['ssl' => $ssl]);
    $adresse = ($sicherheit === 'ssl' ? 'ssl://' : 'tcp://') . $server . ':' . $port;
    $s = @stream_socket_client($adresse, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if ($s === false) {
        throw new MailFehler(t('Keine Verbindung zum Mailserver {server} ({fehler}).', ['server' => "$server:$port", 'fehler' => $errstr]));
    }
    stream_set_timeout($s, 20);

    $lesen = static function () use ($s): array {
        $zeilen = '';
        while (($z = fgets($s, 1024)) !== false) {
            $zeilen .= $z;
            if (strlen($z) < 4 || $z[3] === ' ') {
                break;
            }
        }
        return [(int) substr($zeilen, 0, 3), trim($zeilen)];
    };
    $befehl = static function (string $cmd, array $erwartet, string $anzeige = '') use ($s, $lesen): string {
        fwrite($s, $cmd . "\r\n");
        [$code, $antwort] = $lesen();
        if (!in_array($code, $erwartet, true)) {
            throw new MailFehler(t('Mailserver: {schritt} abgelehnt ({antwort})', ['schritt' => $anzeige !== '' ? $anzeige : strtok($cmd, ' '), 'antwort' => $antwort]));
        }
        return $antwort;
    };

    try {
        [$code, $gruss] = $lesen();
        if ($code !== 220) {
            throw new MailFehler(t('Mailserver antwortet nicht korrekt: {antwort}', ['antwort' => $gruss]));
        }
        $befehl('EHLO fahrtenbuch.local', [250]);
        if ($sicherheit === 'starttls') {
            $befehl('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) {
                throw new MailFehler(t('Verschlüsselung (STARTTLS) fehlgeschlagen.'));
            }
            $befehl('EHLO fahrtenbuch.local', [250]);
        }
        $befehl('AUTH LOGIN', [334]);
        $befehl(base64_encode($benutzer), [334], t('Benutzername'));
        $befehl(base64_encode($passwort), [235], t('Anmeldung (Benutzer oder Passwort falsch?)'));
        $befehl('MAIL FROM:<' . $absender . '>', [250]);
        $befehl('RCPT TO:<' . $an . '>', [250, 251]);
        $befehl('DATA', [354]);

        $grenze = '=_' . bin2hex(random_bytes(12));
        $kopf = [
            'Date: ' . date('r'),
            'From: ' . mime_kopf($absName) . ' <' . $absender . '>',
            'To: <' . $an . '>',
            'Subject: ' . mime_kopf($betreff),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@fahrtenbuch.local>',
            'MIME-Version: 1.0',
            'X-Mailer: ' . APP_NAME . ' ' . APP_VERSION,
        ];
        $koerper = '';
        if ($anhaenge) {
            $kopf[] = 'Content-Type: multipart/mixed; boundary="' . $grenze . '"';
            $koerper .= "--$grenze\r\n" . teil_text($text);
            foreach ($anhaenge as $a) {
                $koerper .= "--$grenze\r\nContent-Type: {$a['typ']}; name=\"" . mime_kopf($a['name']) . "\"\r\n"
                    . "Content-Transfer-Encoding: base64\r\n"
                    . 'Content-Disposition: attachment; filename="' . mime_kopf($a['name']) . "\"\r\n\r\n"
                    . chunk_split(base64_encode($a['inhalt'])) . "\r\n";
            }
            $koerper .= "--$grenze--\r\n";
        } else {
            $koerper = teil_text($text);
            // teil_text liefert eigene Kopfzeilen; fuer einfache Mails in den Hauptkopf uebernehmen
            [$teilKopf, $koerper] = explode("\r\n\r\n", $koerper, 2);
            array_push($kopf, ...explode("\r\n", $teilKopf));
        }
        $daten = implode("\r\n", $kopf) . "\r\n\r\n" . $koerper;
        // Zeilen, die mit einem Punkt beginnen, verdoppeln (SMTP-Regel)
        $daten = preg_replace('/^\./m', '..', $daten);
        $befehl($daten . "\r\n.", [250], t('Nachricht'));
        fwrite($s, "QUIT\r\n");
    } finally {
        fclose($s);
    }
}

function teil_text(string $text): string
{
    return "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode(str_replace(["\r\n", "\n"], ["\n", "\r\n"], $text))) . "\r\n";
}

function mime_kopf(string $s): string
{
    return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : str_replace('"', '', $s);
}

/**
 * Bereinigt ein eingefuegtes Mail-Passwort: Leerzeichen am Anfang und Ende fallen weg.
 * App-Passwoerter, die der Anbieter in Vierergruppen anzeigt (Gmail: "abcd efgh ijkl mnop"),
 * werden ohne die Leerzeichen gespeichert. Andere Passwoerter bleiben unveraendert.
 */
function smtp_passwort_bereinigen(string $p): string
{
    if (!mb_check_encoding($p, 'UTF-8')) {
        return $p;
    }
    $p = (string) preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $p);
    if (preg_match('/^[A-Za-z0-9]{4}([\s\x{00A0}]+[A-Za-z0-9]{4}){3}$/u', $p) === 1) {
        $p = (string) preg_replace('/[\s\x{00A0}]+/u', '', $p);
    }
    return $p;
}
