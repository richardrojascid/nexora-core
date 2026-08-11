<?php
declare(strict_types=1);

/**
 * Resolución de fotografía de producto para Carta QR / menú público.
 *
 * Convención: <slug-producto>.{webp|jpg|jpeg|png}
 * Carpeta: UPLOADS_PATH/products/ o BASE_PATH/uploads/products/
 *
 * URL pública (nunca /uploads/ directo):
 *   /product-image.php?f=<slug>.<ext>&v=<filemtime>
 *
 * Fallback: logo SVG oficial (BRAND_LOGO_CENTRAL) vía root_asset_url().
 *
 * NOTA SaaS futura: migrar a identificador persistente de imagen/producto
 * (no depender solo del slug derivado del nombre). Colisiones de slug
 * (p.ej. CROISSANT / Croissant → croissant) se detectan y reportan.
 */
final class ProductImage
{
    /** Extensiones permitidas, en orden de preferencia. */
    public const EXTENSIONS = ['webp', 'jpg', 'jpeg', 'png'];

    public static function slug(string $name): string
    {
        $slug = strtr($name, [
            'Á' => 'A', 'À' => 'A', 'Ä' => 'A', 'Â' => 'A',
            'É' => 'E', 'È' => 'E', 'Ë' => 'E', 'Ê' => 'E',
            'Í' => 'I', 'Ì' => 'I', 'Ï' => 'I', 'Î' => 'I',
            'Ó' => 'O', 'Ò' => 'O', 'Ö' => 'O', 'Ô' => 'O',
            'Ú' => 'U', 'Ù' => 'U', 'Ü' => 'U', 'Û' => 'U',
            'Ñ' => 'N', 'Ç' => 'C',
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c',
            '°' => '', 'º' => '', 'ª' => '',
        ]);
        $slug = strtolower($slug);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        return trim($slug, '-');
    }

    /**
     * @return list<string>
     */
    public static function searchDirs(): array
    {
        $dirs = [];
        if (defined('UPLOADS_PATH')) {
            $uploads = trim((string) UPLOADS_PATH);
            if ($uploads !== '') {
                $dirs[] = rtrim($uploads, '/') . '/products';
            }
        }
        if (defined('BASE_PATH')) {
            $dirs[] = rtrim((string) BASE_PATH, '/') . '/uploads/products';
        }
        // Deduplicar rutas reales
        $unique = [];
        $seen = [];
        foreach ($dirs as $dir) {
            $real = is_dir($dir) ? (realpath($dir) ?: $dir) : $dir;
            if (isset($seen[$real])) {
                continue;
            }
            $seen[$real] = true;
            $unique[] = $dir;
        }
        return $unique;
    }

    public static function productsDir(): ?string
    {
        foreach (self::searchDirs() as $dir) {
            if (is_dir($dir)) {
                return $dir;
            }
        }
        return null;
    }

    /**
     * Normaliza y valida el parámetro f= del endpoint.
     * Solo basename + extensión allowlist. Rechaza path traversal.
     *
     * @return array{slug: string, ext: string, filename: string}|null
     */
    public static function parseSafeFilename(string $raw): ?array
    {
        $raw = trim($raw);
        if ($raw === '' || str_contains($raw, "\0")) {
            return null;
        }
        // Rechazar cualquier intento de path
        if (str_contains($raw, '..') || str_contains($raw, '/') || str_contains($raw, '\\')) {
            return null;
        }
        $base = basename($raw);
        if ($base !== $raw || $base === '' || $base === '.' || $base === '..') {
            return null;
        }
        // image_key moderno: p12_a1b2…  | legacy slug: iced-matcha-latte
        if (!preg_match('/^([a-z0-9]+(?:[_-][a-z0-9]+)*)\.([a-z0-9]+)$/', $base, $m)) {
            return null;
        }
        $slug = $m[1];
        $ext = strtolower($m[2]);
        if (!in_array($ext, self::EXTENSIONS, true)) {
            return null;
        }
        // Rechazar dobles extensiones tipo file.php.webp ya cubierto por patrón estricto
        return [
            'slug' => $slug,
            'ext' => $ext,
            'filename' => $slug . '.' . $ext,
        ];
    }

    /**
     * Claves de archivo alternativas (marketing) para un slug de producto.
     * El slug del API sigue siendo el derivado del nombre; esto solo amplía la búsqueda en disco.
     *
     * @return list<string>
     */
    public static function imageKeyCandidates(string $slug): array
    {
        /** @var array<string, list<string>> $aliases */
        static $aliases = [
            'matcha-pink' => ['matcha-latte-pink'],
            'iced-matcha-latte' => ['iced-matcha-latte-pink'],
            'iced-matcha-variedades' => ['iced-matcha-latte-variedades'],
            'fondue-fuente' => ['fondeu-fuente'],
            'cappuccino-pink' => ['iced-cappuccino-pink'],
            'te-chai-latte' => ['chai-latte'],
            'waffle-fuente' => ['torre-de-waffle'],
            'iced-variedades' => ['iced-cappuccino-variedades'],
            'brisket-ahumado' => ['brisket'],
        ];

        $keys = [$slug];
        foreach ($aliases[$slug] ?? [] as $alias) {
            $keys[] = $alias;
        }
        return array_values(array_unique(array_filter(
            $keys,
            static fn (string $k): bool => $k !== '' && (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $k)
        )));
    }

