<?php
/**
 * F11 — Pusat Ekspor Laporan Multi-Format (CSV, Excel HTML, tampilan cetak PDF)
 * plus fallback cetak struk. Rumus forecast memakai fungsi di api/forecast.php.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/forecast.php';

function kk_ex_allowed(string $role, string $type): bool
{
    if ($type === 'receipt') {
        return in_array($role, ['owner', 'manajer_pusat', 'akuntan', 'manajer', 'kasir', 'barista'], true);
    }
    if ($role === 'staff_gudang') {
        return $type === 'inventory';
    }
    if (in_array($role, ['owner', 'manajer_pusat', 'akuntan', 'manajer'], true)) {
        return in_array($type, ['sales_pl', 'transactions', 'inventory', 'recipes_hpp', 'forecast'], true);
    }
    return false;
}

function kk_ex_filename(string $type, string $ext): string
{
    $safe = preg_replace('/[^a-z0-9_-]+/', '-', strtolower($type)) ?: 'laporan';
    $stamp = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Ymd-His');
    return 'kopikita-' . $safe . '-' . $stamp . '.' . $ext;
}

function kk_ex_payment_label(string $method): string
{
    return match (strtolower($method)) {
        'cash' => 'Tunai',
        'qris_sandbox', 'qris' => 'QRIS',
        default => $method !== '' ? $method : '-',
    };
}

function kk_ex_status_label(string $status): string
{
    return match (strtolower($status)) {
        'paid' => 'Lunas',
        'pending' => 'Menunggu',
        'expired' => 'Kedaluwarsa',
        'cancelled', 'canceled' => 'Dibatalkan',
        'completed' => 'Selesai',
        default => $status !== '' ? $status : '-',
    };
}

/**
 * @param array<string,mixed> $range
 * @param array{mode:string,outlet_id:?int} $scope
 * @return array<string,mixed>
 */
function kk_ex_sales(PDO $db, array $scope, array $range): array
{
    $branchSql = '
        SELECT
            o.name AS outlet_name,
            COUNT(t.id) AS tx_count,
            COALESCE(SUM(t.total_amount), 0) AS omzet,
            COALESCE(SUM(t.total_hpp), 0) AS hpp
        FROM outlets o
        LEFT JOIN transactions t
            ON t.outlet_id = o.id
           AND t.payment_status = \'paid\'
           AND t.transaction_status = \'completed\'
           AND t.created_at >= ?
           AND t.created_at < ?
        WHERE o.is_active = 1
    ';
    $branchParams = [$range['start'], $range['end_exclusive']];
    if ($scope['mode'] === 'one') {
        $branchSql .= ' AND o.id = ?';
        $branchParams[] = (int)$scope['outlet_id'];
    } elseif (hasOutletTypeColumn($db)) {
        $branchSql .= " AND o.type = 'cabang'";
    }
    $branchSql .= ' GROUP BY o.id, o.name ORDER BY o.name ASC';
    $branchStmt = $db->prepare($branchSql);
    $branchStmt->execute($branchParams);
    $branches = $branchStmt->fetchAll();

    $dailySql = '
        SELECT
            DATE(t.created_at) AS sales_date,
            o.name AS outlet_name,
            COUNT(t.id) AS tx_count,
            COALESCE(SUM(t.total_amount), 0) AS omzet,
            COALESCE(SUM(t.total_hpp), 0) AS hpp
        FROM transactions t
        INNER JOIN outlets o ON o.id = t.outlet_id
        WHERE t.payment_status = \'paid\'
          AND t.transaction_status = \'completed\'
          AND t.created_at >= ?
          AND t.created_at < ?
    ';
    $dailyParams = [$range['start'], $range['end_exclusive']];
    if ($scope['mode'] === 'one') {
        $dailySql .= ' AND t.outlet_id = ?';
        $dailyParams[] = (int)$scope['outlet_id'];
    }
    $dailySql .= ' GROUP BY DATE(t.created_at), o.id, o.name ORDER BY sales_date ASC, o.name ASC';
    $dailyStmt = $db->prepare($dailySql);
    $dailyStmt->execute($dailyParams);
    $daily = $dailyStmt->fetchAll();

    $branchRows = [];
    $sumTx = 0;
    $sumOmzet = 0.0;
    $sumHpp = 0.0;
    foreach ($branches as $row) {
        $omzet = (float)$row['omzet'];
        $hpp = (float)$row['hpp'];
        $profit = $omzet - $hpp;
        $margin = $omzet > 0 ? round(($profit / $omzet) * 100, 1) : 0.0;
        $count = (int)$row['tx_count'];
        $sumTx += $count;
        $sumOmzet += $omzet;
        $sumHpp += $hpp;
        $branchRows[] = [(string)$row['outlet_name'], $count, round($omzet, 2), round($hpp, 2), round($profit, 2), $margin];
    }
    $sumProfit = $sumOmzet - $sumHpp;
    $sumMargin = $sumOmzet > 0 ? round(($sumProfit / $sumOmzet) * 100, 1) : 0.0;

    $dailyRows = [];
    $dTx = 0;
    $dOmzet = 0.0;
    $dHpp = 0.0;
    foreach ($daily as $row) {
        $omzet = (float)$row['omzet'];
        $hpp = (float)$row['hpp'];
        $profit = $omzet - $hpp;
        $margin = $omzet > 0 ? round(($profit / $omzet) * 100, 1) : 0.0;
        $count = (int)$row['tx_count'];
        $dTx += $count;
        $dOmzet += $omzet;
        $dHpp += $hpp;
        $dailyRows[] = [
            kk_fr_id_date((string)$row['sales_date']),
            (string)$row['outlet_name'],
            $count,
            round($omzet, 2),
            round($hpp, 2),
            round($profit, 2),
            $margin,
        ];
    }
    $dProfit = $dOmzet - $dHpp;
    $dMargin = $dOmzet > 0 ? round(($dProfit / $dOmzet) * 100, 1) : 0.0;

    $moneyCols = [
        ['label' => 'Cabang', 'type' => 'text'],
        ['label' => 'Transaksi', 'type' => 'number'],
        ['label' => 'Omzet', 'type' => 'money'],
        ['label' => 'HPP', 'type' => 'money'],
        ['label' => 'Laba Kotor', 'type' => 'money'],
        ['label' => 'Margin %', 'type' => 'percent'],
    ];
    $dailyCols = $moneyCols;
    $dailyCols[0] = ['label' => 'Tanggal', 'type' => 'text'];
    array_splice($dailyCols, 1, 0, [['label' => 'Cabang', 'type' => 'text']]);

    return [
        'title' => 'Laporan Laba Kotor Penjualan',
        'period' => $range['label'],
        'outlet' => (string)$scope['outlet_name'],
        'note' => 'Omzet, HPP, dan laba kotor dihitung dari transaksi lunas (paid) yang selesai. HPP mengikuti nilai tersimpan pada transaksi.',
        'kpis' => [
            ['label' => 'Omzet', 'value' => kk_fr_rp($sumOmzet)],
            ['label' => 'HPP', 'value' => kk_fr_rp($sumHpp)],
            ['label' => 'Laba Kotor', 'value' => kk_fr_rp($sumProfit)],
            ['label' => 'Margin', 'value' => number_format($sumMargin, 1, ',', '.') . '%'],
            ['label' => 'Transaksi', 'value' => (string)$sumTx],
        ],
        'tables' => [
            [
                'title' => 'Ringkasan per Cabang',
                'columns' => $moneyCols,
                'rows' => $branchRows,
                'total' => ['Total', $sumTx, round($sumOmzet, 2), round($sumHpp, 2), round($sumProfit, 2), $sumMargin],
            ],
            [
                'title' => 'Rincian Harian',
                'columns' => $dailyCols,
                'rows' => $dailyRows,
                'total' => ['Total', '', $dTx, round($dOmzet, 2), round($dHpp, 2), round($dProfit, 2), $dMargin],
            ],
        ],
    ];
}

