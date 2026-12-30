<?php
/**
 * API Transaksi Kasir POS, Lookup Member, Voucher & Pemotongan Stok Otomatis BOM (F02, F03, F04)
 * Menjamin target SLA PRD <= 1.5 detik dan atomicity penuh via PDO Transaction.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';

// Pastikan pengguna sudah login
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode([
        'error' => 'Unauthorized: Silakan login terlebih dahulu.'
    ]);
    exit;
}

// Pembatasan ketat POS hanya untuk Kasir dan Barista
if (!has_role(['kasir', 'barista'])) {
    http_response_code(403);
    echo json_encode([
        'error' => 'Forbidden: Hanya peran Kasir atau Barista yang diizinkan mengakses POS.'
    ]);
    exit;
}

$sessionUser = current_user();
$outletId = isset($sessionUser['outlet_id']) ? (int)$sessionUser['outlet_id'] : 0;
if ($outletId <= 0) {
    http_response_code(403);
    echo json_encode([
        'error' => 'Akun Anda tidak terhubung ke cabang manapun (outlet_id kosong). Hubungi administrator.'
    ]);
    exit;
}

require_once __DIR__ . '/../config/db.php';

/**
 * Deteksi ketersediaan kolom payment_status dan qris_reference pada tabel transactions
 * agar tetap kompatibel sebelum & sesudah migrasi schema merge.
 */
function detectTransactionSchema(PDO $db): array {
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
        // Fallback aman jika metadata tidak terbaca
    }
    return [
        'has_payment_status' => $hasPaymentStatus,
        'has_qris_reference' => $hasQrisReference,
    ];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';
$db = getDb();

// =========================================================================
// 1. GET ?action=lookup_member&q=... (Pencarian Member & Voucher Aktif)
// =========================================================================
if ($method === 'GET' && $action === 'lookup_member') {

    $query = trim((string)($_GET['q'] ?? ''));
    if ($query === '') {
        http_response_code(400);
        echo json_encode([
            'error' => 'Masukkan nomor HP atau kode member terlebih dahulu.'
        ]);
        exit;
    }

    $digitsOnly = preg_replace('/\D+/', '', $query) ?? '';
    $phoneVariantA = $digitsOnly;
    $phoneVariantB = $digitsOnly;

    if ($digitsOnly !== '') {
        if (str_starts_with($digitsOnly, '62')) {
            $phoneVariantB = '0' . substr($digitsOnly, 2);
        } elseif (str_starts_with($digitsOnly, '0')) {
            $phoneVariantB = '62' . substr($digitsOnly, 1);
        }
    }

    try {
        if ($digitsOnly !== '') {
            $stmtMember = $db->prepare("
                SELECT id, member_code, name, phone, tier, points_active, points_cumulative
                FROM members
                WHERE UPPER(member_code) = UPPER(?)
                   OR phone = ?
                   OR REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '+', '') IN (?, ?)
                LIMIT 1
            ");
            $stmtMember->execute([$query, $query, $phoneVariantA, $phoneVariantB]);
        } else {
            $stmtMember = $db->prepare("
                SELECT id, member_code, name, phone, tier, points_active, points_cumulative
                FROM members
                WHERE UPPER(member_code) = UPPER(?)
                   OR phone = ?
                LIMIT 1
            ");
            $stmtMember->execute([$query, $query]);
        }

        $member = $stmtMember->fetch();

        if (!$member) {
            http_response_code(404);
            echo json_encode([
                'error' => 'Member tidak ditemukan. Periksa nomor HP atau kode member.'
            ]);
            exit;
        }

        $stmtVouchers = $db->prepare("
            SELECT
                mv.id,
                mv.voucher_code,
                mv.status,
                mv.expires_at,
                vc.id AS catalog_id,
                vc.code AS catalog_code,
                vc.title,
                vc.discount_type,
                vc.discount_value,
                vc.min_purchase,
                vc.cost_points
            FROM member_vouchers mv
            JOIN voucher_catalog vc ON mv.catalog_id = vc.id
            WHERE mv.member_id = ?
              AND mv.status = 'active'
              AND (mv.expires_at IS NULL OR mv.expires_at >= NOW())
            ORDER BY mv.expires_at ASC, mv.id ASC
        ");
        $stmtVouchers->execute([(int)$member['id']]);
        $vouchers = $stmtVouchers->fetchAll();

        $normalizedVouchers = array_map(static function (array $v): array {
            return [
                'id' => (int)$v['id'],
                'voucher_code' => (string)$v['voucher_code'],
                'status' => (string)$v['status'],
                'expires_at' => $v['expires_at'],
                'catalog_id' => (int)$v['catalog_id'],
                'catalog_code' => (string)$v['catalog_code'],
                'title' => (string)$v['title'],
                'discount_type' => (string)$v['discount_type'],
                'discount_value' => (float)$v['discount_value'],
                'min_purchase' => (float)$v['min_purchase'],
                'cost_points' => (int)$v['cost_points'],
            ];
        }, $vouchers);

        echo json_encode([
            'member' => [
                'id' => (int)$member['id'],
                'member_code' => (string)$member['member_code'],
                'name' => (string)$member['name'],
                'phone' => (string)$member['phone'],
                'tier' => (string)$member['tier'],
                'points_active' => (int)$member['points_active'],
                'points_cumulative' => (int)$member['points_cumulative'],
            ],
            'vouchers' => $normalizedVouchers,
        ]);
    } catch (PDOException $e) {
        error_log('[KopiKita POS] Gagal lookup member: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'error' => 'Gagal mencari data member di database.'
        ]);
    }
    exit;
}

// =========================================================================
// 2. POST CHECKOUT POS (Atomic: Order + BOM + Voucher + Points + Ledger)
// =========================================================================
if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'error' => 'Method Not Allowed',
        'message' => 'Metode request tidak diizinkan. Gunakan POST untuk checkout atau GET ?action=lookup_member untuk mencari member.'
    ]);
    exit;
}

