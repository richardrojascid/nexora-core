<?php
declare(strict_types=1);

/**
 * Tema UI (modo + paleta). Persistencia lazy: solo escribe al llamar saveTheme().
 */
class ThemeRepository
{
    public const MODE_LIGHT = 'light';
    public const MODE_DARK = 'dark';

    /** @var list<string> */
    public const COLOR_KEYS = ['bg', 'header', 'categories', 'buttons', 'text', 'accent', 'badges'];

    public static function ensureSchema(PDO $db): void
    {
        Settings::ensureTable($db);
        $db->exec("
            CREATE TABLE IF NOT EXISTS ui_theme (
                id INTEGER PRIMARY KEY CHECK (id = 1),
                mode TEXT NOT NULL DEFAULT 'light',
                colors_json TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )
        ");
    }

    /** @return array{mode:string,colors:array<string,string>,palettes:array<string,array<string,string>>} */
    public static function getTheme(PDO $pdo): array
    {
        self::ensureSchema($pdo);
        $palettes = self::defaultPalettes();
        $mode = self::MODE_LIGHT;
        $colors = $palettes[self::MODE_LIGHT];

        $row = $pdo->query('SELECT mode, colors_json FROM ui_theme WHERE id = 1')->fetch();
        if (!$row) {
            $settings = new Settings($pdo);
            $raw = $settings->get('ui_theme');
            if ($raw !== null && $raw !== '') {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $row = [
                        'mode' => $decoded['mode'] ?? self::MODE_LIGHT,
                        'colors_json' => json_encode($decoded['colors'] ?? [], JSON_UNESCAPED_UNICODE),
                    ];
                }
            }
        }

        if ($row) {
            $mode = self::normalizeMode((string) ($row['mode'] ?? self::MODE_LIGHT));
            $parsed = json_decode((string) ($row['colors_json'] ?? ''), true);
            if (is_array($parsed)) {
                $colors = self::mergeColors($palettes[$mode], $parsed);
            } else {
                $colors = $palettes[$mode];
            }
        }

        return [
            'mode' => $mode,
            'colors' => $colors,
            'palettes' => $palettes,
        ];
    }

    /** @param array{mode?:string,colors?:array<string,mixed>} $theme */
    public static function saveTheme(PDO $pdo, array $theme): array
    {
        self::ensureSchema($pdo);
        $palettes = self::defaultPalettes();
        $mode = self::normalizeMode((string) ($theme['mode'] ?? self::MODE_LIGHT));
        $base = $palettes[$mode];
        $colors = self::mergeColors($base, is_array($theme['colors'] ?? null) ? $theme['colors'] : []);

        $payload = json_encode($colors, JSON_UNESCAPED_UNICODE);
        $now = date('c');
        $st = $pdo->prepare(
            'INSERT INTO ui_theme (id, mode, colors_json, updated_at) VALUES (1, ?, ?, ?)
             ON CONFLICT(id) DO UPDATE SET mode = excluded.mode, colors_json = excluded.colors_json, updated_at = excluded.updated_at'
        );
        $st->execute([$mode, $payload, $now]);

        $settings = new Settings($pdo);
        $settings->set('ui_theme', json_encode(['mode' => $mode, 'colors' => $colors], JSON_UNESCAPED_UNICODE));

        return [
            'mode' => $mode,
            'colors' => $colors,
            'palettes' => $palettes,
        ];
    }

    /** Restaura paleta por defecto del modo indicado (o light). */
    public static function restoreDefaults(PDO $pdo, ?string $mode = null): array
    {
        $mode = self::normalizeMode($mode ?? self::MODE_LIGHT);
        $palettes = self::defaultPalettes();
        return self::saveTheme($pdo, [
            'mode' => $mode,
            'colors' => $palettes[$mode],
        ]);
    }

    /** @return array{light:array<string,string>,dark:array<string,string>} */
    public static function defaultPalettes(): array
    {
        return [
            self::MODE_LIGHT => [
                'bg' => '#F5F0E8',
                'header' => '#1A1A1A',
                'categories' => '#E8E0D5',
                'buttons' => '#2C2C2C',
                'text' => '#1A1A1A',
                'accent' => '#8B7355',
                'badges' => '#A09080',
            ],
            self::MODE_DARK => [
                'bg' => '#141414',
                'header' => '#0A0A0A',
                'categories' => '#2A2A2A',
                'buttons' => '#E8E0D5',
                'text' => '#F5F0E8',
                'accent' => '#C4A882',
                'badges' => '#6B6560',
            ],
        ];
    }

    private static function normalizeMode(string $mode): string
    {
        return strtolower($mode) === self::MODE_DARK ? self::MODE_DARK : self::MODE_LIGHT;
    }

    /**
     * @param array<string,string> $base
     * @param array<string,mixed> $override
     * @return array<string,string>
     */
    private static function mergeColors(array $base, array $override): array
    {
        $out = $base;
        foreach (self::COLOR_KEYS as $key) {
            if (!isset($override[$key])) {
                continue;
            }
            $hex = self::normalizeHex((string) $override[$key]);
            if ($hex !== null) {
                $out[$key] = $hex;
            }
        }
        return $out;
    }

