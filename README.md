# 🚗 StreckenStick – das Fahrtenbuch zum Mitnehmen

🇬🇧 [English version](README.en.md)

Ein einfaches Fahrtenbuch für Fahrten mit dem eigenen Auto, zum Beispiel für ein Ehrenamt,
die Abrechnung mit einem Verein oder als Nachweis der Fahrtkosten in der Steuererklärung. Es läuft **direkt vom USB-Stick**
auf **Mac und Windows**: nichts installieren, kein Konto im Internet, alle Daten bleiben auf dem Stick.
Als Fahrtenbuch für einen Firmenwagen (statt der 1-%-Regelung) ist der StreckenStick nicht gedacht.

## Funktionen

- Ersteinrichtung mit Name, Anschrift, Fahrzeug mit Kennzeichen und Passwort
- Fahrten mit Datum, Start, Ziel, Kilometern oder Tachostand, Zweck, Kategorie und Notiz
- Auf **Deutsch, Englisch, Niederländisch und Schwedisch**, in Kilometern oder Meilen, Pauschale in €, £, $, kr oder CHF
- Adresssuche und Streckenvorschlag über OpenStreetMap (Nominatim, OSRM), Route in Google Maps
- Favoriten für häufige Strecken, Rückfahrt und Kopie mit einem Klick, Suche in den Fahrten, Prüfung auf Lücken im Tachostand
- Mehrere Fahrzeuge und frei wählbare Kategorien
- Übersicht je Monat und Kategorie, Kilometer- bzw. Meilenpauschale
- Direkt **drucken** oder exportieren als **PDF** (mit Unterschriftszeile), **Excel (XLSX)**, **LibreOffice (ODS)** und **CSV**
- Versand per E-Mail über das eigene Postfach (freiwillig)
- Passwort vergessen: Wiederherstellungs-Code oder Code per E-Mail
- Automatische Sicherung bei jedem Start, Sicherung auf den Computer mit Erinnerung, CSV-Import
- Jahresabschluss: abgeschlossene Jahre sind vor versehentlichen Änderungen geschützt

## Herunterladen und benutzen

Das fertige Paket gibt es unter [Releases](../../releases). ZIP entpacken, den Inhalt auf einen
USB-Stick (exFAT) kopieren und **StreckenStick starten (Mac)** bzw. **StreckenStick starten (Windows)**
doppelklicken. Alles Weitere steht in der `Anleitung.pdf` im Paket (dazu auf Englisch, Niederländisch und Schwedisch).

Beim ersten Start warnen macOS und Windows, weil das Programm nicht kostenpflichtig signiert ist:

- **Mac:** Systemeinstellungen → Datenschutz & Sicherheit → *Trotzdem öffnen*
- **Windows:** *Weitere Informationen* → *Trotzdem ausführen*

## Fehler melden

Bitte über [Issues](../../issues) → *New issue* → *Fehler melden*. Hilfreich sind: Mac oder Windows,
Version (Einstellungen → Über), was du gemacht hast und die genaue Fehlermeldung oder ein Screenshot.
Technische Fehler stehen außerdem in `Daten/fehler.log` auf dem Stick.

**Bitte keine persönlichen Daten, Fahrten oder die Datei `fahrtenbuch.sqlite` hochladen.**

Sicherheitslücken bitte nicht als Issue, sondern vertraulich melden, siehe [SECURITY.md](SECURITY.md).

## Aufbau

