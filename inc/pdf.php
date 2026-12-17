<?php
// Liten PDF-skriver uten eksterne biblioteker: én side, de innebygde standardfontene (WinAnsi, så æøå virker),
// tekst, linjer, rektangler, sirkler, ellipser, mangekanter, gjennomsiktighet og klipping. Brukes til diplomene (diplom.php).

final class SimplePdf
{
    private const FONTS = ['F1' => 'Helvetica', 'F2' => 'Helvetica-Bold', 'F3' => 'Times-Italic', 'F4' => 'Times-BoldItalic'];
    private static ?array $widths = null;
    private string $ops = '';
    /** Gjennomsiktighet (0–1) for det som males nå, og alle verdiene som er brukt (blir ExtGState-ressurser). */
    private ?float $alpha = null;
    private array $alphas = [];

    /** Sidestørrelse i punkt (1/72 tomme). Standard: A4 liggende. */
    public function __construct(public readonly float $w = 841.89, public readonly float $h = 595.28)
    {
        self::$widths ??= require __DIR__ . '/pdf_fonter.php';
    }

    private static function enc(string $utf8): string
    {
        $s = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $utf8);
        return $s === false ? preg_replace('/[^\x20-\x7e]/', '?', $utf8) : $s;
    }

    private static function num(float $x): string
    {
        return rtrim(rtrim(number_format($x, 2, '.', ''), '0'), '.');
    }

    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');
        return [hexdec(substr($hex, 0, 2)) / 255, hexdec(substr($hex, 2, 2)) / 255, hexdec(substr($hex, 4, 2)) / 255];
    }

    private static function font(string $name): string
    {
        $key = array_search($name, self::FONTS, true);
        if ($key === false) {
            throw new InvalidArgumentException('Ukjent font: ' . $name);
        }
        return $key;
    }

    /** Bredden av teksten i punkt. */
    public function textWidth(string $utf8, string $font, float $size): float
    {
        self::font($font);
        $w = 0;
        foreach (str_split(self::enc($utf8)) as $ch) {
            $c = ord($ch);
            $w += $c >= 32 ? self::$widths[$font][$c - 32] : 0;
        }
        return $w * $size / 1000;
    }

    /** Største skriftstørrelse (høyst $size) som får teksten inn i $maxWidth. */
    public function fitSize(string $utf8, string $font, float $size, float $maxWidth): float
    {
        $w = $this->textWidth($utf8, $font, $size);
        return $w > $maxWidth ? $size * $maxWidth / $w : $size;
    }

    /** Tekst med y målt fra toppen av siden (grunnlinjen). $align: left, center eller right. */
    public function text(float $x, float $y, string $utf8, string $font, float $size, string $color = '#000000', string $align = 'left', float $spacing = 0): void
    {
        $key = self::font($font);
        $s = self::enc($utf8);
        $width = $this->textWidth($utf8, $font, $size) + $spacing * max(0, strlen($s) - 1);
        if ($align === 'center') {
            $x -= $width / 2;
        } elseif ($align === 'right') {
            $x -= $width;
        }
        [$r, $g, $b] = self::rgb($color);
        $esc = strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
        $this->ops .= sprintf("BT %s %s %s rg /%s %s Tf %s Tc %s %s Td (%s) Tj ET\n",
            self::num($r), self::num($g), self::num($b), $key, self::num($size), self::num($spacing),
            self::num($x), self::num($this->h - $y), $esc);
    }

    /** Teksten midtstilt, krympet så den får plass i $maxWidth. */
    public function centered(float $y, string $utf8, string $font, float $size, string $color, float $maxWidth, float $spacing = 0): void
    {
        $this->text($this->w / 2, $y, $utf8, $font, $this->fitSize($utf8, $font, $size, $maxWidth), $color, 'center', $spacing);
    }

    public function rect(float $x, float $y, float $w, float $h, ?string $fill = null, ?string $stroke = null, float $lineWidth = 1): void
    {
        $this->ops .= $this->paint(sprintf('%s %s %s %s re', self::num($x), self::num($this->h - $y - $h), self::num($w), self::num($h)), $fill, $stroke, $lineWidth);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, string $color, float $lineWidth = 1): void
    {
        $this->ops .= $this->paint(sprintf('%s %s m %s %s l', self::num($x1), self::num($this->h - $y1), self::num($x2), self::num($this->h - $y2)), null, $color, $lineWidth);
    }

    /** Sirkel tegnet med fire Bézier-kurver. */
    public function circle(float $cx, float $cy, float $r, ?string $fill = null, ?string $stroke = null, float $lineWidth = 1): void
    {
        $k = 0.5523 * $r;
        $y = $this->h - $cy;
        $p = fn(float ...$v) => implode(' ', array_map([self::class, 'num'], $v));
        $path = $p($cx + $r, $y) . ' m '
            . $p($cx + $r, $y + $k, $cx + $k, $y + $r, $cx, $y + $r) . ' c '
            . $p($cx - $k, $y + $r, $cx - $r, $y + $k, $cx - $r, $y) . ' c '
            . $p($cx - $r, $y - $k, $cx - $k, $y - $r, $cx, $y - $r) . ' c '
            . $p($cx + $k, $y - $r, $cx + $r, $y - $k, $cx + $r, $y) . ' c h';
        $this->ops .= $this->paint($path, $fill, $stroke, $lineWidth);
    }

    /** Ellipse med sentrum ($cx, $cy), halvakser $rx/$ry, dreid $deg grader med klokka. */
    public function ellipse(float $cx, float $cy, float $rx, float $ry, float $deg = 0, ?string $fill = null, ?string $stroke = null, float $lineWidth = 1): void
    {
        $a = deg2rad($deg);
        [$c, $s] = [cos($a), sin($a)];
        $kx = 0.5523 * $rx;
        $ky = 0.5523 * $ry;
        // Punktene regnes i ellipsens eget system og dreies; Bézier-kurver tåler det.
        $pt = function (float $x, float $y) use ($cx, $cy, $c, $s): string {
            return self::num($cx + $x * $c - $y * $s) . ' ' . self::num($this->h - ($cy + $x * $s + $y * $c));
        };
        $path = $pt($rx, 0) . ' m '
            . $pt($rx, $ky) . ' ' . $pt($kx, $ry) . ' ' . $pt(0, $ry) . ' c '
            . $pt(-$kx, $ry) . ' ' . $pt(-$rx, $ky) . ' ' . $pt(-$rx, 0) . ' c '
            . $pt(-$rx, -$ky) . ' ' . $pt(-$kx, -$ry) . ' ' . $pt(0, -$ry) . ' c '
            . $pt($kx, -$ry) . ' ' . $pt($rx, -$ky) . ' ' . $pt($rx, 0) . ' c h';
        $this->ops .= $this->paint($path, $fill, $stroke, $lineWidth);
    }

    /** Lukket mangekant gjennom punktene [[x, y], ...]. */
    public function polygon(array $points, ?string $fill = null, ?string $stroke = null, float $lineWidth = 1): void
    {
        $path = '';
        foreach (array_values($points) as $i => [$x, $y]) {
            $path .= self::num($x) . ' ' . self::num($this->h - $y) . ($i === 0 ? ' m ' : ' l ');
        }
        $this->ops .= $this->paint($path . 'h', $fill, $stroke, $lineWidth);
    }

    /** Stjerne med $n tagger: ytre radius $r, indre $ri, første tagg rett opp (dreid $deg grader). */
    public function star(float $cx, float $cy, int $n, float $r, float $ri, ?string $fill = null, ?string $stroke = null, float $lineWidth = 1, float $deg = 0): void
    {
        $pts = [];
        for ($i = 0; $i < 2 * $n; $i++) {
            $a = deg2rad($deg - 90 + $i * 180 / $n);
            $rr = $i % 2 ? $ri : $r;
            $pts[] = [$cx + $rr * cos($a), $cy + $rr * sin($a)];
        }
        $this->polygon($pts, $fill, $stroke, $lineWidth);
    }

    /** Gjennomsiktighet for det som tegnes etterpå (null = helt dekkende). Gjelder ikke tekst. */
    public function setAlpha(?float $alpha): void
    {
        $this->alpha = $alpha === null ? null : max(0, min(1, $alpha));
        if ($this->alpha !== null) {
            $this->alphas[self::num($this->alpha)] = true;
        }
    }

    /** Alt som tegnes til unclip() holdes innenfor rektangelet. */
    public function clip(float $x, float $y, float $w, float $h): void
    {
        $this->ops .= sprintf("q %s %s %s %s re W n\n", self::num($x), self::num($this->h - $y - $h), self::num($w), self::num($h));
    }

    public function unclip(): void
    {
        $this->ops .= "Q\n";
    }

    private function paint(string $path, ?string $fill, ?string $stroke, float $lineWidth): string
    {
        $out = 'q ';
        if ($this->alpha !== null) {
            $out .= '/GA' . str_replace('.', '_', self::num($this->alpha)) . ' gs ';
        }
        if ($fill !== null) {
            [$r, $g, $b] = self::rgb($fill);
            $out .= sprintf('%s %s %s rg ', self::num($r), self::num($g), self::num($b));
        }
        if ($stroke !== null) {
            [$r, $g, $b] = self::rgb($stroke);
            $out .= sprintf('%s %s %s RG %s w ', self::num($r), self::num($g), self::num($b), self::num($lineWidth));
        }
        $op = $fill !== null && $stroke !== null ? 'B' : ($fill !== null ? 'f' : 'S');
        return $out . $path . ' ' . $op . " Q\n";
    }

    /** Hele PDF-fila som tekst. */
    public function output(string $title = ''): string
    {
        $content = function_exists('gzcompress') ? gzcompress($this->ops) : $this->ops;
        $filter = function_exists('gzcompress') ? '/Filter /FlateDecode ' : '';
        $fontRefs = '';
        $objs = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        ];
        $n = 5;
        foreach (self::FONTS as $key => $base) {
            $objs[$n] = "<< /Type /Font /Subtype /Type1 /BaseFont /$base /Encoding /WinAnsiEncoding >>";
            $fontRefs .= "/$key $n 0 R ";
            $n++;
        }
        $gs = '';
        foreach (array_keys($this->alphas) as $a) {
            $a = (string)$a;
            $gs .= '/GA' . str_replace('.', '_', $a) . " << /Type /ExtGState /ca $a /CA $a >> ";
        }
        $objs[3] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << %s>>%s >> /Contents 4 0 R >>',
            self::num($this->w), self::num($this->h), $fontRefs, $gs !== '' ? " /ExtGState << $gs>>" : '');
        $objs[4] = '<< ' . $filter . '/Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
        // Dokumenttittelen er PDFDocEncoding, som bare er lik Latin-1 for vanlige tegn (æøå går, tankestrek ikke).
        $titleEnc = strtr(self::enc($title), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        $objs[$n] = '<< /Title (' . $titleEnc . ') /Producer (RingQSO.no) /CreationDate (D:' . gmdate('YmdHis') . "Z) >>";
        $info = $n;
        ksort($objs);

        $pdf = "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[$i] = strlen($pdf);
            $pdf .= "$i 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) {
            $pdf .= sprintf("%010d 00000 n \n", $off);
        }
        $pdf .= 'trailer << /Size ' . (count($objs) + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF\n";
        return $pdf;
    }
}
