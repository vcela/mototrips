<?php

declare(strict_types=1);

namespace App\Services\Stats;

/** Small drawing pieces for Statistiky: server-rendered SVG, no chart library. */
final class StatsView
{
    /** A thin bar under a table label. */
    public static function bar(float $value, float $max): string
    {
        $pct = $max > 0 && $value > 0 ? max(2, $value / $max * 100) : 0;
        return '<svg class="st-bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true" focusable="false"><rect class="st-bar__fill" width="'
            . number_format($pct, 1, '.', '') . '" height="4"/></svg>';
    }

    /**
     * Two counts over time on one axis: the first as an area, the second as a
     * dashed line. The same numbers follow in a folded table.
     *
     * @param list<array<string,mixed>> $points each with 'date' and the keys of $series
     * @param array<string,string> $series key => label, exactly two
     */
    public static function chart(array $points, array $series, bool $weekly = false): string
    {
        if (!$points) {
            return '';
        }
        [$first, $second] = array_keys($series);
        [$w, $h, $l, $r, $tp, $b] = [960, 240, 44, 12, 14, 28];
        $num = static fn (float|int $v): string => number_format((float) $v, 0, ',', "\u{00A0}");
        $max = self::ceiling((float) max(4, ...array_column($points, $first), ...array_column($points, $second)));

        $last = count($points) - 1;
        $x = static fn (int $i): float => $last > 0 ? $l + ($w - $l - $r) * $i / $last : $l;
        $y = static fn (float $v): float => $tp + ($h - $tp - $b) * (1 - $v / $max);
        $line = static fn (string $k): string => implode(' ', array_map(
            static fn (array $pt, int $i): string => sprintf('%.1F,%.1F', $x($i), $y((float) $pt[$k])), $points, array_keys($points)
        ));
        $when = static fn (string $d): string => ($weekly ? 'Týden od ' : '') . date('j. n. Y', strtotime($d));

        $svg = '<svg class="st-chart__svg" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="'
            . e(implode(' a ', $series) . ($weekly ? ' po týdnech' : ' po dnech')) . '">';
        for ($i = 0; $i <= 4; $i++) {
            $gy = $y($max * $i / 4);
            $svg .= sprintf('<line class="st-chart__grid" x1="%d" x2="%d" y1="%.1F" y2="%.1F"/>', $l, $w - $r, $gy, $gy)
                . sprintf('<text class="st-chart__axis" x="%d" y="%.1F" text-anchor="end">%s</text>', $l - 8, $gy + 4, $num($max * $i / 4));
        }
        $step = max(1, (int) ceil(count($points) / 8));
        $svg .= sprintf('<polygon class="st-chart__area" points="%.1F,%.1F %s %.1F,%.1F"/>', $x(0), $y(0), $line($first), $x($last), $y(0))
            . '<polyline class="st-chart__line st-chart__line--second" points="' . $line($second) . '"/>'
            . '<polyline class="st-chart__line" points="' . $line($first) . '"/>';
        $col = ($w - $l - $r) / max(1, $last);
        foreach ($points as $i => $pt) {
            if (($i % $step === 0 && $last - $i >= $step / 2) || $i === $last) {
                $svg .= sprintf('<text class="st-chart__axis" x="%.1F" y="%d" text-anchor="%s">%s</text>', $x($i), $h - 6,
                    $i === 0 ? 'start' : ($i === $last ? 'end' : 'middle'), date('j. n.', strtotime($pt['date'])));
            }
            $svg .= sprintf('<g class="st-chart__point"><title>%s</title><rect class="st-chart__hit" x="%.1F" y="%d" width="%.1F" height="%d"/>'
                . '<circle class="st-chart__dot" cx="%.1F" cy="%.1F" r="4"/><circle class="st-chart__dot st-chart__dot--second" cx="%.1F" cy="%.1F" r="4"/></g>',
                e($when($pt['date']) . "\n" . $series[$first] . ': ' . $num($pt[$first]) . "\n" . $series[$second] . ': ' . $num($pt[$second])),
                $x($i) - $col / 2, $tp, $col, $h - $tp - $b, $x($i), $y((float) $pt[$first]), $x($i), $y((float) $pt[$second]));
        }
        $svg .= '</svg>';

        $rows = '';
        foreach (array_reverse($points) as $pt) {
            $rows .= '<tr><th scope="row">' . e($when($pt['date'])) . '</th><td class="st-table__num">' . $num($pt[$first])
                . '</td><td class="st-table__num">' . $num($pt[$second]) . '</td></tr>';
        }
        return '<div class="st-chart"><p class="st-chart__legend"><span class="st-chart__key"></span>' . e($series[$first])
            . '<span class="st-chart__key st-chart__key--second"></span>' . e($series[$second]) . '</p>'
            . '<div class="st-scroll">' . $svg . '</div>'
            . '<details class="st-more"><summary>Čísla v tabulce</summary><div class="st-scroll"><table class="st-table"><thead><tr><th scope="col">'
            . ($weekly ? 'Týden' : 'Den') . '</th><th scope="col" class="st-table__num">' . e($series[$first])
            . '</th><th scope="col" class="st-table__num">' . e($series[$second])
            . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div></details></div>';
    }

    /** The next round number whose quarters are whole: 4, 8, 20, 40, 80, 200… */
    public static function ceiling(float $max): int
    {
        for ($exp = 1; ; $exp *= 10) {
            foreach ([4, 8, 20] as $m) {
                if ($m * $exp >= $max) {
                    return $m * $exp;
                }
            }
        }
    }
}