// POS checkout hanya dapat digunakan oleh kasir dan barista (sudah divalidasi di atas)
$startTime = microtime(true);

$inputRaw = file_get_contents('php://input');
$body = json_decode($inputRaw, true);
if (!is_array($body)) {
    $body = $_POST;
}

$user = $sessionUser;
$cashierId = (int)$user['id'];
$customerName = !empty($body['customer_name']) ? trim((string)$body['customer_name']) : 'Pelanggan Walk-in';
$paymentMethod = !empty($body['payment_method']) ? trim((string)$body['payment_method']) : 'cash';
if ($paymentMethod === 'qris_sandbox') {
    http_response_code(400);
    echo json_encode([
        'error' => 'Pembayaran QRIS Sandbox harus melalui gateway api/qris_sandbox.php.'
    ]);
    exit;
}
if ($paymentMethod !== 'cash') {
    $paymentMethod = 'cash';
}
$cashGiven = isset($body['cash_given']) ? (float)$body['cash_given'] : 0.0;
$items = isset($body['items']) && is_array($body['items']) ? $body['items'] : [];

$rawMemberId = $body['member_id'] ?? null;
$memberId = ($rawMemberId !== null && $rawMemberId !== '' && (int)$rawMemberId > 0) ? (int)$rawMemberId : null;
$rawVoucherCode = isset($body['voucher_code']) ? trim((string)$body['voucher_code']) : '';
$voucherCode = $rawVoucherCode !== '' ? $rawVoucherCode : null;

if (empty($items)) {
    http_response_code(400);
    echo json_encode(['error' => 'Keranjang transaksi kosong. Pilih minimal satu menu.']);
    exit;
}

// 1. Pra-kalkulasi Item, HPP, Subtotal & Agregasi Takaran BOM
$subtotalAmount = 0.0;
$totalHpp = 0.0;
$stockDeductionMap = []; // ingredient_id => total kuantitas pengurangan
$preparedItems = [];

$stmtMenu = $db->prepare('SELECT id, code, name, price FROM menus WHERE id = ? AND is_active = 1');
$stmtBom = $db->prepare('SELECT ingredient_id, dosage FROM recipes_bom WHERE menu_id = ?');