/**
 * @param array<string,mixed> $range
 * @param array{mode:string,outlet_id:?int,outlet_name:string} $scope
 */
function kk_ex_transactions(PDO $db, array $scope, array $range): array
{
    $sql = '
        SELECT
            t.invoice_no,
            t.created_at,
            o.name AS outlet_name,
            u.full_name AS cashier_name,
            t.payment_method,
            t.payment_status,
            t.discount_amount,
            t.total_amount
        FROM transactions t
        INNER JOIN outlets o ON o.id = t.outlet_id
        INNER JOIN users u ON u.id = t.cashier_id
        WHERE t.created_at >= ?
          AND t.created_at < ?
    ';
    $params = [$range['start'], $range['end_exclusive']];
    if ($scope['mode'] === 'one') {
        $sql .= ' AND t.outlet_id = ?';
        $params[] = (int)$scope['outlet_id'];
    }
    $sql .= ' ORDER BY t.created_at ASC, t.invoice_no ASC LIMIT 2001';
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    $truncated = count($rows) > 2000;
    if ($truncated) {
        $rows = array_slice($rows, 0, 2000);
    }

    $tableRows = [];
    $sumDiscount = 0.0;
    $sumTotal = 0.0;
    foreach ($rows as $row) {
        $discount = (float)$row['discount_amount'];
        $total = (float)$row['total_amount'];
        $sumDiscount += $discount;
        $sumTotal += $total;
        $created = (string)$row['created_at'];
        $tableRows[] = [
            (string)$row['invoice_no'],
            $created,
            (string)$row['outlet_name'],
            (string)$row['cashier_name'],
            kk_ex_payment_label((string)$row['payment_method']),
            kk_ex_status_label((string)$row['payment_status']),
            round($discount, 2),
            round($total, 2),
        ];
    }

    return [
        'title' => 'Daftar Transaksi Penjualan',
        'period' => $range['label'],
        'outlet' => (string)$scope['outlet_name'],
        'note' => $truncated
            ? 'Menampilkan 2.000 transaksi pertama pada periode ini.'
            : 'Mencakup seluruh status pembayaran pada periode dan cabang yang dipilih.',
        'kpis' => [
            ['label' => 'Jumlah Invoice', 'value' => (string)count($tableRows)],
            ['label' => 'Total Diskon', 'value' => kk_fr_rp($sumDiscount)],
            ['label' => 'Total Tagihan', 'value' => kk_fr_rp($sumTotal)],
        ],
        'tables' => [[
            'title' => 'Transaksi',
            'columns' => [
                ['label' => 'Invoice', 'type' => 'text'],
                ['label' => 'Tanggal', 'type' => 'text'],
                ['label' => 'Cabang', 'type' => 'text'],
                ['label' => 'Kasir', 'type' => 'text'],
                ['label' => 'Metode Bayar', 'type' => 'text'],
                ['label' => 'Status', 'type' => 'text'],
                ['label' => 'Diskon', 'type' => 'money'],
                ['label' => 'Total', 'type' => 'money'],
            ],
            'rows' => $tableRows,
            'total' => ['Total', '', '', '', '', (string)count($tableRows) . ' invoice', round($sumDiscount, 2), round($sumTotal, 2)],
        ]],
    ];
}

