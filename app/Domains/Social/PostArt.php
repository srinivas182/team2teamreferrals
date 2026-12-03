<?php

declare(strict_types=1);

namespace App\Domains\Social;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * The artwork for a celebration post, drawn as SVG and rendered with librsvg (the Inter font is installed with it).
 *
 * One design in three sizes: square (Facebook), portrait (Instagram feed) and story (the 9:16 reel). Each design is
 * built from layers (background, title, one card per team, call to action) so the reel can animate them in turn;
 * the still images are the same layers drawn together.
 *
 * Posts show team names, their cities and counts only: never client details or referral fees.
 */
final class PostArt
{
    public const SIZES = ['square' => [1080, 1080], 'portrait' => [1080, 1350], 'story' => [1080, 1920]];

    private const FONT = 'font-family="Inter, Arial, sans-serif"';

    /** Per size: where things go. */
    private const LAYOUT = [
        'square' => ['brand' => 78, 'label' => 196, 'head' => 72, 'headY' => 262, 'card' => 134, 'gap' => 16, 'cta' => 890, 'big' => 250],
        'portrait' => ['brand' => 84, 'label' => 236, 'head' => 84, 'headY' => 312, 'card' => 156, 'gap' => 20, 'cta' => 1156, 'big' => 290],
        'story' => ['brand' => 150, 'label' => 380, 'head' => 108, 'headY' => 482, 'card' => 196, 'gap' => 26, 'cta' => 1560, 'big' => 360],
    ];

    public static function available(): bool
    {
        return (new ExecutableFinder)->find('rsvg-convert') !== null;
    }

    /**
     * The layers of one size, each a complete SVG (the background is opaque, the others transparent).
     *
     * @param  array<string, mixed>  $d  kind, label, group, headline, sub, items (name, place, value, unit), big, bigUnit, cta, seed
     * @return array{bg: string, title: string, items: list<string>, cta: string}
     */
    public static function layers(string $size, array $d): array
    {
        [$w, $h] = self::SIZES[$size];
        $L = self::LAYOUT[$size];
        $wrap = fn (string $body, bool $defs = false) => '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'.self::defs().$body.'</svg>';

        $items = [];
        $titleEnd = 0.0;
        $title = self::title($w, $L, $d, $titleEnd);
        if ($d['kind'] === 'milestone') {
            $items[] = self::milestone($w, $h, $L, $d, $titleEnd);
        } else {
            $y = $titleEnd + ($size === 'story' ? 110 : 56);
            foreach (array_slice(array_values((array) $d['items']), 0, 3) as $i => $it) {
                $items[] = self::card($w, $L, $i, $it, $y);
                $y += $L['card'] + $L['gap'];
            }
        }

        return [
            'bg' => $wrap(self::background($w, $h, $L, $d)),
            'title' => $wrap($title),
            'items' => array_map(fn ($s) => $wrap($s), $items),
            'cta' => $wrap(self::cta($w, (int) $L['cta'], (string) $d['cta'])),
        ];
    }

    /**
     * All layers drawn together: the still image.
     *
     * @param  array<string, mixed>  $d
     */
    public static function svg(string $size, array $d): string
    {
        $l = self::layers($size, $d);
        $inner = fn (string $svg) => (string) preg_replace('/^<svg[^>]*>|<\/svg>$/', '', $svg);
        [$w, $h] = self::SIZES[$size];

        return '<svg xmlns="http://www.w3.org/2000/svg" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'
            .$inner($l['bg']).$inner($l['title']).implode('', array_map($inner, $l['items'])).$inner($l['cta']).'</svg>';
    }

    public static function png(string $svg): string
    {
        $p = new Process(['rsvg-convert', '--format', 'png']);
        $p->setInput($svg)->setTimeout(30)->mustRun();

        return $p->getOutput();
    }

    /** JPEG for the platforms that only take JPEG (Instagram), from the PNG. */
    public static function jpeg(string $png, int $quality = 92): string
    {
        $img = imagecreatefromstring($png);
        if ($img === false) {
            throw new RuntimeException('Could not read the rendered image.');
        }
        ob_start();
        imagejpeg($img, null, $quality);
        imagedestroy($img);

        return (string) ob_get_clean();
    }