foreach ($items as $item) {
    $menuId = (int)($item['product_id'] ?? $item['menu_id'] ?? 0);
    $qty = (int)($item['quantity'] ?? 0);

    if ($menuId <= 0 || $qty <= 0) {
        continue;
    }

    $stmtMenu->execute([$menuId]);
    $product = $stmtMenu->fetch();
    if (!$product) {
        http_response_code(400);
        echo json_encode(['error' => "Menu ID {$menuId} tidak ditemukan atau non-aktif."]);
        exit;
    }

    $unitHpp = calculateProductHpp($menuId, $db);
    $unitPrice = (float)$product['price'];
    $subtotal = $unitPrice * $qty;
    $subtotalHpp = $unitHpp * $qty;

    $subtotalAmount += $subtotal;
    $totalHpp += $subtotalHpp;

    $preparedItems[] = [
        'product_id' => $menuId,
        'name' => $product['name'],
        'quantity' => $qty,
        'unit_price' => $unitPrice,
        'unit_hpp' => $unitHpp,
        'subtotal' => $subtotal,
        'subtotal_hpp' => $subtotalHpp,
    ];

    // Petakan kebutuhan bahan baku sesuai BOM
    $stmtBom->execute([$menuId]);
    $bomItems = $stmtBom->fetchAll();
    foreach ($bomItems as $b) {
        $ingId = (int)$b['ingredient_id'];
        $needed = (float)$b['dosage'] * $qty;
        $stockDeductionMap[$ingId] = ($stockDeductionMap[$ingId] ?? 0.0) + $needed;
    }
}

if (empty($preparedItems)) {
    http_response_code(400);
    echo json_encode(['error' => 'Data item belanja tidak valid.']);
    exit;
}

// 2. Pastikan cabang aktif valid & ambil nama cabang resmi
$stmtOutlet = $db->prepare('SELECT id, code, name FROM outlets WHERE id = ? AND is_active = 1 LIMIT 1');
$stmtOutlet->execute([$outletId]);
$activeOutlet = $stmtOutlet->fetch();
if (!$activeOutlet) {
    http_response_code(403);
    echo json_encode(['error' => 'Cabang aktif pengguna tidak ditemukan atau tidak aktif.']);
    exit;
}

