<?php
/**
 * F07 — Prediksi Kebutuhan Bahan Baku & Saran Restok Mingguan.
 * Fungsi di file ini juga dipakai api/export.php agar rumus restok tetap satu.
 * PHP Native 8.x, PDO prepared statements, tanpa library luar.
 */

require_once __DIR__ . '/../includes/auth.php';

function kk_fr_role(array $user): string
{
    return normalize_role((string)($user['role'] ?? ''));
}

function kk_fr_fail(int $status, string $message): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
    }
    http_response_code($status);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function kk_fr_h(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function kk_fr_rp(float $amount): string
{
    return 'Rp ' . number_format(round($amount, 0), 0, ',', '.');
}

function kk_fr_qty(float $amount): string
{
    $rounded = round($amount, 2);
    if (abs($rounded - round($rounded)) < 0.001) {
        return number_format((float)round($rounded), 0, ',', '.');
    }
    return number_format($rounded, 2, ',', '.');
}

function kk_fr_id_date(string $ymd): string
{
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $ymd);
    if (!$dt) {
        return $ymd;
    }
    $month = (int)$dt->format('n');
    return $dt->format('j') . ' ' . ($months[$month] ?? $dt->format('m')) . ' ' . $dt->format('Y');
}

function kk_fr_now_label(): string
{
    $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
    return $now->format('d/m/Y H:i') . ' WIB';
}

function kk_fr_db_today(PDO $db): string
{
    $row = $db->query('SELECT CURDATE() AS today')->fetch();
    $today = (string)($row['today'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $today)) {
        $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    }
    return $today;
}

function kk_fr_pick_int(mixed $value, array $allowed, int $default, string $name): int
{
    if ($value === null || $value === '') {
        return $default;
    }
    if (!preg_match('/^\d+$/', (string)$value)) {
        kk_fr_fail(400, 'Parameter ' . $name . ' tidak valid.');
    }
    $number = (int)$value;
    if (!in_array($number, $allowed, true)) {
        $list = implode(', ', $allowed);
        kk_fr_fail(400, 'Parameter ' . $name . ' harus salah satu dari: ' . $list . '.');
    }
    return $number;
}

function kk_fr_safety_pct(): float
{
    $raw = $_GET['safety_pct'] ?? null;
    if ($raw === null || $raw === '') {
        return 20.0;
    }
    if (!is_numeric((string)$raw)) {
        kk_fr_fail(400, 'Parameter safety_pct tidak valid.');
    }
    $number = (float)$raw;
    if ($number < 0 || $number > 100) {
        kk_fr_fail(400, 'Parameter safety_pct harus di antara 0 dan 100.');
    }
    return $number;
}

function kk_fr_outlet_name(PDO $db, int $outletId): ?string
{
    $stmt = $db->prepare('SELECT name FROM outlets WHERE id = ? AND is_active = 1');
    $stmt->execute([$outletId]);
    $row = $stmt->fetch();
    return $row ? (string)$row['name'] : null;
}

/**
 * Owner & akuntan boleh semua cabang atau satu outlet.
 * Peran cabang terkunci ke outlet sesi.
 *
 * @return array{mode:string,outlet_id:?int,outlet_name:string,locked:bool}
 */
function kk_fr_scope(PDO $db, array $user, mixed $requested): array
{
    $role = kk_fr_role($user);
    $global = in_array($role, ['owner', 'manajer_pusat', 'akuntan'], true);

    if (!$global) {
        $outletId = (int)($user['outlet_id'] ?? 0);
        if ($outletId <= 0) {
            kk_fr_fail(403, 'Akun cabang tidak memiliki outlet yang valid.');
        }
        $name = kk_fr_outlet_name($db, $outletId);
        if ($name === null) {
            kk_fr_fail(403, 'Cabang pada akun Anda tidak aktif atau tidak ditemukan.');
        }
        return [
            'mode' => 'one',
            'outlet_id' => $outletId,
            'outlet_name' => $name,
            'locked' => true,
        ];
    }

    $raw = trim((string)($requested ?? ''));
    if ($raw === '' || strtolower($raw) === 'all') {
        return [
            'mode' => 'all',
            'outlet_id' => null,
            'outlet_name' => 'Semua Cabang',
            'locked' => false,
        ];
    }
    if (!preg_match('/^\d+$/', $raw)) {
        kk_fr_fail(400, 'Parameter outlet_id tidak valid.');
    }
    $outletId = (int)$raw;
    $name = kk_fr_outlet_name($db, $outletId);
    if ($name === null) {
        kk_fr_fail(400, 'Cabang tidak ditemukan atau tidak aktif.');
    }
    return [
        'mode' => 'one',
        'outlet_id' => $outletId,
        'outlet_name' => $name,
        'locked' => false,
    ];
}