```
stick/                       Inhalt des USB-Sticks
├── StreckenStick starten (Mac).command
├── StreckenStick starten (Windows).bat
└── System/
    ├── start.php            Startprogramm: Webserver starten, Browser öffnen, beenden
    ├── cacert.pem           Zertifikate für HTTPS (Adresssuche, E-Mail)
    └── app/
        ├── router.php       Router für den eingebauten PHP-Webserver
        ├── lib/             Datenbank, Fahrten, Export (PDF/CSV/ODS/XLSX), E-Mail, Karte
        └── public/          Oberfläche (HTML, CSS, JavaScript) und api.php
            └── sprachen/    Übersetzungen (en, nl, sv) und Zahlen-/Datumsformate je Sprache
doku/Anleitung*.html         Quellen der Anleitungen (de, en, nl, sv)
tests/                       automatische Tests, texte.php prüft die Übersetzungen
php-holen.sh                 lädt die PHP-Programme für Mac und Windows
bau.sh                       erzeugt die Anleitungen als PDF und das ZIP in Pakete/
```

Technik: PHP 8.4 mit SQLite, ohne fremde PHP-Bibliotheken. Der eingebaute PHP-Webserver lauscht nur
auf `127.0.0.1`. PDF, XLSX, ODS und der SMTP-Versand sind selbst geschrieben.
Die eigenständigen PHP-Programme stammen von [static-php-cli](https://github.com/crazywhalecc/static-php-cli).

## Selbst bauen (macOS)

```bash
./php-holen.sh   # PHP für Mac und Windows laden (geprüft per SHA-256)
./bau.sh         # Anleitungen als PDF erzeugen und Pakete/StreckenStick_<Version>.zip bauen
```

`bau.sh` braucht Google Chrome für die PDF-Anleitung.

## Tests

```bash
php tests/test.php
```

Startet die App mit einem leeren Datenordner und spielt Einrichtung, Anmeldung, Fahrten, Exporte,
Import, Sicherung, Sprachen, Einheiten und Beenden durch. Die Tests laufen bei jeder Änderung auch automatisch auf GitHub
(Linux, Windows und macOS), zusammen mit einer Syntaxprüfung und [PHPStan](https://phpstan.org).

## Wie der StreckenStick entstanden ist

Der StreckenStick ist KI-gestützt entwickelt. Idee, Funktionsumfang und Entscheidungen stammen von mir,
den Code hat größtenteils Claude (Anthropic) nach meinen Vorgaben geschrieben.

Ich habe nicht jede Zeile selbst geprüft. Stattdessen sichern mehrere Stufen die Qualität ab:

- Ich probiere das Programm selbst auf Mac und Windows aus.
- Automatische Tests spielen den Ablauf von der Einrichtung bis zum Beenden durch, bei jeder Änderung
  unter Windows, macOS und Linux.
- PHPStan prüft den PHP-Code, CodeQL das JavaScript.

Die Arbeitsweise kommt aus meinem Projekt [ValuSafe](https://github.com/jsteinhaeuser/valusafe). Dessen
erste Version habe ich von Hand geschrieben und den KI-Code danach lange Zeile für Zeile kontrollieren müssen.

Wer PHP kann und einen kritischen Blick auf den Code werfen möchte, ist herzlich eingeladen, vor allem bei
`api.php`, `router.php` und der Anmeldung. Hinweise gern als [Issue](../../issues), Sicherheitslücken bitte
vertraulich, siehe [SECURITY.md](SECURITY.md).

## Übersetzungen

Der deutsche Text ist zugleich der Schlüssel: In `index.html` stehen deutsche Texte mit `data-t`, in JavaScript und PHP
in `t('…')`. Die Übersetzungen liegen in `stick/System/app/public/sprachen/<sprache>.json`.

```bash
php tests/texte.php      # zeigt fehlende Übersetzungen und falsche Platzhalter je Sprache
```

Die Übersetzungen sind mit KI-Hilfe entstanden und noch nicht von Muttersprachlern geprüft. Verbesserungen
sind sehr willkommen.

## Lizenz

MIT-Lizenz, Copyright (c) 2026 Jörg Steinhäuser, siehe [LICENSE](LICENSE).
Bestandteile von Dritten: siehe `stick/System/DRITTANBIETER.txt`.

Vom selben Autor: [ValuSafe](https://valusafe.palindrom.de), die Inventar-Verwaltung für Haushalt und Versicherung.
