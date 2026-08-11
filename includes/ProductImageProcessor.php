<?php
declare(strict_types=1);

/**
 * Procesa uploads de producto → WebP optimizado (TEST).
 * Requiere extensión GD con soporte WebP.
 */
final class ProductImageProcessor
{
    public const MAX_BYTES = 8_388_608; // 8 MB
    public const MAX_EDGE = 1200;
    public const WEBP_QUALITY = 85;
    public const ALLOWED_MIME = ['image/jpeg', 'image/png', 'image/webp'];

    /**
     * @return array{mime: string, width: int, height: int}
     */
    public static function inspectBinary(string $binary): array
    {
        if ($binary === '' || strlen($binary) < 32) {
            throw new InvalidArgumentException('Archivo de imagen vacío o inválido.');
        }
        if (strlen($binary) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Imagen demasiado grande (máx. 8 MB).');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($binary) ?: '';
        if (!in_array($mime, self::ALLOWED_MIME, true)) {
            throw new InvalidArgumentException('Tipo no permitido. Use JPG, PNG o WEBP.');
        }

        $info = @getimagesizefromstring($binary);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            throw new InvalidArgumentException('No se pudo leer la imagen.');
        }

        return [
            'mime' => $mime,
            'width' => (int) $info[0],
            'height' => (int) $info[1],
        ];
    }

    public static function assertGdReady(): void
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('imagecreatefromstring')) {
            throw new RuntimeException('Procesamiento de imágenes no disponible (GD/WebP).');
        }
    }

    /**
     * Convierte binario de imagen a WebP optimizado (max 1200, sin ampliar, con alpha).
     */
    public static function toOptimizedWebp(string $binary): string
    {
        self::assertGdReady();
        $meta = self::inspectBinary($binary);

        $src = @imagecreatefromstring($binary);
        if ($src === false) {
            throw new InvalidArgumentException('Imagen corrupta o no soportada.');
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < 1 || $h < 1) {
            imagedestroy($src);
            throw new InvalidArgumentException('Dimensiones inválidas.');
        }

        $scale = 1.0;
        $maxEdge = max($w, $h);
        if ($maxEdge > self::MAX_EDGE) {
            $scale = self::MAX_EDGE / $maxEdge;
        }
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($tw, $th);
        if ($dst === false) {
            imagedestroy($src);
            throw new RuntimeException('No se pudo crear lienzo de imagen.');
        }

        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $tw, $th, $transparent);
        imagealphablending($dst, true);

        if (!imagecopyresampled($dst, $src, 0, 0, 0, 0, $tw, $th, $w, $h)) {
            imagedestroy($src);
            imagedestroy($dst);
            throw new RuntimeException('No se pudo redimensionar la imagen.');
        }
        imagedestroy($src);

        imagealphablending($dst, false);
        imagesavealpha($dst, true);

        ob_start();
        $ok = imagewebp($dst, null, self::WEBP_QUALITY);
        $webp = ob_get_clean() ?: '';
        imagedestroy($dst);

        if (!$ok || strlen($webp) < 64) {
            throw new RuntimeException('Falló la conversión a WebP.');
        }

        // Verificar MIME real del resultado
        $outMime = (new finfo(FILEINFO_MIME_TYPE))->buffer($webp) ?: '';
        if ($outMime !== 'image/webp') {
            throw new RuntimeException('El WebP generado no es válido.');
        }

        // meta solo para depuración futura
        unset($meta);

        return $webp;
    }

    /** Clave interna estable por producto (sin extensión). */
    public static function generateImageKey(int $productId): string
    {
        return 'p' . $productId . '_' . bin2hex(random_bytes(8));
    }

    public static function productsStorageDir(): string
    {
        if (defined('UPLOADS_PATH') && trim((string) UPLOADS_PATH) !== '') {
            $dir = rtrim((string) UPLOADS_PATH, '/') . '/products';
        } elseif (defined('BASE_PATH')) {
            $dir = rtrim((string) BASE_PATH, '/') . '/uploads/products';
        } else {
            throw new RuntimeException('UPLOADS_PATH no definido.');
        }
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('No se pudo crear carpeta de fotografías.');
        }
        $real = realpath($dir);
        if ($real === false) {
            throw new RuntimeException('Carpeta de fotografías inválida.');
        }
        return $real;
    }

    /**
     * Guarda WebP nuevo; no toca el archivo antiguo (el caller lo borra después del commit DB).
     *
     * @return array{image_key: string, path: string, bytes: int}
     */
    public static function storeNewWebp(int $productId, string $webpBinary): array
    {
        $key = self::generateImageKey($productId);
        if (!preg_match('/^p[0-9]+_[a-f0-9]{16}$/', $key)) {
            throw new RuntimeException('image_key inválido.');
        }
        $dir = self::productsStorageDir();
        $path = $dir . DIRECTORY_SEPARATOR . $key . '.webp';
        if (str_contains($path, '..')) {
            throw new RuntimeException('Ruta inválida.');
        }
        if (file_put_contents($path, $webpBinary, LOCK_EX) === false) {
            throw new RuntimeException('No se pudo guardar la fotografía.');
        }
        @chmod($path, 0664);
        return [
            'image_key' => $key,
            'path' => $path,
            'bytes' => strlen($webpBinary),
        ];
    }

    /** Borra archivo asociado a un image_key (solo allowlist). */
    public static function deleteKeyFiles(?string $imageKey): void
    {
        if ($imageKey === null) {
            return;
        }
        $key = trim($imageKey);
        if ($key === '' || !preg_match('/^p[0-9]+_[a-f0-9]{16}$/', $key)) {
            // también permitir keys legacy slug-like al limpiar
            if ($key === '' || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $key)) {
                return;
            }
        }
        $dir = self::productsStorageDir();
        foreach (['webp', 'jpg', 'jpeg', 'png'] as $ext) {
            $full = $dir . DIRECTORY_SEPARATOR . $key . '.' . $ext;
            $real = realpath($full);
            if ($real !== false && str_starts_with($real, $dir . DIRECTORY_SEPARATOR) && is_file($real)) {
                @unlink($real);
            }
        }
    }
}
