<?php
declare(strict_types=1);

namespace App;

/**
 * A rating scale, stored as JSON on the game:
 *   {"type":"number","min":1,"max":10,"step":1,"style":"plain|dice|stars"}
 *   {"type":"tiers","tiers":[["S",6],["A",5],…]}     best first; the value is used for averages
 */
final class Scale
{
    /** Ready-made scales, by key. */
    public static function presets(): array
    {
        return [
            '1-10'      => ['type' => 'number', 'min' => 1, 'max' => 10, 'step' => 1, 'style' => 'plain'],
            '1-10-half' => ['type' => 'number', 'min' => 1, 'max' => 10, 'step' => 0.5, 'style' => 'plain'],
            '0-10'      => ['type' => 'number', 'min' => 0, 'max' => 10, 'step' => 1, 'style' => 'plain'],
            '1-100'     => ['type' => 'number', 'min' => 1, 'max' => 100, 'step' => 1, 'style' => 'plain'],
            '1-6'       => ['type' => 'number', 'min' => 1, 'max' => 6, 'step' => 1, 'style' => 'dice'],
            '1-5'       => ['type' => 'number', 'min' => 1, 'max' => 5, 'step' => 1, 'style' => 'stars'],
            'tier'      => ['type' => 'tiers', 'tiers' => [['S', 6], ['A', 5], ['B', 4], ['C', 3], ['D', 2], ['F', 1]]],
        ];
    }

    public static function presetKey(array $scale): ?string
    {
        foreach (self::presets() as $key => $p) {
            if (self::same($p, $scale)) {
                return $key;
            }
        }
        return null;
    }

    private static function same(array $a, array $b): bool
    {
        return json_encode(self::normalize($a)) === json_encode(self::normalize($b));
    }

    public static function decode(string $json): array
    {
        $s = json_decode($json, true);
        return is_array($s) ? self::normalize($s) : self::presets()['1-10'];
    }

    public static function encode(array $scale): string
    {
        return (string) json_encode(self::normalize($scale), JSON_UNESCAPED_UNICODE);
    }

    public static function normalize(array $s): array
    {
        if (($s['type'] ?? '') === 'tiers') {
            $tiers = [];
            foreach ((array) ($s['tiers'] ?? []) as $t) {
                if (is_array($t) && isset($t[0], $t[1]) && trim((string) $t[0]) !== '') {
                    $tiers[] = [mb_substr(trim((string) $t[0]), 0, 12), (float) $t[1] == (int) $t[1] ? (int) $t[1] : (float) $t[1]];
                }
            }
            return ['type' => 'tiers', 'tiers' => $tiers ?: self::presets()['tier']['tiers']];
        }
        $min = self::num($s['min'] ?? 1);
        $max = self::num($s['max'] ?? 10);
        $step = self::num($s['step'] ?? 1);
        if ($step <= 0) {
            $step = 1;
        }
        if ($max <= $min) {
            $max = $min + $step;
        }
        $style = in_array($s['style'] ?? 'plain', ['plain', 'dice', 'stars'], true) ? $s['style'] : 'plain';
        return ['type' => 'number', 'min' => $min, 'max' => $max, 'step' => $step, 'style' => $style];
    }

    private static function num(mixed $v): int|float
    {
        $f = (float) str_replace(',', '.', (string) $v);
        return $f == (int) $f ? (int) $f : round($f, 2);
    }

    /**
     * Custom scale from the setup form: a number range, or tier labels best first ("S, A, B, C").
     * Returns null when the input makes no sense.
     */
    public static function fromInput(string $preset, string $min, string $max, string $step, string $tiers): ?array
    {
        if ($preset !== 'custom' && $preset !== 'custom-tiers') {
            return self::presets()[$preset] ?? null;
        }
        if ($preset === 'custom-tiers') {
            $labels = array_values(array_filter(array_map('trim', preg_split('/[,;\n]+/', $tiers) ?: []), static fn ($l) => $l !== ''));
            if (count($labels) < 2 || count($labels) > 20) {
                return null;
            }
            $n = count($labels);
            $out = [];
            foreach ($labels as $i => $l) {
                $out[] = [$l, $n - $i];
            }
            return self::normalize(['type' => 'tiers', 'tiers' => $out]);
        }
        $lo = (float) str_replace(',', '.', $min);
        $hi = (float) str_replace(',', '.', $max);
        $st = (float) str_replace(',', '.', $step ?: '1');
        if ($st <= 0 || $hi <= $lo || ($hi - $lo) / $st > 1000) {
            return null;
        }
        return self::normalize(['type' => 'number', 'min' => $lo, 'max' => $hi, 'step' => $st]);
    }