/**
 * @param array{mode:string,outlet_id:?int} $scope
 * @return array{start:string,end_exclusive:string,start_date:string,end_date:string,lookback_days:int}
 */
function kk_fr_usage_window(string $today, int $lookbackDays): array
{
    $end = DateTimeImmutable::createFromFormat('Y-m-d', $today);
    if (!$end) {
        kk_fr_fail(500, 'Tanggal basis data tidak dapat dibaca.');
    }
    $end = $end->setTime(0, 0, 0);
    $start = $end->modify('-' . ($lookbackDays - 1) . ' days');
    return [
        'start' => $start->format('Y-m-d H:i:s'),
        'end_exclusive' => $end->modify('+1 day')->format('Y-m-d H:i:s'),
        'start_date' => $start->format('Y-m-d'),
        'end_date' => $end->format('Y-m-d'),
        'lookback_days' => $lookbackDays,
    ];
}

/**
 * @param array{mode:string,outlet_id:?int,outlet_name:string,locked:bool} $scope
 * @param array{start:string,end_exclusive:string,start_date:string,end_date:string,lookback_days:int} $window
 * @return array<string,mixed>
 */
function kk_fr_restock_plan(PDO $db, array $scope, array $window, int $targetDays, float $safetyPct): array
{
    $stockSql = '
        SELECT
            o.id AS outlet_id,
            o.name AS outlet_name,
            i.id AS ingredient_id,
            i.sku,
            i.name AS ingredient_name,
            i.unit,
            i.cost_per_unit,
            i.min_stock_alert,
            COALESCE(os.current_stock, 0) AS current_stock
        FROM ingredients i
        CROSS JOIN outlets o
        LEFT JOIN outlet_stocks os ON os.ingredient_id = i.id AND os.outlet_id = o.id
        WHERE o.is_active = 1
    ';
    $stockParams = [];
    if ($scope['mode'] === 'one') {
        $stockSql .= ' AND o.id = ?';
        $stockParams[] = (int)$scope['outlet_id'];
    } elseif (hasOutletTypeColumn($db)) {
        $stockSql .= " AND o.type = 'cabang'";
    }
    $stockSql .= ' ORDER BY o.name ASC, i.name ASC';
    $stockStmt = $db->prepare($stockSql);
    $stockStmt->execute($stockParams);
    $stockRows = $stockStmt->fetchAll();

    $usageSql = '
        SELECT
            t.outlet_id,
            rb.ingredient_id,
            SUM(ti.quantity * rb.dosage) AS total_used
        FROM transactions t
        INNER JOIN transaction_items ti ON ti.transaction_id = t.id
        INNER JOIN recipes_bom rb ON rb.menu_id = ti.menu_id
        WHERE t.payment_status = \'paid\'
          AND t.transaction_status = \'completed\'
          AND t.created_at >= ?
          AND t.created_at < ?
    ';
    $usageParams = [$window['start'], $window['end_exclusive']];
    if ($scope['mode'] === 'one') {
        $usageSql .= ' AND t.outlet_id = ?';
        $usageParams[] = (int)$scope['outlet_id'];
    }
    $usageSql .= ' GROUP BY t.outlet_id, rb.ingredient_id';
    $usageStmt = $db->prepare($usageSql);
    $usageStmt->execute($usageParams);

    $usageMap = [];
    foreach ($usageStmt->fetchAll() as $usageRow) {
        $key = (int)$usageRow['outlet_id'] . ':' . (int)$usageRow['ingredient_id'];
        $usageMap[$key] = (float)$usageRow['total_used'];
    }

    $lookback = (int)$window['lookback_days'];
    $items = [];
    foreach ($stockRows as $row) {
        $key = (int)$row['outlet_id'] . ':' . (int)$row['ingredient_id'];
        $totalUsed = (float)($usageMap[$key] ?? 0);
        $average = $lookback > 0 ? $totalUsed / $lookback : 0.0;
        $stock = (float)$row['current_stock'];
        $minAlert = (float)$row['min_stock_alert'];
        $costPerUnit = (float)$row['cost_per_unit'];

        if ($average <= 0.0000001) {
            $daysRaw = 999.0;
            $daysOut = 999.0;
            $supplyLabel = 'Aman';
        } else {
            $daysRaw = $stock / $average;
            $daysOut = round($daysRaw, 2);
            $supplyLabel = kk_fr_qty($daysOut) . ' hari';
        }

        $projected = $average * $targetDays * (1 + ($safetyPct / 100));
        $restock = max(0.0, $projected - $stock);
        $estimated = $restock * $costPerUnit;

        $belowMin = $stock <= $minAlert;
        $runsOutSoon = $average > 0 && $daysRaw <= 3;
        if ($belowMin || $runsOutSoon) {
            $priority = 'kritis';
            if ($belowMin && $runsOutSoon) {
                $reason = 'Stok di bawah minimum dan perkiraan habis dalam 3 hari';
            } elseif ($belowMin) {
                $reason = 'Stok menyentuh atau di bawah minimum';
            } else {
                $reason = 'Perkiraan habis dalam 3 hari';
            }
        } elseif ($average > 0 && $daysRaw <= 7) {
            $priority = 'segera';
            $reason = 'Perkiraan habis dalam 7 hari';
        } else {
            $priority = 'aman';
            $reason = 'Stok mencukupi jendela target';
        }

        $items[] = [
            'outlet_id' => (int)$row['outlet_id'],
            'outlet_name' => (string)$row['outlet_name'],
            'ingredient_id' => (int)$row['ingredient_id'],
            'sku' => (string)$row['sku'],
            'name' => (string)$row['ingredient_name'],
            'unit' => (string)$row['unit'],
            'cost_per_unit' => round($costPerUnit, 4),
            'min_stock_alert' => round($minAlert, 2),
            'current_stock' => round($stock, 2),
            'total_used' => round($totalUsed, 4),
            'avg_daily_usage' => round($average, 4),
            'days_of_supply' => $daysOut,
            'supply_label' => $supplyLabel,
            'projected_need' => round($projected, 4),
            'recommended_restock' => round($restock, 4),
            'estimated_cost' => round($estimated, 2),
            'priority' => $priority,
            'priority_reason' => $reason,
        ];
    }

    $rank = ['kritis' => 0, 'segera' => 1, 'aman' => 2];
    usort($items, static function (array $a, array $b) use ($rank): int {
        $byPriority = ($rank[$a['priority']] ?? 9) <=> ($rank[$b['priority']] ?? 9);
        if ($byPriority !== 0) {
            return $byPriority;
        }
        $byDays = $a['days_of_supply'] <=> $b['days_of_supply'];
        if ($byDays !== 0) {
            return $byDays;
        }
        return [$a['outlet_name'], $a['name']] <=> [$b['outlet_name'], $b['name']];
    });

    $critical = 0;
    $costSum = 0.0;
    $fastest = null;
    foreach ($items as $item) {
        if ($item['priority'] === 'kritis') {
            $critical++;
        }
        $costSum += (float)$item['estimated_cost'];
        if ((float)$item['avg_daily_usage'] > 0) {
            if ($fastest === null || (float)$item['days_of_supply'] < (float)$fastest['days_of_supply']) {
                $fastest = $item;
            }
        }
    }

    return [
        'meta' => [
            'lookback_days' => $lookback,
            'target_days' => $targetDays,
            'safety_pct' => $safetyPct,
            'window_start' => $window['start_date'],
            'window_end' => $window['end_date'],
            'outlet_id' => $scope['outlet_id'],
            'outlet_name' => $scope['outlet_name'],
            'outlet_locked' => $scope['locked'],
        ],
        'summary' => [
            'total_ingredients' => count($items),
            'critical_restock' => $critical,
            'estimated_cost' => round($costSum, 2),
            'fastest_deplete' => $fastest ? [
                'name' => $fastest['name'],
                'sku' => $fastest['sku'],
                'unit' => $fastest['unit'],
                'outlet_name' => $fastest['outlet_name'],
                'days_of_supply' => $fastest['days_of_supply'],
                'supply_label' => $fastest['supply_label'],
            ] : null,
        ],
        'items' => $items,
    ];
}

