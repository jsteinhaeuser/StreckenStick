# 🚗 StreckenStick – the logbook to take along

🇩🇪 [Deutsche Fassung](README.md)

A simple mileage logbook for trips in your own car, for example for volunteering, claiming
expenses from a club or employer, or as a record of travel costs for your tax return. It runs **straight from a USB stick**
on **Mac and Windows**: nothing to install, no online account, all data stays on the stick.
It is not intended as a logbook for a company car.

## Features

- First-time setup with name, address, vehicle with registration number, and password
- Trips with date, start, destination, distance or odometer readings, purpose, category and note
- In **English, German, Dutch and Swedish**, in miles or kilometres, allowance in £, $, €, kr or CHF
- Address search and distance suggestion via OpenStreetMap (Nominatim, OSRM), route in Google Maps
- Favourites for frequent routes, return trip and copy with one click, search in the trips, check for gaps in the odometer readings
- Several vehicles and your own categories
- Overview by month and category, mileage allowance
- **Print** directly or export as **PDF** (with a signature line), **Excel (XLSX)**, **LibreOffice (ODS)** and **CSV**
- Sending by email through your own mailbox (optional)
- Forgotten password: recovery code or code by email
- Automatic backup on every start, backup to the computer with a reminder, CSV import
- Year-end closing: closed years are protected against accidental changes

## Download and use

The ready-made package is under [Releases](../../releases). Unpack the ZIP, copy its contents to a
USB stick (exFAT) and double-click **StreckenStick starten (Mac)** or **StreckenStick starten (Windows)**
(*starten* = start). Everything else is in `Manual (English).pdf` in the package.

On first start, macOS and Windows show a warning because the program is not signed with a paid certificate:

- **Mac:** System Settings → Privacy & Security → *Open Anyway*
- **Windows:** *More info* → *Run anyway*

The program follows your browser’s language on first start; you can switch languages at any time
in the menu at the top right. Some file and folder names on the stick are German
(`Daten` = data, `Sicherungen` = backups).

## Reporting bugs

Please use [Issues](../../issues) → *New issue* → *Fehler melden* (report a bug). Helpful details: Mac or Windows,
version (Settings → About), what you did, and the exact error message or a screenshot. English is fine.
Technical errors are also written to `Daten/fehler.log` on the stick.

**Please do not upload personal data, trips or the file `fahrtenbuch.sqlite`.**

Please do not report security vulnerabilities as issues; report them confidentially, see [SECURITY.md](SECURITY.md).

## Structure

```
stick/                       contents of the USB stick
├── StreckenStick starten (Mac).command
├── StreckenStick starten (Windows).bat
└── System/
    ├── start.php            launcher: starts the web server, opens the browser, shuts down
    ├── cacert.pem           certificates for HTTPS (address search, email)
    └── app/
        ├── router.php       router for PHP's built-in web server
        ├── lib/             database, trips, export (PDF/CSV/ODS/XLSX), email, map, languages
        └── public/          user interface (HTML, CSS, JavaScript) and api.php
            └── sprachen/    translations (en, nl, sv) and number/date formats per language
doku/Anleitung*.html         sources of the manuals (de, en, nl, sv)
tests/                       automated tests; texte.php checks the translations
php-holen.sh                 downloads the PHP binaries for Mac and Windows
bau.sh                       builds the manuals as PDF and the ZIP in Pakete/
```

Technology: PHP 8.4 with SQLite, no third-party PHP libraries. PHP's built-in web server only listens
on `127.0.0.1`. PDF, XLSX, ODS and SMTP sending are written from scratch.
The standalone PHP binaries come from [static-php-cli](https://github.com/crazywhalecc/static-php-cli).

The source code (names, comments) is in German.

## Building (macOS)

```bash
./php-holen.sh   # download PHP for Mac and Windows (verified by SHA-256)
./bau.sh         # build the PDF manuals and Pakete/StreckenStick_<version>.zip
```

`bau.sh` needs Google Chrome for the PDF manuals.

## Tests

```bash
php tests/test.php
```

Starts the app with an empty data folder and runs through setup, sign-in, trips, exports, import,
backup, languages, units and shutdown. The tests also run automatically on GitHub with every change
(Linux, Windows and macOS), together with a syntax check and [PHPStan](https://phpstan.org).

## Translations

The German text doubles as the key: `index.html` marks German texts with `data-t`, JavaScript and PHP
use `t('…')`. The translations are in `stick/System/app/public/sprachen/<language>.json`.

```bash
php tests/texte.php      # lists missing translations and wrong placeholders per language
```

The translations were made with the help of AI and have not yet been checked by native speakers.
Improvements are very welcome.

## How StreckenStick was made

StreckenStick was developed with AI assistance. The idea, the scope and the decisions are mine;
most of the code was written by Claude (Anthropic) following my instructions.

I have not checked every line myself. Instead, several layers safeguard quality:

- I try the program myself on Mac and Windows.
- Automated tests run through everything from setup to shutdown, on Windows, macOS and Linux,
  with every change.
- PHPStan checks the PHP code, CodeQL the JavaScript.

This way of working comes from my project [ValuSafe](https://github.com/jsteinhaeuser/valusafe). I wrote its
first version by hand and afterwards had to check the AI code line by line for a long time.

If you know PHP and would like to take a critical look at the code, you are very welcome, especially at
`api.php`, `router.php` and the sign-in. Please send hints as an [issue](../../issues); security vulnerabilities
confidentially, see [SECURITY.md](SECURITY.md).

## Licence

MIT licence, Copyright (c) 2026 Jörg Steinhäuser, see [LICENSE](LICENSE).
Third-party components: see `stick/System/DRITTANBIETER.txt`.

By the same author: [ValuSafe](https://valusafe.palindrom.de), inventory management for home and insurance.
