<?php
declare(strict_types=1);

/**
 * Mantenedor de carta: solo activar/desactivar y publicar.
 * Nunca elimina físicamente menu_items ni categories.
 */
class AdminRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function saveCategory(array $data): int
    {
        $active = array_key_exists('active', $data) ? (!empty($data['active']) ? 1 : 0) : 1;
        $published = array_key_exists('published', $data) ? (!empty($data['published']) ? 1 : 0) : 1;

        if (!empty($data['id'])) {
            $id = (int) $data['id'];
            // Conservar flags si el cliente no los envía
            if (!array_key_exists('active', $data) || !array_key_exists('published', $data)) {
                $cur = $this->db->prepare('SELECT active, published FROM categories WHERE id = ?');
                $cur->execute([$id]);
                $row = $cur->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    if (!array_key_exists('active', $data)) {
                        $active = (int) $row['active'];
                    }
                    if (!array_key_exists('published', $data)) {
                        $published = (int) ($row['published'] ?? 1);
                    }
                }
            }
            $stmt = $this->db->prepare(
                'UPDATE categories SET name = ?, sort_order = ?, active = ?, published = ? WHERE id = ?'
            );
            $stmt->execute([
                $data['name'],
                (int) ($data['sort_order'] ?? 0),
                $active,
                $published,
                $id,
            ]);
            return $id;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO categories (name, sort_order, active, published) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $data['name'],
            (int) ($data['sort_order'] ?? 0),
            $active,
            $published,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** Soft-deactivate. Never DELETE. */
    public function deactivateCategory(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Categoría inválida.');
        }
        $stmt = $this->db->prepare('UPDATE categories SET active = 0 WHERE id = ?');
        $stmt->execute([$id]);
    }

    public function activateCategory(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Categoría inválida.');
        }
        $stmt = $this->db->prepare('UPDATE categories SET active = 1 WHERE id = ?');
        $stmt->execute([$id]);
    }

    /**
     * @deprecated Hard-delete prohibido. Usa deactivateCategory().
     */
    public function deleteCategory(int $id): void
    {
        throw new RuntimeException(
            'La eliminación física de categorías no está permitida. Use desactivar.'
        );
    }

    public function saveItem(array $data): int
    {
        $priceDouble = isset($data['price_double']) && $data['price_double'] !== ''
            ? (float) $data['price_double']
            : null;

        $hasBadge = array_key_exists('badge', $data);
        $badge = null;
        if ($hasBadge) {
            if (is_array($data['badge'])) {
                $parts = array_values(array_filter(array_map(
                    static fn ($v) => trim((string) $v),
                    $data['badge']
                )));
                $badge = $parts !== [] ? implode('|', $parts) : null;
            } else {
                $trimmed = trim((string) ($data['badge'] ?? ''));
                $badge = $trimmed !== '' ? $trimmed : null;
            }
        }

        $active = array_key_exists('active', $data) ? (!empty($data['active']) ? 1 : 0) : 1;
        $published = array_key_exists('published', $data) ? (!empty($data['published']) ? 1 : 0) : 1;
        $hasImageKey = array_key_exists('image_key', $data);
        $imageKey = null;
        if ($hasImageKey) {
            if ($data['image_key'] === null) {
                $imageKey = null;
            } else {
                $imageKey = trim((string) $data['image_key']);
            }
        }

        if (!empty($data['id'])) {
            $existingId = (int) $data['id'];
            if (!array_key_exists('active', $data) || !array_key_exists('published', $data)) {
                $cur = $this->db->prepare('SELECT active, published FROM menu_items WHERE id = ?');
                $cur->execute([$existingId]);
                $row = $cur->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    if (!array_key_exists('active', $data)) {
                        $active = (int) $row['active'];
                    }
                    if (!array_key_exists('published', $data)) {
                        $published = (int) ($row['published'] ?? 1);
                    }
                }
            }
            if ($hasBadge && $hasImageKey) {
                $stmt = $this->db->prepare('
                    UPDATE menu_items
                    SET category_id = ?, name = ?, description = ?, price = ?, price_double = ?,
                        sort_order = ?, active = ?, published = ?, badge = ?, image_key = ?
                    WHERE id = ?
                ');
                $stmt->execute([
                    (int) $data['category_id'],
                    $data['name'],
                    $data['description'] ?? null,
                    (float) $data['price'],
                    $priceDouble,
                    (int) ($data['sort_order'] ?? 0),
                    $active,
                    $published,
                    $badge,
                    $imageKey,
                    (int) $data['id'],
                ]);
            } elseif ($hasBadge) {
                $stmt = $this->db->prepare('
                    UPDATE menu_items
                    SET category_id = ?, name = ?, description = ?, price = ?, price_double = ?,
                        sort_order = ?, active = ?, published = ?, badge = ?
                    WHERE id = ?
                ');
                $stmt->execute([
                    (int) $data['category_id'],
                    $data['name'],
                    $data['description'] ?? null,
                    (float) $data['price'],
                    $priceDouble,
                    (int) ($data['sort_order'] ?? 0),
                    $active,
                    $published,
                    $badge,
                    (int) $data['id'],
                ]);
            } elseif ($hasImageKey) {
                $stmt = $this->db->prepare('
                    UPDATE menu_items
                    SET category_id = ?, name = ?, description = ?, price = ?, price_double = ?,
                        sort_order = ?, active = ?, published = ?, image_key = ?
                    WHERE id = ?
                ');
                $stmt->execute([
                    (int) $data['category_id'],
                    $data['name'],
                    $data['description'] ?? null,
                    (float) $data['price'],
                    $priceDouble,
                    (int) ($data['sort_order'] ?? 0),
                    $active,
                    $published,
                    $imageKey,
                    (int) $data['id'],
                ]);
            } else {
                $stmt = $this->db->prepare('
                    UPDATE menu_items
                    SET category_id = ?, name = ?, description = ?, price = ?, price_double = ?,
                        sort_order = ?, active = ?, published = ?
                    WHERE id = ?
                ');
                $stmt->execute([
                    (int) $data['category_id'],
                    $data['name'],
                    $data['description'] ?? null,
                    (float) $data['price'],
                    $priceDouble,
                    (int) ($data['sort_order'] ?? 0),
                    $active,
                    $published,
                    (int) $data['id'],
                ]);
            }
            $itemId = (int) $data['id'];
        } else {
            $stmt = $this->db->prepare('
                INSERT INTO menu_items
                    (category_id, name, description, price, price_double, sort_order, active, published, badge, image_key)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                (int) $data['category_id'],
                $data['name'],
                $data['description'] ?? null,
                (float) $data['price'],
                $priceDouble,
                (int) ($data['sort_order'] ?? 0),
                $active,
                $published,
                $hasBadge ? $badge : null,
                $hasImageKey ? $imageKey : null,
            ]);
            $itemId = (int) $this->db->lastInsertId();
        }

        if (isset($data['ingredients']) && is_array($data['ingredients'])) {
            $this->replaceIngredients($itemId, $data['ingredients']);
        }
        if (isset($data['extras']) && is_array($data['extras'])) {
            $this->replaceExtras($itemId, $data['extras']);
        }

        return $itemId;
    }

    /** Soft-deactivate. Never DELETE. */
    public function deactivateItem(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Producto inválido.');
        }
        $stmt = $this->db->prepare('UPDATE menu_items SET active = 0 WHERE id = ?');
        $stmt->execute([$id]);
    }

    public function activateItem(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Producto inválido.');
        }
        $stmt = $this->db->prepare('UPDATE menu_items SET active = 1 WHERE id = ?');
        $stmt->execute([$id]);
    }

    /**
     * @deprecated Hard-delete prohibido. Usa deactivateItem().
     */
    public function deleteItem(int $id): void
    {
        throw new RuntimeException(
            'La eliminación física de productos no está permitida. Use desactivar.'
        );
    }

    public function getItemImageKey(int $id): ?string
    {
        $stmt = $this->db->prepare('SELECT image_key FROM menu_items WHERE id = ?');
        $stmt->execute([$id]);
        $val = $stmt->fetchColumn();
        if ($val === false || $val === null) {
            return null;
        }
        $s = trim((string) $val);
        return $s === '' ? null : $s;
    }

    /**
     * Quitar foto: image_key = NULL (no elimina el producto).
     * El caller borra el archivo asociado de forma segura.
     */
    public function clearItemImage(int $id): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Producto inválido.');
        }
        $stmt = $this->db->prepare('UPDATE menu_items SET image_key = NULL WHERE id = ?');
        $stmt->execute([$id]);
    }

    public function setItemImageKey(int $id, string $imageKey): void
    {
        if ($id <= 0) {
            throw new InvalidArgumentException('Producto inválido.');
        }
        $key = trim($imageKey);
        $okModern = (bool) preg_match('/^p[0-9]+_[a-f0-9]{16}$/', $key);
        $okLegacy = (bool) preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $key);
        if ($key === '' || (!$okModern && !$okLegacy)) {
            throw new InvalidArgumentException('image_key inválido.');
        }
        $stmt = $this->db->prepare('UPDATE menu_items SET image_key = ? WHERE id = ?');
        $stmt->execute([$key, $id]);
    }

    private function replaceIngredients(int $itemId, array $ingredients): void
    {
        $del = $this->db->prepare('DELETE FROM ingredients WHERE menu_item_id = ?');
        $del->execute([$itemId]);

        $stmt = $this->db->prepare('INSERT INTO ingredients (menu_item_id, name, removable) VALUES (?, ?, ?)');
        foreach ($ingredients as $ing) {
            if (empty($ing['name'])) {
                continue;
            }
            $stmt->execute([$itemId, trim($ing['name']), !empty($ing['removable']) ? 1 : 0]);
        }
    }

    private function replaceExtras(int $itemId, array $extras): void
    {
        $del = $this->db->prepare('DELETE FROM extras WHERE menu_item_id = ?');
        $del->execute([$itemId]);

        $stmt = $this->db->prepare('INSERT INTO extras (menu_item_id, name, price) VALUES (?, ?, ?)');
        foreach ($extras as $extra) {
            if (empty($extra['name'])) {
                continue;
            }
            $stmt->execute([$itemId, trim($extra['name']), (float) ($extra['price'] ?? 0)]);
        }
    }
}