/**
 * @param array{mode:string,outlet_id:?int,outlet_name:string,locked:bool} $scope
 * @param array{start:string,end_exclusive:string,start_date:string,end_date:string,lookback_days:int} $window
 * @return array<string,mixed>
 */
function kk_fr_trend_summary(PDO $db, array $scope, array $window): array
{
    $sql = '
        SELECT
            DATE(t.created_at) AS usage_date,
            i.id AS ingredient_id,
            i.sku,
            i.name AS ingredient_name,
            i.unit,
            SUM(ti.quantity * rb.dosage) AS used_qty
        FROM transactions t
        INNER JOIN transaction_items ti ON ti.transaction_id = t.id
        INNER JOIN recipes_bom rb ON rb.menu_id = ti.menu_id
        INNER JOIN ingredients i ON i.id = rb.ingredient_id
        WHERE t.payment_status = \'paid\'
          AND t.transaction_status = \'completed\'
          AND t.created_at >= ?
          AND t.created_at < ?
    ';
    $params = [$window['start'], $window['end_exclusive']];
    if ($scope['mode'] === 'one') {
        $sql .= ' AND t.outlet_id = ?';
        $params[] = (int)$scope['outlet_id'];
    }
    $sql .= ' GROUP BY DATE(t.created_at), i.id, i.sku, i.name, i.unit';
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $dates = [];
    $cursor = DateTimeImmutable::createFromFormat('Y-m-d', $window['start_date']);
    $last = DateTimeImmutable::createFromFormat('Y-m-d', $window['end_date']);
    if ($cursor && $last) {
        $cursor = $cursor->setTime(0, 0, 0);
        $last = $last->setTime(0, 0, 0);
        while ($cursor <= $last) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }
    }

    $bucket = [];
    foreach ($rows as $row) {
        $id = (int)$row['ingredient_id'];
        if (!isset($bucket[$id])) {
            $bucket[$id] = [
                'ingredient_id' => $id,
                'sku' => (string)$row['sku'],
                'name' => (string)$row['ingredient_name'],
                'unit' => (string)$row['unit'],
                'total_used' => 0.0,
                'by_date' => [],
            ];
        }
        $used = (float)$row['used_qty'];
        $day = (string)$row['usage_date'];
        $bucket[$id]['total_used'] += $used;
        $bucket[$id]['by_date'][$day] = ($bucket[$id]['by_date'][$day] ?? 0) + $used;
    }

    uasort($bucket, static function (array $a, array $b): int {
        return $b['total_used'] <=> $a['total_used'];
    });
    $top = array_slice(array_values($bucket), 0, 5);
    $series = [];
    foreach ($top as $item) {
        $daily = [];
        foreach ($dates as $day) {
            $daily[] = [
                'date' => $day,
                'used' => round((float)($item['by_date'][$day] ?? 0), 4),
            ];
        }
        $series[] = [
            'ingredient_id' => $item['ingredient_id'],
            'sku' => $item['sku'],
            'name' => $item['name'],
            'unit' => $item['unit'],
            'total_used' => round((float)$item['total_used'], 4),
            'daily' => $daily,
        ];
    }

    return [
        'meta' => [
            'lookback_days' => (int)$window['lookback_days'],
            'window_start' => $window['start_date'],
            'window_end' => $window['end_date'],
            'outlet_id' => $scope['outlet_id'],
            'outlet_name' => $scope['outlet_name'],
            'outlet_locked' => $scope['locked'],
        ],
        'top_ingredients' => $series,
    ];
}

