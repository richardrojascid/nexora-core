<?php
declare(strict_types=1);

/**
 * Menú inicial de Fuente Cabrina.
 * Generado desde Fuente_Cabrina_Menu_Completo.xlsx.
 * Precios en pesos chilenos (CLP).
 *
 * Nunca hace DELETE de categories/menu_items/orders.
 * restoreFactory / seed = upsert de configuración de fábrica.
 */
class FuenteCabrinaMenuSeed
{
    /** Instalación inicial o restore: mismo camino, sin borrados. */
    public static function seed(PDO $db): void
    {
        self::restoreFactory($db);
    }

    /**
     * Restaura nombres, descripciones, precios, orden y publicación de fábrica.
     * Conserva IDs, productos históricos extra, ventas y auditoría.
     */
    public static function restoreFactory(PDO $db): void
    {
        $db->beginTransaction();

        try {
            $categories = [
                ['Cafetería de Especialidad', 1],
                ['Iced Coffee y Refrescantes', 2],
                ['Sándwiches y Especialidades', 3],
                ['Desayunos & Brunch', 4],
                ['Dulces y Tentaciones', 5],
                ['Waffles', 6],
                ['Malteadas Artesanales', 7],
                ['OTRAS DELICIAS', 8],
                ['EXTRAS', 9],
            ];

            $catIds = [];
            foreach ($categories as [$name, $order]) {
                $catIds[$name] = self::upsertCategory($db, $name, $order);
            }

            self::seedCategory1($db, $catIds['Cafetería de Especialidad']);
            self::seedCategory2($db, $catIds['Iced Coffee y Refrescantes']);
            self::seedCategory3($db, $catIds['Sándwiches y Especialidades']);
            self::seedCategory4($db, $catIds['Desayunos & Brunch']);
            self::seedCategory5($db, $catIds['Dulces y Tentaciones']);
            self::seedCategory6($db, $catIds['Waffles']);
            self::seedCategory7($db, $catIds['Malteadas Artesanales']);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private static function upsertCategory(PDO $db, string $name, int $sortOrder): int
    {
        $stmt = $db->prepare('SELECT id FROM categories WHERE lower(name) = lower(?) LIMIT 1');
        $stmt->execute([$name]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $upd = $db->prepare(
                'UPDATE categories SET name = ?, sort_order = ?, active = 1, published = 1 WHERE id = ?'
            );
            $upd->execute([$name, $sortOrder, (int) $id]);
            return (int) $id;
        }
        $ins = $db->prepare(
            'INSERT INTO categories (name, sort_order, active, published) VALUES (?, ?, 1, 1)'
        );
        $ins->execute([$name, $sortOrder]);
        return (int) $db->lastInsertId();
    }

    private static function insertItem(
        PDO $db,
        int $categoryId,
        string $name,
        string $description,
        float $price,
        int $sortOrder,
        ?float $priceDouble = null,
        ?string $badge = null
    ): void {
        $stmt = $db->prepare('SELECT id FROM menu_items WHERE lower(name) = lower(?) LIMIT 1');
        $stmt->execute([$name]);
        $id = $stmt->fetchColumn();
        if ($id !== false) {
            $upd = $db->prepare('
                UPDATE menu_items
                SET category_id = ?, name = ?, description = ?, price = ?, price_double = ?,
                    sort_order = ?, active = 1, published = 1, badge = ?
                WHERE id = ?
            ');
            $upd->execute([
                $categoryId,
                $name,
                $description !== '' ? $description : null,
                $price,
                $priceDouble,
                $sortOrder,
                $badge,
                (int) $id,
            ]);
            return;
        }
        $ins = $db->prepare('
            INSERT INTO menu_items
                (category_id, name, description, price, price_double, sort_order, active, published, badge)
            VALUES (?, ?, ?, ?, ?, ?, 1, 1, ?)
        ');
        $ins->execute([
            $categoryId,
            $name,
            $description !== '' ? $description : null,
            $price,
            $priceDouble,
            $sortOrder,
            $badge,
        ]);
    }

    private static function seedCategory1(PDO $db, int $categoryId): void
    {
        $items = [
            ['ESPRESSO', 'Disponible en tamaño simple o doble', 2000, 2590, 1, null],
            ['CAPPUCCINO', 'Disponible en tamaño simple o doble', 2990, 3590, 2, null],
            ['AMERICANO', 'Disponible en tamaño simple o doble', 2290, 2590, 3, null],
            ['LATTE', 'Disponible en tamaño simple o doble', 2990, 3590, 4, null],
            ['MOCACCINO', '', 3590, null, 5, null],
            ['CHOCOLATE CALIENTE', '', 3490, null, 6, null],
            ['CHOCOLATE NEVADO', '', 3990, null, 7, null],
            ['CHOCOLATE DUBÁI', '', 4590, null, 8, null],
            ['TÉ MATCHA / TÉ CHAI', '', 2890, null, 9, null],
            ['TÉ MATCHA LATTE', '', 3590, null, 10, null],
            ['MATCHA PINK', '', 3990, null, 11, null],
            ['TÉ CHAI LATTE', '', 3590, null, 12, null],
            ['INFUSIONES', '', 2890, null, 13, null],
            ['TÉ', '', 1790, null, 14, null],
            ['CORTADO', 'Disponible en tamaño simple o doble', 2990, 3590, 15, null],
            ['MACCHIATO', 'Disponible en tamaño simple o doble', 2290, 2890, 16, null],
            ['MOCCACHINO NEVADO', '', 3990, null, 19, 'NUEVO'],
            ['CHOCOLATE DUBÁI NEVADO', '', 4990, null, 20, 'NUEVO'],
            ['CAPPUCCINO NEVADO', '', 3990, null, 21, 'NUEVO'],
            ['CAPPUCCINO DUBÁI NEVADO', '', 4990, null, 22, 'NUEVO'],
            ['CAPPUCCINO DUBÁI', '', 4590, null, 23, 'NUEVO'],
            ['CAPPUCCINO MANJAR NUEZ', '', 4590, null, 24, 'NUEVO'],
            ['CAPPUCCINO MANJAR NUEZ NEVADO', '', 4990, null, 25, 'NUEVO'],
            ['CAPPUCCINO PINK', '', 3690, null, 26, 'NUEVO'],
            ['CAPPUCCINO PINK NEVADO', '', 3990, null, 27, 'NUEVO'],
            ['CAFÉ IRLANDÉS', '', 4990, null, 28, 'NUEVO'],
            ['ESPRESSO IRLANDÉS JP', '', 3990, null, 29, 'NUEVO'],
        ];

        foreach ($items as [$name, $description, $price, $priceDouble, $sortOrder, $badge]) {
            self::insertItem($db, $categoryId, $name, $description, $price, $sortOrder, $priceDouble, $badge);
        }
    }

    private static function seedCategory2(PDO $db, int $categoryId): void
    {
        $items = [
            ['ICED CAPPUCCINO O LATTE', '', 3990, null, 1],
            ['ICED VARIEDADES', 'Caramelo, Vainilla, Nutella o Leche Condensada', 4490, null, 2],
            ['ESPRESSO TONIC', '', 3990, null, 3],
            ['ICED MATCHA LATTE', '', 3990, null, 4],
            ['ICED MATCHA VARIEDADES', 'Con Frutilla, Plátano o Mango', 4990, null, 5],
            ['AFFOGATO', 'Helado con Espresso', 3490, null, 6],
            ['AFFOGATO TIRAMISÚ', 'Helado con Espresso, Galletas, Cacao y Crema', 3990, null, 7],
            ['AFFOGATO DUBÁI', 'Helado de Pistacho o Chocolate, crema y salsas', 3990, null, 8],
            ['CAFÉ HELADO', 'Helado, Crema y Salsas', 4990, null, 9],
            ['ICED TEA', 'Té Frío Refrescante', 2990, null, 10],
            ['JUGOS NATURALES', '', 3490, null, 11],
            ['BEBIDAS EN LATA', '', 1790, null, 12],
            ['AGUA MINERAL CON/SIN GAS', '', 1790, null, 13],
        ];

        foreach ($items as [$name, $description, $price, $priceDouble, $sortOrder]) {
            self::insertItem($db, $categoryId, $name, $description, $price, $sortOrder, $priceDouble);
        }
    }

    private static function seedCategory3(PDO $db, int $categoryId): void
    {
        $items = [
            ['CROISSANT', 'Jamón y Queso Fundido', 3990, null, 1],
            ['SELLADITO', 'Jamón y Queso Fundido en Pan de Miga', 3490, null, 2],
            ['AVE MAYO', 'Pollo desmenuzado con mayonesa de la casa en pan de miga', 3990, null, 3],
            ['HUMUS', 'Con Tomates Confitados y Tostadas de la Casa', 5990, null, 4],
            ['PANINI', 'Jamón, queso mantecoso, tomate y pesto', 4590, null, 5],
            ['CAPRESE', 'Tomate, queso fresco y pesto', 3990, null, 6],
            ['IBERICO', 'Jamón Serrano, mix verde, tomates Confitados y pesto', 5990, null, 7],
            ['NÓRDICO', 'Salmón ahumado, alcaparras, queso crema y mix verde', 5990, null, 8],
            ['MECHADA ITALIANA', 'Carne mechada, Tomate, Palta y mayonesa', 6990, null, 9],
            ['MECHADA CHACARERA', 'Carne, tomate, poroto verde, ají verde y mayonesa', 6990, null, 10],
            ['LOMITO ITALIANO', 'Cerdo tiernizado, palta, tomate y mayonesa', 6990, null, 11],
            ['LOMITO CHACARERO', 'Carne, tomate, poroto verde, ají verde y mayonesa', 6990, null, 12],
            ['BRISKET AHUMADO', 'Carne ahumada, palta, queso mantecoso, pepinillos y mayonesa', 8990, null, 13],
            ['HOT DOG ITALIANO', 'Tomate, palta y mayonesa', 2890, null, 14],
            ['HOT DOG ITALIANO BIG', 'Salchicha BIG, tomate, palta y mayonesa', 3590, null, 15],
            ['HOT DOG FUENTE', 'Cheddar, BBQ, Tocino, cebolla Crispy y mayonesa', 3890, null, 16],
            ['HOT DOG FUENTE BIG', 'Salchicha BIG, cheddar, BBQ, Tocino, cebolla Crispy y mayonesa', 4590, null, 17],
            ['TACOS FUENTE', '3 UN) (Pollo Pil-Pil, Lechuga, palta, choclo y salsa de la casa', 7990, null, 18],
            ['ENSALADA IBÉRICA', 'Mix Verde, Jamón Serrano, tomates cherry, palta, salsa de la casa', 7990, null, 19],
            ['ENSALADA NÓRDICA', 'Mix verde, salmón ahumado, palta, alcaparras', 7990, null, 20],
            ['ENSALADA FUENTE', 'Mix verde, carne  → a elección, palta, tomates cherry, salsa de la casa', 7990, null, 21],
        ];

        foreach ($items as [$name, $description, $price, $priceDouble, $sortOrder]) {
            self::insertItem($db, $categoryId, $name, $description, $price, $sortOrder, $priceDouble);
        }
    }

    private static function seedCategory4(PDO $db, int $categoryId): void
    {
        $items = [
            ['N°1 PAILA DE 3 HUEVOS MAS TOSTADAS MAS TÉ', '', 3990, null, 1],
            ['N°2 PAILA DE 3 HUEVOS MAS TOSTADAS MAS CAFE SIMPLE A ELECCION', '', 4990, null, 2],
            ['N°3 DOS MEDIAS LUNAS MAS CAFE SIMPLE A ELECCION', '', 3990, null, 3],
            ['N°4 SELLADITO JAMON Y QUESO MAS CAFE SIMPLE A ELECCION', '', 3990, null, 4],
            ['N°5 PAILA DE HUEVOS CON TOCINO MAS TOSTADAS MAS JUGO DE NARANJA MAS CAFE SIMPLE A ELECCION O TÉ', '', 6990, null, 5],
            ['N°6 PALTA MAS JAMON MAS TOSTADAS MAS JUGO DE NARANJA Y CAFE SIMPLE A ELECCION O TÉ', '', 6990, null, 6],
            ['N°7 TROZO DE TORTA DEL DIA MAS CAFE SIMPLE A ELECCION', '', 5990, null, 7],
            ['N°8 PAILA DE HUEVO, PALTA, QUESO MAS TOSTADAS MAS MEDIAS LUNAS MAS JUGO DE NARANJA MAS CAFE SIMPLE A ELECCION', '', 9900, null, 8],
            ['BRUNCH FUENTE', 'PARA COMPARTIR: Huevos, palta, tostadas, wafles, torta a elección, tapadito ave mayo, croissant, dos jugos de naranja y dos cafés a eleccion', 19990, null, 9],
        ];

        foreach ($items as [$name, $description, $price, $priceDouble, $sortOrder]) {
            self::insertItem($db, $categoryId, $name, $description, $price, $sortOrder, $priceDouble);
        }
    }

    private static function seedCategory5(PDO $db, int $categoryId): void
    {
        $items = [
            ['PIE DE LIMÓN / TARTAS VARIEDADES', '', 3490, null, 1],
            ['TROZO DE TORTA DEL DÍA', 'Seleccion de la Casa', 3890, null, 2],
            ['BROWNIE FUENTE', 'Con salsa de Fondue, Helado de Vainilla, crema, fruta y salsa', 5990, null, 3],
            ['CROISSANT FUENTE', 'Frutillas, nutella, crema, chocolate y pistacho', 5990, null, 4],
            ['COPAS DE HELADO - SIMPLE', 'Un Sabor de helado, crema y salsa', 2990, null, 5],
            ['COPAS DE HELADO - DOBLE', 'Dos Sabores de helado, crema y salsa', 4590, null, 6],
            ['COPAS DE HELADO - FUENTE', 'Tres Sabores de helado, Fruta, Brownie, Crema y salsa', 5990, null, 7],
            ['FONDUE FUENTE', 'Para compartir: chocolate fundido, frutillas, brownie, marshmallows, waffles y plátano', 14990, null, 8],
        ];

        foreach ($items as [$name, $description, $price, $priceDouble, $sortOrder]) {
            self::insertItem($db, $categoryId, $name, $description, $price, $sortOrder, $priceDouble);
        }
    }

    private static function seedCategory6(PDO $db, int $categoryId): void
    {
        $items = [
            ['WAFFLE CLASICO', 'Fruta de Estación, Crema, Salsa y Azúcar Flor', 5590, null, 1],
            ['WAFFLE FUENTE', 'Helado, Fruta, crema, Salsa y Trozos de Brownie', 6590, null, 2],
            ['SANDWICH HELADO', 'Waffle con Helado a elección y salsa', 3990, null, 3],
            ['WAFFLE OREO', 'Helado, galletas oreo, crema, fruta y salsa', 6990, null, 4],
            ['WAFFLE NUTELLA PISTACHO', 'Helado, Nutella, crema, fruta, Salsa de Pistacho', 6990, null, 5],
            ['WAFFLE SALADO IBERICO', 'Jamon serrano, mix verde, tomates confitados y pesto', 6990, null, 6],
            ['WAFFLE SALADO NORDICO', 'Sálmon ahumado, mix verde, queso crema y alcaparras', 6990, null, 7],
        ];

        foreach ($items as [$name, $description, $price, $priceDouble, $sortOrder]) {
            self::insertItem($db, $categoryId, $name, $description, $price, $sortOrder, $priceDouble);
        }
    }

    private static function seedCategory7(PDO $db, int $categoryId): void
    {
        $items = [
            ['FRUTILLAS A LA CREMA', '', 4990, null, 1],
            ['OREO', '', 4990, null, 2],
            ['BANANA SPLIT', '', 4990, null, 3],
            ['FUENTE', 'Achocolada con Brownie y salsa de Pistacho', 5990, null, 4],
            ['MALTEADAS KID\'S', 'Rosada o Celeste) (Helado, Crema, Salsa, Mostacillas y Gomitas', 4990, null, 5],
        ];

        foreach ($items as [$name, $description, $price, $priceDouble, $sortOrder]) {
            self::insertItem($db, $categoryId, $name, $description, $price, $sortOrder, $priceDouble);
        }
    }

}
