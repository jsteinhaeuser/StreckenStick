#!/bin/bash
# StreckenStick – Start auf dem Mac. Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz
cd "$(dirname "$0")" || exit 1
clear
# Sperrvermerk von macOS entfernen, damit das mitgelieferte PHP starten darf
xattr -dr com.apple.quarantine System "StreckenStick starten (Mac).command" 2>/dev/null
chmod +x System/php-mac/php 2>/dev/null
System/php-mac/php -n System/start.php
echo "Dieses Fenster kann jetzt geschlossen werden."
