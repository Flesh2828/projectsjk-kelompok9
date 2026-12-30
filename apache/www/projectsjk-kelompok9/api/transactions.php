<?php
/**
 * API Riwayat Transaksi Multi-Outlet & Pencarian Invoice (Full Database Search)
 * RBAC Server-Side:
 * - kasir, barista, manajer : HANYA melihat transaksi outlet_id cabangnya sendiri.
 * - owner, akuntan          : Melihat seluruh cabang dengan filter opsional outlet_id.
 * - staff_gudang            : Ditolak (403 Forbidden).
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized: Silakan login terlebih dahulu.']);
    exit;
}

if (!has_role(['kasir', 'barista', 'manajer', 'manajer_pusat', 'owner', 'akuntan'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden: Peran Anda tidak memiliki izin melihat riwayat transaksi.']);
    exit;
}

$user = current_user();
$isGlobalRole = has_role(['owner', 'manajer_pusat', 'akuntan']);
$userOutletId = isset($user['outlet_id']) ? (int)$user['outlet_id'] : 0;

if (!$isGlobalRole && $userOutletId <= 0) {
    http_response_code(403);
    echo json_encode(['error' => 'Akun cabang Anda tidak memiliki outlet_id yang valid.']);
    exit;
}

$db = getDb();

/**
 * Deteksi keberadaan kolom payment_status dan qris_reference pada tabel transactions.
 */
function detectHistorySchema(PDO $db): array {
    $hasPaymentStatus = false;
    $hasQrisReference = false;
    try {
        $stmt = $db->query('SHOW COLUMNS FROM transactions');
        foreach ($stmt->fetchAll() as $col) {
            $field = strtolower((string)($col['Field'] ?? ''));
            if ($field === 'payment_status') {
                $hasPaymentStatus = true;
            } elseif ($field === 'qris_reference') {
                $hasQrisReference = true;
            }
        }
    } catch (Throwable $e) {
        // Fallback aman
    }
    return [
        'has_payment_status' => $hasPaymentStatus,
        'has_qris_reference' => $hasQrisReference,
    ];
}

$schema = detectHistorySchema($db);
$action = trim((string)($_GET['action'] ?? 'list'));

// Ekspresi SQL status pembayaran yang konsisten (baik sebelum maupun sesudah migrasi kolom)
$statusExpr = $schema['has_payment_status']
    ? "COALESCE(t.payment_status, CASE t.transaction_status WHEN 'completed' THEN 'paid' WHEN 'pending' THEN 'pending' WHEN 'expired' THEN 'expired' WHEN 'cancelled' THEN 'cancelled' ELSE 'paid' END)"
    : "CASE t.transaction_status WHEN 'completed' THEN 'paid' WHEN 'pending' THEN 'pending' WHEN 'expired' THEN 'expired' WHEN 'cancelled' THEN 'cancelled' ELSE 'paid' END";

$qrisSelectExpr = $schema['has_qris_reference'] ? 't.qris_reference' : 'NULL AS qris_reference';

