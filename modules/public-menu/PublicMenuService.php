<?php
declare(strict_types=1);

/**
 * Proyección pública de solo lectura del menú.
 * No escribe en SQLite ni expone campos internos (ingredients/extras/active flags).
 */
final class PublicMenuService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return array{app: string, categories: list<array<string, mixed>>}
     */
    public function getPublicMenu(string $cafeName): array
    {
        // VISIBLE CARTA = cat.active AND cat.published AND item.active AND item.published
        $categories = $this->db->query("
            SELECT id, name, public_name, sort_order
            FROM categories
            WHERE active = 1 AND COALESCE(published, 1) = 1
            ORDER BY sort_order, name
        ")->fetchAll(PDO::FETCH_ASSOC);

        $itemsStmt = $this->db->query("
            SELECT id, category_id, name, public_name, description, price, price_double, sort_order, badge, image_key
            FROM menu_items
            WHERE active = 1 AND COALESCE(published, 1) = 1
            ORDER BY sort_order, name
        ");
        $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

        $slugCollisions = ProductImage::detectSlugCollisions($items);

        $itemsByCategory = [];
        foreach ($items as $item) {
            $imageKey = $item['image_key'] !== null ? (string) $item['image_key'] : null;
            $posName = (string) $item['name'];
            $cartaName = trim((string) ($item['public_name'] ?? ''));
            if ($cartaName === '') {
                $cartaName = $posName;
            }
            $image = ProductImage::resolve($posName, $imageKey);
            $publicItem = [
                'id' => (int) $item['id'],
                'name' => $cartaName,
                'description' => $item['description'] !== null ? (string) $item['description'] : '',
                'price' => (float) $item['price'],
                'price_double' => $item['price_double'] !== null ? (float) $item['price_double'] : null,
                'sort_order' => (int) $item['sort_order'],
                'badges' => self::normalizeBadges($item['badge'] ?? null),
                'slug' => $image['slug'],
                'image_url' => $image['url'],
                'image_fallback' => $image['is_fallback'],
            ];
            $catId = (int) $item['category_id'];
            $itemsByCategory[$catId][] = $publicItem;
        }

        $publicCategories = [];
        foreach ($categories as $cat) {
            $catId = (int) $cat['id'];
            $catName = trim((string) ($cat['public_name'] ?? ''));
            if ($catName === '') {
                $catName = (string) $cat['name'];
            }
            $publicCategories[] = [
                'id' => $catId,
                'name' => $catName,
                'sort_order' => (int) $cat['sort_order'],
                'items' => $itemsByCategory[$catId] ?? [],
            ];
        }

        return [
            'app' => $cafeName,
            'categories' => $publicCategories,
            // Informativo: no bloquea la carta. Fase SaaS → id persistente de imagen.
            'slug_collisions' => $slugCollisions,
        ];
    }

    /**
     * @return list<array{label: string, slug: string}>
     */
    private static function normalizeBadges(mixed $raw): array
    {
        if ($raw === null) {
            return [];
        }

        $labels = [];
        if (is_array($raw)) {
            $labels = $raw;
        } else {
            $text = trim((string) $raw);
            if ($text === '') {
                return [];
            }
            if ($text[0] === '[') {
                $decoded = json_decode($text, true);
                $labels = is_array($decoded) ? $decoded : [$text];
            } elseif (str_contains($text, '|')) {
                $labels = explode('|', $text);
            } else {
                $labels = [$text];
            }
        }

        $result = [];
        $seen = [];
        foreach ($labels as $label) {
            if (!is_string($label) && !is_numeric($label)) {
                continue;
            }
            $normalized = trim((string) $label);
            if ($normalized === '') {
                continue;
            }
            $slug = self::badgeSlug($normalized);
            if ($slug === '' || isset($seen[$slug])) {
                continue;
            }
            $seen[$slug] = true;
            $result[] = [
                'label' => $normalized,
                'slug' => $slug,
            ];
        }
        return $result;
    }

    private static function badgeSlug(string $label): string
    {
        $slug = strtr($label, [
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
        ]);
        $slug = strtolower($slug);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
        return trim($slug, '-');
    }
}