// 3. Verifikasi Awal Ketersediaan Stok Bahan Baku (F04 Atomic Check)
$stmtCheckStock = $db->prepare('
    SELECT current_stock
    FROM outlet_stocks
    WHERE outlet_id = ? AND ingredient_id = ?
');
$stmtIngInfo = $db->prepare('SELECT name, unit FROM ingredients WHERE id = ?');

foreach ($stockDeductionMap as $ingId => $neededQty) {
    $stmtCheckStock->execute([$outletId, $ingId]);
    $stockRow = $stmtCheckStock->fetch();
    $available = $stockRow ? (float)$stockRow['current_stock'] : 0.0;

    if ($available < $neededQty) {
        $stmtIngInfo->execute([$ingId]);
        $ing = $stmtIngInfo->fetch();
        $ingName = $ing['name'] ?? "Bahan #{$ingId}";
        $ingUnit = $ing['unit'] ?? 'unit';

        http_response_code(400);
        echo json_encode([
            'error' => "Stok bahan baku tidak mencukupi untuk: {$ingName}. Dibutuhkan: {$neededQty} {$ingUnit}, Tersedia: {$available} {$ingUnit}"
        ]);
        exit;
    }
}

$schema = detectTransactionSchema($db);

// 4. Generate No. Invoice
$invoiceNo = 'KPK-' . sprintf('%02d', $outletId) . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

try {
    $db->beginTransaction();

    // 4a. Kunci & validasi ulang stok bahan baku di dalam transaksi atomik (cegah race condition)
    $stmtLockStock = $db->prepare('
        SELECT current_stock
        FROM outlet_stocks
        WHERE outlet_id = ? AND ingredient_id = ?
        FOR UPDATE
    ');
    ksort($stockDeductionMap);
    foreach ($stockDeductionMap as $ingId => $neededQty) {
        $stmtLockStock->execute([$outletId, $ingId]);
        $stockRow = $stmtLockStock->fetch();
        $available = $stockRow ? (float)$stockRow['current_stock'] : 0.0;
        if ($available < $neededQty) {
            $stmtIngInfo->execute([$ingId]);
            $ing = $stmtIngInfo->fetch();
            $ingName = $ing['name'] ?? "Bahan #{$ingId}";
            $ingUnit = $ing['unit'] ?? 'unit';
            $db->rollBack();
            http_response_code(400);
            echo json_encode([
                'error' => "Stok bahan baku tidak mencukupi untuk: {$ingName}. Dibutuhkan: {$neededQty} {$ingUnit}, Tersedia: {$available} {$ingUnit}"
            ]);
            exit;
        }
    }

    // 4. Kunci & Validasi Member (jika ada)
    $member = null;
    if ($memberId !== null) {
        $stmtLockMember = $db->prepare('
            SELECT id, member_code, name, phone, tier, points_active, points_cumulative
            FROM members
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ');
        $stmtLockMember->execute([$memberId]);
        $member = $stmtLockMember->fetch();

        if (!$member) {
            $db->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'Data member tidak ditemukan.']);
            exit;
        }

        if ($customerName === '' || $customerName === 'Pelanggan Walk-in') {
            $customerName = (string)$member['name'];
        }
    }

    // 5. Validasi & Hitung Diskon Voucher di Server (jangan percaya hitungan frontend)
    $discountAmount = 0.0;
    $appliedVoucherRow = null;
    $appliedVoucherCode = null;

    if ($voucherCode !== null) {
        if ($member === null) {
            $db->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'Voucher hanya dapat digunakan oleh member terdaftar. Silakan cek member terlebih dahulu.']);
            exit;
        }

        $stmtLockVoucher = $db->prepare("
            SELECT
                mv.id,
                mv.member_id,
                mv.voucher_code,
                mv.status,
                mv.expires_at,
                vc.title,
                vc.discount_type,
                vc.discount_value,
                vc.min_purchase
            FROM member_vouchers mv
            JOIN voucher_catalog vc ON mv.catalog_id = vc.id
            WHERE mv.member_id = ? AND mv.voucher_code = ?
            LIMIT 1
            FOR UPDATE
        ");
        $stmtLockVoucher->execute([(int)$member['id'], $voucherCode]);
        $appliedVoucherRow = $stmtLockVoucher->fetch();

        if (!$appliedVoucherRow) {
            $db->rollBack();
            http_response_code(400);
            echo json_encode(['error' => "Kode voucher '{$voucherCode}' tidak ditemukan pada akun member ini."]);
            exit;
        }

        if ($appliedVoucherRow['status'] !== 'active') {
            $db->rollBack();
            http_response_code(400);
            echo json_encode(['error' => "Voucher '{$voucherCode}' sudah digunakan atau tidak aktif."]);
            exit;
        }

        if (!empty($appliedVoucherRow['expires_at']) && strtotime((string)$appliedVoucherRow['expires_at']) < time()) {
            $db->rollBack();
            http_response_code(400);
            echo json_encode(['error' => "Voucher '{$voucherCode}' sudah kadaluarsa."]);
            exit;
        }

        $minPurchase = (float)$appliedVoucherRow['min_purchase'];
        if ($subtotalAmount < $minPurchase) {
            $db->rollBack();
            http_response_code(400);
            echo json_encode([
                'error' => 'Belanja belum memenuhi minimum pembelian voucher sebesar Rp ' . number_format($minPurchase, 0, ',', '.') . '.'
            ]);
            exit;
        }

        $discountType = (string)$appliedVoucherRow['discount_type'];
        $discountValue = (float)$appliedVoucherRow['discount_value'];
        if ($discountType === 'percent') {
            $discountAmount = floor($subtotalAmount * ($discountValue / 100));
        } else {
            $discountAmount = $discountValue;
        }
        $discountAmount = max(0.0, min($subtotalAmount, $discountAmount));
        $appliedVoucherCode = (string)$appliedVoucherRow['voucher_code'];
    }

    // 6. Hitung Total Akhir, Kembalian, dan Poin Loyalty (1 poin per Rp1.000 belanja bersih)
    $finalTotal = max(0.0, $subtotalAmount - $discountAmount);

    if ($paymentMethod === 'cash' && $cashGiven > 0 && $cashGiven < $finalTotal) {
        $db->rollBack();
        http_response_code(400);
        echo json_encode(['error' => 'Uang tunai yang diterima kurang dari total tagihan.']);
        exit;
    }

    $effectiveCashGiven = $paymentMethod === 'cash' ? ($cashGiven > 0 ? $cashGiven : $finalTotal) : $finalTotal;
    $changeDue = $paymentMethod === 'cash' ? max(0.0, $effectiveCashGiven - $finalTotal) : 0.0;
    $pointsEarned = $member !== null ? (int)floor($finalTotal / 1000) : 0;

    // 7. Simpan Transaksi Induk (beserta member_id, voucher_code, discount_amount, points_earned, dan kolom kontrak opsional)
    $insertCols = [
        'outlet_id', 'cashier_id', 'invoice_no', 'customer_name', 'payment_method',
        'total_amount', 'total_hpp', 'cash_given', 'change_due', 'transaction_status',
        'member_id', 'voucher_code', 'discount_amount', 'points_earned'
    ];
    $insertVals = [
        $outletId,
        $cashierId,
        $invoiceNo,
        $customerName,
        $paymentMethod,
        $finalTotal,
        $totalHpp,
        $effectiveCashGiven,
        $changeDue,
        'completed',
        $member !== null ? (int)$member['id'] : null,
        $appliedVoucherCode,
        $discountAmount,
        $pointsEarned
    ];
    if ($schema['has_payment_status']) {
        $insertCols[] = 'payment_status';
        $insertVals[] = 'paid';
    }
    if ($schema['has_qris_reference']) {
        $insertCols[] = 'qris_reference';
        $insertVals[] = null;
    }
    $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
    $stmtInsertTrans = $db->prepare(
        'INSERT INTO transactions (' . implode(', ', $insertCols) . ') VALUES (' . $placeholders . ')'
    );
    $stmtInsertTrans->execute($insertVals);
    $transactionId = (int)$db->lastInsertId();

    // 8. Simpan Rincian Item Transaksi
    $stmtInsertItem = $db->prepare('
        INSERT INTO transaction_items (transaction_id, menu_id, quantity, unit_price, unit_hpp, subtotal, subtotal_hpp)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ');
    foreach ($preparedItems as $pi) {
        $stmtInsertItem->execute([
            $transactionId,
            $pi['product_id'],
            $pi['quantity'],
            $pi['unit_price'],
            $pi['unit_hpp'],
            $pi['subtotal'],
            $pi['subtotal_hpp']
        ]);
    }

    // 9. Pemotongan Stok Otomatis Berdasarkan BOM (F04) & Catat Mutasi
    $stmtUpdateStock = $db->prepare('
        UPDATE outlet_stocks
        SET current_stock = current_stock - ?, updated_at = CURRENT_TIMESTAMP
        WHERE outlet_id = ? AND ingredient_id = ?
    ');

    $stmtLogMutation = $db->prepare("
        INSERT INTO inventory_mutations (outlet_id, ingredient_id, mutation_type, quantity, reference_id, notes, created_by)
        VALUES (?, ?, 'OUT_SALE', ?, ?, ?, ?)
    ");

    foreach ($stockDeductionMap as $ingId => $deductedQty) {
        $stmtUpdateStock->execute([$deductedQty, $outletId, $ingId]);
        $stmtLogMutation->execute([
            $outletId,
            $ingId,
            $deductedQty,
            $invoiceNo,
            "Auto-deduct BOM penjualan order #{$invoiceNo}",
            $cashierId
        ]);
    }

    // 10. Tandai Voucher Member Sebagai 'used'
    if ($appliedVoucherRow !== null) {
        $stmtUseVoucher = $db->prepare("
            UPDATE member_vouchers
            SET status = 'used', redeemed_at = NOW(), transaction_id = ?
            WHERE id = ? AND status = 'active'
        ");
        $stmtUseVoucher->execute([$transactionId, (int)$appliedVoucherRow['id']]);
        if ($stmtUseVoucher->rowCount() !== 1) {
            throw new RuntimeException('Gagal memperbarui status voucher member (kemungkinan sudah dipakai).');
        }
    }

    // 11. Tambah Poin Member, Perbarui Tier Otomatis & Catat Ledger
    $newPointsBalance = null;
    $newTier = null;
    if ($member !== null) {
        $newPointsActive = (int)$member['points_active'] + $pointsEarned;
        $newPointsCumulative = (int)$member['points_cumulative'] + $pointsEarned;

        if ($newPointsCumulative >= 100) {
            $newTier = 'Gold';
        } elseif ($newPointsCumulative >= 50) {
            $newTier = 'Silver';
        } else {
            $newTier = 'Bronze';
        }

        if ($pointsEarned > 0 || $newTier !== (string)$member['tier']) {
            $stmtUpdateMember = $db->prepare('
                UPDATE members
                SET points_active = ?, points_cumulative = ?, tier = ?
                WHERE id = ?
            ');
            $stmtUpdateMember->execute([
                $newPointsActive,
                $newPointsCumulative,
                $newTier,
                (int)$member['id']
            ]);

            $stmtInsertLedger = $db->prepare("
                INSERT INTO member_point_ledger (
                    member_id, outlet_id, transaction_id, type, points, amount, description, expires_at
                )
                VALUES (?, ?, ?, 'earn', ?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 YEAR))
            ");
            $stmtInsertLedger->execute([
                (int)$member['id'],
                $outletId,
                $transactionId,
                $pointsEarned,
                $finalTotal,
                "Perolehan poin transaksi #{$invoiceNo}"
            ]);
        }

        $newPointsBalance = $newPointsActive;
    }

    $db->commit();

    // 12. Ambil Deteksi Stok Kritis Terpicu (F05)
    $stmtAlerts = $db->prepare('
        SELECT i.name, i.unit, os.current_stock, i.min_stock_alert
        FROM outlet_stocks os
        JOIN ingredients i ON os.ingredient_id = i.id
        WHERE os.outlet_id = ? AND os.current_stock <= i.min_stock_alert
    ');
    $stmtAlerts->execute([$outletId]);
    $criticalAlerts = $stmtAlerts->fetchAll();

    $durationMs = (int)round((microtime(true) - $startTime) * 1000);

    $publicItems = array_map(static function (array $pi): array {
        return [
            'product_id' => $pi['product_id'],
            'name' => $pi['name'],
            'quantity' => $pi['quantity'],
            'unit_price' => $pi['unit_price'],
            'subtotal' => $pi['subtotal'],
        ];
    }, $preparedItems);

    echo json_encode([
        'message' => 'Transaksi berhasil disimpan dan stok otomatis terpotong!',
        'invoice_no' => $invoiceNo,
        'order_id' => $transactionId,
        'transaction_id' => $transactionId,
        'outlet_id' => $outletId,
        'outlet_name' => (string)$activeOutlet['name'],
        'cashier_name' => (string)($user['full_name'] ?? $user['username'] ?? '-'),
        'created_at' => date('Y-m-d H:i:s'),
        'customer_name' => $customerName,
        'subtotal_amount' => $subtotalAmount,
        'discount_amount' => $discountAmount,
        'total_amount' => $finalTotal,
        'cash_given' => $effectiveCashGiven,
        'change_due' => $changeDue,
        'payment_method' => $paymentMethod,
        'payment_status' => 'paid',
        'qris_reference' => null,
        'member_id' => $member !== null ? (int)$member['id'] : null,
        'member_name' => $member !== null ? (string)$member['name'] : null,
        'member_tier' => $newTier,
        'voucher_code' => $appliedVoucherCode,
        'points_earned' => $pointsEarned,
        'new_points_balance' => $newPointsBalance,
        'items' => $publicItems,
        'response_duration_ms' => $durationMs,
        'critical_alerts' => $criticalAlerts
    ]);
} catch (Exception $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[KopiKita POS] Gagal transaksi: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Gagal memproses transaksi: ' . $e->getMessage()]);
}
