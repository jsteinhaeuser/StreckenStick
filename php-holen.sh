#!/bin/bash
# StreckenStick: laedt die eigenstaendigen PHP-Programme (static-php-cli) fuer Mac und Windows
# nach stick/System/php-mac und stick/System/php-windows, dazu deren Lizenztexte.
# Jede Datei wird per SHA-256 gegen die getestete Fassung geprueft.
# Laeuft auf macOS (fuer "lipo", das die Mac-Programme fuer Apple- und Intel-Chip zusammenfuegt).
#
# Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz
set -euo pipefail
cd "$(dirname "$0")"

QUELLE=https://dl.static-php.dev/static-php-cli
MAC_VERSION=8.4.23
WIN_VERSION=8.4.20
DATEIEN=(
  "common/php-$MAC_VERSION-cli-macos-aarch64.tar.gz bba286e442796dbd420d778a016e2817b31d5036d11b3ba316d19a60de912cdc"
  "common/php-$MAC_VERSION-cli-macos-x86_64.tar.gz bd1c20f355e73a9f807b24ba62fd98f3a57bc08d063ebb3aa6393909e01ce89e"
  "windows/spc-max/php-$WIN_VERSION-cli-win.zip 174ee2fefa1da9727bfc3d89d37b0bc31b474d7cbbf2005d71bf364cf93fd3f2"
)

command -v lipo >/dev/null || { echo "lipo fehlt: Dieses Skript braucht macOS mit den Xcode-Befehlszeilenwerkzeugen."; exit 1; }

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

for eintrag in "${DATEIEN[@]}"; do
  pfad=${eintrag% *}
  summe=${eintrag#* }
  name=$(basename "$pfad")
  echo "Lade $name ..."
  curl -fsSL --max-time 600 -o "$TMP/$name" "$QUELLE/$pfad"
  ist=$(shasum -a 256 "$TMP/$name" | cut -d' ' -f1)
  if [ "$ist" != "$summe" ]; then
    echo "FEHLER: Prüfsumme von $name stimmt nicht."
    echo "  erwartet $summe"
    echo "  erhalten $ist"
    exit 1
  fi
done

mkdir -p "$TMP/arm" "$TMP/intel" "$TMP/win"
tar -xzf "$TMP/php-$MAC_VERSION-cli-macos-aarch64.tar.gz" -C "$TMP/arm"
tar -xzf "$TMP/php-$MAC_VERSION-cli-macos-x86_64.tar.gz" -C "$TMP/intel"
unzip -q -o "$TMP/php-$WIN_VERSION-cli-win.zip" -d "$TMP/win"

mkdir -p stick/System/php-mac stick/System/php-windows
lipo -create "$TMP/arm/php" "$TMP/intel/php" -output stick/System/php-mac/php
chmod 755 stick/System/php-mac/php
cp "$TMP/win/php.exe" stick/System/php-windows/php.exe

echo "Lade Lizenztexte ..."
L=stick/System/lizenzen
rm -rf "$L"
mkdir -p "$L"
curl -fsSL --max-time 60 "$QUELLE/common/license/?format=json" \
  | python3 -I -c '
import json, sys
namen = [e["name"] for e in json.load(sys.stdin) if not e["is_dir"]]
wahl = {}
for n in namen:
    wahl.setdefault(n.replace("_0.txt", ".txt"), n)
for ziel, quelle in sorted(wahl.items()):
    print(quelle, ziel)' \
  | while read -r quelle ziel; do
      curl -fsSL --max-time 60 -o "$L/$ziel" "$QUELLE/common/license/$quelle"
    done

echo "Fertig:"
lipo -info stick/System/php-mac/php
ls -l stick/System/php-windows/php.exe
echo "$(ls "$L" | wc -l | tr -d ' ') Lizenztexte in $L"