function kk_fr_forecast_params(): array
{
    return [
        'lookback_days' => kk_fr_pick_int($_GET['lookback_days'] ?? null, [7, 14, 30], 14, 'lookback_days'),
        'target_days' => kk_fr_pick_int($_GET['target_days'] ?? null, [7, 14], 7, 'target_days'),
        'safety_pct' => kk_fr_safety_pct(),
    ];
}

/**
 * @return array{start_date:string,end_date:string,start:string,end_exclusive:string,label:string}
 */
function kk_fr_date_range(): array
{
    $startRaw = trim((string)($_GET['start_date'] ?? ''));
    $endRaw = trim((string)($_GET['end_date'] ?? ''));
    if ($startRaw === '' && $endRaw === '') {
        $today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        $startRaw = $today;
        $endRaw = $today;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startRaw) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endRaw)) {
        kk_fr_fail(400, 'start_date dan end_date harus berformat YYYY-MM-DD.');
    }
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $startRaw);
    $end = DateTimeImmutable::createFromFormat('!Y-m-d', $endRaw);
    $startOk = $start && $start->format('Y-m-d') === $startRaw;
    $endOk = $end && $end->format('Y-m-d') === $endRaw;
    if (!$startOk || !$endOk) {
        kk_fr_fail(400, 'Tanggal periode tidak valid.');
    }
    if ($start > $end) {
        kk_fr_fail(400, 'start_date tidak boleh lebih besar dari end_date.');
    }
    $span = (int)$start->diff($end)->days;
    if ($span > 366) {
        kk_fr_fail(400, 'Periode laporan maksimal 366 hari.');
    }
    return [
        'start_date' => $startRaw,
        'end_date' => $endRaw,
        'start' => $start->format('Y-m-d 00:00:00'),
        'end_exclusive' => $end->modify('+1 day')->format('Y-m-d 00:00:00'),
        'label' => kk_fr_id_date($startRaw) . ' – ' . kk_fr_id_date($endRaw),
    ];
}

