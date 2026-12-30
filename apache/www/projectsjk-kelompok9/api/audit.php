<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';

function auditResponse(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function auditBody(): array
{
    $raw = file_get_contents('php://input');
    $body = json_decode($raw ?: '', true);
    return is_array($body) ? $body : $_POST;
}

function auditUser(): array
{
    $user = current_user();
    return is_array($user) ? $user : [];
}

function auditRole(): string
{
    return normalize_role((string)(auditUser()['role'] ?? ''));
}

function auditOutlet(): ?int
{
    $id = auditUser()['outlet_id'] ?? null;
    return $id !== null ? (int)$id : null;
}

function auditCanSeeAll(): bool
{
    return in_array(auditRole(), ['owner', 'manajer_pusat', 'akuntan'], true);
}

function auditRequireOutlet(): int
{
    $outlet = auditOutlet();

    if (!auditCanSeeAll() && (!$outlet || $outlet < 1)) {
        auditResponse(403, ['error' => 'Akun tidak memiliki outlet yang valid.']);
    }

    return (int)$outlet;
}

function auditWrite(
    PDO $db,
    string $action,
    string $table,
    ?int $targetId,
    ?int $outletId,
    ?array $before,
    ?array $after,
    string $reason
): void {
    $user = auditUser();

    $stmt = $db->prepare("
        INSERT INTO audit_logs (
            outlet_id, user_id, username, user_role,
            action_type, target_table, target_id,
            before_data, after_data, reason
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        $outletId,
        (int)$user['id'],
        (string)($user['username'] ?? $user['full_name'] ?? 'unknown'),
        auditRole(),
        $action,
        $table,
        $targetId,
        $before !== null ? json_encode($before, JSON_UNESCAPED_UNICODE) : null,
        $after !== null ? json_encode($after, JSON_UNESCAPED_UNICODE) : null,
        $reason
    ]);
}

function auditRequireMethod(string $expected): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($method !== $expected) {
        header('Allow: ' . $expected);
        auditResponse(405, ['error' => 'Metode request tidak diizinkan.']);
    }
}

/*
 * Kasir dan barista tidak diperbolehkan mengakses API ini.
 */
$user = requireApiAuth(['owner', 'manajer_pusat', 'manajer', 'akuntan', 'staff_gudang']);

$db = getDb();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$requestBody = $method === 'POST' ? auditBody() : [];
$action = (string)($_GET['action'] ?? $requestBody['action'] ?? '');

