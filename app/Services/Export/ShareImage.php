<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Services\Data\RouteRepository;

/** Share image of one trip, 1200 × 630: the shape of the route, its length, time and score. No map, no place names of the start. */
final class ShareImage
{
    private const FONT = APP_ROOT . '/app/Resources/montserrat-700.ttf';

    /** Null when the server cannot draw it (no GD); the static share image is used instead. */
    public static function png(array $trip): ?string
    {
        if (!function_exists('imagettftext') || !is_file(self::FONT)) {
            return null;
        }
        $file = APP_ROOT . '/storage/cache/share-' . $trip['share_token'] . '-' . substr(sha1($trip['name'] . $trip['geometry']), 0, 8) . '.png';
        if (is_file($file)) {
            return (string) file_get_contents($file);
        }
        // ponytail: whole cache cleared of images older than 30 days on a miss; fine for thousands of files.
        foreach (glob(APP_ROOT . '/storage/cache/share-*.png') ?: [] as $old) {
            if (filemtime($old) < time() - 2592000) {
                @unlink($old);
            }
        }

        $im = imagecreatetruecolor(1200, 630);
        $color = static fn (int $rgb): int => (int) imagecolorallocate($im, $rgb >> 16, ($rgb >> 8) & 255, $rgb & 255);
        [$dark, $panel, $yellow, $paper, $muted] = [$color(0x171B20), $color(0x1F242B), $color(0xFFC800), $color(0xFBFBF9), $color(0xA6ADB4)];
        imagefilledrectangle($im, 0, 0, 1200, 630, $dark);
        imagefilledrectangle($im, 620, 0, 1200, 630, $panel);

        // Drawn at double size and scaled down: GD has no smooth thick lines.
        $big = imagecreatetruecolor(1160, 1260);
        imagefill($big, 0, 0, (int) imagecolorallocate($big, 0x1F, 0x24, 0x2B));
        $line = (int) imagecolorallocate($big, 0xFF, 0xC8, 0x00);
        $points = RouteRepository::shape($trip['geometry'], 1160, 1260, 110, 600);
        imagesetthickness($big, 14);
        foreach ($points as $i => [$x, $y]) {
            imagefilledellipse($big, (int) $x, (int) $y, 14, 14, $line);
            if ($i > 0) {
                imageline($big, (int) $points[$i - 1][0], (int) $points[$i - 1][1], (int) $x, (int) $y, $line);
            }
        }
        imagecopyresampled($im, $big, 620, 0, 0, 0, 580, 630, 1160, 1260);

        $text = static function (string $s, int $size, int $y, int $c) use ($im): void {
            imagettftext($im, $size, 0, 64, $y, $c, self::FONT, $s);
        };
        $min = intdiv($trip['duration_s'], 60);
        $text('MOTO TRIPS', 20, 96, $yellow);
        $y = 170;
        foreach (self::wrap($trip['name'], 34, 500, 3) as $row) {
            $text($row, 34, $y, $paper);
            $y += 52;
        }
        $text(round($trip['distance_m'] / 1000) . ' km', 58, 440, $yellow);
        $text(sprintf('%d h %02d min · stoupání %d m', intdiv($min, 60), $min % 60, $trip['ascent_m']), 20, 492, $paper);
        $text('zábava ' . $trip['fun_score'] . ' ze 100', 20, 530, $paper);
        $text('andyhocestopisy.cz/mototrips', 16, 582, $muted);

        ob_start();
        imagepng($im, null, 7);
        $png = (string) ob_get_clean();
        @file_put_contents($file, $png, LOCK_EX);
        return $png;
    }

    /** @return list<string> */
    private static function wrap(string $text, int $size, int $width, int $maxLines): array
    {
        $fits = static function (string $s) use ($size, $width): bool {
            $box = imagettfbbox($size, 0, self::FONT, $s);
            return $box[2] - $box[0] <= $width;
        };
        $lines = [''];
        foreach (explode(' ', $text) as $word) {
            $try = trim(end($lines) . ' ' . $word);
            if (end($lines) === '' || $fits($try)) {
                $lines[array_key_last($lines)] = $try;
            } else {
                $lines[] = $word;
            }
        }
        $cut = count($lines) > $maxLines;
        $lines = array_slice($lines, 0, $maxLines);
        foreach ($lines as $i => $l) {
            $dots = $cut && $i === $maxLines - 1 ? '…' : '';
            while (!$fits($l . $dots) && mb_strlen($l) > 1) {
                $l = mb_substr($l, 0, -1);
                $dots = '…';
            }
            $lines[$i] = $l . $dots;
        }
        return $lines;
    }
}