function kk_fr_handle_forecast_request(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        kk_fr_fail(405, 'Metode tidak diizinkan. Gunakan GET.');
    }

    $user = requireApiAuth([]);
    $role = kk_fr_role($user);
    if (!in_array($role, ['owner', 'manajer_pusat', 'akuntan', 'manajer', 'staff_gudang'], true)) {
        kk_fr_fail(403, 'Forbidden: Kasir dan barista tidak memiliki akses prediksi bahan baku.');
    }

    $action = trim((string)($_GET['action'] ?? 'restock_plan'));
    if (!in_array($action, ['restock_plan', 'trend_summary'], true)) {
        kk_fr_fail(400, 'Parameter action tidak dikenali.');
    }

    try {
        $db = getDb();
        $scope = kk_fr_scope($db, $user, $_GET['outlet_id'] ?? 'all');
        $params = kk_fr_forecast_params();
        $window = kk_fr_usage_window(kk_fr_db_today($db), $params['lookback_days']);

        if ($action === 'trend_summary') {
            $payload = kk_fr_trend_summary($db, $scope, $window);
        } else {
            $payload = kk_fr_restock_plan($db, $scope, $window, $params['target_days'], $params['safety_pct']);
        }
        $payload['actor'] = [
            'role' => $role,
            'full_name' => (string)($user['full_name'] ?? ''),
        ];
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        error_log('[KopiKita F07] ' . $e->getMessage());
        kk_fr_fail(500, 'Gagal menghitung prediksi bahan baku.');
    }
}

$kkForecastDirect = realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
$kkForecastSelf = realpath(__FILE__);
if ($kkForecastDirect !== false && $kkForecastSelf !== false && $kkForecastDirect === $kkForecastSelf) {
    kk_fr_handle_forecast_request();
}
