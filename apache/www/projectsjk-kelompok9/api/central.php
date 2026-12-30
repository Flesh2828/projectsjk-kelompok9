<?php
/**
 * API Operasional Pusat (Head Office / HQ) & Distribusi Stok Pusat <-> Cabang
 * KopiKita - PHP Native 8.x, PDO prepared statements, MariaDB
 *
 * Hak akses RBAC ketat:
 * - owner         : Penuh (Dashboard Pusat, Stok HQ, Transfer, Master Cabang & seluruh akun).
 * - manajer_pusat : Penuh kecuali kelola akun owner/manajer_pusat/gudang_pusat/akuntan.
 * - gudang_pusat  : Stok HQ, pantau stok kritis cabang, approve/kirim/tolak transfer.
 *                   TIDAK boleh akses kelola user atau Laba-Rugi.
 * - akuntan       : READ-ONLY untuk ringkasan Pusat, stok HQ, log HQ, transfer, dan daftar cabang/staf.
 * - manajer / staff_gudang cabang : Terkunci ke outlet_id sesi. Request restok, batal request miliknya,
 *                                   dan konfirmasi Barang Diterima (in_transit -> received).
 * - kasir / barista : Ditolak (403 Forbidden).
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../includes/auth.php';

$authUser = requireApiAuth(['owner', 'manajer_pusat', 'gudang_pusat', 'akuntan', 'manajer', 'staff_gudang']);
$role = normalize_role((string)($authUser['role'] ?? ''));
$userId = (int)($authUser['id'] ?? 0);
$userOutletId = !empty($authUser['outlet_id']) ? (int)$authUser['outlet_id'] : null;

$isOwner = ($role === 'owner');
$isManajerPusat = ($role === 'manajer_pusat');
$isGudangPusat = ($role === 'gudang_pusat');
$isAkuntan = ($role === 'akuntan');
$isBranchRole = in_array($role, ['manajer', 'staff_gudang'], true);
$canManageHq = in_array($role, ['owner', 'manajer_pusat', 'gudang_pusat'], true);
$canViewOverview = in_array($role, ['owner', 'manajer_pusat', 'gudang_pusat', 'akuntan'], true);
$canViewFinance = in_array($role, ['owner', 'manajer_pusat', 'akuntan'], true);
$canManageStaff = in_array($role, ['owner', 'manajer_pusat'], true);

if ($isBranchRole && ($userOutletId === null || $userOutletId <= 0)) {
    http_response_code(403);
    echo json_encode(['error' => 'Akun cabang Anda belum terhubung ke outlet_id yang valid.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$db = getDb();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = trim((string)($_GET['action'] ?? ''));

function centralRespond(int $status, array $payload): never
{
    global $db;
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function centralRequireMethod(string $expected): void
{
    $actual = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($actual !== $expected) {
        header('Allow: ' . $expected);
        centralRespond(405, ['error' => "Metode request tidak diizinkan. Gunakan {$expected}."]);
    }
}

function centralReadBody(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        centralRespond(400, ['error' => 'Body request harus berupa JSON object yang valid.']);
    }
    return $decoded;
}

function centralHasTable(PDO $db, string $tableName): bool
{
    static $cache = [];
    if (array_key_exists($tableName, $cache)) {
        return $cache[$tableName];
    }
    try {
        $stmt = $db->prepare('
            SELECT 1
            FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = ?
            LIMIT 1
        ');
        $stmt->execute([$tableName]);
        $cache[$tableName] = (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log("[KopiKita Central Schema] Gagal memeriksa tabel {$tableName}: " . $e->getMessage());
        throw $e;
    }
    return $cache[$tableName];
}

function centralRequireSchemaReady(PDO $db): int
{
    $missing = [];
    if (!hasOutletTypeColumn($db)) {
        $missing[] = 'kolom outlets.type';
    }
    foreach (['stock_transfers', 'stock_transfer_items', 'central_stock_logs'] as $tbl) {
        if (!centralHasTable($db, $tbl)) {
            $missing[] = "tabel {$tbl}";
        }
    }
    if (!empty($missing)) {
        centralRespond(503, [
            'error' => 'Skema Pusat (HQ) belum lengkap (belum ditemukan: ' . implode(', ', $missing) . '). Jalankan migrasi database/migrations/03_central_hq.sql terlebih dahulu.',
        ]);
    }

    $hqId = getHqOutletId($db);
    if ($hqId === null || $hqId <= 0) {
        centralRespond(503, [
            'error' => "Entitas 'KopiKita HQ (Pusat)' dengan type='pusat' belum ditemukan di tabel outlets.",
        ]);
    }

    return $hqId;
}

function centralSafeAuditLog(
    PDO $db,
    array $user,
    string $actionType,
    string $targetTable,
    ?int $targetId,
    ?int $outletId,
    ?array $before,
    ?array $after,
    string $reason
): void {
    if (!centralHasTable($db, 'audit_logs')) {
        return;
    }
    try {
        $stmt = $db->prepare('
            INSERT INTO audit_logs (
                outlet_id, user_id, username, user_role,
                action_type, target_table, target_id,
                before_data, after_data, reason
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            $outletId,
            (int)($user['id'] ?? 0),
            (string)($user['username'] ?? $user['full_name'] ?? 'unknown'),
            normalize_role((string)($user['role'] ?? '')),
            $actionType,
            $targetTable,
            $targetId,
            $before !== null ? json_encode($before, JSON_UNESCAPED_UNICODE) : null,
            $after !== null ? json_encode($after, JSON_UNESCAPED_UNICODE) : null,
            $reason,
        ]);
    } catch (Throwable $e) {
        error_log('[KopiKita Central Audit] ' . $e->getMessage());
    }
}

function centralGenerateTransferCode(PDO $db): string
{
    $datePart = date('Ymd');
    $prefix = "TRF-{$datePart}-";
    $stmt = $db->prepare('SELECT transfer_code FROM stock_transfers WHERE transfer_code LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();

    $nextSeq = 1;
    if (is_string($last) && str_starts_with($last, $prefix)) {
        $suffix = substr($last, strlen($prefix));
        if (ctype_digit($suffix)) {
            $nextSeq = (int)$suffix + 1;
        }
    }

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $candidate = $prefix . sprintf('%03d', $nextSeq + $attempt);
        $chk = $db->prepare('SELECT 1 FROM stock_transfers WHERE transfer_code = ? LIMIT 1');
        $chk->execute([$candidate]);
        if (!$chk->fetchColumn()) {
            return $candidate;
        }
    }

    return $prefix . random_int(100, 999) . '-' . substr((string)time(), -3);
}

function centralNormalizeItems(mixed $rawItems): array
{
    if (!is_array($rawItems) || empty($rawItems)) {
        centralRespond(400, ['error' => 'Daftar bahan baku transfer wajib diisi (minimal 1 item).']);
    }

    $merged = [];
    foreach ($rawItems as $row) {
        if (!is_array($row)) {
            continue;
        }
        $ingId = (int)($row['ingredient_id'] ?? 0);
        $qty = isset($row['qty']) ? (float)$row['qty'] : (float)($row['qty_requested'] ?? $row['qty_sent'] ?? 0);
        $note = trim((string)($row['item_note'] ?? $row['note'] ?? ''));

        if ($ingId <= 0 || !is_finite($qty) || $qty <= 0) {
            centralRespond(400, ['error' => 'Setiap item transfer wajib memiliki bahan baku valid dan jumlah > 0.']);
        }
        if (mb_strlen($note) > 250) {
            $note = mb_substr($note, 0, 250);
        }

        if (isset($merged[$ingId])) {
            $merged[$ingId]['qty'] += $qty;
            if ($note !== '' && $merged[$ingId]['item_note'] === '') {
                $merged[$ingId]['item_note'] = $note;
            }
        } else {
            $merged[$ingId] = [
                'ingredient_id' => $ingId,
                'qty' => round($qty, 2),
                'item_note' => $note !== '' ? $note : null,
            ];
        }
    }

    if (empty($merged)) {
        centralRespond(400, ['error' => 'Daftar bahan baku transfer tidak valid.']);
    }

    return array_values($merged);
}

function centralMapRoleToDbEnum(string $roleInput): ?string
{
    return match (strtolower(trim($roleInput))) {
        'owner' => 'owner',
        'manajer_pusat', 'central_manager', 'hq_manager' => 'manajer_pusat',
        'gudang_pusat', 'central_warehouse', 'hq_warehouse' => 'gudang_pusat',
        'manajer', 'manager' => 'manager',
        'kasir', 'cashier' => 'cashier',
        'barista' => 'barista',
        'staff_gudang', 'staf_gudang', 'warehouse' => 'warehouse',
        'akuntan', 'accountant', 'auditor' => 'accountant',
        default => null,
    };
}

function centralIsValidBranchOutlet(PDO $db, int $outletId): bool
{
    $stmt = $db->prepare("SELECT id FROM outlets WHERE id = ? AND is_active = 1 AND type = 'cabang' LIMIT 1");
    $stmt->execute([$outletId]);
    return (bool)$stmt->fetchColumn();
}

function centralLockAndGetStock(PDO $db, int $outletId, int $ingredientId): float
{
    $ensure = $db->prepare('
        INSERT INTO outlet_stocks (outlet_id, ingredient_id, current_stock)
        VALUES (?, ?, 0)
        ON DUPLICATE KEY UPDATE id = id
    ');
    $ensure->execute([$outletId, $ingredientId]);

    $lock = $db->prepare('
        SELECT current_stock
        FROM outlet_stocks
        WHERE outlet_id = ? AND ingredient_id = ?
        FOR UPDATE
    ');
    $lock->execute([$outletId, $ingredientId]);
    $val = $lock->fetchColumn();
    return $val !== false ? (float)$val : 0.0;
}

function centralFetchIngredientMeta(PDO $db, array $ingredientIds): array
{
    if (empty($ingredientIds)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($ingredientIds), '?'));
    $stmt = $db->prepare("SELECT id, sku, name, unit, cost_per_unit, min_stock_alert FROM ingredients WHERE id IN ({$placeholders})");
    $stmt->execute(array_values($ingredientIds));
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(int)$row['id']] = $row;
    }
    return $map;
}

$hqOutletId = centralRequireSchemaReady($db);

try {
    // =========================================================================
    // 1. GET ?action=overview — KPI Pusat & Matriks Performa Cabang Ritel
    // =========================================================================
    if ($action === 'overview') {
        centralRequireMethod('GET');
        if (!$canViewOverview) {
            centralRespond(403, ['error' => 'Akses ditolak: Ringkasan Pusat hanya untuk manajemen HQ dan Akuntan.']);
        }

        // Valuasi & total SKU Gudang Pusat
        $hqStatsStmt = $db->prepare('
            SELECT
                COUNT(i.id) AS total_skus,
                COALESCE(SUM(COALESCE(os.current_stock, 0) * i.cost_per_unit), 0) AS hq_valuation,
                COALESCE(SUM(CASE WHEN COALESCE(os.current_stock, 0) <= i.min_stock_alert THEN 1 ELSE 0 END), 0) AS hq_critical_count
            FROM ingredients i
            LEFT JOIN outlet_stocks os ON os.ingredient_id = i.id AND os.outlet_id = ?
        ');
        $hqStatsStmt->execute([$hqOutletId]);
        $hqStats = $hqStatsStmt->fetch() ?: ['total_skus' => 0, 'hq_valuation' => 0, 'hq_critical_count' => 0];

        // Hitung transfer status
        $trfStatsStmt = $db->query("
            SELECT
                SUM(CASE WHEN status = 'requested' THEN 1 ELSE 0 END) AS requested_count,
                SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END) AS in_transit_count,
                SUM(CASE WHEN status = 'received' THEN 1 ELSE 0 END) AS received_count
            FROM stock_transfers
        ");
        $trfStats = $trfStatsStmt->fetch() ?: [];

        // Daftar cabang ritel aktif (type = 'cabang')
        $branches = $db->query("
            SELECT id, code, name, address, phone
            FROM outlets
            WHERE is_active = 1 AND type = 'cabang'
            ORDER BY id ASC
        ")->fetchAll();

        // Stok kritis per cabang
        $critStmt = $db->query("
            SELECT
                o.id AS outlet_id,
                COUNT(CASE WHEN COALESCE(os.current_stock, 0) <= i.min_stock_alert THEN 1 END) AS critical_count
            FROM outlets o
            CROSS JOIN ingredients i
            LEFT JOIN outlet_stocks os ON os.outlet_id = o.id AND os.ingredient_id = i.id
            WHERE o.is_active = 1 AND o.type = 'cabang'
            GROUP BY o.id
        ");
        $critMap = [];
        foreach ($critStmt->fetchAll() as $r) {
            $critMap[(int)$r['outlet_id']] = (int)$r['critical_count'];
        }

        // Transfer pending / in_transit per cabang
        $trfByBranchStmt = $db->query("
            SELECT
                to_outlet_id AS outlet_id,
                SUM(CASE WHEN status = 'requested' THEN 1 ELSE 0 END) AS pending_requests,
                SUM(CASE WHEN status = 'in_transit' THEN 1 ELSE 0 END) AS in_transit_count
            FROM stock_transfers
            GROUP BY to_outlet_id
        ");
        $trfBranchMap = [];
        foreach ($trfByBranchStmt->fetchAll() as $r) {
            $trfBranchMap[(int)$r['outlet_id']] = [
                'pending_requests' => (int)$r['pending_requests'],
                'in_transit_count' => (int)$r['in_transit_count'],
            ];
        }

        // Performa transaksi (hari ini & akumulasi) — disembunyikan untuk gudang_pusat
        $salesMap = [];
        if ($canViewFinance) {
            $salesStmt = $db->query("
                SELECT
                    o.id AS outlet_id,
                    COUNT(CASE WHEN DATE(t.created_at) = CURDATE() THEN 1 END) AS today_transactions,
                    COALESCE(SUM(CASE WHEN DATE(t.created_at) = CURDATE() THEN t.total_amount ELSE 0 END), 0) AS today_omzet,
                    COUNT(t.id) AS total_transactions,
                    COALESCE(SUM(t.total_amount), 0) AS total_omzet
                FROM outlets o
                LEFT JOIN transactions t
                    ON t.outlet_id = o.id
                   AND t.transaction_status = 'completed'
                   AND t.payment_status = 'paid'
                WHERE o.is_active = 1 AND o.type = 'cabang'
                GROUP BY o.id
            ");
            foreach ($salesStmt->fetchAll() as $r) {
                $salesMap[(int)$r['outlet_id']] = $r;
            }
        }

        $totalBranchCritical = 0;
        $branchMatrix = [];
        foreach ($branches as $b) {
            $bId = (int)$b['id'];
            $crit = $critMap[$bId] ?? 0;
            $totalBranchCritical += $crit;
            $tb = $trfBranchMap[$bId] ?? ['pending_requests' => 0, 'in_transit_count' => 0];
            $sm = $salesMap[$bId] ?? null;

            $branchMatrix[] = [
                'id' => $bId,
                'code' => (string)$b['code'],
                'name' => (string)$b['name'],
                'critical_count' => $crit,
                'pending_requests' => $tb['pending_requests'],
                'in_transit_count' => $tb['in_transit_count'],
                'today_transactions' => $canViewFinance ? (int)($sm['today_transactions'] ?? 0) : null,
                'today_omzet' => $canViewFinance ? (float)($sm['today_omzet'] ?? 0) : null,
                'total_transactions' => $canViewFinance ? (int)($sm['total_transactions'] ?? 0) : null,
                'total_omzet' => $canViewFinance ? (float)($sm['total_omzet'] ?? 0) : null,
            ];
        }

        $hqRow = $db->prepare('SELECT id, code, name, address, phone FROM outlets WHERE id = ? LIMIT 1');
        $hqRow->execute([$hqOutletId]);

        centralRespond(200, [
            'hq_outlet' => $hqRow->fetch(),
            'can_view_finance' => $canViewFinance,
            'kpi' => [
                'total_skus' => (int)$hqStats['total_skus'],
                'hq_valuation' => (float)$hqStats['hq_valuation'],
                'hq_critical_count' => (int)$hqStats['hq_critical_count'],
                'requested_count' => (int)($trfStats['requested_count'] ?? 0),
                'in_transit_count' => (int)($trfStats['in_transit_count'] ?? 0),
                'received_count' => (int)($trfStats['received_count'] ?? 0),
                'total_branch_critical' => $totalBranchCritical,
            ],
            'branches' => $branchMatrix,
        ]);
    }

    // =========================================================================
    // 2. GET ?action=hq_stock — Stok Gudang Pusat + Perbandingan Tiap Cabang
    // =========================================================================
    if ($action === 'hq_stock') {
        centralRequireMethod('GET');
        if (!$canViewOverview) {
            centralRespond(403, ['error' => 'Akses ditolak: Data stok Gudang Pusat hanya untuk HQ dan Akuntan.']);
        }

        $hqStmt = $db->prepare('SELECT id, code, name FROM outlets WHERE id = ? LIMIT 1');
        $hqStmt->execute([$hqOutletId]);
        $hqOutlet = $hqStmt->fetch();

        $branches = $db->query("
            SELECT id, code, name
            FROM outlets
            WHERE is_active = 1 AND type = 'cabang'
            ORDER BY id ASC
        ")->fetchAll();

        $ingredients = $db->query('
            SELECT id, sku, name, unit, cost_per_unit, min_stock_alert
            FROM ingredients
            ORDER BY name ASC
        ')->fetchAll();

        $stocksRaw = $db->query('
            SELECT outlet_id, ingredient_id, current_stock
            FROM outlet_stocks
        ')->fetchAll();

        $stockMatrix = [];
        foreach ($stocksRaw as $sr) {
            $stockMatrix[(int)$sr['ingredient_id']][(int)$sr['outlet_id']] = (float)$sr['current_stock'];
        }

        $items = [];
        foreach ($ingredients as $ing) {
            $ingId = (int)$ing['id'];
            $minAlert = (float)$ing['min_stock_alert'];
            $cost = (float)$ing['cost_per_unit'];
            $hqStock = (float)($stockMatrix[$ingId][$hqOutletId] ?? 0.0);

            $branchStocks = [];
            foreach ($branches as $b) {
                $bId = (int)$b['id'];
                $bStock = (float)($stockMatrix[$ingId][$bId] ?? 0.0);
                $branchStocks[(string)$bId] = [
                    'current_stock' => $bStock,
                    'is_critical' => $bStock <= $minAlert,
                ];
            }

            $items[] = [
                'ingredient_id' => $ingId,
                'sku' => (string)$ing['sku'],
                'name' => (string)$ing['name'],
                'unit' => (string)$ing['unit'],
                'cost_per_unit' => $cost,
                'min_stock_alert' => $minAlert,
                'hq_stock' => $hqStock,
                'hq_valuation' => round($hqStock * $cost, 2),
                'hq_is_critical' => $hqStock <= $minAlert,
                'branches' => $branchStocks,
            ];
        }

        centralRespond(200, [
            'hq_outlet' => $hqOutlet,
            'branches' => $branches,
            'items' => $items,
        ]);
    }

    // =========================================================================
    // 3. GET ?action=branch_ingredients — Daftar Bahan + Stok Cabang & HQ
    //    (Membantu tombol "Ambil Bahan Kritis Cabang" saat request/kirim stok)
    // =========================================================================
    if ($action === 'branch_ingredients') {
        centralRequireMethod('GET');
        $targetOutletId = $isBranchRole ? (int)$userOutletId : (int)($_GET['outlet_id'] ?? 0);
        if ($targetOutletId <= 0 || !centralIsValidBranchOutlet($db, $targetOutletId)) {
            centralRespond(400, ['error' => 'Pilih cabang ritel tujuan yang valid.']);
        }

        $stmt = $db->prepare('
            SELECT
                i.id AS ingredient_id,
                i.sku,
                i.name,
                i.unit,
                i.cost_per_unit,
                i.min_stock_alert,
                COALESCE(os_b.current_stock, 0) AS branch_stock,
                COALESCE(os_hq.current_stock, 0) AS hq_stock
            FROM ingredients i
            LEFT JOIN outlet_stocks os_b ON os_b.ingredient_id = i.id AND os_b.outlet_id = ?
            LEFT JOIN outlet_stocks os_hq ON os_hq.ingredient_id = i.id AND os_hq.outlet_id = ?
            ORDER BY (COALESCE(os_b.current_stock, 0) <= i.min_stock_alert) DESC, i.name ASC
        ');
        $stmt->execute([$targetOutletId, $hqOutletId]);

        $rows = [];
        foreach ($stmt->fetchAll() as $r) {
            $minAlert = (float)$r['min_stock_alert'];
            $bStock = (float)$r['branch_stock'];
            $isCrit = $bStock <= $minAlert;
            // Saran isi ulang realistis: tutup kekurangan hingga 3x batas aman
            $suggested = $isCrit ? max($minAlert * 3 - $bStock, $minAlert) : $minAlert;

            $rows[] = [
                'ingredient_id' => (int)$r['ingredient_id'],
                'sku' => (string)$r['sku'],
                'name' => (string)$r['name'],
                'unit' => (string)$r['unit'],
                'cost_per_unit' => (float)$r['cost_per_unit'],
                'min_stock_alert' => $minAlert,
                'branch_stock' => $bStock,
                'hq_stock' => (float)$r['hq_stock'],
                'is_critical' => $isCrit,
                'suggested_qty' => round($suggested, 2),
            ];
        }

        centralRespond(200, [
            'outlet_id' => $targetOutletId,
            'items' => $rows,
        ]);
    }

    // =========================================================================
    // 4. POST ?action=hq_stock_adjust — Barang Masuk Supplier / Opname HQ
    // =========================================================================
    if ($action === 'hq_stock_adjust') {
        centralRequireMethod('POST');
        if (!$canManageHq) {
            centralRespond(403, ['error' => 'Hanya Owner, Manajer Pusat, atau Gudang Pusat yang boleh mengubah stok HQ.']);
        }

        $body = centralReadBody();
        $mode = trim((string)($body['mode'] ?? 'supplier_in'));
        $ingredientId = (int)($body['ingredient_id'] ?? 0);
        $notes = trim((string)($body['notes'] ?? ''));
        $referenceCode = trim((string)($body['reference_code'] ?? ''));
        $newCost = (isset($body['new_cost_per_unit']) && $body['new_cost_per_unit'] !== '')
            ? (float)$body['new_cost_per_unit']
            : null;

        if (!in_array($mode, ['supplier_in', 'opname_adjust'], true)) {
            centralRespond(400, ['error' => 'Mode penyesuaian harus supplier_in atau opname_adjust.']);
        }
        if ($ingredientId <= 0) {
            centralRespond(400, ['error' => 'Bahan baku wajib dipilih.']);
        }
        if ($newCost !== null && ($newCost <= 0 || !is_finite($newCost))) {
            centralRespond(400, ['error' => 'Harga beli baru per unit harus > 0.']);
        }

        $ingMetaMap = centralFetchIngredientMeta($db, [$ingredientId]);
        if (!isset($ingMetaMap[$ingredientId])) {
            centralRespond(404, ['error' => 'Bahan baku tidak ditemukan.']);
        }
        $ingMeta = $ingMetaMap[$ingredientId];

        $db->beginTransaction();

        $beforeStock = centralLockAndGetStock($db, $hqOutletId, $ingredientId);
        $afterStock = $beforeStock;
        $qtyChange = 0.0;

        if ($mode === 'supplier_in') {
            $qty = isset($body['qty']) ? (float)$body['qty'] : 0.0;
            if (!is_finite($qty) || $qty <= 0) {
                centralRespond(400, ['error' => 'Jumlah barang masuk supplier harus > 0.']);
            }
            $qtyChange = round($qty, 2);
            $afterStock = round($beforeStock + $qtyChange, 2);
            if ($referenceCode === '') {
                $referenceCode = 'PO-HQ-' . date('Ymd') . '-' . random_int(100, 999);
            }
            if ($notes === '') {
                $notes = 'Barang masuk dari supplier ke Gudang Pusat';
            }
        } else {
            if (!isset($body['new_stock']) || !is_numeric((string)$body['new_stock'])) {
                centralRespond(400, ['error' => 'Stok fisik hasil opname wajib berupa angka valid.']);
            }
            $targetStock = (float)$body['new_stock'];
            if (!is_finite($targetStock) || $targetStock < 0) {
                centralRespond(400, ['error' => 'Stok HQ tidak boleh negatif.']);
            }
            $afterStock = round($targetStock, 2);
            $qtyChange = round($afterStock - $beforeStock, 2);
            if ($referenceCode === '') {
                $referenceCode = 'OPN-HQ-' . date('Ymd') . '-' . random_int(100, 999);
            }
            if ($notes === '') {
                $notes = 'Penyesuaian stok opname Gudang Pusat';
            }
        }

        if ($newCost !== null && $mode === 'supplier_in') {
            $updCost = $db->prepare('UPDATE ingredients SET cost_per_unit = ? WHERE id = ?');
            $updCost->execute([$newCost, $ingredientId]);
        }

        $updStock = $db->prepare('
            UPDATE outlet_stocks
            SET current_stock = ?, updated_at = CURRENT_TIMESTAMP
            WHERE outlet_id = ? AND ingredient_id = ?
        ');
        $updStock->execute([$afterStock, $hqOutletId, $ingredientId]);

        $insLog = $db->prepare('
            INSERT INTO central_stock_logs
                (outlet_id, user_id, ingredient_id, change_type, qty_change, stock_before, stock_after, reference_code, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $insLog->execute([
            $hqOutletId,
            $userId,
            $ingredientId,
            $mode,
            $qtyChange,
            $beforeStock,
            $afterStock,
            mb_substr($referenceCode, 0, 50),
            mb_substr($notes, 0, 255),
        ]);

        // Sinkronkan juga ke inventory_mutations agar riwayat stok global tetap rapi
        $mutType = $mode === 'supplier_in' ? 'IN' : 'ADJUSTMENT';
        $insMut = $db->prepare('
            INSERT INTO inventory_mutations (outlet_id, ingredient_id, mutation_type, quantity, reference_id, notes, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ');
        $insMut->execute([
            $hqOutletId,
            $ingredientId,
            $mutType,
            abs($qtyChange),
            mb_substr($referenceCode, 0, 50),
            $notes . " (HQ: {$beforeStock} -> {$afterStock})",
            $userId,
        ]);

        centralSafeAuditLog(
            $db,
            $authUser,
            $mode === 'supplier_in' ? 'stock_adjust' : 'stock_opname',
            'outlet_stocks',
            $ingredientId,
            $hqOutletId,
            ['outlet' => 'HQ', 'ingredient' => $ingMeta['name'], 'current_stock' => $beforeStock],
            ['outlet' => 'HQ', 'ingredient' => $ingMeta['name'], 'current_stock' => $afterStock, 'change_type' => $mode],
            $notes
        );

        $db->commit();

        centralRespond(200, [
            'message' => $mode === 'supplier_in'
                ? "Barang masuk supplier {$ingMeta['name']} (+{$qtyChange} {$ingMeta['unit']}) berhasil dicatat ke Gudang Pusat."
                : "Stok HQ {$ingMeta['name']} berhasil disesuaikan menjadi {$afterStock} {$ingMeta['unit']}.",
            'reference_code' => $referenceCode,
            'stock_before' => $beforeStock,
            'stock_after' => $afterStock,
        ]);
    }

    // =========================================================================
    // 5. GET ?action=transfers — Daftar Permintaan & Pengiriman Stok
    // =========================================================================
    if ($action === 'transfers') {
        centralRequireMethod('GET');

        $statusFilter = trim((string)($_GET['status'] ?? 'all'));
        $allowedStatuses = ['requested', 'in_transit', 'received', 'rejected', 'cancelled'];
        $outletFilter = $_GET['outlet_id'] ?? 'all';

        $sql = '
            SELECT
                st.*,
                fo.name AS from_outlet_name,
                fo.code AS from_outlet_code,
                to_o.name AS to_outlet_name,
                to_o.code AS to_outlet_code,
                ur.full_name AS requested_by_name,
                ua.full_name AS approved_by_name,
                uc.full_name AS received_by_name
            FROM stock_transfers st
            JOIN outlets fo ON fo.id = st.from_outlet_id
            JOIN outlets to_o ON to_o.id = st.to_outlet_id
            JOIN users ur ON ur.id = st.requested_by
            LEFT JOIN users ua ON ua.id = st.approved_by
            LEFT JOIN users uc ON uc.id = st.received_by
            WHERE 1 = 1
        ';
        $params = [];

        if ($isBranchRole) {
            $sql .= ' AND st.to_outlet_id = ?';
            $params[] = (int)$userOutletId;
        } elseif ($outletFilter !== '' && $outletFilter !== 'all' && ctype_digit((string)$outletFilter)) {
            $sql .= ' AND st.to_outlet_id = ?';
            $params[] = (int)$outletFilter;
        }

        if ($statusFilter !== '' && $statusFilter !== 'all' && in_array($statusFilter, $allowedStatuses, true)) {
            $sql .= ' AND st.status = ?';
            $params[] = $statusFilter;
        }

        $sql .= ' ORDER BY st.id DESC LIMIT 100';

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $transfers = $stmt->fetchAll();

        $itemsMap = [];
        if (!empty($transfers)) {
            $ids = array_map(static fn($t): int => (int)$t['id'], $transfers);
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $iStmt = $db->prepare("
                SELECT
                    sti.*,
                    i.sku,
                    i.name AS ingredient_name,
                    i.unit,
                    COALESCE(os_hq.current_stock, 0) AS hq_current_stock
                FROM stock_transfer_items sti
                JOIN ingredients i ON i.id = sti.ingredient_id
                LEFT JOIN outlet_stocks os_hq ON os_hq.ingredient_id = sti.ingredient_id AND os_hq.outlet_id = ?
                WHERE sti.transfer_id IN ({$ph})
                ORDER BY sti.id ASC
            ");
            $iStmt->execute(array_merge([$hqOutletId], $ids));
            foreach ($iStmt->fetchAll() as $item) {
                $tId = (int)$item['transfer_id'];
                $itemsMap[$tId][] = [
                    'id' => (int)$item['id'],
                    'ingredient_id' => (int)$item['ingredient_id'],
                    'sku' => (string)$item['sku'],
                    'ingredient_name' => (string)$item['ingredient_name'],
                    'unit' => (string)$item['unit'],
                    'qty_requested' => (float)$item['qty_requested'],
                    'qty_sent' => $item['qty_sent'] !== null ? (float)$item['qty_sent'] : null,
                    'qty_received' => $item['qty_received'] !== null ? (float)$item['qty_received'] : null,
                    'hq_current_stock' => (float)$item['hq_current_stock'],
                    'item_note' => $item['item_note'],
                ];
            }
        }

        foreach ($transfers as &$tr) {
            $tId = (int)$tr['id'];
            $tr['id'] = $tId;
            $tr['from_outlet_id'] = (int)$tr['from_outlet_id'];
            $tr['to_outlet_id'] = (int)$tr['to_outlet_id'];
            $tr['requested_by'] = (int)$tr['requested_by'];
            $tr['approved_by'] = $tr['approved_by'] !== null ? (int)$tr['approved_by'] : null;
            $tr['received_by'] = $tr['received_by'] !== null ? (int)$tr['received_by'] : null;
            $tr['items'] = $itemsMap[$tId] ?? [];
        }
        unset($tr);

        centralRespond(200, [
            'transfers' => $transfers,
            'locked_outlet_id' => $isBranchRole ? (int)$userOutletId : null,
        ]);
    }

    // =========================================================================
    // 6. POST ?action=transfer_request — Cabang / Pusat Ajukan Permintaan Restok
    // =========================================================================
    if ($action === 'transfer_request') {
        centralRequireMethod('POST');
        if ($isAkuntan) {
            centralRespond(403, ['error' => 'Akuntan bersifat read-only dan tidak dapat mengajukan permintaan restok.']);
        }

        $body = centralReadBody();
        $toOutletId = $isBranchRole ? (int)$userOutletId : (int)($body['to_outlet_id'] ?? 0);
        $notes = trim((string)($body['notes'] ?? ''));

        if ($toOutletId <= 0 || !centralIsValidBranchOutlet($db, $toOutletId)) {
            centralRespond(400, ['error' => 'Cabang tujuan permintaan restok tidak valid.']);
        }

        $items = centralNormalizeItems($body['items'] ?? []);
        $ingIds = array_column($items, 'ingredient_id');
        $ingMeta = centralFetchIngredientMeta($db, $ingIds);
        foreach ($ingIds as $id) {
            if (!isset($ingMeta[$id])) {
                centralRespond(404, ['error' => "Bahan baku dengan ID #{$id} tidak ditemukan."]);
            }
        }

        $db->beginTransaction();

        $code = centralGenerateTransferCode($db);
        $insTrf = $db->prepare("
            INSERT INTO stock_transfers (transfer_code, from_outlet_id, to_outlet_id, requested_by, status, notes)
            VALUES (?, ?, ?, ?, 'requested', ?)
        ");
        $insTrf->execute([
            $code,
            $hqOutletId,
            $toOutletId,
            $userId,
            $notes !== '' ? mb_substr($notes, 0, 255) : null,
        ]);
        $transferId = (int)$db->lastInsertId();

        $insItem = $db->prepare('
            INSERT INTO stock_transfer_items (transfer_id, ingredient_id, qty_requested, item_note)
            VALUES (?, ?, ?, ?)
        ');
        foreach ($items as $it) {
            $insItem->execute([$transferId, $it['ingredient_id'], $it['qty'], $it['item_note']]);
        }

        centralSafeAuditLog(
            $db,
            $authUser,
            'other',
            'stock_transfers',
            $transferId,
            $toOutletId,
            null,
            ['transfer_code' => $code, 'status' => 'requested', 'items_count' => count($items)],
            $notes !== '' ? $notes : "Permintaan restok {$code}"
        );

        $db->commit();

        centralRespond(201, [
            'message' => "Permintaan restok {$code} berhasil diajukan ke Gudang Pusat.",
            'transfer_id' => $transferId,
            'transfer_code' => $code,
        ]);
    }

    // =========================================================================
    // 7. POST ?action=transfer_dispatch — Setujui & Kirim Request / Kirim Langsung
    // =========================================================================
    if ($action === 'transfer_dispatch') {
        centralRequireMethod('POST');
        if (!$canManageHq) {
            centralRespond(403, ['error' => 'Hanya Owner, Manajer Pusat, atau Gudang Pusat yang boleh mengirim stok dari HQ.']);
        }

        $body = centralReadBody();
        $mode = trim((string)($body['mode'] ?? 'approve'));
        $notes = trim((string)($body['notes'] ?? ''));

        $db->beginTransaction();

        if ($mode === 'direct') {
            $toOutletId = (int)($body['to_outlet_id'] ?? 0);
            if ($toOutletId <= 0 || !centralIsValidBranchOutlet($db, $toOutletId)) {
                centralRespond(400, ['error' => 'Cabang tujuan pengiriman langsung tidak valid.']);
            }

            $items = centralNormalizeItems($body['items'] ?? []);
            $ingIds = array_column($items, 'ingredient_id');
            $ingMeta = centralFetchIngredientMeta($db, $ingIds);
            foreach ($ingIds as $id) {
                if (!isset($ingMeta[$id])) {
                    centralRespond(404, ['error' => "Bahan baku dengan ID #{$id} tidak ditemukan."]);
                }
            }

            // Validasi & kunci stok HQ untuk seluruh item (cegah stok minus)
            $stockBeforeMap = [];
            $shortages = [];
            foreach ($items as $it) {
                $ingId = $it['ingredient_id'];
                $avail = centralLockAndGetStock($db, $hqOutletId, $ingId);
                $stockBeforeMap[$ingId] = $avail;
                if ($avail + 0.0001 < $it['qty']) {
                    $m = $ingMeta[$ingId];
                    $shortages[] = "{$m['name']} (tersedia {$avail} {$m['unit']}, diminta {$it['qty']} {$m['unit']})";
                }
            }
            if (!empty($shortages)) {
                centralRespond(400, [
                    'error' => 'Stok Gudang Pusat tidak mencukupi: ' . implode('; ', $shortages),
                ]);
            }

            $code = centralGenerateTransferCode($db);
            $insTrf = $db->prepare("
                INSERT INTO stock_transfers
                    (transfer_code, from_outlet_id, to_outlet_id, requested_by, approved_by, status, notes, approved_at)
                VALUES (?, ?, ?, ?, ?, 'in_transit', ?, NOW())
            ");
            $insTrf->execute([
                $code,
                $hqOutletId,
                $toOutletId,
                $userId,
                $userId,
                $notes !== '' ? mb_substr($notes, 0, 255) : 'Pengiriman langsung dari Gudang Pusat',
            ]);
            $transferId = (int)$db->lastInsertId();

            $insItem = $db->prepare('
                INSERT INTO stock_transfer_items (transfer_id, ingredient_id, qty_requested, qty_sent, item_note)
                VALUES (?, ?, ?, ?, ?)
            ');
            $updStock = $db->prepare('
                UPDATE outlet_stocks
                SET current_stock = ?, updated_at = CURRENT_TIMESTAMP
                WHERE outlet_id = ? AND ingredient_id = ?
            ');
            $insLog = $db->prepare("
                INSERT INTO central_stock_logs
                    (outlet_id, user_id, ingredient_id, change_type, qty_change, stock_before, stock_after, reference_code, notes)
                VALUES (?, ?, ?, 'transfer_out', ?, ?, ?, ?, ?)
            ");
            $insMut = $db->prepare("
                INSERT INTO inventory_mutations (outlet_id, ingredient_id, mutation_type, quantity, reference_id, notes, created_by)
                VALUES (?, ?, 'ADJUSTMENT', ?, ?, ?, ?)
            ");

            foreach ($items as $it) {
                $ingId = $it['ingredient_id'];
                $qtySent = round($it['qty'], 2);
                $before = $stockBeforeMap[$ingId];
                $after = round($before - $qtySent, 2);

                $insItem->execute([$transferId, $ingId, $qtySent, $qtySent, $it['item_note']]);
                $updStock->execute([$after, $hqOutletId, $ingId]);
                $insLog->execute([
                    $hqOutletId,
                    $userId,
                    $ingId,
                    -$qtySent,
                    $before,
                    $after,
                    $code,
                    "Pengiriman langsung ke cabang #{$toOutletId}",
                ]);
                $insMut->execute([
                    $hqOutletId,
                    $ingId,
                    $qtySent,
                    $code,
                    "Transfer keluar ke cabang #{$toOutletId} (HQ: {$before} -> {$after})",
                    $userId,
                ]);
            }

            centralSafeAuditLog(
                $db,
                $authUser,
                'stock_adjust',
                'stock_transfers',
                $transferId,
                $hqOutletId,
                null,
                ['transfer_code' => $code, 'status' => 'in_transit', 'to_outlet_id' => $toOutletId, 'mode' => 'direct'],
                $notes !== '' ? $notes : "Pengiriman langsung {$code}"
            );

            $db->commit();

            centralRespond(201, [
                'message' => "Pengiriman langsung {$code} berhasil diberangkatkan. Stok Gudang Pusat telah dipotong.",
                'transfer_id' => $transferId,
                'transfer_code' => $code,
            ]);
        }

        // Mode: approve permintaan restok yang sudah ada ('requested' -> 'in_transit')
        $transferId = (int)($body['transfer_id'] ?? 0);
        if ($transferId <= 0) {
            centralRespond(400, ['error' => 'ID transfer wajib diisi.']);
        }

        $lockTrf = $db->prepare('SELECT * FROM stock_transfers WHERE id = ? FOR UPDATE');
        $lockTrf->execute([$transferId]);
        $trf = $lockTrf->fetch();
        if (!$trf) {
            centralRespond(404, ['error' => 'Data permintaan transfer tidak ditemukan.']);
        }
        if ((string)$trf['status'] !== 'requested') {
            centralRespond(400, ['error' => "Transfer {$trf['transfer_code']} sudah berstatus '{$trf['status']}' dan tidak dapat dikirim ulang."]);
        }

        $fromOutletId = (int)$trf['from_outlet_id'];
        $toOutletId = (int)$trf['to_outlet_id'];

        $trfItemsStmt = $db->prepare('
            SELECT sti.*, i.name AS ingredient_name, i.unit
            FROM stock_transfer_items sti
            JOIN ingredients i ON i.id = sti.ingredient_id
            WHERE sti.transfer_id = ?
            ORDER BY sti.id ASC
        ');
        $trfItemsStmt->execute([$transferId]);
        $trfItems = $trfItemsStmt->fetchAll();
        if (empty($trfItems)) {
            centralRespond(400, ['error' => 'Permintaan transfer tidak memiliki daftar bahan baku.']);
        }

        // Mapping optional qty_sent override dari UI
        $overrideMap = [];
        if (isset($body['items']) && is_array($body['items'])) {
            foreach ($body['items'] as $ov) {
                if (!is_array($ov)) {
                    continue;
                }
                $ovIngId = (int)($ov['ingredient_id'] ?? 0);
                if ($ovIngId > 0 && isset($ov['qty_sent']) && is_numeric((string)$ov['qty_sent'])) {
                    $overrideMap[$ovIngId] = round((float)$ov['qty_sent'], 2);
                }
            }
        }

        $dispatchPlan = [];
        $shortages = [];
        foreach ($trfItems as $ti) {
            $ingId = (int)$ti['ingredient_id'];
            $qtySent = $overrideMap[$ingId] ?? (float)$ti['qty_requested'];
            if (!is_finite($qtySent) || $qtySent <= 0) {
                centralRespond(400, ['error' => "Jumlah kirim untuk {$ti['ingredient_name']} harus > 0."]);
            }

            $avail = centralLockAndGetStock($db, $fromOutletId, $ingId);
            if ($avail + 0.0001 < $qtySent) {
                $shortages[] = "{$ti['ingredient_name']} (tersedia {$avail} {$ti['unit']}, kirim {$qtySent} {$ti['unit']})";
            }

            $dispatchPlan[] = [
                'item_id' => (int)$ti['id'],
                'ingredient_id' => $ingId,
                'qty_sent' => $qtySent,
                'stock_before' => $avail,
            ];
        }

        if (!empty($shortages)) {
            centralRespond(400, [
                'error' => 'Stok Gudang Pusat tidak mencukupi untuk dikirim: ' . implode('; ', $shortages),
            ]);
        }

        $updItem = $db->prepare('UPDATE stock_transfer_items SET qty_sent = ? WHERE id = ?');
        $updStock = $db->prepare('
            UPDATE outlet_stocks
            SET current_stock = ?, updated_at = CURRENT_TIMESTAMP
            WHERE outlet_id = ? AND ingredient_id = ?
        ');
        $insLog = $db->prepare("
            INSERT INTO central_stock_logs
                (outlet_id, user_id, ingredient_id, change_type, qty_change, stock_before, stock_after, reference_code, notes)
            VALUES (?, ?, ?, 'transfer_out', ?, ?, ?, ?, ?)
        ");
        $insMut = $db->prepare("
            INSERT INTO inventory_mutations (outlet_id, ingredient_id, mutation_type, quantity, reference_id, notes, created_by)
            VALUES (?, ?, 'ADJUSTMENT', ?, ?, ?, ?)
        ");

        foreach ($dispatchPlan as $dp) {
            $after = round($dp['stock_before'] - $dp['qty_sent'], 2);
            $updItem->execute([$dp['qty_sent'], $dp['item_id']]);
            $updStock->execute([$after, $fromOutletId, $dp['ingredient_id']]);
            $insLog->execute([
                $fromOutletId,
                $userId,
                $dp['ingredient_id'],
                -$dp['qty_sent'],
                $dp['stock_before'],
                $after,
                (string)$trf['transfer_code'],
                "Approve & kirim restok ke cabang #{$toOutletId}",
            ]);
            $insMut->execute([
                $fromOutletId,
                $dp['ingredient_id'],
                $dp['qty_sent'],
                (string)$trf['transfer_code'],
                "Transfer keluar ke cabang #{$toOutletId} (HQ: {$dp['stock_before']} -> {$after})",
                $userId,
            ]);
        }

        $finalNotes = (string)($trf['notes'] ?? '');
        if ($notes !== '') {
            $finalNotes = $finalNotes !== '' ? "{$finalNotes} | Kirim: {$notes}" : $notes;
        }
        $updTrf = $db->prepare("
            UPDATE stock_transfers
            SET status = 'in_transit',
                approved_by = ?,
                approved_at = NOW(),
                notes = ?
            WHERE id = ?
        ");
        $updTrf->execute([$userId, $finalNotes !== '' ? mb_substr($finalNotes, 0, 255) : null, $transferId]);

        centralSafeAuditLog(
            $db,
            $authUser,
            'stock_adjust',
            'stock_transfers',
            $transferId,
            $fromOutletId,
            ['status' => 'requested'],
            ['transfer_code' => $trf['transfer_code'], 'status' => 'in_transit', 'to_outlet_id' => $toOutletId],
            $notes !== '' ? $notes : "Approve & kirim {$trf['transfer_code']}"
        );

        $db->commit();

        centralRespond(200, [
            'message' => "Transfer {$trf['transfer_code']} disetujui & dikirim. Stok Gudang Pusat telah dipotong secara atomik.",
        ]);
    }

    // =========================================================================
    // 8. POST ?action=transfer_receive — Cabang Konfirmasi Barang Diterima
    // =========================================================================
    if ($action === 'transfer_receive') {
        centralRequireMethod('POST');
        if ($isAkuntan || $isGudangPusat) {
            centralRespond(403, ['error' => 'Konfirmasi penerimaan barang hanya boleh dilakukan oleh cabang tujuan atau manajemen pusat.']);
        }

        $body = centralReadBody();
        $transferId = (int)($body['transfer_id'] ?? 0);
        $notes = trim((string)($body['notes'] ?? ''));

        if ($transferId <= 0) {
            centralRespond(400, ['error' => 'ID transfer wajib diisi.']);
        }

        $db->beginTransaction();

        $lockTrf = $db->prepare('SELECT * FROM stock_transfers WHERE id = ? FOR UPDATE');
        $lockTrf->execute([$transferId]);
        $trf = $lockTrf->fetch();
        if (!$trf) {
            centralRespond(404, ['error' => 'Data transfer tidak ditemukan.']);
        }
        if ($isBranchRole && (int)$trf['to_outlet_id'] !== (int)$userOutletId) {
            centralRespond(403, ['error' => 'Anda hanya boleh mengonfirmasi penerimaan untuk cabang Anda sendiri.']);
        }
        if ((string)$trf['status'] !== 'in_transit') {
            centralRespond(400, ['error' => "Transfer {$trf['transfer_code']} berstatus '{$trf['status']}' dan tidak dapat dikonfirmasi terima."]);
        }

        $toOutletId = (int)$trf['to_outlet_id'];

        $itemsStmt = $db->prepare('
            SELECT sti.*, i.name AS ingredient_name, i.unit
            FROM stock_transfer_items sti
            JOIN ingredients i ON i.id = sti.ingredient_id
            WHERE sti.transfer_id = ?
            ORDER BY sti.id ASC
        ');
        $itemsStmt->execute([$transferId]);
        $trfItems = $itemsStmt->fetchAll();

        $recvMap = [];
        if (isset($body['items']) && is_array($body['items'])) {
            foreach ($body['items'] as $ri) {
                if (!is_array($ri)) {
                    continue;
                }
                $ingId = (int)($ri['ingredient_id'] ?? 0);
                if ($ingId > 0) {
                    $recvMap[$ingId] = [
                        'qty_received' => isset($ri['qty_received']) && is_numeric((string)$ri['qty_received'])
                            ? round((float)$ri['qty_received'], 2)
                            : null,
                        'item_note' => trim((string)($ri['item_note'] ?? '')),
                    ];
                }
            }
        }

        $updItem = $db->prepare('UPDATE stock_transfer_items SET qty_received = ?, item_note = ? WHERE id = ?');
        $updStock = $db->prepare('
            UPDATE outlet_stocks
            SET current_stock = ?, updated_at = CURRENT_TIMESTAMP
            WHERE outlet_id = ? AND ingredient_id = ?
        ');
        $insMut = $db->prepare("
            INSERT INTO inventory_mutations (outlet_id, ingredient_id, mutation_type, quantity, reference_id, notes, created_by)
            VALUES (?, ?, 'IN', ?, ?, ?, ?)
        ");

        $hasDiscrepancy = false;
        foreach ($trfItems as $ti) {
            $ingId = (int)$ti['ingredient_id'];
            $qtySent = (float)($ti['qty_sent'] ?? $ti['qty_requested']);
            $ov = $recvMap[$ingId] ?? ['qty_received' => null, 'item_note' => ''];
            $qtyRecv = $ov['qty_received'] !== null ? $ov['qty_received'] : $qtySent;

            if (!is_finite($qtyRecv) || $qtyRecv < 0) {
                centralRespond(400, ['error' => "Jumlah diterima untuk {$ti['ingredient_name']} tidak boleh negatif."]);
            }

            if (abs($qtyRecv - $qtySent) > 0.001) {
                $hasDiscrepancy = true;
            }

            $existingNote = trim((string)($ti['item_note'] ?? ''));
            $newNote = $ov['item_note'];
            if ($newNote === '' && abs($qtyRecv - $qtySent) > 0.001) {
                $newNote = "Selisih kirim {$qtySent} vs terima {$qtyRecv}";
            }
            $finalItemNote = $newNote !== ''
                ? ($existingNote !== '' && !str_contains($existingNote, $newNote) ? "{$existingNote} | {$newNote}" : $newNote)
                : ($existingNote !== '' ? $existingNote : null);

            $updItem->execute([$qtyRecv, $finalItemNote !== null ? mb_substr($finalItemNote, 0, 255) : null, (int)$ti['id']]);

            if ($qtyRecv > 0) {
                $beforeBranch = centralLockAndGetStock($db, $toOutletId, $ingId);
                $afterBranch = round($beforeBranch + $qtyRecv, 2);
                $updStock->execute([$afterBranch, $toOutletId, $ingId]);

                $insMut->execute([
                    $toOutletId,
                    $ingId,
                    $qtyRecv,
                    (string)$trf['transfer_code'],
                    "Penerimaan transfer dari HQ ({$beforeBranch} -> {$afterBranch})" . ($finalItemNote ? " | {$finalItemNote}" : ''),
                    $userId,
                ]);
            }
        }

        $finalNotes = (string)($trf['notes'] ?? '');
        if ($notes !== '') {
            $finalNotes = $finalNotes !== '' ? "{$finalNotes} | Terima: {$notes}" : $notes;
        }
        $updTrf = $db->prepare("
            UPDATE stock_transfers
            SET status = 'received',
                received_by = ?,
                received_at = NOW(),
                notes = ?
            WHERE id = ?
        ");
        $updTrf->execute([$userId, $finalNotes !== '' ? mb_substr($finalNotes, 0, 255) : null, $transferId]);

        centralSafeAuditLog(
            $db,
            $authUser,
            'stock_adjust',
            'stock_transfers',
            $transferId,
            $toOutletId,
            ['status' => 'in_transit'],
            ['transfer_code' => $trf['transfer_code'], 'status' => 'received', 'has_discrepancy' => $hasDiscrepancy],
            $notes !== '' ? $notes : "Konfirmasi terima {$trf['transfer_code']}"
        );

        $db->commit();

        centralRespond(200, [
            'message' => $hasDiscrepancy
                ? "Barang dari {$trf['transfer_code']} berhasil diterima (dengan catatan selisih). Stok cabang telah diperbarui."
                : "Barang dari {$trf['transfer_code']} berhasil dikonfirmasi lengkap. Stok cabang telah bertambah otomatis.",
            'has_discrepancy' => $hasDiscrepancy,
        ]);
    }

    // =========================================================================
    // 9. POST ?action=transfer_reject & ?action=transfer_cancel
    // =========================================================================
    if ($action === 'transfer_reject') {
        centralRequireMethod('POST');
        if (!$canManageHq) {
            centralRespond(403, ['error' => 'Hanya pihak Pusat (Owner/Manajer Pusat/Gudang Pusat) yang dapat menolak permintaan restok.']);
        }

        $body = centralReadBody();
        $transferId = (int)($body['transfer_id'] ?? 0);
        $reason = trim((string)($body['reject_reason'] ?? $body['reason'] ?? ''));

        if ($transferId <= 0) {
            centralRespond(400, ['error' => 'ID transfer wajib diisi.']);
        }
        if (mb_strlen($reason) < 3) {
            centralRespond(400, ['error' => 'Alasan penolakan wajib diisi (minimal 3 karakter).']);
        }

        $db->beginTransaction();

        $lockTrf = $db->prepare('SELECT * FROM stock_transfers WHERE id = ? FOR UPDATE');
        $lockTrf->execute([$transferId]);
        $trf = $lockTrf->fetch();
        if (!$trf) {
            centralRespond(404, ['error' => 'Data permintaan transfer tidak ditemukan.']);
        }
        if ((string)$trf['status'] !== 'requested') {
            centralRespond(400, ['error' => "Hanya permintaan berstatus 'requested' yang dapat ditolak."]);
        }

        $upd = $db->prepare("
            UPDATE stock_transfers
            SET status = 'rejected',
                approved_by = ?,
                approved_at = NOW(),
                reject_reason = ?
            WHERE id = ?
        ");
        $upd->execute([$userId, mb_substr($reason, 0, 255), $transferId]);

        centralSafeAuditLog(
            $db,
            $authUser,
            'other',
            'stock_transfers',
            $transferId,
            (int)$trf['to_outlet_id'],
            ['status' => 'requested'],
            ['status' => 'rejected', 'reject_reason' => $reason],
            $reason
        );

        $db->commit();

        centralRespond(200, ['message' => "Permintaan {$trf['transfer_code']} telah ditolak."]);
    }

    if ($action === 'transfer_cancel') {
        centralRequireMethod('POST');
        if ($isAkuntan) {
            centralRespond(403, ['error' => 'Akuntan bersifat read-only dan tidak dapat membatalkan transfer.']);
        }

        $body = centralReadBody();
        $transferId = (int)($body['transfer_id'] ?? 0);
        if ($transferId <= 0) {
            centralRespond(400, ['error' => 'ID transfer wajib diisi.']);
        }

        $db->beginTransaction();

        $lockTrf = $db->prepare('SELECT * FROM stock_transfers WHERE id = ? FOR UPDATE');
        $lockTrf->execute([$transferId]);
        $trf = $lockTrf->fetch();
        if (!$trf) {
            centralRespond(404, ['error' => 'Data transfer tidak ditemukan.']);
        }
        if ((string)$trf['status'] !== 'requested') {
            centralRespond(400, ['error' => "Hanya permintaan berstatus 'requested' yang dapat dibatalkan."]);
        }
        if ($isBranchRole && (int)$trf['to_outlet_id'] !== (int)$userOutletId) {
            centralRespond(403, ['error' => 'Anda hanya boleh membatalkan permintaan milik cabang Anda sendiri.']);
        }

        $upd = $db->prepare("UPDATE stock_transfers SET status = 'cancelled' WHERE id = ?");
        $upd->execute([$transferId]);

        centralSafeAuditLog(
            $db,
            $authUser,
            'other',
            'stock_transfers',
            $transferId,
            (int)$trf['to_outlet_id'],
            ['status' => 'requested'],
            ['status' => 'cancelled'],
            "Pembatalan permintaan {$trf['transfer_code']}"
        );

        $db->commit();

        centralRespond(200, ['message' => "Permintaan {$trf['transfer_code']} berhasil dibatalkan."]);
    }

    // =========================================================================
    // 10. GET ?action=hq_logs — Riwayat Keluar/Masuk Stok Gudang Pusat
    // =========================================================================
    if ($action === 'hq_logs') {
        centralRequireMethod('GET');
        if (!$canViewOverview) {
            centralRespond(403, ['error' => 'Akses ditolak: Log mutasi Gudang Pusat hanya untuk HQ dan Akuntan.']);
        }

        $typeFilter = trim((string)($_GET['change_type'] ?? 'all'));
        $allowedTypes = ['supplier_in', 'opname_adjust', 'transfer_out', 'transfer_return'];

        $sql = '
            SELECT
                l.*,
                i.sku,
                i.name AS ingredient_name,
                i.unit,
                u.full_name AS user_name,
                u.username
            FROM central_stock_logs l
            JOIN ingredients i ON i.id = l.ingredient_id
            JOIN users u ON u.id = l.user_id
            WHERE l.outlet_id = ?
        ';
        $params = [$hqOutletId];

        if ($typeFilter !== '' && $typeFilter !== 'all' && in_array($typeFilter, $allowedTypes, true)) {
            $sql .= ' AND l.change_type = ?';
            $params[] = $typeFilter;
        }

        $sql .= ' ORDER BY l.id DESC LIMIT 100';
        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        centralRespond(200, ['logs' => $stmt->fetchAll()]);
    }

    // =========================================================================
    // 11. MASTER CABANG & AKUN STAF (Owner vs Manajer Pusat RBAC)
    // =========================================================================
    if ($action === 'branches_and_staff') {
        centralRequireMethod('GET');
        if (!$canManageStaff && !$isAkuntan) {
            centralRespond(403, ['error' => 'Akses ditolak: Hanya Owner, Manajer Pusat, atau Akuntan (read-only) yang dapat melihat master cabang & akun.']);
        }

        $outlets = $db->query("
            SELECT id, code, type, name, address, phone, is_active, created_at
            FROM outlets
            ORDER BY CASE WHEN type = 'pusat' THEN 0 ELSE 1 END, id ASC
        ")->fetchAll();

        $staffRaw = $db->query("
            SELECT u.id, u.outlet_id, u.username, u.full_name, u.role, u.is_active, u.created_at,
                   o.name AS outlet_name, o.type AS outlet_type
            FROM users u
            LEFT JOIN outlets o ON o.id = u.outlet_id
            ORDER BY
                CASE u.role
                    WHEN 'owner' THEN 1
                    WHEN 'manajer_pusat' THEN 2
                    WHEN 'gudang_pusat' THEN 3
                    WHEN 'accountant' THEN 4
                    ELSE 5
                END,
                COALESCE(u.outlet_id, 0) ASC,
                u.id ASC
        ")->fetchAll();

        $staff = [];
        $branchRoles = ['manajer', 'kasir', 'barista', 'staff_gudang'];
        foreach ($staffRaw as $u) {
            $canon = normalize_role((string)$u['role']);
            $targetId = (int)$u['id'];
            $canToggle = false;
            if ($isOwner && $targetId !== $userId) {
                $canToggle = true;
            } elseif ($isManajerPusat && in_array($canon, $branchRoles, true)) {
                $canToggle = true;
            }

            $staff[] = [
                'id' => $targetId,
                'outlet_id' => $u['outlet_id'] !== null ? (int)$u['outlet_id'] : null,
                'outlet_name' => $u['outlet_name'] ?: ($canon === 'manajer_pusat' ? 'KopiKita HQ (Pusat)' : 'Lintas Cabang'),
                'outlet_type' => $u['outlet_type'] ?: 'pusat',
                'username' => (string)$u['username'],
                'full_name' => (string)$u['full_name'],
                'role' => $canon,
                'role_db' => (string)$u['role'],
                'role_label' => get_role_label($canon),
                'is_active' => (int)$u['is_active'] === 1,
                'can_toggle' => $canToggle,
                'created_at' => (string)$u['created_at'],
            ];
        }

        centralRespond(200, [
            'can_manage_staff' => $canManageStaff,
            'is_owner' => $isOwner,
            'hq_outlet_id' => $hqOutletId,
            'outlets' => $outlets,
            'staff' => $staff,
            'allowed_create_roles' => $isOwner
                ? ['owner', 'manajer_pusat', 'gudang_pusat', 'akuntan', 'manajer', 'kasir', 'barista', 'staff_gudang']
                : ($isManajerPusat ? ['manajer', 'kasir', 'barista', 'staff_gudang'] : []),
        ]);
    }

    if ($action === 'create_staff') {
        centralRequireMethod('POST');
        if (!$canManageStaff) {
            centralRespond(403, ['error' => 'Hanya Owner atau Manajer Pusat yang dapat menambahkan akun staf.']);
        }

        $body = centralReadBody();
        $username = trim((string)($body['username'] ?? ''));
        $fullName = trim((string)($body['full_name'] ?? ''));
        $password = (string)($body['password'] ?? '');
        $roleInput = (string)($body['role'] ?? '');
        $outletIdRaw = $body['outlet_id'] ?? null;

        if (!preg_match('/^[a-zA-Z0-9._-]{3,40}$/', $username)) {
            centralRespond(400, ['error' => 'Username harus 3–40 karakter (huruf, angka, titik, garis bawah, atau strip).']);
        }
        if (mb_strlen($fullName) < 3) {
            centralRespond(400, ['error' => 'Nama lengkap wajib diisi (minimal 3 karakter).']);
        }
        if (strlen($password) < 6) {
            centralRespond(400, ['error' => 'Password minimal 6 karakter.']);
        }

        $dbRole = centralMapRoleToDbEnum($roleInput);
        if ($dbRole === null) {
            centralRespond(400, ['error' => 'Peran (role) yang dipilih tidak valid.']);
        }
        $canonRole = normalize_role($dbRole);
        $branchRoles = ['manajer', 'kasir', 'barista', 'staff_gudang'];

        // Batasan RBAC Manajer Pusat: hanya boleh membuat akun staf cabang
        if ($isManajerPusat && !in_array($canonRole, $branchRoles, true)) {
            centralRespond(403, ['error' => 'Manajer Pusat hanya boleh membuat akun staf cabang (Manajer, Kasir, Barista, Staf Gudang).']);
        }

        $assignOutletId = null;
        if (in_array($canonRole, $branchRoles, true)) {
            $assignOutletId = (int)$outletIdRaw;
            if ($assignOutletId <= 0 || !centralIsValidBranchOutlet($db, $assignOutletId)) {
                centralRespond(400, ['error' => 'Akun staf cabang wajib ditugaskan ke cabang ritel aktif (type=cabang).']);
            }
        } elseif ($canonRole === 'gudang_pusat') {
            $assignOutletId = $hqOutletId;
        } else {
            $assignOutletId = null;
        }

        $chk = $db->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $chk->execute([$username]);
        if ($chk->fetchColumn()) {
            centralRespond(409, ['error' => "Username '{$username}' sudah digunakan. Pilih username lain."]);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $ins = $db->prepare('
            INSERT INTO users (outlet_id, username, password_hash, full_name, role, is_active)
            VALUES (?, ?, ?, ?, ?, 1)
        ');
        $ins->execute([$assignOutletId, $username, $hash, mb_substr($fullName, 0, 100), $dbRole]);
        $newUserId = (int)$db->lastInsertId();

        centralSafeAuditLog(
            $db,
            $authUser,
            'other',
            'users',
            $newUserId,
            $assignOutletId,
            null,
            ['username' => $username, 'full_name' => $fullName, 'role' => $dbRole, 'outlet_id' => $assignOutletId],
            "Pembuatan akun baru {$username} ({$dbRole})"
        );

        centralRespond(201, [
            'message' => "Akun '{$username}' (" . get_role_label($canonRole) . ') berhasil dibuat.',
            'user_id' => $newUserId,
        ]);
    }

    if ($action === 'toggle_staff') {
        centralRequireMethod('POST');
        if (!$canManageStaff) {
            centralRespond(403, ['error' => 'Hanya Owner atau Manajer Pusat yang dapat mengubah status akun staf.']);
        }

        $body = centralReadBody();
        $targetId = (int)($body['user_id'] ?? 0);
        if ($targetId <= 0) {
            centralRespond(400, ['error' => 'ID pengguna tidak valid.']);
        }
        if ($targetId === $userId) {
            centralRespond(400, ['error' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        $db->beginTransaction();

        $stmt = $db->prepare('SELECT id, username, full_name, role, outlet_id, is_active FROM users WHERE id = ? FOR UPDATE');
        $stmt->execute([$targetId]);
        $target = $stmt->fetch();
        if (!$target) {
            centralRespond(404, ['error' => 'Akun pengguna tidak ditemukan.']);
        }

        $targetCanon = normalize_role((string)$target['role']);
        $branchRoles = ['manajer', 'kasir', 'barista', 'staff_gudang'];

        if ($isManajerPusat && !in_array($targetCanon, $branchRoles, true)) {
            centralRespond(403, ['error' => 'Manajer Pusat tidak diperbolehkan mengubah akun Owner, Manajer Pusat, Gudang Pusat, atau Akuntan.']);
        }

        $newStatus = isset($body['is_active'])
            ? ((int)$body['is_active'] === 1 ? 1 : 0)
            : ((int)$target['is_active'] === 1 ? 0 : 1);

        if ($targetCanon === 'owner' && $newStatus === 0) {
            $ownerCount = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'owner' AND is_active = 1")->fetchColumn();
            if ($ownerCount <= 1) {
                centralRespond(400, ['error' => 'Tidak dapat menonaktifkan satu-satunya akun Owner yang aktif.']);
            }
        }

        $upd = $db->prepare('UPDATE users SET is_active = ? WHERE id = ?');
        $upd->execute([$newStatus, $targetId]);

        centralSafeAuditLog(
            $db,
            $authUser,
            'other',
            'users',
            $targetId,
            $target['outlet_id'] !== null ? (int)$target['outlet_id'] : null,
            ['username' => $target['username'], 'is_active' => (int)$target['is_active']],
            ['username' => $target['username'], 'is_active' => $newStatus],
            $newStatus === 1 ? "Aktivasi akun {$target['username']}" : "Nonaktifkan akun {$target['username']}"
        );

        $db->commit();

        centralRespond(200, [
            'message' => "Akun '{$target['username']}' berhasil " . ($newStatus === 1 ? 'diaktifkan.' : 'dinonaktifkan.'),
            'is_active' => $newStatus === 1,
        ]);
    }

    centralRespond(400, ['error' => "Action '{$action}' tidak dikenali."]);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[KopiKita Central API] ' . $e->getMessage());
    centralRespond(500, ['error' => 'Terjadi kesalahan server saat memproses permintaan Pusat.']);
}
