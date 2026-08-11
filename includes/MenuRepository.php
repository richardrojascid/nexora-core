<?php
declare(strict_types=1);

class MenuRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * POS / venta: solo active=1 (published no aplica).
     * Admin (includeInactive=true): todos, con active + published.
     */
    public function getFullMenu(bool $includeInactive = false): array
    {
        $catWhere = $includeInactive ? '' : 'WHERE active = 1';
        $itemWhere = $includeInactive ? '' : 'WHERE active = 1';

        $categories = $this->db->query("
            SELECT id, name, public_name, sort_order, active, published
            FROM categories
            {$catWhere}
            ORDER BY sort_order, name
        ")->fetchAll();

        $itemsStmt = $this->db->query("
            SELECT id, category_id, name, public_name, description, price, price_double, sort_order, active, published, badge, image_key
            FROM menu_items
            {$itemWhere}
            ORDER BY sort_order, name
        ");
        $items = $itemsStmt->fetchAll();

        $ingsByItem = $this->groupByItemId(
            $this->db->query('SELECT menu_item_id, id, name, removable FROM ingredients')->fetchAll()
        );

        $extrasByItem = $this->groupByItemId(
            $this->db->query('SELECT menu_item_id, id, name, price FROM extras')->fetchAll()
        );

        $itemsByCategory = [];
        foreach ($items as $item) {
            $itemId = $item['id'];
            $item['ingredients'] = $ingsByItem[$itemId] ?? [];
            $item['extras'] = array_map(fn ($e) => $this->formatExtra($e), $extrasByItem[$itemId] ?? []);
            $item['price'] = (float) $item['price'];
            $item['price_double'] = $item['price_double'] !== null ? (float) $item['price_double'] : null;
            $item['active'] = (int) ($item['active'] ?? 0);
            $item['published'] = (int) ($item['published'] ?? 1);
            $item['image_key'] = $item['image_key'] !== null ? (string) $item['image_key'] : null;
            $pub = isset($item['public_name']) ? trim((string) $item['public_name']) : '';
            $item['public_name'] = $pub !== '' ? $pub : null;
            $this->hydrateBadges($item);
            $itemsByCategory[$item['category_id']][] = $item;
        }

        foreach ($categories as &$cat) {
            $cat['active'] = (int) ($cat['active'] ?? 0);
            $cat['published'] = (int) ($cat['published'] ?? 1);
            $cpub = isset($cat['public_name']) ? trim((string) $cat['public_name']) : '';
            $cat['public_name'] = $cpub !== '' ? $cpub : null;
            $cat['items'] = $itemsByCategory[$cat['id']] ?? [];
        }

        return $categories;
    }

    public function getItemById(int $id, bool $includeInactive = false): ?array
    {
        $sql = 'SELECT * FROM menu_items WHERE id = ?';
        if (!$includeInactive) {
            $sql .= ' AND active = 1';
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id]);
        $item = $stmt->fetch();
        if (!$item) {
            return null;
        }

        $item['price'] = (float) $item['price'];
        $item['price_double'] = $item['price_double'] !== null ? (float) $item['price_double'] : null;
        $this->hydrateBadges($item);

        $stmtIng = $this->db->prepare('SELECT id, name, removable FROM ingredients WHERE menu_item_id = ?');
        $stmtIng->execute([$id]);
        $item['ingredients'] = $stmtIng->fetchAll();

        $stmtExt = $this->db->prepare('SELECT id, name, price FROM extras WHERE menu_item_id = ?');
        $stmtExt->execute([$id]);
        $item['extras'] = array_map(fn ($e) => $this->formatExtra($e), $stmtExt->fetchAll());

        return $item;
    }

    private function groupByItemId(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row['menu_item_id']][] = $row;
        }
        return $grouped;
    }

    private function formatExtra(array $extra): array
    {
        $extra['price'] = (float) $extra['price'];
        return $extra;
    }

    /**
     * Expone badge (string|null) y badges (lista) para permitir 1+ distintivos
     * sin cambiar el contrato del front. Hoy se guarda un solo valor en `badge`;
     * si llega JSON/array o lista separada por "|", se normaliza a varios.
     */
    private function hydrateBadges(array &$item): void
    {
        $badges = self::parseBadges($item['badge'] ?? null);
        $item['badges'] = $badges;
        $item['badge'] = $badges[0]['label'] ?? null;
    }

    /**
     * @return list<array{label: string, slug: string}>
     */
    private static function parseBadges(mixed $raw): array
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
                if (is_array($decoded)) {
                    $labels = $decoded;
                } else {
                    $labels = [$text];
                }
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