    private static function defs(): string
    {
        return '<defs>'
            .'<linearGradient id="bg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#081130"/><stop offset=".55" stop-color="#0E1B45"/><stop offset="1" stop-color="#1A2B66"/></linearGradient>'
            .'<linearGradient id="brandGrad" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#2451F5"/><stop offset="1" stop-color="#FF7A1A"/></linearGradient>'
            .'<linearGradient id="line" x1="0" x2="1"><stop offset="0" stop-color="#2451F5"/><stop offset="1" stop-color="#FF7A1A"/></linearGradient>'
            .'<linearGradient id="num" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FFFFFF"/><stop offset="1" stop-color="#FFC9A1"/></linearGradient>'
            .'<linearGradient id="big" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFFFFF"/><stop offset=".6" stop-color="#FFD2AE"/><stop offset="1" stop-color="#FF7A1A"/></linearGradient>'
            .'<linearGradient id="gold" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFE08A"/><stop offset="1" stop-color="#FF9F1C"/></linearGradient>'
            .'<linearGradient id="silver" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#F4F7FB"/><stop offset="1" stop-color="#A9B4C8"/></linearGradient>'
            .'<linearGradient id="bronze" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFC89A"/><stop offset="1" stop-color="#C46A2B"/></linearGradient>'
            .'<linearGradient id="cardHi" x1="0" x2="1"><stop offset="0" stop-color="#2451F5"/><stop offset="1" stop-color="#FF7A1A"/></linearGradient>'
            .'<filter id="blur" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="90"/></filter>'
            .'<filter id="soft" x="-20%" y="-20%" width="140%" height="140%"><feGaussianBlur stdDeviation="18"/></filter>'
            .'<pattern id="dots" width="34" height="34" patternUnits="userSpaceOnUse"><circle cx="2" cy="2" r="1.6" fill="#FFFFFF" opacity=".07"/></pattern>'
            .'</defs>';
    }

    /**
     * @param  array<string, mixed>  $L
     * @param  array<string, mixed>  $d
     */
    private static function background(int $w, int $h, array $L, array $d): string
    {
        $out = '<rect width="'.$w.'" height="'.$h.'" fill="url(#bg)"/>'
            .'<rect width="'.$w.'" height="'.$h.'" fill="url(#dots)"/>'
            .'<circle cx="'.($w * 0.9).'" cy="'.($h * 0.1).'" r="'.($w * 0.36).'" fill="#FF7A1A" opacity=".34" filter="url(#blur)"/>'
            .'<circle cx="'.($w * 0.05).'" cy="'.($h * 0.92).'" r="'.($w * 0.42).'" fill="#2451F5" opacity=".5" filter="url(#blur)"/>'
            .'<circle cx="'.($w * 0.15).'" cy="'.($h * 0.3).'" r="'.($w * 0.18).'" fill="#3B6BFF" opacity=".18" filter="url(#blur)"/>';
        $out .= self::confetti($w, (int) $L['brand'] + 60, (int) $L['headY'] + (int) $L['head'], (string) $d['seed']);
        // Brand: the t2t mark and name, top left; the period, top right.
        $by = (int) $L['brand'];
        $out .= '<rect x="64" y="'.($by - 40).'" width="80" height="80" rx="22" fill="url(#brandGrad)"/>'
            .'<text x="104" y="'.($by + 13).'" text-anchor="middle" fill="#FFFFFF" '.self::FONT.' font-size="36" font-weight="800" letter-spacing="-1">t2t</text>'
            .'<text x="164" y="'.($by - 4).'" fill="#FFFFFF" '.self::FONT.' font-size="31" font-weight="800">Team to Team</text>'
            .'<text x="164" y="'.($by + 30).'" fill="#AAB4CE" '.self::FONT.' font-size="24" font-weight="500">Referrals</text>';
        $pill = mb_strtoupper((string) $d['label']);
        $pw = (int) (self::width($pill, 22, 0.66) + 48);
        $out .= '<rect x="'.($w - 64 - $pw).'" y="'.($by - 26).'" width="'.$pw.'" height="52" rx="26" fill="#FFFFFF" fill-opacity=".09" stroke="#FFFFFF" stroke-opacity=".22"/>'
            .'<text x="'.($w - 64 - $pw / 2).'" y="'.($by + 8).'" text-anchor="middle" fill="#FFFFFF" '.self::FONT.' font-size="22" font-weight="700" letter-spacing="2">'.self::e($pill).'</text>';
        // Footer.
        $fy = $h - 70;
        $out .= '<rect x="64" y="'.($fy - 44).'" width="'.($w - 128).'" height="3" rx="1.5" fill="url(#line)" opacity=".9"/>'
            .'<text x="64" y="'.$fy.'" fill="#FFFFFF" '.self::FONT.' font-size="26" font-weight="700">teamtoteamreferrals.com</text>'
            .'<text x="'.($w - 64).'" y="'.$fy.'" text-anchor="end" fill="#AAB4CE" '.self::FONT.' font-size="24" font-weight="500">Verified pros. Trusted referrals.</text>';

        return $out;
    }