// Auto-expire transaksi QRIS pending yang melewati batas 5 menit (sesuai scope RBAC)
try {
    if ($isGlobalRole) {
        if ($schema['has_payment_status']) {
            $db->exec("
                UPDATE transactions
                SET transaction_status = 'expired', payment_status = 'expired'
                WHERE payment_method = 'qris_sandbox'
                  AND transaction_status = 'pending'
                  AND TIMESTAMPDIFF(SECOND, created_at, NOW()) >= 300
            ");
        } else {
            $db->exec("
                UPDATE transactions
                SET transaction_status = 'expired'
                WHERE payment_method = 'qris_sandbox'
                  AND transaction_status = 'pending'
                  AND TIMESTAMPDIFF(SECOND, created_at, NOW()) >= 300
            ");
        }
    } else {
        if ($schema['has_payment_status']) {
            $stmtExpire = $db->prepare("
                UPDATE transactions
                SET transaction_status = 'expired', payment_status = 'expired'
                WHERE outlet_id = ?
                  AND payment_method = 'qris_sandbox'
                  AND transaction_status = 'pending'
                  AND TIMESTAMPDIFF(SECOND, created_at, NOW()) >= 300
            ");
        } else {
            $stmtExpire = $db->prepare("
                UPDATE transactions
                SET transaction_status = 'expired'
                WHERE outlet_id = ?
                  AND payment_method = 'qris_sandbox'
                  AND transaction_status = 'pending'
                  AND TIMESTAMPDIFF(SECOND, created_at, NOW()) >= 300
            ");
        }
        $stmtExpire->execute([$userOutletId]);
    }
} catch (Throwable $e) {
    // Non-fatal
}

// =========================================================================
// 1. GET ?action=detail&id=... atau &invoice_no=...
// =========================================================================
if ($action === 'detail') {
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $invoiceNo = trim((string)($_GET['invoice_no'] ?? ''));

    if ($id <= 0 && $invoiceNo === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Parameter id atau invoice_no wajib diisi.']);
        exit;
    }

    $whereParts = [];
    $params = [];
    if ($id > 0) {
        $whereParts[] = 't.id = ?';
        $params[] = $id;
    } else {
        $whereParts[] = 't.invoice_no = ?';
        $params[] = $invoiceNo;
    }

    if (!$isGlobalRole) {
        $whereParts[] = 't.outlet_id = ?';
        $params[] = $userOutletId;
    }

    $sql = "
        SELECT
            t.id,
            t.outlet_id,
            t.cashier_id,
            t.member_id,
            t.invoice_no,
            t.customer_name,
            t.payment_method,
            t.voucher_code,
            t.discount_amount,
            t.points_earned,
            t.total_amount,
            t.total_hpp,
            t.cash_given,
            t.change_due,
            t.transaction_status,
            t.created_at,
            {$statusExpr} AS payment_status,
            {$qrisSelectExpr},
            o.name AS outlet_name,
            o.code AS outlet_code,
            u.full_name AS cashier_name,
            u.username AS cashier_username,
            m.name AS member_name,
            m.member_code,
            m.phone AS member_phone,
            m.tier AS member_tier,
            m.points_active AS member_points_active
        FROM transactions t
        JOIN outlets o ON t.outlet_id = o.id
        JOIN users u ON t.cashier_id = u.id
        LEFT JOIN members m ON t.member_id = m.id
        WHERE " . implode(' AND ', $whereParts) . "
        LIMIT 1
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $tx = $stmt->fetch();

    if (!$tx) {
        http_response_code(404);
        echo json_encode(['error' => 'Transaksi tidak ditemukan atau Anda tidak memiliki akses ke cabang tersebut.']);
        exit;
    }

    $canViewHpp = has_role(['owner', 'manajer_pusat', 'manajer', 'akuntan']);

    $stmtItems = $db->prepare('
        SELECT
            ti.id,
            ti.menu_id AS product_id,
            m.code,
            m.name,
            ti.quantity,
            ti.unit_price,
            ti.unit_hpp,
            ti.subtotal,
            ti.subtotal_hpp
        FROM transaction_items ti
        JOIN menus m ON ti.menu_id = m.id
        WHERE ti.transaction_id = ?
        ORDER BY ti.id ASC
    ');
    $stmtItems->execute([(int)$tx['id']]);
    $items = array_map(static function (array $it) use ($canViewHpp): array {
        $row = [
            'id' => (int)$it['id'],
            'product_id' => (int)$it['product_id'],
            'code' => (string)$it['code'],
            'name' => (string)$it['name'],
            'quantity' => (int)$it['quantity'],
            'unit_price' => (float)$it['unit_price'],
            'subtotal' => (float)$it['subtotal'],
        ];
        if ($canViewHpp) {
            $row['unit_hpp'] = (float)$it['unit_hpp'];
            $row['subtotal_hpp'] = (float)$it['subtotal_hpp'];
        }
        return $row;
    }, $stmtItems->fetchAll());

    $total = (float)$tx['total_amount'];
    $discount = (float)$tx['discount_amount'];
    $hpp = (float)$tx['total_hpp'];

    $detailPayload = [
        'id' => (int)$tx['id'],
        'transaction_id' => (int)$tx['id'],
        'invoice_no' => (string)$tx['invoice_no'],
        'outlet_id' => (int)$tx['outlet_id'],
        'outlet_name' => (string)$tx['outlet_name'],
        'outlet_code' => (string)$tx['outlet_code'],
        'cashier_id' => (int)$tx['cashier_id'],
        'cashier_name' => (string)$tx['cashier_name'],
        'customer_name' => (string)($tx['customer_name'] ?: 'Pelanggan Walk-in'),
        'payment_method' => (string)$tx['payment_method'],
        'payment_status' => (string)$tx['payment_status'],
        'transaction_status' => (string)$tx['transaction_status'],
        'qris_reference' => !empty($tx['qris_reference']) ? (string)$tx['qris_reference'] : null,
        'member_id' => $tx['member_id'] !== null ? (int)$tx['member_id'] : null,
        'member_name' => $tx['member_name'] !== null ? (string)$tx['member_name'] : null,
        'member_code' => $tx['member_code'] !== null ? (string)$tx['member_code'] : null,
        'member_phone' => $tx['member_phone'] !== null ? (string)$tx['member_phone'] : null,
        'member_tier' => $tx['member_tier'] !== null ? (string)$tx['member_tier'] : null,
        'new_points_balance' => $tx['member_points_active'] !== null ? (int)$tx['member_points_active'] : null,
        'voucher_code' => !empty($tx['voucher_code']) ? (string)$tx['voucher_code'] : null,
        'subtotal_amount' => $total + $discount,
        'discount_amount' => $discount,
        'points_earned' => (int)$tx['points_earned'],
        'total_amount' => $total,
        'cash_given' => (float)$tx['cash_given'],
        'change_due' => (float)$tx['change_due'],
        'created_at' => (string)$tx['created_at'],
        'items' => $items,
        'schema_has_qris_columns' => $schema['has_payment_status'] && $schema['has_qris_reference'],
    ];
    if ($canViewHpp) {
        $detailPayload['total_hpp'] = $hpp;
        $detailPayload['gross_profit'] = $total - $hpp;
    }
    echo json_encode($detailPayload);
    exit;
}

// =========================================================================
// 2. GET ?action=list (Default: Daftar Riwayat + Ringkasan + Full Search)
// =========================================================================
$q = trim((string)($_GET['q'] ?? ''));
$paymentMethod = trim((string)($_GET['payment_method'] ?? 'all'));
$paymentStatus = trim((string)($_GET['payment_status'] ?? 'all'));
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));
$requestedOutlet = trim((string)($_GET['outlet_id'] ?? 'all'));
$showAll = isset($_GET['show_all']) && ($_GET['show_all'] === '1' || $_GET['show_all'] === 'true');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = (int)($_GET['limit'] ?? 20);
$limit = max(5, min(200, $limit));

$where = [];
$params = [];

// Enforcement RBAC cabang di sisi server
$effectiveOutletId = null;
if ($isGlobalRole) {
    if ($requestedOutlet !== '' && $requestedOutlet !== 'all' && ctype_digit($requestedOutlet)) {
        $effectiveOutletId = (int)$requestedOutlet;
        $where[] = 't.outlet_id = ?';
        $params[] = $effectiveOutletId;
    }
} else {
    $effectiveOutletId = $userOutletId;
    $where[] = 't.outlet_id = ?';
    $params[] = $userOutletId;
}

// Filter metode bayar
if (in_array($paymentMethod, ['cash', 'qris_sandbox'], true)) {
    $where[] = 't.payment_method = ?';
    $params[] = $paymentMethod;
}

// Filter status bayar
if (in_array($paymentStatus, ['paid', 'pending', 'expired', 'cancelled'], true)) {
    $where[] = "({$statusExpr}) = ?";
    $params[] = $paymentStatus;
}

// Filter rentang tanggal
if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $where[] = 'DATE(t.created_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $where[] = 'DATE(t.created_at) <= ?';
    $params[] = $dateTo;
}

// Full-Database Search (tidak dibatasi halaman/limit tampilan awal)
if ($q !== '') {
    $like = '%' . $q . '%';
    $searchCols = [
        't.invoice_no LIKE ?',
        't.customer_name LIKE ?',
        'm.name LIKE ?',
        'm.phone LIKE ?',
        'm.member_code LIKE ?',
        'u.full_name LIKE ?',
        'u.username LIKE ?',
        't.voucher_code LIKE ?',
    ];
    foreach ($searchCols as $_) {
        $params[] = $like;
    }
    if ($schema['has_qris_reference']) {
        $searchCols[] = 't.qris_reference LIKE ?';
        $params[] = $like;
    }
    $where[] = '(' . implode(' OR ', $searchCols) . ')';
}

$whereSql = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
$joinSql = '
    FROM transactions t
    JOIN outlets o ON t.outlet_id = o.id
    JOIN users u ON t.cashier_id = u.id
    LEFT JOIN members m ON t.member_id = m.id
';

// Hitung ringkasan KPI atas SELURUH data yang cocok (sebelum LIMIT)
$stmtSummary = $db->prepare("
    SELECT
        COUNT(t.id) AS total_transactions,
        SUM(CASE WHEN ({$statusExpr}) = 'paid' THEN 1 ELSE 0 END) AS paid_transactions,
        COALESCE(SUM(CASE WHEN ({$statusExpr}) = 'paid' THEN t.total_amount ELSE 0 END), 0) AS total_omzet,
        COALESCE(SUM(CASE WHEN ({$statusExpr}) = 'paid' AND t.payment_method = 'cash' THEN t.total_amount ELSE 0 END), 0) AS cash_omzet,
        SUM(CASE WHEN ({$statusExpr}) = 'paid' AND t.payment_method = 'cash' THEN 1 ELSE 0 END) AS cash_count,
        COALESCE(SUM(CASE WHEN ({$statusExpr}) = 'paid' AND t.payment_method = 'qris_sandbox' THEN t.total_amount ELSE 0 END), 0) AS qris_omzet,
        SUM(CASE WHEN ({$statusExpr}) = 'paid' AND t.payment_method = 'qris_sandbox' THEN 1 ELSE 0 END) AS qris_count,
        COALESCE(SUM(CASE WHEN ({$statusExpr}) = 'paid' THEN t.total_hpp ELSE 0 END), 0) AS total_hpp
    {$joinSql}
    {$whereSql}
");
$stmtSummary->execute($params);
$summaryRow = $stmtSummary->fetch();

$totalMatching = (int)($summaryRow['total_transactions'] ?? 0);
$totalOmzet = (float)($summaryRow['total_omzet'] ?? 0);
$totalHpp = (float)($summaryRow['total_hpp'] ?? 0);

$effectiveLimit = $showAll ? 1000 : $limit;
$totalPages = $showAll ? 1 : max(1, (int)ceil($totalMatching / $effectiveLimit));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = $showAll ? 0 : ($page - 1) * $effectiveLimit;

$sqlList = "
    SELECT
        t.id,
        t.outlet_id,
        t.invoice_no,
        t.customer_name,
        t.payment_method,
        t.voucher_code,
        t.discount_amount,
        t.points_earned,
        t.total_amount,
        t.total_hpp,
        t.transaction_status,
        t.created_at,
        {$statusExpr} AS payment_status,
        {$qrisSelectExpr},
        o.name AS outlet_name,
        o.code AS outlet_code,
        u.full_name AS cashier_name,
        m.name AS member_name,
        m.member_code,
        m.phone AS member_phone,
        m.tier AS member_tier,
        (SELECT COUNT(*) FROM transaction_items ti WHERE ti.transaction_id = t.id) AS items_count
    {$joinSql}
    {$whereSql}
    ORDER BY t.created_at DESC, t.id DESC
    LIMIT {$effectiveLimit} OFFSET {$offset}
";

$stmtList = $db->prepare($sqlList);
$stmtList->execute($params);
$rows = array_map(static function (array $r): array {
    $total = (float)$r['total_amount'];
    $hpp = (float)$r['total_hpp'];
    return [
        'id' => (int)$r['id'],
        'outlet_id' => (int)$r['outlet_id'],
        'outlet_name' => (string)$r['outlet_name'],
        'outlet_code' => (string)$r['outlet_code'],
        'invoice_no' => (string)$r['invoice_no'],
        'customer_name' => (string)($r['customer_name'] ?: 'Pelanggan Walk-in'),
        'cashier_name' => (string)$r['cashier_name'],
        'member_name' => $r['member_name'] !== null ? (string)$r['member_name'] : null,
        'member_code' => $r['member_code'] !== null ? (string)$r['member_code'] : null,
        'member_phone' => $r['member_phone'] !== null ? (string)$r['member_phone'] : null,
        'member_tier' => $r['member_tier'] !== null ? (string)$r['member_tier'] : null,
        'payment_method' => (string)$r['payment_method'],
        'payment_status' => (string)$r['payment_status'],
        'qris_reference' => !empty($r['qris_reference']) ? (string)$r['qris_reference'] : null,
        'voucher_code' => !empty($r['voucher_code']) ? (string)$r['voucher_code'] : null,
        'discount_amount' => (float)$r['discount_amount'],
        'points_earned' => (int)$r['points_earned'],
        'total_amount' => $total,
        'total_hpp' => $hpp,
        'gross_profit' => $total - $hpp,
        'items_count' => (int)$r['items_count'],
        'created_at' => (string)$r['created_at'],
    ];
}, $stmtList->fetchAll());

echo json_encode([
    'scope' => [
        'is_global' => $isGlobalRole,
        'outlet_id' => $effectiveOutletId,
        'role' => normalize_role((string)$user['role']),
    ],
    'summary' => [
        'total_transactions' => $totalMatching,
        'paid_transactions' => (int)($summaryRow['paid_transactions'] ?? 0),
        'total_omzet' => $totalOmzet,
        'cash_omzet' => (float)($summaryRow['cash_omzet'] ?? 0),
        'cash_count' => (int)($summaryRow['cash_count'] ?? 0),
        'qris_omzet' => (float)($summaryRow['qris_omzet'] ?? 0),
        'qris_count' => (int)($summaryRow['qris_count'] ?? 0),
        'total_hpp' => $totalHpp,
        'gross_profit' => $totalOmzet - $totalHpp,
    ],
    'pagination' => [
        'page' => $page,
        'limit' => $effectiveLimit,
        'total_items' => $totalMatching,
        'total_pages' => $totalPages,
        'show_all' => $showAll,
    ],
    'transactions' => $rows,
    'schema_has_qris_columns' => $schema['has_payment_status'] && $schema['has_qris_reference'],
]);
