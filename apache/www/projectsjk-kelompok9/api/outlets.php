<?php
/**
 * API Daftar Cabang Outlet & HQ
 * Parameter opsional: ?scope=cabang|pusat|all (default: 'cabang' agar HQ tidak muncul di dropdown kasir/omzet)
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$db = getDb();
$scope = strtolower(trim((string)($_GET['scope'] ?? 'cabang')));

$hasTypeCol = false;
try {
    $check = $db->query("
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'outlets'
          AND COLUMN_NAME = 'type'
        LIMIT 1
    ");
    $hasTypeCol = (bool)$check->fetchColumn();
} catch (Throwable $e) {
    error_log('[KopiKita Outlets] Gagal memeriksa kolom outlets.type: ' . $e->getMessage());
    $hasTypeCol = false;
}

if ($hasTypeCol) {
    if ($scope === 'all') {
        $stmt = $db->query("SELECT * FROM outlets WHERE is_active = 1 ORDER BY CASE WHEN type = 'pusat' THEN 0 ELSE 1 END, id ASC");
    } elseif ($scope === 'pusat') {
        $stmt = $db->query("SELECT * FROM outlets WHERE is_active = 1 AND type = 'pusat' ORDER BY id ASC");
    } else {
        $stmt = $db->query("SELECT * FROM outlets WHERE is_active = 1 AND type = 'cabang' ORDER BY id ASC");
    }
} else {
    $stmt = $db->query('SELECT * FROM outlets WHERE is_active = 1 ORDER BY id ASC');
}

echo json_encode($stmt->fetchAll());

