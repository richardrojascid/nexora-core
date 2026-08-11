<?php
declare(strict_types=1);

/**
 * Catálogo de carga inicial Carta QR (TEST).
 * Relación por menu_item.id — no por comparación de strings en runtime.
 */
final class CartaQrCatalog
{
    /**
     * Lista oficial de carga inicial de fotografías.
     * commercial = nombre visible en ADMIN/Carta QR
     * id         = menu_items.id (POS)
     *
     * @return list<array{id: int, commercial: string}>
     */
    public static function bulkPhotoTargets(): array
    {
        return [
            ['id' => 31, 'commercial' => 'Iced Matcha latte pink'],
            ['id' => 11, 'commercial' => 'Matcha latte pink'],
            ['id' => 32, 'commercial' => 'Iced Matcha latte variedades'],
            ['id' => 22, 'commercial' => 'Cappuccino Manjar Nuez'],
            ['id' => 78, 'commercial' => 'Fondeu Fuente'],
            ['id' => 26, 'commercial' => 'Café Irlandés'],
            ['id' => 52, 'commercial' => 'Lomito Chacarero'],
            ['id' => 20, 'commercial' => 'Cappuccino Dubai Nevado'],
            ['id' => 24, 'commercial' => 'Iced cappuccino Pink'],
            ['id' => 12, 'commercial' => 'Chai latte'],
            ['id' => 18, 'commercial' => 'Chocolate Dubai Nevado'],
            ['id' => 80, 'commercial' => 'Torre de Waffle'],
            ['id' => 79, 'commercial' => 'Waffle Clásico'],
            ['id' => 29, 'commercial' => 'Iced cappuccino variedades'],
            ['id' => 7,  'commercial' => 'Chocolate Nevado'],
            ['id' => 8,  'commercial' => 'Chocolate Dubai'],
            ['id' => 34, 'commercial' => 'Affogato Tiramisú'],
            ['id' => 47, 'commercial' => 'Ibérico'],
            ['id' => 53, 'commercial' => 'Brisket'],
        ];
    }

    /**
     * Aplica nombres públicos oficiales sin tocar el name POS.
     * También asegura categoría pública de Waffles → WAFFLES.
     */
    public static function applyPublicLabels(PDO $db): void
    {
        $stmt = $db->prepare('UPDATE menu_items SET public_name = ? WHERE id = ?');
        foreach (self::bulkPhotoTargets() as $row) {
            $stmt->execute([$row['commercial'], $row['id']]);
        }

        // Categoría Carta para Torre de Waffle / waffles
        $db->exec("UPDATE categories SET public_name = 'WAFFLES' WHERE lower(name) = 'waffles'");
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function resolveBulkTargets(PDO $db): array
    {
        require_once __DIR__ . '/ProductImage.php';

        $out = [];
        $st = $db->prepare('
            SELECT m.id, m.name, m.public_name, m.image_key, m.active, m.published,
                   m.category_id, c.name AS category_name, c.public_name AS category_public_name
            FROM menu_items m
            LEFT JOIN categories c ON c.id = m.category_id
            WHERE m.id = ?
            LIMIT 1
        ');

        foreach (self::bulkPhotoTargets() as $target) {
            $st->execute([$target['id']]);
            $item = $st->fetch(PDO::FETCH_ASSOC);
            if (!$item) {
                $out[] = [
                    'id' => $target['id'],
                    'commercial' => $target['commercial'],
                    'found' => false,
                    'pos_name' => null,
                    'category_pos' => null,
                    'category_carta' => null,
                    'image_key' => null,
                    'image_url' => null,
                    'image_fallback' => true,
                ];
                continue;
            }
            $key = $item['image_key'] !== null && trim((string) $item['image_key']) !== ''
                ? trim((string) $item['image_key'])
                : null;
            $resolved = ProductImage::resolve((string) $item['name'], $key);
            $catPos = (string) ($item['category_name'] ?? '');
            $catCarta = trim((string) ($item['category_public_name'] ?? ''));
            if ($catCarta === '') {
                $catCarta = $catPos;
            }
            $out[] = [
                'id' => (int) $item['id'],
                'commercial' => $target['commercial'],
                'found' => true,
                'pos_name' => (string) $item['name'],
                'public_name' => (string) ($item['public_name'] ?: $target['commercial']),
                'category_pos' => $catPos,
                'category_carta' => $catCarta,
                'image_key' => $key,
                'image_url' => $resolved['url'],
                'image_fallback' => $resolved['is_fallback'],
                'active' => (int) $item['active'],
                'published' => (int) $item['published'],
            ];
        }
        return $out;
    }
}
