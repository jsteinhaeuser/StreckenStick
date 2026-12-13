#!/bin/bash
# StreckenStick: Anleitungen (de, en, nl, sv) als PDF erzeugen und das Verteil-ZIP bauen.
# Aufruf: ./bau.sh   ->  Pakete/StreckenStick_<Version>.zip
set -euo pipefail
cd "$(dirname "$0")"
VERSION=$(sed -n "s/.*const APP_VERSION = '\(.*\)';/\1/p" stick/System/app/lib/basis.php)
CHROME="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
[ -n "$VERSION" ] || { echo "Version nicht gefunden"; exit 1; }
[ -x stick/System/php-mac/php ] && [ -f stick/System/php-windows/php.exe ] || { echo "PHP-Programme fehlen: zuerst ./php-holen.sh ausfuehren"; exit 1; }

# Anleitungen: Quelle in doku/ -> PDF-Name auf dem Stick
anleitung() {
  echo "$2 ..."
  "$CHROME" --headless=new --disable-gpu --no-pdf-header-footer \
    --print-to-pdf="$PWD/stick/$2" "file://$PWD/doku/$1" 2>/dev/null
  [ -s "stick/$2" ] || { echo "PDF fehlt: $2"; exit 1; }
}
anleitung Anleitung.html    "Anleitung.pdf"
anleitung Anleitung.en.html "Manual (English).pdf"
anleitung Anleitung.nl.html "Handleiding (Nederlands).pdf"
anleitung Anleitung.sv.html "Bruksanvisning (Svenska).pdf"

echo "Syntaxpruefung ..."
for f in stick/System/start.php stick/System/app/router.php stick/System/app/public/api.php stick/System/app/lib/*.php; do
  stick/System/php-mac/php -n -l "$f" >/dev/null
done

TMP=$(mktemp -d)
mkdir "$TMP/StreckenStick"
rsync -a --exclude Daten --exclude .DS_Store --exclude '._*' stick/ "$TMP/StreckenStick/"
chmod 755 "$TMP/StreckenStick/StreckenStick starten (Mac).command" "$TMP/StreckenStick/System/php-mac/php"
xattr -cr "$TMP/StreckenStick"
mkdir -p Pakete
ZIP="$PWD/Pakete/StreckenStick_$VERSION.zip"
rm -f "$ZIP"
(cd "$TMP" && zip -qrX "$ZIP" StreckenStick)
rm -rf "$TMP"
echo "Fertig: $ZIP ($(du -h "$ZIP" | cut -f1))"
