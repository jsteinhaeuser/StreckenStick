#!/bin/bash
# StreckenStick: Anleitung.pdf erzeugen und das Verteil-ZIP bauen.
# Aufruf: ./bau.sh   ->  Pakete/StreckenStick_<Version>.zip
set -euo pipefail
cd "$(dirname "$0")"
VERSION=$(sed -n "s/.*const APP_VERSION = '\(.*\)';/\1/p" stick/System/app/lib/basis.php)
CHROME="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"
[ -n "$VERSION" ] || { echo "Version nicht gefunden"; exit 1; }
[ -x stick/System/php-mac/php ] && [ -f stick/System/php-windows/php.exe ] || { echo "PHP-Programme fehlen: zuerst ./php-holen.sh ausfuehren"; exit 1; }

echo "Anleitung.pdf ..."
"$CHROME" --headless=new --disable-gpu --no-pdf-header-footer \
  --print-to-pdf="$PWD/stick/Anleitung.pdf" "file://$PWD/doku/Anleitung.html" 2>/dev/null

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
