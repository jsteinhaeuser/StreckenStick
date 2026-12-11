# Sicherheitsrichtlinie

Der StreckenStick ist ein Fahrtenbuch, das vom USB-Stick oder aus einem Ordner auf dem
eigenen Rechner läuft. Er wird von einer einzelnen Person in der Freizeit gepflegt.
Diese Datei sagt, wohin eine Sicherheitsmeldung gehört und was danach passiert.

## Eine Schwachstelle melden

Bitte **vertraulich** über GitHub melden:
[Sicherheitslücke melden](https://github.com/jsteinhaeuser/StreckenStick/security/advisories/new)
(Reiter „Security“ → „Report a vulnerability“). Deutsch oder Englisch, beides ist recht.

Bitte kein öffentliches Issue und keine Veröffentlichung der Einzelheiten, bevor das
Problem behoben ist.

Hilfreich in einer Meldung:

- worum es geht, in ein oder zwei Sätzen
- die Datei und, falls vorhanden, die Zeile
- die Schritte, mit denen es sich nachstellen lässt
- die Version (in der App unter Einstellungen → Über) und das Betriebssystem
- was ein Angreifer damit anfangen könnte; eine grobe Einschätzung genügt

## Was du erwarten darfst

Das hier ist keine Firma, es gibt keine Rufbereitschaft.

- Empfangsbestätigung: in der Regel innerhalb weniger Tage
- Einschätzung, ob es ein echtes Problem ist: etwa zwei Wochen
- Behebung: so schnell, wie die Schwere es verlangt, mit einer neuen Version unter
  [Releases](https://github.com/jsteinhaeuser/StreckenStick/releases)

Wenn drei Wochen lang gar nichts kommt, ist die Meldung vermutlich untergegangen.
Dann bitte noch einmal melden.

Unterstützt wird nur die jeweils neueste Version.

## Geltungsbereich

**Dazu gehört** der Quelltext in diesem Repository, vor allem:

- der lokale Webserver und seine Schnittstelle (`stick/System/app/`), der nur unter
  `127.0.0.1` erreichbar sein und nur Anfragen dieser App annehmen soll
- das Startprogramm (`stick/System/start.php`) und die Startdateien für Mac und Windows
- Anmeldung, Passwort und Wiederherstellungs-Code
- Export, Import und E-Mail-Versand

**Bewusst nicht dazu gehören:**

- Wer den Stick in der Hand hat, kann die Daten lesen. Die Datenbank ist mit Absicht
  nicht verschlüsselt; das Passwort schützt die Bedienung der App, nicht die Datei.
- Die Warnungen von Windows SmartScreen und macOS Gatekeeper beim ersten Start. Die
  Startdateien sind nicht kostenpflichtig signiert; das ist bekannt.
- Schwachstellen in PHP selbst. Die mitgelieferten PHP-Programme stammen von
  [static-php-cli](https://github.com/crazywhalecc/static-php-cli). Eine bekannte
  PHP-Lücke, die den StreckenStick betrifft, ist trotzdem eine willkommene Meldung,
  damit eine neue Version mit aktuellem PHP erscheint.
- Die Dienste, die der StreckenStick auf Wunsch nutzt (OpenStreetMap, Google Maps,
  das eigene E-Mail-Postfach).