    private static function normalizeHex(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if ($value[0] !== '#') {
            $value = '#' . $value;
        }
        if (preg_match('/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/', $value) !== 1) {
            return null;
        }
        if (strlen($value) === 4) {
            $r = $value[1];
            $g = $value[2];
            $b = $value[3];
            $value = '#' . $r . $r . $g . $g . $b . $b;
        }
        return strtoupper($value);
    }

    /**
     * Contrato único de variables CSS aplicadas al POS/admin.
     *
     * @param array{mode?:string,colors?:array<string,string>} $theme
     * @return array<string,string>
     */
    public static function cssVariables(array $theme): array
    {
        $mode = self::normalizeMode((string) ($theme['mode'] ?? self::MODE_LIGHT));
        $colors = self::mergeColors(
            self::defaultPalettes()[$mode],
            is_array($theme['colors'] ?? null) ? $theme['colors'] : []
        );

        $bg = $colors['bg'];
        $header = $colors['header'];
        $category = $colors['categories'];
        $button = $colors['buttons'];
        $text = $colors['text'];
        $accent = $colors['accent'];
        $badge = $colors['badges'];
        $surface = $mode === self::MODE_DARK ? '#1E1E1E' : '#FFFFFF';
        $surface2 = $mode === self::MODE_DARK ? '#2A2A2A' : '#F5F5F5';
        $muted = $mode === self::MODE_DARK ? '#A8A29A' : '#6B6560';
        $border = $mode === self::MODE_DARK ? 'rgba(255,255,255,0.14)' : 'rgba(0,0,0,0.14)';
        $buttonText = self::contrastText($button);
        // Hover/active primario: usa header (ya mapeado a --color-primary-dark) + texto por luminancia
        $buttonHoverBg = $header;
        $buttonHoverText = self::contrastText($buttonHoverBg);
        $secondaryBg = $surface2;
        $secondaryText = $text;
        $secondaryHoverBg = $mode === self::MODE_DARK ? '#3A3A3A' : '#E8E4DC';
        $secondaryHoverText = self::contrastText($secondaryHoverBg);
        $dangerBg = '#C62828';
        $dangerText = self::contrastText($dangerBg);
        $dangerHoverBg = '#9A1F1F';
        $dangerHoverText = self::contrastText($dangerHoverBg);

        return [
            // Contrato theme-*
            '--theme-bg' => $bg,
            '--theme-surface' => $surface,
            '--theme-header' => $header,
            '--theme-category' => $category,
            '--theme-button' => $button,
            '--theme-button-text' => $buttonText,
            '--theme-button-hover' => $buttonHoverBg,
            '--theme-button-hover-text' => $buttonHoverText,
            '--theme-button-active' => $buttonHoverBg,
            '--theme-button-active-text' => $buttonHoverText,
            '--theme-button-secondary' => $secondaryBg,
            '--theme-button-secondary-text' => $secondaryText,
            '--theme-button-secondary-hover' => $secondaryHoverBg,
            '--theme-button-secondary-hover-text' => $secondaryHoverText,
            '--theme-button-danger' => $dangerBg,
            '--theme-button-danger-text' => $dangerText,
            '--theme-button-danger-hover' => $dangerHoverBg,
            '--theme-button-danger-hover-text' => $dangerHoverText,
            '--theme-text' => $text,
            '--theme-text-muted' => $muted,
            '--theme-accent' => $accent,
            '--theme-badge' => $badge,
            '--theme-border' => $border,
            // Bridge legacy app.css (--color-*)
            '--color-bg' => $bg,
            '--color-surface' => $surface,
            '--color-surface-2' => $surface2,
            '--color-primary' => $button,
            '--color-primary-dark' => $header,
            '--color-accent' => $accent,
            '--color-text' => $text,
            '--color-text-muted' => $muted,
            '--color-border' => $border,
            '--color-logo-navy' => $header,
            '--color-danger' => $dangerBg,
        ];
    }

    /** @param array{mode?:string,colors?:array<string,string>} $theme */
    public static function renderStyleTag(array $theme): string
    {
        $mode = self::normalizeMode((string) ($theme['mode'] ?? self::MODE_LIGHT));
        $vars = self::cssVariables($theme);
        $lines = [];
        foreach ($vars as $name => $value) {
            $lines[] = '    ' . $name . ': ' . $value . ';';
        }
        $body = implode("\n", $lines);
        return "<style id=\"nexora-theme-vars\">\n"
            . ":root, html[data-theme=\"{$mode}\"], body[data-theme=\"{$mode}\"] {\n{$body}\n}\n"
            . "html[data-theme=\"{$mode}\"] body,\nbody[data-theme=\"{$mode}\"] {\n"
            . "    background: var(--theme-bg);\n"
            . "    color: var(--theme-text);\n"
            . "}\n"
            . "</style>\n";
    }

    /** Texto claro/oscuro según luminancia del fondo (WCAG relativa simplificada). */
    public static function contrastText(string $hex): string
    {
        $hex = ltrim(strtoupper($hex), '#');
        if (strlen($hex) !== 6) {
            return '#FFFFFF';
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
        $luma = (0.2126 * $r + 0.7152 * $g + 0.0722 * $b) / 255;
        return $luma > 0.62 ? '#1A1A1A' : '#FFFFFF';
    }
}
