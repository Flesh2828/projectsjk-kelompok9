<?php
/**
 * API Dashboard Laba-Rugi, Omzet & Konsolidasi Multi-Outlet (F06)
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';

$user = requireApiAuth(['owner', 'manajer_pusat', 'manajer', 'akuntan']);
$userRole = normalize_role((string)($user['role'] ?? ''));

$db = getDb();
$requestedOutlet = $_GET['outlet_id'] ?? 'all';
$search = trim((string)($_GET['search'] ?? ''));

// Validasi RBAC sisi server: Manajer hanya boleh melihat data cabangnya sendiri
if ($userRole === 'manajer') {
    $outletFilter = (string)((int)($user['outlet_id'] ?? 0));
} else {
    $outletFilter = ($requestedOutlet !== '' && $requestedOutlet !== 'all' && is_numeric($requestedOutlet))
        ? (string)((int)$requestedOutlet)
        : 'all';
}

$whereClause = "WHERE t.transaction_status = 'completed' AND t.payment_status = 'paid'";
$params = [];

if ($outletFilter !== 'all') {
    $whereClause .= ' AND t.outlet_id = ?';
    $params[] = (int)$outletFilter;
}

// 1. Ringkasan Metrik Finansial
$stmtSummary = $db->prepare("
    SELECT 
        COUNT(t.id) as total_transactions,
        COALESCE(SUM(t.total_amount), 0) as total_omzet,
        COALESCE(SUM(t.total_hpp), 0) as total_hpp,
        (COALESCE(SUM(t.total_amount), 0) - COALESCE(SUM(t.total_hpp), 0)) as gross_profit
    FROM transactions t
    $whereClause
");
$stmtSummary->execute($params);
$summary = $stmtSummary->fetch();

$totalOmzet = (float)($summary['total_omzet'] ?? 0);
$grossProfit = (float)($summary['gross_profit'] ?? 0);
$marginPct = $totalOmzet > 0 ? round(($grossProfit / $totalOmzet) * 100, 1) : 0;
$summary['margin_pct'] = $marginPct;

// 2. Performa Penjualan Antar-Cabang (Konsolidasi Owner/Manajer Pusat/Akuntan View atau Cabang Manajer)
$outletTypeFilter = hasOutletTypeColumn($db) ? " AND ot.type = 'cabang'" : '';
$perfSql = "
    SELECT 
        ot.id as outlet_id,
        ot.name as outlet_name,
        COUNT(t.id) as transactions_count,
        COALESCE(SUM(t.total_amount), 0) as total_omzet,
        COALESCE(SUM(t.total_hpp), 0) as total_hpp,
        (COALESCE(SUM(t.total_amount), 0) - COALESCE(SUM(t.total_hpp), 0)) as gross_profit
    FROM outlets ot
    LEFT JOIN transactions t ON t.outlet_id = ot.id AND t.transaction_status = 'completed' AND t.payment_status = 'paid'
    WHERE ot.is_active = 1{$outletTypeFilter}
";
$perfParams = [];
if ($userRole === 'manajer') {
    $perfSql .= ' AND ot.id = ?';
    $perfParams[] = (int)$outletFilter;
}
$perfSql .= ' GROUP BY ot.id, ot.name ORDER BY total_omzet DESC';

$stmtOutletPerf = $db->prepare($perfSql);
$stmtOutletPerf->execute($perfParams);
$outletPerformance = $stmtOutletPerf->fetchAll();

// 3. Top Selling Menu (Menu Terlaris)
$stmtTop = $db->prepare("
    SELECT 
        p.name,
        SUM(ti.quantity) as total_sold,
        SUM(ti.subtotal) as total_revenue,
        SUM(ti.subtotal_hpp) as total_hpp,
        (SUM(ti.subtotal) - SUM(ti.subtotal_hpp)) as total_profit
    FROM transaction_items ti
    JOIN transactions t ON ti.transaction_id = t.id
    JOIN menus p ON ti.menu_id = p.id
    $whereClause
    GROUP BY p.id, p.name
    ORDER BY total_sold DESC
    LIMIT 5
");
$stmtTop->execute($params);
$topMenus = $stmtTop->fetchAll();

// 4. Transaksi Penjualan Terakhir (atau Hasil Pencarian Invoice/Pelanggan)
$recentWhere = $whereClause;
$recentParams = $params;
$recentLimit = 10;

if ($search !== '') {
    $recentWhere .= ' AND (t.invoice_no LIKE ? OR t.customer_name LIKE ?)';
    $likeParam = '%' . $search . '%';
    $recentParams[] = $likeParam;
    $recentParams[] = $likeParam;
    $recentLimit = 50;
}

$stmtRecent = $db->prepare("
    SELECT 
        t.id, 
        t.invoice_no, 
        t.customer_name, 
        t.payment_method, 
        t.payment_status,
        t.total_amount, 
        t.total_hpp,
        (t.total_amount - t.total_hpp) as gross_profit, 
        t.created_at, 
        ot.name as outlet_name
    FROM transactions t
    JOIN outlets ot ON t.outlet_id = ot.id
    $recentWhere
    ORDER BY t.id DESC
    LIMIT $recentLimit
");
$stmtRecent->execute($recentParams);
$recentOrders = $stmtRecent->fetchAll();

echo json_encode([
    'summary' => $summary,
    'outlet_performance' => $outletPerformance,
    'top_menus' => $topMenus,
    'recent_orders' => $recentOrders,
    'locked_outlet_id' => $userRole === 'manajer' ? (int)$outletFilter : null
]);

