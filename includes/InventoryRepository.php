<?php
declare(strict_types=1);

class InventoryRepository
{
    /** Unidades agrupadas por tipo de control. */
    public const UNITS = [
        'peso' => ['kg', 'g'],
        'volumen' => ['L', 'mL', 'cc'],
        'cantidad' => ['unidad', 'caja', 'bolsa', 'paquete', 'botella', 'lata', 'saco', 'bandeja'],
    ];

    public const CONTROL_TYPES = ['peso', 'volumen', 'cantidad'];

    public const MOVE_TYPES = ['entrada', 'salida', 'ajuste'];

    public function __construct(private PDO $db)
    {
    }

    public static function ensureSchema(PDO $db): void
    {
        $db->exec("
            CREATE TABLE IF NOT EXISTS inventory_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                unit TEXT NOT NULL DEFAULT 'unidad',
                control_type TEXT NOT NULL DEFAULT 'cantidad',
                quantity REAL NOT NULL DEFAULT 0,
                min_stock REAL NOT NULL DEFAULT 0,
                active INTEGER NOT NULL DEFAULT 1,
                notes TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            );

            CREATE TABLE IF NOT EXISTS inventory_movements (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                item_id INTEGER NOT NULL,
                type TEXT NOT NULL,
                quantity REAL NOT NULL,
                stock_before REAL,
                stock_after REAL,
                note TEXT,
                user_id INTEGER,
                user_name TEXT,
                created_at TEXT NOT NULL,
                FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE CASCADE
            );
        ");

        self::migrate($db);
    }

    private static function migrate(PDO $db): void
    {
        $itemCols = array_column($db->query('PRAGMA table_info(inventory_items)')->fetchAll(), 'name');
        if (!in_array('control_type', $itemCols, true)) {
            $db->exec("ALTER TABLE inventory_items ADD COLUMN control_type TEXT NOT NULL DEFAULT 'cantidad'");
        }

        $movCols = array_column($db->query('PRAGMA table_info(inventory_movements)')->fetchAll(), 'name');
        if (!in_array('stock_before', $movCols, true)) {
            $db->exec('ALTER TABLE inventory_movements ADD COLUMN stock_before REAL');
        }
        if (!in_array('stock_after', $movCols, true)) {
            $db->exec('ALTER TABLE inventory_movements ADD COLUMN stock_after REAL');
        }

        // Normaliza unidades legacy → nuevas.
        $map = [
            'Unidad' => ['unidad', 'cantidad'],
            'unidad' => ['unidad', 'cantidad'],
            'Caja' => ['caja', 'cantidad'],
            'Bolsa' => ['bolsa', 'cantidad'],
            'Paquete' => ['paquete', 'cantidad'],
            'Kilo' => ['kg', 'peso'],
            'kg' => ['kg', 'peso'],
            'Gramo' => ['g', 'peso'],
            'g' => ['g', 'peso'],
            'Litro' => ['L', 'volumen'],
            'L' => ['L', 'volumen'],
            'Mililitro' => ['mL', 'volumen'],
            'mL' => ['mL', 'volumen'],
            'CC' => ['cc', 'volumen'],
            'cc' => ['cc', 'volumen'],
        ];
        $st = $db->query('SELECT id, unit, control_type FROM inventory_items');
        $upd = $db->prepare('UPDATE inventory_items SET unit = ?, control_type = ? WHERE id = ?');
        while ($row = $st->fetch()) {
            $unit = (string) $row['unit'];
            $current = (string) ($row['control_type'] ?? '');
            if (isset($map[$unit])) {
                [$newUnit, $ctype] = $map[$unit];
                if ($unit !== $newUnit || $current !== $ctype) {
                    $upd->execute([$newUnit, $ctype, (int) $row['id']]);
                }
            } else {
                $ctype = self::controlTypeForUnit($unit);
                if ($current !== $ctype) {
                    $upd->execute([$unit, $ctype, (int) $row['id']]);
                }
            }
        }

        // ingreso legacy → entrada
        $db->exec("UPDATE inventory_movements SET type = 'entrada' WHERE type = 'ingreso'");
    }

    /** @return list<string> */
    public static function allUnits(): array
    {
        $out = [];
        foreach (self::UNITS as $units) {
            foreach ($units as $u) {
                $out[] = $u;
            }
        }
        return $out;
    }

    public static function controlTypeForUnit(string $unit): string
    {
        foreach (self::UNITS as $type => $units) {
            if (in_array($unit, $units, true)) {
                return $type;
            }
        }
        return 'cantidad';
    }

    /** @return list<array<string,mixed>> */
    public function listItems(bool $includeInactive = false): array
    {
        $sql = 'SELECT * FROM inventory_items';
        if (!$includeInactive) {
            $sql .= ' WHERE active = 1';
        }
        $sql .= ' ORDER BY name COLLATE NOCASE';
        return $this->db->query($sql)->fetchAll();
    }

