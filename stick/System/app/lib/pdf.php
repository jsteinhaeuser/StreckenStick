<?php
/**
 * StreckenStick – kleiner PDF-Erzeuger ohne Fremdbibliothek
 * (Helvetica, WinAnsi-Kodierung: Umlaute, ß, å, €, £ funktionieren).
 *
 * Copyright (c) 2026 Jörg Steinhäuser – MIT-Lizenz, siehe LIZENZ.txt
 */
declare(strict_types=1);

final class EinfachesPdf
{
    public const BREITE = 841.89;   // A4 quer
    public const HOEHE  = 595.28;

    private const BREITEN = [
        278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778,
        667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556,
        556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584,
    ];

    /** @var string[] */
    private array $seiten = [];
    private string $aktuell = '';

    public function __construct(private string $titel) {}

    public function neueSeite(): void
    {
        if ($this->aktuell !== '') {
            $this->seiten[] = $this->aktuell;
        }
        $this->aktuell = ' ';
    }

    public function breite(string $text, float $gr, bool $fett = false): float
    {
        $s = 0;
        foreach (str_split(self::kodieren($text)) as $z) {
            $o = ord($z);
            $s += ($o >= 32 && $o <= 126) ? self::BREITEN[$o - 32] : 556;
        }
        return $s * $gr / 1000 * ($fett ? 1.06 : 1.0);
    }

    public function text(float $x, float $y, string $text, float $gr = 9, bool $fett = false,
                         ?float $rechtsIn = null, string $farbe = '0 0 0'): void
    {
        if ($rechtsIn !== null) {
            $x += $rechtsIn - $this->breite($text, $gr, $fett);
        }
        $this->aktuell .= sprintf("BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
            $farbe, $fett ? 'F2' : 'F1', $gr, $x, self::HOEHE - $y - $gr, self::escape(self::kodieren($text)));
    }

    public function rechteck(float $x, float $y, float $b, float $h, string $farbe): void
    {
        $this->aktuell .= sprintf("%s rg %.2F %.2F %.2F %.2F re f\n", $farbe, $x, self::HOEHE - $y - $h, $b, $h);
    }

    public function linie(float $x1, float $y1, float $x2, float $y2, string $farbe = '0.75 0.78 0.82', float $staerke = 0.6): void
    {
        $this->aktuell .= sprintf("%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $farbe, $staerke, $x1, self::HOEHE - $y1, $x2, self::HOEHE - $y2);
    }

    public function umbrechen(string $text, float $b, float $gr, bool $fett = false): array
    {
        $zeilen = [];
        foreach (preg_split('/\n/', $text) ?: [] as $absatz) {
            $zeile = '';
            foreach (preg_split('/\s+/u', trim($absatz)) ?: [] as $wort) {
                $probe = $zeile === '' ? $wort : "$zeile $wort";
                if ($this->breite($probe, $gr, $fett) <= $b) {
                    $zeile = $probe;
                    continue;
                }
                if ($zeile !== '') {
                    $zeilen[] = $zeile;
                }
                while ($this->breite($wort, $gr, $fett) > $b && mb_strlen($wort) > 1) {
                    $n = mb_strlen($wort);
                    while ($n > 1 && $this->breite(mb_substr($wort, 0, $n), $gr, $fett) > $b) {
                        $n--;
                    }
                    $zeilen[] = mb_substr($wort, 0, $n);
                    $wort = mb_substr($wort, $n);
                }
                $zeile = $wort;
            }
            if ($zeile !== '') {
                $zeilen[] = $zeile;
            }
        }
        return $zeilen ?: [''];
    }

    public function fusszeilen(string $links): void
    {
        $this->neueSeite();
        $gesamt = count($this->seiten);
        foreach ($this->seiten as $i => &$inhalt) {
            $alt = $this->aktuell;
            $this->aktuell = '';
            $this->text(36, self::HOEHE - 28, $links, 7.5, false, null, '0.4 0.4 0.4');
            $this->text(self::BREITE - 236, self::HOEHE - 28, t('Seite {nr} von {gesamt}', ['nr' => $i + 1, 'gesamt' => $gesamt]), 7.5, false, 200, '0.4 0.4 0.4');
            $inhalt .= $this->aktuell;
            $this->aktuell = $alt;
        }
        unset($inhalt);
        $this->aktuell = '';
    }

    public function ausgabe(): string
    {
        if ($this->aktuell !== '') {
            $this->seiten[] = $this->aktuell;
            $this->aktuell = '';
        }
        $obj = [];
        $obj[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $obj[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $obj[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $obj[5] = sprintf('<< /Title (%s) /Producer (%s) /CreationDate (D:%s) >>',
            self::escape(self::kodieren($this->titel)), APP_NAME . ' ' . APP_VERSION, date('YmdHis'));
        $kinder = [];
        $nr = 6;
        foreach ($this->seiten as $inhalt) {
            $daten = gzcompress($inhalt);
            $obj[$nr] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::BREITE, self::HOEHE, $nr + 1);
            $obj[$nr + 1] = sprintf("<< /Length %d /Filter /FlateDecode >>\nstream\n%s\nendstream", strlen($daten), $daten);
            $kinder[] = "$nr 0 R";
            $nr += 2;
        }
        $obj[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $kinder), count($kinder));
        ksort($obj);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $off = [];
        foreach ($obj as $n => $o) {
            $off[$n] = strlen($pdf);
            $pdf .= "$n 0 obj\n$o\nendobj\n";
        }
        $xref = strlen($pdf);
        $anz = max(array_keys($obj)) + 1;
        $pdf .= "xref\n0 $anz\n0000000000 65535 f \n";
        for ($i = 1; $i < $anz; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $off[$i]);
        }
        return $pdf . "trailer\n<< /Size $anz /Root 1 0 R /Info 5 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }

    private static function kodieren(string $t): string
    {
        $t = strtr($t, ['→' => '->', '…' => '...', '★' => '*']);
        // Zeichen ausserhalb von Windows-1252 werden zu "?"
        return mb_convert_encoding($t, 'Windows-1252', 'UTF-8');
    }

    private static function escape(string $s): string
    {
        return strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
    }
}