/**
 * @param array{mode:string,outlet_id:?int,outlet_name:string} $scope
 */
function kk_ex_inventory(PDO $db, array $scope, array $range): array
{
    $sql = '
        SELECT
            o.name AS outlet_name,
            i.sku,
            i.name AS ingredient_name,
            i.unit,
            COALESCE(os.current_stock, 0) AS current_stock,
            i.min_stock_alert,
            i.cost_per_unit
        FROM ingredients i
        CROSS JOIN outlets o
        LEFT JOIN outlet_stocks os ON os.ingredient_id = i.id AND os.outlet_id = o.id
        WHERE o.is_active = 1
    ';
    $params = [];
    if ($scope['mode'] === 'one') {
        $sql .= ' AND o.id = ?';
        $params[] = (int)$scope['outlet_id'];
    }
    $sql .= ' ORDER BY o.name ASC, i.name ASC';
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    $rows = [];
    $critical = 0;
    $valuation = 0.0;
    foreach ($stmt->fetchAll() as $row) {
        $stock = (float)$row['current_stock'];
        $min = (float)$row['min_stock_alert'];
        $value = $stock * (float)$row['cost_per_unit'];
        $status = $stock <= $min ? 'Kritis' : 'Aman';
        if ($status === 'Kritis') {
            $critical++;
        }
        $valuation += $value;
        $rows[] = [
            (string)$row['outlet_name'],
            (string)$row['sku'],
            (string)$row['ingredient_name'],
            (string)$row['unit'],
            round($stock, 2),
            round($min, 2),
            $status,
            round($value, 2),
        ];
    }

    return [
        'title' => 'Laporan Valuasi Inventori',
        'period' => 'Posisi stok saat dicetak · kop periode ' . $range['label'],
        'outlet' => (string)$scope['outlet_name'],
        'note' => 'Valuasi = stok saat ini × harga beli per satuan. Status kritis bila stok ≤ batas minimum.',
        'kpis' => [
            ['label' => 'Baris Bahan', 'value' => (string)count($rows)],
            ['label' => 'Baris Kritis', 'value' => (string)$critical],
            ['label' => 'Total Valuasi', 'value' => kk_fr_rp($valuation)],
        ],
        'tables' => [[
            'title' => 'Stok per Cabang',
            'columns' => [
                ['label' => 'Cabang', 'type' => 'text'],
                ['label' => 'SKU', 'type' => 'text'],
                ['label' => 'Bahan', 'type' => 'text'],
                ['label' => 'Satuan', 'type' => 'text'],
                ['label' => 'Stok', 'type' => 'qty'],
                ['label' => 'Min Alert', 'type' => 'qty'],
                ['label' => 'Status', 'type' => 'text'],
                ['label' => 'Valuasi', 'type' => 'money'],
            ],
            'rows' => $rows,
            'total' => ['Total', '', '', '', '', '', $critical . ' kritis', round($valuation, 2)],
        ]],
    ];
}