    public function create(
        string $name,
        string $unit,
        float $quantity,
        float $minStock,
        ?string $notes = null,
        ?string $controlType = null
    ): int {
        if (!in_array($unit, self::allUnits(), true)) {
            throw new InvalidArgumentException('Unidad no soportada.');
        }
        $ctype = $controlType !== null && $controlType !== ''
            ? $controlType
            : self::controlTypeForUnit($unit);
        if (!in_array($ctype, self::CONTROL_TYPES, true)) {
            throw new InvalidArgumentException('Tipo de control inválido.');
        }
        if (!in_array($unit, self::UNITS[$ctype], true)) {
            throw new InvalidArgumentException('La unidad no corresponde al tipo de control.');
        }

        $now = date('c');
        $st = $this->db->prepare(
            'INSERT INTO inventory_items (name, unit, control_type, quantity, min_stock, active, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)'
        );
        $st->execute([trim($name), $unit, $ctype, $quantity, $minStock, $notes, $now, $now]);
        $id = (int) $this->db->lastInsertId();
        if ($quantity != 0.0) {
            $this->addMovement($id, 'entrada', $quantity, 0.0, $quantity, 'Stock inicial', null, null);
        }
        return $id;
    }

    public function update(int $id, array $data): void
    {
        $item = $this->find($id);
        if (!$item) {
            throw new InvalidArgumentException('Ítem no encontrado.');
        }
        $name = trim((string) ($data['name'] ?? $item['name']));
        $unit = (string) ($data['unit'] ?? $item['unit']);
        $ctype = (string) ($data['control_type'] ?? $item['control_type'] ?? self::controlTypeForUnit($unit));
        $min = (float) ($data['min_stock'] ?? $item['min_stock']);
        $active = array_key_exists('active', $data) ? (!empty($data['active']) ? 1 : 0) : (int) $item['active'];
        $notes = array_key_exists('notes', $data) ? $data['notes'] : $item['notes'];

        if (!in_array($unit, self::allUnits(), true)) {
            throw new InvalidArgumentException('Unidad no soportada.');
        }
        if (!in_array($ctype, self::CONTROL_TYPES, true)) {
            throw new InvalidArgumentException('Tipo de control inválido.');
        }
        if (!in_array($unit, self::UNITS[$ctype], true)) {
            throw new InvalidArgumentException('La unidad no corresponde al tipo de control.');
        }

        $st = $this->db->prepare(
            'UPDATE inventory_items SET name=?, unit=?, control_type=?, min_stock=?, active=?, notes=?, updated_at=? WHERE id=?'
        );
        $st->execute([$name, $unit, $ctype, $min, $active, $notes, date('c'), $id]);
    }

    public function delete(int $id): void
    {
        $this->db->prepare('DELETE FROM inventory_items WHERE id = ?')->execute([$id]);
    }

    public function find(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM inventory_items WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public function move(int $id, string $type, float $qty, ?string $note, ?int $userId, ?string $userName): void
    {
        if ($type === 'ingreso') {
            $type = 'entrada';
        }
        if (!in_array($type, self::MOVE_TYPES, true)) {
            throw new InvalidArgumentException('Tipo de movimiento inválido (entrada|salida|ajuste).');
        }

        $item = $this->find($id);
        if (!$item) {
            throw new InvalidArgumentException('Ítem no encontrado.');
        }

        $before = (float) $item['quantity'];

        if ($type === 'ajuste') {
            if ($qty < 0) {
                throw new InvalidArgumentException('El stock ajustado no puede ser negativo.');
            }
            $after = $qty;
            $recordedQty = abs($after - $before);
        } else {
            if ($qty <= 0) {
                throw new InvalidArgumentException('La cantidad debe ser mayor a 0.');
            }
            $after = $type === 'entrada' ? $before + $qty : $before - $qty;
            if ($after < 0) {
                throw new InvalidArgumentException('Stock insuficiente.');
            }
            $recordedQty = $qty;
        }

        $this->db->prepare('UPDATE inventory_items SET quantity = ?, updated_at = ? WHERE id = ?')
            ->execute([$after, date('c'), $id]);
        $this->addMovement($id, $type, $recordedQty, $before, $after, $note, $userId, $userName);
    }

    private function addMovement(
        int $id,
        string $type,
        float $qty,
        float $stockBefore,
        float $stockAfter,
        ?string $note,
        ?int $userId,
        ?string $userName
    ): void {
        $this->db->prepare(
            'INSERT INTO inventory_movements
                (item_id, type, quantity, stock_before, stock_after, note, user_id, user_name, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$id, $type, $qty, $stockBefore, $stockAfter, $note, $userId, $userName, date('c')]);
    }

    /** @return list<array<string,mixed>> */
    public function history(int $itemId, int $limit = 50): array
    {
        $st = $this->db->prepare(
            'SELECT * FROM inventory_movements WHERE item_id = ? ORDER BY id DESC LIMIT ?'
        );
        $st->bindValue(1, $itemId, PDO::PARAM_INT);
        $st->bindValue(2, $limit, PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    public function lowStock(): array
    {
        return $this->db->query(
            'SELECT * FROM inventory_items WHERE active = 1 AND quantity <= min_stock ORDER BY name'
        )->fetchAll();
    }
}
