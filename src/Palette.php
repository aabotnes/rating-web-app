<?php
declare(strict_types=1);

namespace App;

/**
 * The 32 colours for members and classifications.
 * The first 16 are bright mid tones; the second 16 are deeper or softer shades chosen to stay
 * distinct from them. White or black pattern overlays stay visible on all of them.
 * The CSS classes .c-<key> in app.css must match these keys.
 */
final class Palette
{
    public const COLORS = [
        'rose'      => '#e0457b',
        'coral'     => '#f0643c',
        'tangerine' => '#f59a23',
        'sunflower' => '#e8c21c',
        'lime'      => '#8cc63e',
        'green'     => '#2fa65a',
        'teal'      => '#14a3a0',
        'sky'       => '#2b9de0',
        'blue'      => '#3f6fe0',
        'indigo'    => '#6457d9',
        'violet'    => '#9550d6',
        'orchid'    => '#c94fc4',
        'brown'     => '#9a6845',
        'slate'     => '#5f7487',
        'olive'     => '#8a8f2e',
        'cherry'    => '#b8323f',
        'magenta'   => '#d6248f',
        'peach'     => '#f39a7b',
        'rust'      => '#b8471b',
        'ochre'     => '#a67c1a',
        'mint'      => '#3ccf91',
        'forest'    => '#1f6e3c',
        'aqua'      => '#29c3d1',
        'pine'      => '#2d6b5d',
        'navy'      => '#22398a',
        'lavender'  => '#a48af0',
        'plum'      => '#6f2b78',
        'mauve'     => '#b5799f',
        'sand'      => '#c8a26f',
        'charcoal'  => '#4a525c',
        'wine'      => '#6d1f30',
        'raspberry' => '#a3194f',
    ];

    public static function isValid(string $key): bool
    {
        return isset(self::COLORS[$key]) || self::isCustom($key);
    }

    /** A colour of the member's own choosing: "x" + six lower-case hex digits, e.g. "x1fa2b3". */
    public static function isCustom(string $key): bool
    {
        return (bool) preg_match('/^x[0-9a-f]{6}$/', $key);
    }

    public static function hex(string $key): string
    {
        return self::COLORS[$key] ?? (self::isCustom($key) ? '#' . substr($key, 1) : self::COLORS['slate']);
    }

    /** The colour from a form: a palette key, or "custom" with the colour field's "#rrggbb". */
    public static function fromInput(string $color, string $custom): string
    {
        if ($color !== 'custom') {
            return $color;
        }
        return preg_match('/^#[0-9a-fA-F]{6}$/', $custom) ? 'x' . strtolower(substr($custom, 1)) : '';
    }

    public static function label(string $key): string
    {
        return isset(self::COLORS[$key]) ? t('color.' . $key) : t('color.custom_hex', ['hex' => self::hex($key)]);
    }

    /**
     * CSS for the custom colours in use. Colours reach the page as class names (c-rose …), and
     * inline styles are blocked by the security policy, so these get a small style block instead.
     */
    public static function customCss(): string
    {
        static $css = null;
        if ($css === null) {
            $css = '';
            $rows = App::db()->all(
                "SELECT color FROM participants WHERE color LIKE 'x%'
                 UNION SELECT preferred_color FROM users WHERE preferred_color LIKE 'x%'"
            );
            foreach ($rows as $r) {
                if (self::isCustom((string) $r['color'])) {
                    $css .= '.c-' . $r['color'] . '{--c:#' . substr((string) $r['color'], 1) . '}';
                }
            }
        }
        return $css;
    }
}