function kk_ex_recipes(PDO $db, array $scope, array $range): array
{
    $stmt = $db->query('
        SELECT
            m.id AS menu_id,
            m.code,
            m.name AS menu_name,
            m.price,
            i.name AS ingredient_name,
            i.unit,
            rb.dosage,
            i.cost_per_unit
        FROM menus m
        LEFT JOIN recipes_bom rb ON rb.menu_id = m.id
        LEFT JOIN ingredients i ON i.id = rb.ingredient_id
        WHERE m.is_active = 1
        ORDER BY m.name ASC, i.name ASC
    ');

    $menus = [];
    foreach ($stmt->fetchAll() as $row) {
        $id = (int)$row['menu_id'];
        if (!isset($menus[$id])) {
            $menus[$id] = [
                'code' => (string)$row['code'],
                'name' => (string)$row['menu_name'],
                'price' => (float)$row['price'],
                'lines' => [],
                'hpp_raw' => 0.0,
            ];
        }
        if ($row['ingredient_name'] !== null && $row['dosage'] !== null) {
            $dosage = (float)$row['dosage'];
            $cost = (float)$row['cost_per_unit'];
            $menus[$id]['hpp_raw'] += $dosage * $cost;
            $menus[$id]['lines'][] = kk_fr_qty($dosage) . ' ' . (string)$row['unit'] . ' ' . (string)$row['ingredient_name'];
        }
    }

    $rows = [];
    $sumPrice = 0.0;
    $sumHpp = 0.0;
    foreach ($menus as $menu) {
        $hpp = (int)round($menu['hpp_raw']);
        $price = $menu['price'];
        $margin = $price > 0 ? round((($price - $hpp) / $price) * 100, 1) : 0.0;
        $sumPrice += $price;
        $sumHpp += $hpp;
        $rows[] = [
            $menu['code'],
            $menu['name'],
            $menu['lines'] ? implode('; ', $menu['lines']) : 'Belum ada resep',
            round($price, 2),
            $hpp,
            $margin,
        ];
    }
    $portfolio = $sumPrice > 0 ? round((($sumPrice - $sumHpp) / $sumPrice) * 100, 1) : 0.0;

    return [
        'title' => 'Laporan Resep, HPP, dan Margin Menu',
        'period' => 'HPP harga beli saat ini · kop periode ' . $range['label'],
        'outlet' => 'Resep bersifat pusat (semua cabang). Filter cabang laporan: ' . (string)$scope['outlet_name'],
        'note' => 'HPP per porsi = pembulatan jumlah (takaran × harga beli bahan), sama dengan rumus calculateProductHpp.',
        'kpis' => [
            ['label' => 'Menu Aktif', 'value' => (string)count($rows)],
            ['label' => 'Jumlah Harga Jual', 'value' => kk_fr_rp($sumPrice)],
            ['label' => 'Jumlah HPP', 'value' => kk_fr_rp($sumHpp)],
            ['label' => 'Margin Gabungan', 'value' => number_format($portfolio, 1, ',', '.') . '%'],
        ],
        'tables' => [[
            'title' => 'Bill of Materials',
            'columns' => [
                ['label' => 'Kode', 'type' => 'text'],
                ['label' => 'Menu', 'type' => 'text'],
                ['label' => 'BOM', 'type' => 'text'],
                ['label' => 'Harga Jual', 'type' => 'money'],
                ['label' => 'HPP', 'type' => 'money'],
                ['label' => 'Margin %', 'type' => 'percent'],
            ],
            'rows' => $rows,
            'total' => ['', 'Total ' . count($rows) . ' menu', '', round($sumPrice, 2), round($sumHpp, 2), $portfolio],
        ]],
    ];
}

/**
 * @param array{mode:string,outlet_id:?int,outlet_name:string,locked:bool} $scope
 */
function kk_ex_forecast(PDO $db, array $scope): array
{
    $params = kk_fr_forecast_params();
    $window = kk_fr_usage_window(kk_fr_db_today($db), $params['lookback_days']);
    $plan = kk_fr_restock_plan($db, $scope, $window, $params['target_days'], $params['safety_pct']);
    $rows = [];
    $cost = 0.0;
    $critical = 0;
    foreach ($plan['items'] as $item) {
        if ($item['priority'] === 'kritis') {
            $critical++;
        }
        $cost += (float)$item['estimated_cost'];
        $rows[] = [
            (string)$item['outlet_name'],
            (string)$item['sku'],
            (string)$item['name'],
            (string)$item['unit'],
            (float)$item['current_stock'],
            (float)$item['min_stock_alert'],
            (float)$item['total_used'],
            (float)$item['avg_daily_usage'],
            $item['supply_label'],
            (float)$item['projected_need'],
            (float)$item['recommended_restock'],
            (float)$item['estimated_cost'],
            ucfirst((string)$item['priority']),
        ];
    }
    $fast = $plan['summary']['fastest_deplete'];
    $fastLabel = $fast
        ? $fast['name'] . ' · ' . $fast['outlet_name'] . ' (' . $fast['supply_label'] . ')'
        : 'Tidak ada pemakaian';

    return [
        'title' => 'Rencana Restok Bahan Baku',
        'period' => 'Histori ' . $params['lookback_days'] . ' hari (' . kk_fr_id_date($window['start_date']) . ' – ' . kk_fr_id_date($window['end_date']) . '), target ' . $params['target_days'] . ' hari, safety ' . rtrim(rtrim(number_format($params['safety_pct'], 2, ',', '.'), '0'), ',') . '%',
        'outlet' => (string)$scope['outlet_name'],
        'note' => 'Pemakaian dihitung dari transaksi lunas: jumlah item × takaran resep. Saran restok = max(0, pemakaian harian × target × (1 + safety) − stok).',
        'kpis' => [
            ['label' => 'Total Bahan', 'value' => (string)$plan['summary']['total_ingredients']],
            ['label' => 'Restok Kritis', 'value' => (string)$critical],
            ['label' => 'Estimasi Biaya', 'value' => kk_fr_rp($cost)],
            ['label' => 'Tercepat Habis', 'value' => $fastLabel],
        ],
        'tables' => [[
            'title' => 'Rekomendasi Restok',
            'columns' => [
                ['label' => 'Cabang', 'type' => 'text'],
                ['label' => 'SKU', 'type' => 'text'],
                ['label' => 'Bahan', 'type' => 'text'],
                ['label' => 'Satuan', 'type' => 'text'],
                ['label' => 'Stok', 'type' => 'qty'],
                ['label' => 'Min Alert', 'type' => 'qty'],
                ['label' => 'Terpakai', 'type' => 'qty'],
                ['label' => 'Rata Harian', 'type' => 'qty'],
                ['label' => 'Hari Tersisa', 'type' => 'text'],
                ['label' => 'Kebutuhan', 'type' => 'qty'],
                ['label' => 'Saran Restok', 'type' => 'qty'],
                ['label' => 'Estimasi Biaya', 'type' => 'money'],
                ['label' => 'Prioritas', 'type' => 'text'],
            ],
            'rows' => $rows,
            'total' => ['Total', '', '', '', '', '', '', '', '', '', '', round($cost, 2), $critical . ' kritis'],
        ]],
    ];
}

function kk_ex_display(mixed $value, string $type): string
{
    if ($value === null || $value === '') {
        return '';
    }
    return match ($type) {
        'money' => kk_fr_rp((float)$value),
        'qty' => kk_fr_qty((float)$value),
        'percent' => number_format((float)$value, 1, ',', '.') . '%',
        'number' => kk_fr_qty((float)$value),
        default => (string)$value,
    };
}

function kk_ex_csv_text(string $value): string
{
    $value = str_replace(["\r\n", "\r", "\n"], ' ', $value);
    if (preg_match('/^[\t ]*[=+\-@]/', $value) === 1) {
        $value = "'" . $value;
    }
    return '"' . str_replace('"', '""', $value) . '"';
}

function kk_ex_csv_field(mixed $value, string $type): string
{
    if ($value === null || $value === '') {
        return '""';
    }
    if ($type === 'money') {
        return number_format(round((float)$value, 2), 2, '.', '');
    }
    if ($type === 'qty') {
        $raw = number_format(round((float)$value, 4), 4, '.', '');
        $raw = rtrim(rtrim($raw, '0'), '.');
        return $raw === '' ? '0' : $raw;
    }
    if ($type === 'percent') {
        return number_format(round((float)$value, 1), 1, '.', '');
    }
    if ($type === 'number') {
        return (string)(int)round((float)$value);
    }
    return kk_ex_csv_text((string)$value);
}

/**
 * @param array<string,mixed> $doc
 */
function kk_ex_send_csv(array $doc, string $type): void
{
    $name = kk_ex_filename($type, 'csv');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'wb');
    if ($out === false) {
        kk_fr_fail(500, 'Gagal menyiapkan berkas CSV.');
    }
    $write = static function (array $cells) use ($out): void {
        fwrite($out, implode(',', $cells) . "\r\n");
    };
    $write([kk_ex_csv_text('KopiKita')]);
    $write([kk_ex_csv_text((string)$doc['title'])]);
    $write([kk_ex_csv_text('Periode'), kk_ex_csv_text((string)$doc['period'])]);
    $write([kk_ex_csv_text('Cabang'), kk_ex_csv_text((string)$doc['outlet'])]);
    $write([kk_ex_csv_text('Dicetak'), kk_ex_csv_text((string)$doc['printed_at'])]);
    $write([kk_ex_csv_text('Pencetak'), kk_ex_csv_text((string)$doc['printed_by'])]);
    $write([]);
    foreach ($doc['tables'] as $table) {
        $write([kk_ex_csv_text((string)$table['title'])]);
        $header = [];
        foreach ($table['columns'] as $column) {
            $header[] = kk_ex_csv_text((string)$column['label']);
        }
        $write($header);
        $lines = $table['rows'];
        if (!empty($table['total'])) {
            $lines[] = $table['total'];
        }
        foreach ($lines as $line) {
            $cells = [];
            foreach ($table['columns'] as $index => $column) {
                $cells[] = kk_ex_csv_field($line[$index] ?? '', (string)$column['type']);
            }
            $write($cells);
        }
        $write([]);
    }
    fclose($out);
    exit;
}