    /** The values someone can pick, as [value, label] pairs, best last for numbers and best first for tiers. */
    public static function options(array $s): array
    {
        if ($s['type'] === 'tiers') {
            return array_map(static fn ($t) => [$t[1], $t[0]], $s['tiers']);
        }
        $out = [];
        $n = (int) round(($s['max'] - $s['min']) / $s['step']);
        for ($i = 0; $i <= $n; $i++) {
            $v = round($s['min'] + $i * $s['step'], 2);
            $out[] = [$v, self::label($s, $v)];
        }
        return $out;
    }

    /** Many values (1–100): a slider instead of buttons. */
    public static function usesSlider(array $s): bool
    {
        return $s['type'] === 'number' && count(self::options($s)) > 21;
    }

    public static function isValid(array $s, float $v): bool
    {
        foreach (self::options($s) as [$value]) {
            if (abs((float) $value - $v) < 0.001) {
                return true;
            }
        }
        return false;
    }

    public static function min(array $s): float
    {
        return $s['type'] === 'tiers' ? (float) min(array_column($s['tiers'], 1)) : (float) $s['min'];
    }

    public static function max(array $s): float
    {
        return $s['type'] === 'tiers' ? (float) max(array_column($s['tiers'], 1)) : (float) $s['max'];
    }

    /** One given value as shown on a button. */
    public static function label(array $s, float $v): string
    {
        if ($s['type'] === 'tiers') {
            foreach ($s['tiers'] as [$label, $value]) {
                if (abs((float) $value - $v) < 0.001) {
                    return (string) $label;
                }
            }
            return self::number($v);
        }
        if ($s['style'] === 'dice' && $v >= 1 && $v <= 6 && $v == (int) $v) {
            return ['⚀', '⚁', '⚂', '⚃', '⚄', '⚅'][(int) $v - 1];
        }
        return self::number($v);
    }

    /** An average or total for the scoreboard. Tiers show the nearest tier with the number beside it. */
    public static function score(array $s, ?float $v, int $decimals = 1): string
    {
        if ($v === null) {
            return '–';
        }
        if ($s['type'] === 'tiers') {
            $best = null;
            foreach ($s['tiers'] as [$label, $value]) {
                if ($best === null || abs($value - $v) < abs($best[1] - $v)) {
                    $best = [$label, $value];
                }
            }
            return $best[0] . ' (' . self::number($v, $decimals) . ')';
        }
        return self::number($v, $decimals);
    }

    public static function number(float $v, int $decimals = 1): string
    {
        $d = abs($v - round($v)) < 0.0001 ? 0 : $decimals;
        $sep = I18n::lang() === 'nb' ? ',' : '.';
        return number_format($v, $d, $sep, I18n::lang() === 'nb' ? "\u{00A0}" : ',');
    }

    /** A short description for lists: "1–10", "S–F", "⚀–⚅". */
    public static function describe(array $s): string
    {
        if ($s['type'] === 'tiers') {
            $labels = array_column($s['tiers'], 0);
            return $labels[0] . '–' . end($labels);
        }
        if ($s['style'] === 'dice') {
            return t('scale.dice');
        }
        if ($s['style'] === 'stars') {
            return self::number((float) $s['min']) . '–' . self::number((float) $s['max']) . ' ★';
        }
        $txt = self::number((float) $s['min']) . '–' . self::number((float) $s['max']);
        return $s['step'] != 1 ? $txt . ' (' . t('scale.step', ['step' => self::number((float) $s['step'], 2)]) . ')' : $txt;
    }

    /** 0..1 position of a value on the scale (for bars). */
    public static function fraction(array $s, float $v): float
    {
        $lo = self::min($s);
        $hi = self::max($s);
        return $hi > $lo ? max(0.0, min(1.0, ($v - $lo) / ($hi - $lo))) : 0.0;
    }
}
