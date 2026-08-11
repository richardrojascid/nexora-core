<?php
declare(strict_types=1);

class StatsService
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * Resumen rico para KPIs y series (charts en UI web).
     * Precios históricos: order_items.unit_price / line_total — nunca menu_items.price.
     *
     * @return array<string,mixed>
     */
    public function summary(string $from, string $to): array
    {
        $from = $this->dateOnly($from);
        $to = $this->dateOnly($to);

        $st = $this->db->prepare(
            "SELECT COUNT(*) AS orders_count,
                    COALESCE(SUM(total),0) AS grand_total,
                    COALESCE(SUM(tip_amount),0) AS total_tips,
                    COALESCE(SUM(subtotal),0) AS subtotal
             FROM orders
             WHERE date(created_at) BETWEEN date(?) AND date(?)"
        );
        $st->execute([$from, $to]);
        $agg = $st->fetch() ?: [
            'orders_count' => 0,
            'grand_total' => 0,
            'total_tips' => 0,
            'subtotal' => 0,
        ];

        $ordersCount = (int) $agg['orders_count'];
        $grandTotal = (float) $agg['grand_total'];
        $avgTicket = $ordersCount > 0 ? $grandTotal / $ordersCount : 0.0;

        $daily = $this->seriesDaily($from, $to);
        // Solo días con actividad real (orders > 0). seriesDaily ya agrupa pedidos existentes.
        $activeDays = array_values(array_filter(
            $daily,
            static fn(array $row): bool => (int) ($row['orders'] ?? 0) > 0
        ));
        $best = null;
        $worst = null;
        foreach ($activeDays as $row) {
            $t = (float) $row['revenue'];
            if ($best === null || $t > (float) $best['revenue']) {
                $best = $row;
            }
            if ($worst === null || $t < (float) $worst['revenue']) {
                $worst = $row;
            }
        }

        $products = $this->productsInRange($from, $to);
        $top10 = array_slice($products, 0, 10);
        $topProduct = $top10[0] ?? null;

        $dayCount = max(count($daily), 1);
        $avgDaily = $grandTotal / $dayCount;

        return [
            'from' => $from,
            'to' => $to,
            'timezone' => date_default_timezone_get() ?: 'America/Santiago',
            'grand_total' => $grandTotal,
            'orders_count' => $ordersCount,
            'avg_ticket' => $avgTicket,
            'total_tips' => (float) $agg['total_tips'],
            'subtotal' => (float) $agg['subtotal'],
            'avg_daily' => $avgDaily,
            'avg_weekly' => $avgDaily * 7,
            'avg_monthly' => $avgDaily * 30,
            'top_product' => $topProduct,
            'top10' => $top10,
            'products' => $products,
            'best_day' => $best,
            'worst_day' => $worst,
            'active_days' => count($activeDays),
            'has_data' => $ordersCount > 0,
            'daily' => $daily,
            'weekly' => $this->seriesWeekly($from, $to),
            'monthly' => $this->seriesMonthly($from, $to),
            'yearly' => $this->seriesYearly($from, $to),
            // compat UI antigua
            'top_products' => $top10,
            'bottom_products' => $this->productRanking($from, $to, 'ASC', 10),
        ];
    }

    /**
     * Pedidos del rango para hoja VENTAS.
     *
     * @return list<array<string,mixed>>
     */
    public function listOrdersInRange(string $from, string $to): array
    {
        $from = $this->dateOnly($from);
        $to = $this->dateOnly($to);
        $st = $this->db->prepare(
            "SELECT id, table_number, waiter_name, client_name, order_type,
                    subtotal, tip_amount, total, include_tip, status, created_at
             FROM orders
             WHERE date(created_at) BETWEEN date(?) AND date(?)
             ORDER BY datetime(created_at) ASC, id ASC"
        );
        $st->execute([$from, $to]);
        $orders = $st->fetchAll();
        foreach ($orders as &$o) {
            $o['id'] = (int) $o['id'];
            $o['subtotal'] = (float) $o['subtotal'];
            $o['tip_amount'] = (float) ($o['tip_amount'] ?? 0);
            $o['total'] = (float) $o['total'];
        }
        unset($o);
        return $orders;
    }

    /**
     * Hojas para SimpleXlsxWriter: RESUMEN, VENTAS, PRODUCTOS, DIAS.
     * Sin gráficos nativos XLSX (charts en UI web).
     *
     * @param array<string,mixed> $summary
     * @return array<string, list<list<mixed>>>
     */
    public function buildExcelSheets(array $summary): array
    {
        $from = (string) ($summary['from'] ?? '');
        $to = (string) ($summary['to'] ?? '');

        $best = $summary['best_day'] ?? null;
        $worst = $summary['worst_day'] ?? null;
        $top = $summary['top_product'] ?? null;

        $resumen = [
            ['Métrica', 'Valor'],
            ['Desde', $from],
            ['Hasta', $to],
            ['Zona horaria', (string) ($summary['timezone'] ?? 'America/Santiago')],
            ['Total ventas', (float) ($summary['grand_total'] ?? 0)],
            ['Pedidos', (int) ($summary['orders_count'] ?? 0)],
            ['Ticket promedio', round((float) ($summary['avg_ticket'] ?? 0), 2)],
            ['Propinas', (float) ($summary['total_tips'] ?? 0)],
            ['Producto top', is_array($top) ? (string) ($top['item_name'] ?? '') : ''],
            ['Unidades top', is_array($top) ? (float) ($top['units'] ?? $top['total_qty'] ?? 0) : 0],
            ['Ingresos top', is_array($top) ? (float) ($top['revenue'] ?? $top['total_amount'] ?? 0) : 0],
            ['Mejor día', is_array($best) ? (string) ($best['date'] ?? $best['d'] ?? '') : ''],
            ['Mejor día ingresos', is_array($best) ? (float) ($best['revenue'] ?? $best['t'] ?? 0) : 0],
            ['Peor día', is_array($worst) ? (string) ($worst['date'] ?? $worst['d'] ?? '') : ''],
            ['Peor día ingresos', is_array($worst) ? (float) ($worst['revenue'] ?? $worst['t'] ?? 0) : 0],
        ];

        $ventas = [[
            'ID', 'Fecha', 'Mesa', 'Mesera', 'Cliente', 'Tipo',
            'Subtotal', 'Propina', 'Total', 'Estado',
        ]];
        foreach ($this->listOrdersInRange($from, $to) as $o) {
            $ventas[] = [
                (int) $o['id'],
                (string) $o['created_at'],
                (string) ($o['table_number'] ?? ''),
                (string) ($o['waiter_name'] ?? ''),
                (string) ($o['client_name'] ?? ''),
                (string) ($o['order_type'] ?? ''),
                (float) $o['subtotal'],
                (float) $o['tip_amount'],
                (float) $o['total'],
                (string) ($o['status'] ?? ''),
            ];
        }

        $productos = [['Producto', 'Unidades', 'Ingresos', 'Precio unit. promedio']];
        foreach ($summary['products'] ?? $summary['top10'] ?? [] as $p) {
            $units = (float) ($p['units'] ?? $p['total_qty'] ?? 0);
            $revenue = (float) ($p['revenue'] ?? $p['total_amount'] ?? 0);
            $avgUnit = $units > 0 ? $revenue / $units : 0.0;
            $productos[] = [
                (string) ($p['item_name'] ?? ''),
                $units,
                $revenue,
                round($avgUnit, 2),
            ];
        }

        $dias = [['Fecha', 'Pedidos', 'Ingresos']];
        foreach ($summary['daily'] ?? [] as $d) {
            $dias[] = [
                (string) ($d['date'] ?? $d['d'] ?? ''),
                (int) ($d['orders'] ?? $d['c'] ?? 0),
                (float) ($d['revenue'] ?? $d['t'] ?? 0),
            ];
        }

        return [
            'RESUMEN' => $resumen,
            'VENTAS' => $ventas,
            'PRODUCTOS' => $productos,
            'DIAS' => $dias,
        ];
    }

    /** @deprecated usar buildExcelSheets + SimpleXlsxWriter */
    public function buildExcel(array $summary, string $cafeName): string
    {
        $lines = [];
        $lines[] = $cafeName;
        $lines[] = 'Estadísticas ' . $summary['from'] . ' — ' . $summary['to'];
        $lines[] = 'Pedidos;' . ($summary['orders_count'] ?? 0);
        $lines[] = 'Total;' . ($summary['grand_total'] ?? 0);
        $lines[] = 'Ticket promedio;' . round((float) ($summary['avg_ticket'] ?? 0));
        $top = $summary['top_product'] ?? null;
        $lines[] = 'Producto top;' . (is_array($top) ? ($top['item_name'] ?? '') : '');
        $lines[] = '';
        $lines[] = 'Producto;Cantidad;Monto';
        foreach ($summary['top10'] ?? $summary['top_products'] ?? [] as $p) {
            $lines[] = ($p['item_name'] ?? '') . ';'
                . ($p['units'] ?? $p['total_qty'] ?? 0) . ';'
                . ($p['revenue'] ?? $p['total_amount'] ?? 0);
        }
        return "\xEF\xBB\xBF" . implode("\n", $lines);
    }

    /** @return list<array<string,mixed>> */
    public function productRanking(string $from, string $to, string $dir = 'DESC', int $limit = 10): array
    {
        $from = $this->dateOnly($from);
        $to = $this->dateOnly($to);
        $dir = strtoupper($dir) === 'ASC' ? 'ASC' : 'DESC';
        $sql = "SELECT oi.item_name,
                       SUM(oi.quantity) AS total_qty,
                       SUM(oi.line_total) AS total_amount,
                       SUM(oi.quantity) AS units,
                       SUM(oi.line_total) AS revenue,
                       CASE WHEN SUM(oi.quantity) > 0
                            THEN SUM(oi.line_total) / SUM(oi.quantity)
                            ELSE 0 END AS avg_unit_price
                FROM order_items oi
                JOIN orders o ON o.id = oi.order_id
                WHERE date(o.created_at) BETWEEN date(?) AND date(?)
                GROUP BY oi.item_name
                ORDER BY units $dir
                LIMIT " . (int) $limit;
        $st = $this->db->prepare($sql);
        $st->execute([$from, $to]);
        return $st->fetchAll();
    }

    /** @return list<array<string,mixed>> */
    private function productsInRange(string $from, string $to): array
    {
        $sql = "SELECT oi.item_name,
                       SUM(oi.quantity) AS units,
                       SUM(oi.line_total) AS revenue,
                       SUM(oi.quantity) AS total_qty,
                       SUM(oi.line_total) AS total_amount,
                       CASE WHEN SUM(oi.quantity) > 0
                            THEN SUM(oi.line_total) / SUM(oi.quantity)
                            ELSE 0 END AS avg_unit_price
                FROM order_items oi
                JOIN orders o ON o.id = oi.order_id
                WHERE date(o.created_at) BETWEEN date(?) AND date(?)
                GROUP BY oi.item_name
                ORDER BY revenue DESC, units DESC";
        $st = $this->db->prepare($sql);
        $st->execute([$from, $to]);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['units'] = (float) $r['units'];
            $r['revenue'] = (float) $r['revenue'];
            $r['total_qty'] = (float) $r['total_qty'];
            $r['total_amount'] = (float) $r['total_amount'];
            $r['avg_unit_price'] = (float) $r['avg_unit_price'];
        }
        unset($r);
        return $rows;
    }

    /** @return list<array<string,mixed>> */
    private function seriesDaily(string $from, string $to): array
    {
        $st = $this->db->prepare(
            "SELECT date(created_at) AS date,
                    COUNT(*) AS orders,
                    COALESCE(SUM(total),0) AS revenue
             FROM orders
             WHERE date(created_at) BETWEEN date(?) AND date(?)
             GROUP BY date(created_at)
             ORDER BY date"
        );
        $st->execute([$from, $to]);
        $rows = $st->fetchAll();
        foreach ($rows as &$r) {
            $r['d'] = $r['date'];
            $r['c'] = (int) $r['orders'];
            $r['t'] = (float) $r['revenue'];
            $r['orders'] = (int) $r['orders'];
            $r['revenue'] = (float) $r['revenue'];
        }
        unset($r);
        return $rows;
    }

    /** @return list<array<string,mixed>> */
    private function seriesWeekly(string $from, string $to): array
    {
        $st = $this->db->prepare(
            "SELECT strftime('%Y-W%W', created_at) AS period,
                    MIN(date(created_at)) AS period_start,
                    COUNT(*) AS orders,
                    COALESCE(SUM(total),0) AS revenue
             FROM orders
             WHERE date(created_at) BETWEEN date(?) AND date(?)
             GROUP BY strftime('%Y-W%W', created_at)
             ORDER BY period"
        );
        $st->execute([$from, $to]);
        return $this->normalizeSeries($st->fetchAll());
    }

    /** @return list<array<string,mixed>> */
    private function seriesMonthly(string $from, string $to): array
    {
        $st = $this->db->prepare(
            "SELECT strftime('%Y-%m', created_at) AS period,
                    MIN(date(created_at)) AS period_start,
                    COUNT(*) AS orders,
                    COALESCE(SUM(total),0) AS revenue
             FROM orders
             WHERE date(created_at) BETWEEN date(?) AND date(?)
             GROUP BY strftime('%Y-%m', created_at)
             ORDER BY period"
        );
        $st->execute([$from, $to]);
        return $this->normalizeSeries($st->fetchAll());
    }

    /** @return list<array<string,mixed>> */
    private function seriesYearly(string $from, string $to): array
    {
        $st = $this->db->prepare(
            "SELECT strftime('%Y', created_at) AS period,
                    MIN(date(created_at)) AS period_start,
                    COUNT(*) AS orders,
                    COALESCE(SUM(total),0) AS revenue
             FROM orders
             WHERE date(created_at) BETWEEN date(?) AND date(?)
             GROUP BY strftime('%Y', created_at)
             ORDER BY period"
        );
        $st->execute([$from, $to]);
        return $this->normalizeSeries($st->fetchAll());
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @return list<array<string,mixed>>
     */
    private function normalizeSeries(array $rows): array
    {
        foreach ($rows as &$r) {
            $r['orders'] = (int) $r['orders'];
            $r['revenue'] = (float) $r['revenue'];
        }
        unset($r);
        return $rows;
    }

    private function dateOnly(string $d): string
    {
        $t = strtotime($d);
        if ($t === false) {
            return date('Y-m-d');
        }
        return date('Y-m-d', $t);
    }
}