    /**
     * @param  array<string, mixed>  $L
     * @param  array<string, mixed>  $d
     */
    private static function title(int $w, array $L, array $d, float &$end): string
    {
        $end = 0.0;
        $size = (int) $L['head'];
        $lines = self::wrapWords((string) $d['headline'], $w - 128, $size, 2);
        $out = '<text x="64" y="'.$L['label'].'" fill="#FF9A4D" '.self::FONT.' font-size="'.(int) round($size * 0.3).'" font-weight="800" letter-spacing="3">'
            .self::e(mb_strtoupper(self::fit((string) $d['group'], $w - 128, (int) round($size * 0.3), 0.7))).'</text>';
        $y = (int) $L['headY'];
        foreach ($lines as $i => $line) {
            $out .= '<text x="64" y="'.($y + $i * $size * 1.06).'" fill="#FFFFFF" '.self::FONT.' font-size="'.$size.'" font-weight="800" letter-spacing="-2">'.self::e($line).'</text>';
        }
        $subSize = (int) round($size * 0.36);
        $subY = $y + (count($lines) - 1) * $size * 1.06 + $size * 0.72;
        foreach (self::wrapWords((string) $d['sub'], $w - 128, $subSize, 2) as $i => $line) {
            $out .= '<text x="64" y="'.($subY + $i * $subSize * 1.3).'" fill="#C9D2EA" '.self::FONT.' font-size="'.$subSize.'" font-weight="500">'.self::e($line).'</text>';
            $end = $subY + $i * $subSize * 1.3;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $L
     * @param  array<string, mixed>  $it
     */
    private static function card(int $w, array $L, int $i, array $it, float $y): string
    {
        $hgt = (int) $L['card'];
        $x = 64;
        $cw = $w - 128;
        $medal = ['gold', 'silver', 'bronze'][$i] ?? 'silver';
        $r = (int) round($hgt * 0.3);
        $cx = $x + 34 + $r;
        $cy = $y + $hgt / 2;
        $valSize = (int) round($hgt * 0.42);
        $value = (string) (int) $it['value'];
        $valW = self::width($value, $valSize, 0.62);
        $unitSize = (int) round($hgt * 0.15);
        $rightW = max($valW, self::width((string) $it['unit'], $unitSize, 0.55)) + 40;
        $nameX = $cx + $r + 30;
        $nameMax = $x + $cw - $rightW - $nameX - 10;
        $nameSize = (int) round($hgt * 0.27);

        return '<g>'
            .'<rect x="'.$x.'" y="'.($y + 10).'" width="'.$cw.'" height="'.$hgt.'" rx="30" fill="#000000" opacity=".25" filter="url(#soft)"/>'
            .'<rect x="'.$x.'" y="'.$y.'" width="'.$cw.'" height="'.$hgt.'" rx="30" fill="#FFFFFF" fill-opacity="'.($i === 0 ? '.12' : '.07').'" stroke="'.($i === 0 ? 'url(#cardHi)' : '#FFFFFF').'" stroke-opacity="'.($i === 0 ? '1' : '.16').'" stroke-width="'.($i === 0 ? 3 : 1.5).'"/>'
            .'<circle cx="'.$cx.'" cy="'.$cy.'" r="'.$r.'" fill="url(#'.$medal.')"/>'
            .'<text x="'.$cx.'" y="'.($cy + $r * 0.36).'" text-anchor="middle" fill="#0E1B3D" '.self::FONT.' font-size="'.(int) round($r * 1.05).'" font-weight="800">'.($i + 1).'</text>'
            .'<text x="'.$nameX.'" y="'.($cy - $hgt * 0.04).'" fill="#FFFFFF" '.self::FONT.' font-size="'.$nameSize.'" font-weight="800">'.self::e(self::fit((string) $it['name'], (int) $nameMax, $nameSize, 0.6)).'</text>'
            .'<text x="'.$nameX.'" y="'.($cy + $hgt * 0.22).'" fill="#AAB4CE" '.self::FONT.' font-size="'.(int) round($hgt * 0.16).'" font-weight="500">'.self::e(self::fit((string) $it['place'], (int) $nameMax, (int) round($hgt * 0.16), 0.55)).'</text>'
            .'<text x="'.($x + $cw - 34).'" y="'.($cy + $valSize * 0.18).'" text-anchor="end" fill="url(#num)" '.self::FONT.' font-size="'.$valSize.'" font-weight="800" letter-spacing="-1">'.self::e($value).'</text>'
            .'<text x="'.($x + $cw - 34).'" y="'.($cy + $valSize * 0.18 + $unitSize * 1.35).'" text-anchor="end" fill="#AAB4CE" '.self::FONT.' font-size="'.$unitSize.'" font-weight="600">'.self::e((string) $it['unit']).'</text>'
            .'</g>';
    }

    /**
     * @param  array<string, mixed>  $L
     * @param  array<string, mixed>  $d
     */
    private static function milestone(int $w, int $h, array $L, array $d, float $top): string
    {
        $size = (int) $L['big'];
        $n = number_format((int) ($d['big'] ?? 0));
        $size = (int) min($size, floor(($w - 200) / max(1, self::width($n, 1, 0.64))));
        $bottom = (int) $L['cta'] - 70;
        // The ring sits between the title and the call to action, never over either.
        $ring = min($size * 0.95, ($bottom - $top - 70) / 2);
        $size = (int) min($size, $ring / 0.95);
        $cy = $top + 40 + $ring + max(0, ($bottom - $top - 40 - 2 * $ring) / 2);
        $cx = $w / 2;

        return '<g>'
            .'<circle cx="'.$cx.'" cy="'.$cy.'" r="'.$ring.'" fill="none" stroke="url(#line)" stroke-width="4" opacity=".55"/>'
            .'<circle cx="'.$cx.'" cy="'.$cy.'" r="'.($ring * 0.86).'" fill="#FFFFFF" fill-opacity=".05" stroke="#FFFFFF" stroke-opacity=".12" stroke-width="2"/>'
            .'<text x="'.$cx.'" y="'.($cy + $size * 0.2).'" text-anchor="middle" fill="url(#big)" '.self::FONT.' font-size="'.$size.'" font-weight="800" letter-spacing="-6">'.self::e($n).'</text>'
            .'<text x="'.$cx.'" y="'.($cy + $size * 0.2 + $size * 0.3).'" text-anchor="middle" fill="#FFFFFF" '.self::FONT.' font-size="'.(int) round($size * 0.17).'" font-weight="700">'
            .self::e((string) ($d['bigUnit'] ?? '')).'</text>'
            .'</g>';
    }

    private static function cta(int $w, int $y, string $text): string
    {
        $size = 34;
        $tw = self::width($text, $size, 0.58) + 96;
        $tw = min($tw, $w - 128);

        return '<rect x="'.(($w - $tw) / 2).'" y="'.($y - 46).'" width="'.$tw.'" height="92" rx="46" fill="#FF7A1A"/>'
            .'<text x="'.($w / 2).'" y="'.($y + 12).'" text-anchor="middle" fill="#FFFFFF" '.self::FONT.' font-size="'.$size.'" font-weight="800">'.self::e(self::fit($text, (int) $tw - 60, $size, 0.58)).'</text>';
    }

    /**
     * Small, fixed confetti in the top-right band beside the title (the same each time for a post), clear of the
     * brand, the period and the cards.
     */
    private static function confetti(int $w, int $top, int $bottom, string $seed): string
    {
        mt_srand(crc32($seed));
        $colors = ['#FF7A1A', '#2451F5', '#FFC24B', '#7CA2FF', '#FFFFFF', '#FF9A4D'];
        $out = '';
        for ($i = 0; $i < 24; $i++) {
            $x = mt_rand((int) ($w * 0.74), $w - 36);
            $y = mt_rand($top, max($top + 1, $bottom));
            $c = $colors[$i % count($colors)];
            $o = mt_rand(40, 90) / 100;
            $rot = mt_rand(0, 180);
            $out .= $i % 3 === 0
                ? '<circle cx="'.$x.'" cy="'.$y.'" r="'.mt_rand(4, 7).'" fill="'.$c.'" opacity="'.$o.'"/>'
                : '<rect x="'.$x.'" y="'.$y.'" width="'.mt_rand(8, 14).'" height="'.mt_rand(18, 28).'" rx="3" fill="'.$c.'" opacity="'.$o.'" transform="rotate('.$rot.' '.$x.' '.$y.')"/>';
        }
        mt_srand();

        return $out;
    }

    /** @return list<string> up to $max lines that fit the width, the last shortened if needed */
    private static function wrapWords(string $text, int $width, int $size, int $max): array
    {
        $lines = [''];
        foreach (preg_split('/\s+/', trim($text)) ?: [] as $word) {
            $try = trim(end($lines).' '.$word);
            if (self::width($try, $size, 0.58) <= $width || end($lines) === '') {
                $lines[count($lines) - 1] = $try;
            } else {
                $lines[] = $word;
            }
        }
        if (count($lines) > $max) {
            $lines = array_slice($lines, 0, $max);
            $lines[$max - 1] = self::fit($lines[$max - 1].'…', $width, $size, 0.58);
        }

        return array_values(array_map(fn ($l) => self::fit($l, $width, $size, 0.58), $lines));
    }

    /** Shorten text with an ellipsis so it fits the width (Inter averages about 0.55–0.66 em per character). */
    private static function fit(string $text, int $width, int $size, float $em): string
    {
        if (self::width($text, $size, $em) <= $width) {
            return $text;
        }
        while (mb_strlen($text) > 1 && self::width($text.'…', $size, $em) > $width) {
            $text = rtrim(mb_substr($text, 0, -1));
        }

        return $text.'…';
    }

    private static function width(string $text, int $size, float $em): float
    {
        return mb_strlen($text) * $size * $em;
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES);
    }
}