    /**
     * Resuelve archivo en disco para un image_key o slug legacy.
     * Ignora archivos vacíos / placeholders minúsculos (< 512 bytes).
     */
    public static function findFileForSlug(string $slug): ?string
    {
        if ($slug === '') {
            return null;
        }
        $okModern = (bool) preg_match('/^p[0-9]+_[a-f0-9]{16}$/', $slug);
        $okLegacy = (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug);
        if (!$okModern && !$okLegacy) {
            return null;
        }
        foreach (self::searchDirs() as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $realDir = realpath($dir);
            if ($realDir === false) {
                continue;
            }
            foreach (self::EXTENSIONS as $ext) {
                $full = $realDir . DIRECTORY_SEPARATOR . $slug . '.' . $ext;
                if (!is_file($full)) {
                    continue;
                }
                $size = filesize($full);
                if ($size === false || $size < 512) {
                    continue;
                }
                $realFile = realpath($full);
                if ($realFile === false || !str_starts_with($realFile, $realDir . DIRECTORY_SEPARATOR)) {
                    continue;
                }
                return $realFile;
            }
        }
        return null;
    }

    public static function fallbackLogoUrl(): string
    {
        if (function_exists('root_asset_url') && defined('BRAND_LOGO_CENTRAL')) {
            return root_asset_url(BRAND_LOGO_CENTRAL);
        }
        if (defined('BRAND_LOGO_CENTRAL')) {
            return '/' . ltrim((string) BRAND_LOGO_CENTRAL, '/');
        }
        return '/assets/images/fuente-cabrina-logo.svg';
    }

    /**
     * Prioridad: 1) image_key  2) slug legacy  3) logo SVG
     *
     * @return array{url: string, slug: string, is_fallback: bool, path: ?string, filename: ?string, image_key: ?string}
     */
    public static function resolve(string $productName, ?string $imageKey = null): array
    {
        $slug = self::slug($productName);
        $keys = [];

        $trimmedKey = $imageKey !== null ? trim($imageKey) : null;
        if ($trimmedKey !== null && $trimmedKey !== '') {
            // 1) image_key explícito (no pasar por slug())
            $keys[] = $trimmedKey;
        } elseif ($slug !== '') {
            // 2) compatibilidad temporal por slug / aliases
            $keys = self::imageKeyCandidates($slug);
        }

        foreach ($keys as $key) {
            $file = self::findFileForSlug($key);
            if ($file === null) {
                continue;
            }
            $filename = basename($file);
            $version = (string) (filemtime($file) ?: time());
            return [
                'url' => '/product-image.php?f=' . rawurlencode($filename) . '&v=' . rawurlencode($version),
                'slug' => $slug,
                'is_fallback' => false,
                'path' => $file,
                'filename' => $filename,
                'image_key' => $trimmedKey !== null && $trimmedKey !== '' ? $trimmedKey : null,
            ];
        }

        // 3) fallback SVG
        return [
            'url' => self::fallbackLogoUrl(),
            'slug' => $slug,
            'is_fallback' => true,
            'path' => null,
            'filename' => null,
            'image_key' => $trimmedKey !== null && $trimmedKey !== '' ? $trimmedKey : null,
        ];
    }

    /**
     * Detecta slugs duplicados entre productos activos.
     * No bloquea la carta; solo reporta.
     *
     * @param list<array{id?: mixed, name?: mixed}> $activeItems
     * @return list<array{slug: string, products: list<array{id: int, name: string}>}>
     */
    public static function detectSlugCollisions(array $activeItems): array
    {
        /** @var array<string, list<array{id: int, name: string}>> $bySlug */
        $bySlug = [];
        foreach ($activeItems as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $slug = self::slug($name);
            if ($slug === '') {
                continue;
            }
            $bySlug[$slug][] = [
                'id' => (int) ($item['id'] ?? 0),
                'name' => $name,
            ];
        }

        $collisions = [];
        foreach ($bySlug as $slug => $products) {
            if (count($products) < 2) {
                continue;
            }
            $collisions[] = [
                'slug' => $slug,
                'products' => $products,
            ];
        }
        usort($collisions, static fn ($a, $b) => strcmp($a['slug'], $b['slug']));
        return $collisions;
    }

    public static function contentTypeForExt(string $ext): string
    {
        return match (strtolower($ext)) {
            'webp' => 'image/webp',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => 'application/octet-stream',
        };
    }
}