/**
 * @param array<string,mixed> $doc
 */
function kk_ex_send_xls(array $doc, string $type): void
{
    $name = kk_ex_filename($type, 'xls');
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF";
    echo '<html><head><meta charset="UTF-8"><style>'
        . 'body{font-family:Calibri,Arial,sans-serif;}'
        . 'h1{font-size:18px;} .meta{color:#50443f;}'
        . 'table{border-collapse:collapse;margin:12px 0 20px;}'
        . 'th,td{border:1px solid #c4b8ae;padding:6px 8px;font-size:12px;}'
        . 'th{background:#3d2314;color:#fff;}'
        . '.money,.qty,.percent,.number{text-align:right;}'
        . '.total td{font-weight:bold;background:#f6f3ed;}'
        . '</style></head><body>';
    echo '<h1>' . kk_fr_h($doc['title']) . '</h1>';
    echo '<p class="meta">KopiKita · Periode: ' . kk_fr_h($doc['period'])
        . '<br>Cabang: ' . kk_fr_h($doc['outlet'])
        . '<br>Dicetak: ' . kk_fr_h($doc['printed_at'])
        . ' · ' . kk_fr_h($doc['printed_by']) . '</p>';
    if (!empty($doc['kpis'])) {
        echo '<table><tr>';
        foreach ($doc['kpis'] as $kpi) {
            echo '<th>' . kk_fr_h($kpi['label']) . '</th>';
        }
        echo '</tr><tr>';
        foreach ($doc['kpis'] as $kpi) {
            echo '<td class="money">' . kk_fr_h($kpi['value']) . '</td>';
        }
        echo '</tr></table>';
    }
    foreach ($doc['tables'] as $table) {
        echo '<h2>' . kk_fr_h($table['title']) . '</h2><table><thead><tr>';
        foreach ($table['columns'] as $column) {
            echo '<th>' . kk_fr_h($column['label']) . '</th>';
        }
        echo '</tr></thead><tbody>';
        $lines = $table['rows'];
        $totalIndex = null;
        if (!empty($table['total'])) {
            $lines[] = $table['total'];
            $totalIndex = count($lines) - 1;
        }
        foreach ($lines as $rowIndex => $line) {
            $class = $rowIndex === $totalIndex ? ' class="total"' : '';
            echo '<tr' . $class . '>';
            foreach ($table['columns'] as $index => $column) {
                $type = (string)$column['type'];
                $text = kk_ex_display($line[$index] ?? '', $type);
                if (preg_match('/^[\t ]*[=+\-@]/', $text) === 1) {
                    $text = "'" . $text;
                }
                echo '<td class="' . kk_fr_h($type) . '">' . kk_fr_h($text) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    echo '</body></html>';
    exit;
}

/**
 * @param array<string,mixed> $doc
 */
function kk_ex_send_pdf_view(array $doc): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . kk_fr_h($doc['title']) . ' — KopiKita</title>';
    echo '<link rel="icon" type="image/jpeg" href="../public/img/kopikita-logo.jpeg">';
    echo '<style>
      :root { color-scheme: light; }
      * { box-sizing: border-box; }
      body { margin: 0; background: #f6f3ed; color: #250f03; font-family: "Segoe UI", sans-serif; }
      .toolbar { display: flex; justify-content: space-between; gap: 12px; align-items: center; padding: 14px 20px; background: #250f03; color: #fff; }
      .toolbar button { background: #c58940; color: #250f03; border: 0; border-radius: 999px; padding: 8px 14px; font-weight: 700; cursor: pointer; }
      .sheet { max-width: 980px; margin: 18px auto; background: #fff; padding: 28px 32px 40px; }
      .brand-header { display: flex; align-items: center; gap: 14px; margin-bottom: 6px; }
      .brand-logo { width: 56px; height: 56px; object-fit: cover; border-radius: 12px; background: #faf5ee; border: 1px solid #e5e2dc; flex-shrink: 0; display: block; }
      .brand { font-size: 28px; font-weight: 800; letter-spacing: -0.4px; }
      .brand span { color: #7d562d; }
      h1 { font-size: 22px; margin: 8px 0 4px; }
      .meta { color: #50443f; line-height: 1.6; margin-bottom: 16px; }
      .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr)); gap: 8px; margin-bottom: 18px; }
      .kpi { border: 1px solid #e5e2dc; border-left: 4px solid #7d562d; padding: 8px 10px; }
      .kpi b { display: block; font-size: 16px; }
      .kpi span { font-size: 11px; text-transform: uppercase; letter-spacing: 0.04em; color: #82746e; }
      h2 { font-size: 15px; margin: 18px 0 8px; }
      table { width: 100%; border-collapse: collapse; font-size: 12px; }
      th, td { border-bottom: 1px solid #ebe8e2; padding: 6px 8px; text-align: left; vertical-align: top; }
      th { background: #3d2314; color: #fff; }
      td.money, td.qty, td.percent, td.number, th.money, th.qty, th.percent, th.number { text-align: right; }
      tr.total td { font-weight: 700; background: #fcf9f3; }
      .note { font-size: 12px; color: #50443f; }
      .signs { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; margin-top: 36px; }
      .signs p { margin: 0 0 48px; font-size: 13px; }
      .line { border-bottom: 1px solid #250f03; height: 1px; margin-bottom: 6px; }
      .signs small { color: #82746e; }
      @page { size: A4; margin: 14mm; }
      @media print {
        body { background: #fff; }
        .toolbar { display: none !important; }
        .sheet { margin: 0; max-width: none; padding: 0; }
        th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      }
    </style></head><body>';
    echo '<div class="toolbar"><div>KopiKita · Siap cetak / simpan PDF</div>';
    echo '<button type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>';
    echo '<article class="sheet">';
    echo '<div class="brand-header">';
    echo '<img src="../public/img/kopikita-logo.jpeg" alt="Logo KopiKita" class="brand-logo">';
    echo '<div><div class="brand">Kopi<span>Kita</span></div>';
    echo '<div>Multi-Outlet Coffee System</div></div></div>';
    echo '<h1>' . kk_fr_h($doc['title']) . '</h1>';
    echo '<div class="meta">Periode: ' . kk_fr_h($doc['period'])
        . '<br>Cabang: ' . kk_fr_h($doc['outlet'])
        . '<br>Waktu cetak: ' . kk_fr_h($doc['printed_at'])
        . '<br>Nama pencetak: ' . kk_fr_h($doc['printed_by']) . '</div>';
    if (!empty($doc['kpis'])) {
        echo '<section class="kpis">';
        foreach ($doc['kpis'] as $kpi) {
            echo '<div class="kpi"><span>' . kk_fr_h($kpi['label']) . '</span><b>' . kk_fr_h($kpi['value']) . '</b></div>';
        }
        echo '</section>';
    }
    foreach ($doc['tables'] as $table) {
        echo '<h2>' . kk_fr_h($table['title']) . '</h2>';
        echo '<table><thead><tr>';
        foreach ($table['columns'] as $column) {
            echo '<th class="' . kk_fr_h($column['type']) . '">' . kk_fr_h($column['label']) . '</th>';
        }
        echo '</tr></thead><tbody>';
        $lines = $table['rows'];
        $totalIndex = null;
        if (!empty($table['total'])) {
            $lines[] = $table['total'];
            $totalIndex = count($lines) - 1;
        }
        foreach ($lines as $rowIndex => $line) {
            echo '<tr' . ($rowIndex === $totalIndex ? ' class="total"' : '') . '>';
            foreach ($table['columns'] as $index => $column) {
                $type = (string)$column['type'];
                echo '<td class="' . kk_fr_h($type) . '">' . kk_fr_h(kk_ex_display($line[$index] ?? '', $type)) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
    }
    if (!empty($doc['note'])) {
        echo '<p class="note">' . kk_fr_h($doc['note']) . '</p>';
    }
    echo '<section class="signs">';
    echo '<div><p>Disiapkan oleh</p><div class="line"></div><small>' . kk_fr_h($doc['printed_by']) . '</small></div>';
    echo '<div><p>Mengetahui, Owner</p><div class="line"></div><small>Tanda tangan</small></div>';
    echo '<div><p>Diperiksa, Akuntan</p><div class="line"></div><small>Tanda tangan</small></div>';
    echo '</section></article></body></html>';
    exit;
}

function kk_ex_send_document(array $doc, string $format, string $type): void
{
    if ($format === 'csv') {
        kk_ex_send_csv($doc, $type);
    }
    if ($format === 'xls') {
        kk_ex_send_xls($doc, $type);
    }
    if ($format === 'pdf_view') {
        kk_ex_send_pdf_view($doc);
    }
    kk_fr_fail(400, 'Parameter format harus csv, xls, atau pdf_view.');
}

function kk_ex_receipt(PDO $db, array $user, string $role): void
{
    $invoice = trim((string)($_GET['invoice'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9-]{3,50}$/', $invoice)) {
        kk_fr_fail(400, 'Parameter invoice tidak valid.');
    }
    $format = trim((string)($_GET['format'] ?? 'pdf_view'));
    if (!in_array($format, ['csv', 'xls', 'pdf_view'], true)) {
        kk_fr_fail(400, 'Parameter format harus csv, xls, atau pdf_view.');
    }

    $stmt = $db->prepare('
        SELECT
            t.invoice_no, t.created_at, t.customer_name, t.payment_method, t.payment_status,
            t.voucher_code, t.discount_amount, t.total_amount, t.cash_given, t.change_due,
            t.points_earned, t.outlet_id,
            o.name AS outlet_name, o.address AS outlet_address,
            u.full_name AS cashier_name
        FROM transactions t
        INNER JOIN outlets o ON o.id = t.outlet_id
        INNER JOIN users u ON u.id = t.cashier_id
        WHERE t.invoice_no = ?
        LIMIT 1
    ');
    $stmt->execute([$invoice]);
    $tx = $stmt->fetch();
    if (!$tx) {
        kk_fr_fail(404, 'Transaksi tidak ditemukan atau Anda tidak memiliki akses ke cabang tersebut.');
    }
    if (!in_array($role, ['owner', 'manajer_pusat', 'akuntan'], true)) {
        $ownOutlet = (int)($user['outlet_id'] ?? 0);
        if ($ownOutlet <= 0 || $ownOutlet !== (int)$tx['outlet_id']) {
            kk_fr_fail(404, 'Transaksi tidak ditemukan atau Anda tidak memiliki akses ke cabang tersebut.');
        }
    }

    $itemStmt = $db->prepare('
        SELECT m.name, ti.quantity, ti.unit_price, ti.subtotal
        FROM transaction_items ti
        INNER JOIN menus m ON m.id = ti.menu_id
        WHERE ti.transaction_id = (
            SELECT id FROM transactions WHERE invoice_no = ? LIMIT 1
        )
        ORDER BY ti.id ASC
    ');
    $itemStmt->execute([$invoice]);
    $items = $itemStmt->fetchAll();

    $printedBy = (string)($user['full_name'] ?? 'Pengguna');
    $printedAt = kk_fr_now_label();
    $rows = [];
    foreach ($items as $item) {
        $rows[] = [
            (string)$item['name'],
            (int)$item['quantity'],
            round((float)$item['unit_price'], 2),
            round((float)$item['subtotal'], 2),
        ];
    }
    $doc = [
        'title' => 'Struk ' . (string)$tx['invoice_no'],
        'period' => (string)$tx['created_at'],
        'outlet' => (string)$tx['outlet_name'],
        'printed_at' => $printedAt,
        'printed_by' => $printedBy,
        'note' => 'Pelanggan: ' . (string)$tx['customer_name']
            . ' · Kasir: ' . (string)$tx['cashier_name']
            . ' · Bayar: ' . kk_ex_payment_label((string)$tx['payment_method'])
            . ' · Status: ' . kk_ex_status_label((string)$tx['payment_status'])
            . ' · Tunai diterima: ' . kk_fr_rp((float)$tx['cash_given'])
            . ' · Kembali: ' . kk_fr_rp((float)$tx['change_due']),
        'kpis' => [
            ['label' => 'Subtotal Item', 'value' => kk_fr_rp(array_sum(array_column($items, 'subtotal')))],
            ['label' => 'Diskon', 'value' => kk_fr_rp((float)$tx['discount_amount'])],
            ['label' => 'Total Bayar', 'value' => kk_fr_rp((float)$tx['total_amount'])],
        ],
        'tables' => [[
            'title' => 'Item',
            'columns' => [
                ['label' => 'Menu', 'type' => 'text'],
                ['label' => 'Qty', 'type' => 'number'],
                ['label' => 'Harga', 'type' => 'money'],
                ['label' => 'Subtotal', 'type' => 'money'],
            ],
            'rows' => $rows,
            'total' => ['Total', '', '', round((float)$tx['total_amount'], 2)],
        ]],
    ];

    if ($format !== 'pdf_view') {
        kk_ex_send_document($doc, $format, 'receipt');
    }

    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><link rel="icon" type="image/jpeg" href="../public/img/kopikita-logo.jpeg"><title>Struk '
        . kk_fr_h($tx['invoice_no']) . '</title>';
    echo '<style>
      body { background:#f6f3ed; font-family:"Segoe UI",sans-serif; color:#250f03; }
      .toolbar { text-align:center; margin:12px; }
      .toolbar button { background:#7d562d; color:#fff; border:0; border-radius:999px; padding:8px 14px; font-weight:700; cursor:pointer; }
      .receipt { width:80mm; margin:0 auto 24px; background:#fff; padding:14px; }
      .receipt-logo { width: 52px; height: 52px; object-fit: cover; border-radius: 10px; background: #faf5ee; border: 1px solid #e5e2dc; display: block; margin: 0 auto 6px; }
      h1 { font-size:18px; text-align:center; margin:0; }
      p { margin:2px 0; font-size:12px; }
      table { width:100%; border-collapse:collapse; font-size:12px; margin-top:8px; }
      td { padding:3px 0; vertical-align:top; }
      .right { text-align:right; }
      .dash { border-top:1px dashed #999; margin:8px 0; }
      @page { size: 80mm auto; margin: 6mm; }
      @media print { .toolbar { display:none !important; } body { background:#fff; } .receipt { width:auto; } }
    </style></head><body>';
    echo '<div class="toolbar"><button type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>';
    echo '<article class="receipt">';
    echo '<img src="../public/img/kopikita-logo.jpeg" alt="Logo KopiKita" class="receipt-logo">';
    echo '<h1>KopiKita</h1>';
    echo '<p style="text-align:center">' . kk_fr_h($tx['outlet_name']) . '</p>';
    echo '<p style="text-align:center">' . kk_fr_h((string)($tx['outlet_address'] ?? '')) . '</p>';
    echo '<div class="dash"></div>';
    echo '<p>Inv: ' . kk_fr_h($tx['invoice_no']) . '</p>';
    echo '<p>Tgl: ' . kk_fr_h($tx['created_at']) . '</p>';
    echo '<p>Kasir: ' . kk_fr_h($tx['cashier_name']) . '</p>';
    echo '<p>Plg: ' . kk_fr_h($tx['customer_name']) . '</p>';
    echo '<p>Bayar: ' . kk_fr_h(kk_ex_payment_label((string)$tx['payment_method'])) . '</p>';
    echo '<p>Status: ' . kk_fr_h(kk_ex_status_label((string)$tx['payment_status'])) . '</p>';
    echo '<div class="dash"></div><table>';
    foreach ($items as $item) {
        echo '<tr><td>' . kk_fr_h($item['name']) . '<br>' . (int)$item['quantity'] . ' × '
            . kk_fr_h(kk_fr_rp((float)$item['unit_price'])) . '</td><td class="right">'
            . kk_fr_h(kk_fr_rp((float)$item['subtotal'])) . '</td></tr>';
    }
    echo '</table><div class="dash"></div>';
    $voucher = trim((string)($tx['voucher_code'] ?? ''));
    if ($voucher !== '') {
        echo '<p>Voucher: ' . kk_fr_h($voucher) . '</p>';
    }
    echo '<p>Diskon: ' . kk_fr_h(kk_fr_rp((float)$tx['discount_amount'])) . '</p>';
    echo '<p><strong>Total: ' . kk_fr_h(kk_fr_rp((float)$tx['total_amount'])) . '</strong></p>';
    echo '<p>Diterima: ' . kk_fr_h(kk_fr_rp((float)$tx['cash_given'])) . '</p>';
    echo '<p>Kembali: ' . kk_fr_h(kk_fr_rp((float)$tx['change_due'])) . '</p>';
    if ((int)$tx['points_earned'] > 0) {
        echo '<p>Poin: +' . (int)$tx['points_earned'] . '</p>';
    }
    echo '<div class="dash"></div>';
    echo '<p style="text-align:center">Dicetak ' . kk_fr_h($printedAt) . '<br>' . kk_fr_h($printedBy) . '</p>';
    echo '<p style="text-align:center">Terima kasih.</p>';
    echo '</article></body></html>';
    exit;
}

$user = requireApiAuth([]);
$role = kk_fr_role($user);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    kk_fr_fail(405, 'Metode tidak diizinkan. Gunakan GET.');
}

$type = trim((string)($_GET['type'] ?? ''));
$allowedTypes = ['sales_pl', 'transactions', 'inventory', 'recipes_hpp', 'forecast', 'receipt'];
if (!in_array($type, $allowedTypes, true)) {
    kk_fr_fail(400, 'Parameter type tidak dikenali.');
}
if (!kk_ex_allowed($role, $type)) {
    kk_fr_fail(403, 'Forbidden: Peran Anda tidak dapat mengekspor laporan ini.');
}

try {
    $db = getDb();
    if ($type === 'receipt') {
        kk_ex_receipt($db, $user, $role);
    }

    $format = trim((string)($_GET['format'] ?? ''));
    if (!in_array($format, ['csv', 'xls', 'pdf_view'], true)) {
        kk_fr_fail(400, 'Parameter format harus csv, xls, atau pdf_view.');
    }

    $scope = kk_fr_scope($db, $user, $_GET['outlet_id'] ?? 'all');
    $range = kk_fr_date_range();
    $doc = match ($type) {
        'sales_pl' => kk_ex_sales($db, $scope, $range),
        'transactions' => kk_ex_transactions($db, $scope, $range),
        'inventory' => kk_ex_inventory($db, $scope, $range),
        'recipes_hpp' => kk_ex_recipes($db, $scope, $range),
        'forecast' => kk_ex_forecast($db, $scope),
        default => null,
    };
    if (!is_array($doc)) {
        kk_fr_fail(400, 'Jenis laporan tidak dapat dibuat.');
    }
    $doc['printed_at'] = kk_fr_now_label();
    $doc['printed_by'] = (string)($user['full_name'] ?? 'Pengguna');
    kk_ex_send_document($doc, $format, $type);
} catch (Throwable $e) {
    error_log('[KopiKita F11] ' . $e->getMessage());
    kk_fr_fail(500, 'Gagal menyiapkan laporan.');
}