try {
    /*
     * GET: AUDIT LOG
     */
    if ($method === 'GET' && $action === 'logs') {
        if (!in_array(auditRole(), ['owner', 'manajer_pusat', 'manajer', 'akuntan'], true)) {
            auditResponse(403, ['error' => 'Anda tidak memiliki akses audit log.']);
        }

        $sql = "
            SELECT id, outlet_id, user_id, username, user_role,
                   action_type, target_table, target_id,
                   before_data, after_data, reason, created_at
            FROM audit_logs
            WHERE 1 = 1
        ";
        $params = [];

        if (!auditCanSeeAll()) {
            $sql .= " AND outlet_id = ?";
            $params[] = auditRequireOutlet();
        }

        if (!empty($_GET['action_type'])) {
            $sql .= " AND action_type = ?";
            $params[] = (string)$_GET['action_type'];
        }

        if (!empty($_GET['search'])) {
            $search = '%' . trim((string)$_GET['search']) . '%';
            $sql .= " AND (username LIKE ? OR reason LIKE ? OR target_table LIKE ?)";
            array_push($params, $search, $search, $search);
        }

        $sql .= " ORDER BY created_at DESC LIMIT 200";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);

        auditResponse(200, [
            'success' => true,
            'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
    }

    /*
     * GET: RIWAYAT STOCK OPNAME
     */
    if ($method === 'GET' && $action === 'opnames') {
        $sql = "
            SELECT so.*, i.name AS ingredient_name,
                   i.unit, o.name AS outlet_name,
                   u.full_name AS creator_name
            FROM stock_opnames so
            JOIN ingredients i ON i.id = so.ingredient_id
            JOIN outlets o ON o.id = so.outlet_id
            JOIN users u ON u.id = so.created_by
            WHERE 1 = 1
        ";
        $params = [];

        if (!auditCanSeeAll()) {
            $sql .= " AND so.outlet_id = ?";
            $params[] = auditRequireOutlet();
        }

        if (!empty($_GET['ingredient_id'])) {
            $sql .= " AND so.ingredient_id = ?";
            $params[] = (int)$_GET['ingredient_id'];
        }

        $sql .= " ORDER BY so.created_at DESC LIMIT 200";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $avgStmt = $db->prepare("
            SELECT COALESCE(AVG(ABS(CASE WHEN diff_qty < 0 THEN diff_pct END)), 0) AS average_shrinkage
            FROM stock_opnames
            WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            " . (auditCanSeeAll() ? "" : " AND outlet_id = ?")
        );
        $avgStmt->execute(auditCanSeeAll() ? [] : [auditRequireOutlet()]);
        $average = (float)$avgStmt->fetchColumn();

        auditResponse(200, [
            'success' => true,
            'data' => $rows,
            'average_shrinkage' => round($average, 4),
            'target_shrinkage' => 2.0
        ]);
    }

    /*
     * GET: DAFTAR BAHAN DAN STOK OUTLET
     */
    if ($method === 'GET' && $action === 'ingredients') {
        if (!in_array(auditRole(), ['owner', 'manajer_pusat', 'manajer', 'staff_gudang'], true)) {
            auditResponse(403, ['error' => 'Akses daftar stok ditolak.']);
        }

        $outletId = auditCanSeeAll()
            ? (int)($_GET['outlet_id'] ?? 0)
            : auditRequireOutlet();

        if ($outletId < 1) {
            auditResponse(422, [
                'error' => 'Pilih outlet yang valid untuk melihat daftar stok.'
            ]);
        }

        $sql = "
    SELECT i.id AS ingredient_id, i.sku, i.name,
           i.unit, i.cost_per_unit,
           COALESCE(os.current_stock, 0) AS current_stock,
           ? AS outlet_id
    FROM ingredients i
    LEFT JOIN outlet_stocks os
        ON os.ingredient_id = i.id
        AND os.outlet_id = ?
    ORDER BY i.name
";

$params = [$outletId, $outletId];
$stmt = $db->prepare($sql);
        $stmt->execute($params);

        auditResponse(200, [
            'success' => true,
            'data' => $stmt->fetchAll(PDO::FETCH_ASSOC)
        ]);
    }

    /*
     * GET: CARI TRANSAKSI BERDASARKAN NOMOR INVOICE
     */
    if ($method === 'GET' && $action === 'find_transaction') {
        if (!in_array(auditRole(), ['owner', 'manajer_pusat', 'manajer'], true)) {
            auditResponse(403, ['error' => 'Anda tidak memiliki akses pencarian transaksi void.']);
        }

        $invoice = trim((string)($_GET['invoice_no'] ?? ''));

        if ($invoice === '') {
            auditResponse(400, ['error' => 'Nomor invoice wajib diisi.']);
        }

        $sql = "
            SELECT t.*, o.name AS outlet_name,
                   u.full_name AS cashier_name,
                   m.name AS member_name
            FROM transactions t
            JOIN outlets o ON o.id = t.outlet_id
            JOIN users u ON u.id = t.cashier_id
            LEFT JOIN members m ON m.id = t.member_id
            WHERE t.invoice_no = ?
              AND t.transaction_status = 'completed'
        ";
        $params = [$invoice];

        if (!auditCanSeeAll()) {
            $sql .= " AND t.outlet_id = ?";
            $params[] = auditRequireOutlet();
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $transaction = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$transaction) {
            auditResponse(404, ['error' => 'Transaksi tidak ditemukan.']);
        }

        $itemStmt = $db->prepare("
            SELECT ti.*, menus.name AS menu_name
            FROM transaction_items ti
            JOIN menus ON menus.id = ti.menu_id
            WHERE ti.transaction_id = ?
        ");
        $itemStmt->execute([(int)$transaction['id']]);

        $transaction['items'] = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        auditResponse(200, [
            'success' => true,
            'data' => $transaction
        ]);
    }
    /*
     * POST: VOID TRANSAKSI
     */
    if ($method === 'POST' && $action === 'void_transaction') {
        if (!in_array(auditRole(), ['owner', 'manajer_pusat', 'manajer'], true)) {
            auditResponse(403, ['error' => 'Hanya owner dan manajer yang boleh melakukan void.']);
        }

        $body = auditBody();
        $invoice = trim((string)($body['invoice_no'] ?? ''));
        $reason = trim((string)($body['reason'] ?? ''));

        if ($invoice === '' || mb_strlen($reason) < 5) {
            auditResponse(422, [
                'error' => 'Nomor invoice wajib diisi dan alasan minimal 5 karakter.'
            ]);
        }

        $db->beginTransaction();

        $sql = "
            SELECT * FROM transactions
            WHERE invoice_no = ?
            FOR UPDATE
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$invoice]);
        $transaction = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$transaction) {
            $db->rollBack();
            auditResponse(404, ['error' => 'Transaksi tidak ditemukan.']);
        }

        $outletId = (int)$transaction['outlet_id'];

        if (!auditCanSeeAll() && $outletId !== auditRequireOutlet()) {
            $db->rollBack();
            auditResponse(403, ['error' => 'Transaksi berada di outlet lain.']);
        }


        if ($transaction['transaction_status'] !== 'completed') {
            $db->rollBack();
            auditResponse(409, ['error' => 'Transaksi sudah dibatalkan atau tidak berstatus completed.']);
        }

        $transactionId = (int)$transaction['id'];

                /*
         * Kembalikan stok berdasarkan mutasi OUT_SALE asli dari POS.
         */
        $mutationStmt = $db->prepare("
            SELECT ingredient_id, quantity
            FROM inventory_mutations
            WHERE outlet_id = ?
              AND reference_id = ?
              AND mutation_type = 'OUT_SALE'
            FOR UPDATE
        ");
        $mutationStmt->execute([$outletId, $invoice]);
        $deductions = $mutationStmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$deductions) {
            $bomFallbackStmt = $db->prepare("
                SELECT rb.ingredient_id, SUM(ti.quantity * rb.dosage) AS quantity
                FROM transaction_items ti
                INNER JOIN recipes_bom rb ON rb.menu_id = ti.menu_id
                WHERE ti.transaction_id = ?
                GROUP BY rb.ingredient_id
            ");
            $bomFallbackStmt->execute([$transactionId]);
            $deductions = $bomFallbackStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $restoreMap = [];

        foreach ($deductions as $row) {
            $ingredientId = (int)$row['ingredient_id'];
            $qty = (float)$row['quantity'];

            $restoreMap[$ingredientId] =
                ($restoreMap[$ingredientId] ?? 0) + $qty;
        }

        foreach ($restoreMap as $ingredientId => $qty) {
            $ensureStock = $db->prepare("
                INSERT INTO outlet_stocks (outlet_id, ingredient_id, current_stock)
                VALUES (?, ?, 0)
                ON DUPLICATE KEY UPDATE id = id
            ");
            $ensureStock->execute([$outletId, $ingredientId]);

            $stockStmt = $db->prepare("
                SELECT current_stock
                FROM outlet_stocks
                WHERE outlet_id = ? AND ingredient_id = ?
                FOR UPDATE
            ");
            $stockStmt->execute([$outletId, $ingredientId]);
            $stock = $stockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$stock) {
                throw new RuntimeException(
                    "Data stok bahan ID {$ingredientId} tidak ditemukan."
                );
            }

            $beforeStock = (float)$stock['current_stock'];
            $afterStock = $beforeStock + $qty;

            $updateStock = $db->prepare("
                UPDATE outlet_stocks
                SET current_stock = ?, updated_at = CURRENT_TIMESTAMP
                WHERE outlet_id = ? AND ingredient_id = ?
            ");
            $updateStock->execute([
                $afterStock,
                $outletId,
                $ingredientId
            ]);

            $restoreMutation = $db->prepare("
                INSERT INTO inventory_mutations (
                    outlet_id, ingredient_id, mutation_type,
                    quantity, reference_id, notes, created_by
                )
                VALUES (?, ?, 'IN', ?, ?, ?, ?)
            ");
            $restoreMutation->execute([
                $outletId,
                $ingredientId,
                $qty,
                $invoice,
                "Pengembalian stok akibat void transaksi {$invoice}",
                (int)$user['id']
            ]);
        }
        /*
         * Kembalikan poin member dengan ledger adjust negatif.
         */
        if (!empty($transaction['member_id']) && (int)$transaction['points_earned'] > 0) {
            $memberId = (int)$transaction['member_id'];
            $points = (int)$transaction['points_earned'];

            $memberStmt = $db->prepare("
                SELECT points_active, points_cumulative
                FROM members WHERE id = ? FOR UPDATE
            ");
            $memberStmt->execute([$memberId]);
            $member = $memberStmt->fetch(PDO::FETCH_ASSOC);

            if (!$member) {
                throw new RuntimeException("Data member tidak ditemukan.");
            }

            $currentActive = (int)$member['points_active'];
            $currentCumulative = (int)$member['points_cumulative'];

            if ($currentActive < $points) {
                throw new RuntimeException(
                    "Void dibatalkan: saldo poin aktif member tidak mencukupi untuk membatalkan poin transaksi."
                );
            }

            $newActive = $currentActive - $points;
            $newCumulative = max(0, $currentCumulative - $points);

            $tier = $newCumulative >= 100
                ? 'Gold'
                : ($newCumulative >= 50 ? 'Silver' : 'Bronze');

            $updateMember = $db->prepare("
                UPDATE members
                SET points_active = ?, points_cumulative = ?, tier = ?
                WHERE id = ?
            ");
            $updateMember->execute([
                $newActive,
                $newCumulative,
                $tier,
                $memberId
            ]);

            $ledger = $db->prepare("
                INSERT INTO member_point_ledger (
                    member_id, outlet_id, transaction_id,
                    type, points, amount, description
                )
                VALUES (?, ?, ?, 'adjust', ?, ?, ?)
            ");
            $ledger->execute([
                $memberId,
                $outletId,
                $transactionId,
                -$points,
                0,
                "Pembatalan poin transaksi {$invoice}"
            ]);
        }
        /*
         * Pulihkan voucher yang digunakan oleh transaksi ini.
         */
        if (!empty($transaction['member_id']) && !empty($transaction['voucher_code'])) {
            $voucher = $db->prepare("
                UPDATE member_vouchers
                SET status = CASE
                        WHEN expires_at >= NOW() THEN 'active'
                        ELSE 'expired'
                    END,
                    redeemed_at = NULL,
                    transaction_id = NULL
                WHERE transaction_id = ?
                  AND voucher_code = ?
                  AND status = 'used'
            ");
            $voucher->execute([
                $transactionId,
                $transaction['voucher_code']
            ]);
        }

        $updateTransaction = $db->prepare("
            UPDATE transactions
            SET transaction_status = 'cancelled',
                payment_status = 'cancelled'
            WHERE id = ? AND transaction_status = 'completed'
        ");
        $updateTransaction->execute([$transactionId]);

        if ($updateTransaction->rowCount() !== 1) {
            throw new RuntimeException('Status transaksi gagal diperbarui.');
        }

        auditWrite(
            $db,
            'void_transaction',
            'transactions',
            $transactionId,
            $outletId,
            $transaction,
            ['transaction_status' => 'cancelled', 'payment_status' => 'cancelled'],
            $reason
        );

        $db->commit();

        auditResponse(200, [
            'success' => true,
            'message' => 'Transaksi berhasil dibatalkan dan stok telah dikembalikan.',
            'invoice_no' => $invoice
        ]);
    }

    /*
     * POST: STOCK OPNAME
     */
    if ($method === 'POST' && $action === 'stock_opname') {
        if (!in_array(auditRole(), ['owner', 'manajer_pusat', 'manajer', 'staff_gudang'], true)) {
            auditResponse(403, ['error' => 'Anda tidak memiliki izin stock opname.']);
        }

        $body = auditBody();

        $ingredientId = (int)($body['ingredient_id'] ?? 0);
        $physicalStock = $body['physical_stock'] ?? null;
        $reason = trim((string)($body['reason'] ?? ''));

        $outletId = auditCanSeeAll()
            ? (int)($body['outlet_id'] ?? 0)
            : auditRequireOutlet();

        if (
            $ingredientId < 1 ||
            $outletId < 1 ||
            !is_numeric($physicalStock) ||
            (float)$physicalStock < 0 ||
            mb_strlen($reason) < 5
        ) {
            auditResponse(422, [
                'error' => 'Bahan, outlet, stok fisik valid, dan alasan minimal 5 karakter wajib diisi.'
            ]);
        }

        $physicalStock = (float)$physicalStock;

        $db->beginTransaction();

        $createStock = $db->prepare("
            INSERT INTO outlet_stocks (outlet_id, ingredient_id, current_stock)
            VALUES (?, ?, 0)
            ON DUPLICATE KEY UPDATE id = id
        ");
        $createStock->execute([$outletId, $ingredientId]);

        $stockStmt = $db->prepare("
            SELECT os.current_stock, i.name, i.cost_per_unit
            FROM outlet_stocks os
            JOIN ingredients i ON i.id = os.ingredient_id
            WHERE os.outlet_id = ? AND os.ingredient_id = ?
            FOR UPDATE
        ");
        $stockStmt->execute([$outletId, $ingredientId]);
        $stock = $stockStmt->fetch(PDO::FETCH_ASSOC);

        if (!$stock) {
            throw new RuntimeException("Data bahan atau stok tidak ditemukan.");
        }

        $systemStock = (float)$stock['current_stock'];
        $diffQty = $physicalStock - $systemStock;
        $diffPct = $systemStock != 0
            ? ($diffQty / $systemStock) * 100
            : ($diffQty == 0 ? 0 : 100);
        $costImpact = $diffQty * (float)$stock['cost_per_unit'];

        $opnameCode = 'OPN-' . date('YmdHis') . '-' . random_int(100, 999);
        $userId = (int)$user['id'];

        $insert = $db->prepare("
            INSERT INTO stock_opnames (
                opname_code, outlet_id, ingredient_id,
                system_stock, physical_stock, diff_qty,
                diff_pct, cost_impact, reason, created_by
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $insert->execute([
            $opnameCode,
            $outletId,
            $ingredientId,
            $systemStock,
            $physicalStock,
            $diffQty,
            $diffPct,
            $costImpact,
            $reason,
            $userId
        ]);

        $opnameId = (int)$db->lastInsertId();

        $update = $db->prepare("
            UPDATE outlet_stocks
            SET current_stock = ?, updated_at = CURRENT_TIMESTAMP
            WHERE outlet_id = ? AND ingredient_id = ?
        ");
        $update->execute([$physicalStock, $outletId, $ingredientId]);

        $directionLabel = $diffQty > 0
            ? 'bertambah'
            : ($diffQty < 0 ? 'berkurang' : 'tidak berubah');

        $mutationNotes = "Stock opname: stok {$directionLabel} sebesar "
            . number_format(abs($diffQty), 2, '.', '')
            . ". Alasan: {$reason}";

        $mutation = $db->prepare("
            INSERT INTO inventory_mutations (
                outlet_id, ingredient_id, mutation_type,
                quantity, reference_id, notes, created_by
            )
            VALUES (?, ?, 'ADJUSTMENT', ?, ?, ?, ?)
        ");
        $mutation->execute([
            $outletId,
            $ingredientId,
            abs($diffQty),
            $opnameCode,
            $mutationNotes,
            $userId
        ]);

        auditWrite(
            $db,
            'stock_opname',
            'stock_opnames',
            $opnameId,
            $outletId,
            ['system_stock' => $systemStock],
            [
                'physical_stock' => $physicalStock,
                'diff_qty' => $diffQty,
                'diff_pct' => $diffPct,
                'cost_impact' => $costImpact
            ],
            $reason
        );

        $db->commit();

        auditResponse(201, [
            'success' => true,
            'message' => 'Stock opname berhasil disimpan.',
            'data' => [
                'opname_code' => $opnameCode,
                'system_stock' => $systemStock,
                'physical_stock' => $physicalStock,
                'diff_qty' => $diffQty,
                'diff_pct' => round($diffPct, 4),
                'cost_impact' => $costImpact
            ]
        ]);
    }

    auditResponse(400, ['error' => 'Action tidak dikenal atau metode tidak didukung.']);

} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    error_log('[F10 Audit API] ' . $e->getMessage());

    auditResponse(500, [
        'error' => 'Terjadi kesalahan saat memproses permintaan audit.'
    ]);
}
