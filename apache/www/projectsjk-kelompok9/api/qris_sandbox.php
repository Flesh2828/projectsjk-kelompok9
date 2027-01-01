<?php
/**
 * API QRIS Sandbox Payment Gateway KopiKita
 * Mendukung pembuatan sesi pembayaran QRIS (pending), payload EMVCo CRC16-CCITT,
 * halaman simulasi e-wallet pelanggan (pay_page), polling status, konfirmasi atomik
 * (potong stok BOM + redeem voucher + tambah poin member), dan pembatalan.
 *
 * Kompatibel dengan schema sebelum maupun sesudah penambahan kolom
 * `payment_status` dan `qris_reference` pada tabel `transactions`.
 */

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/db.php';

const QRIS_TTL_SECONDS = 300; // 5 menit

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = trim((string)($_GET['action'] ?? ''));
$db = getDb();

if ($action !== 'pay_page') {
    header('Content-Type: application/json; charset=utf-8');
}

/**
 * Deteksi keberadaan kolom payment_status dan qris_reference pada tabel transactions.
 */
function detectQrisTransactionSchema(PDO $db): array {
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
        // Ignore and treat as missing
    }
    return [
        'has_payment_status' => $hasPaymentStatus,
        'has_qris_reference' => $hasQrisReference,
    ];
}

/**
 * Validasi format kode referensi QRIS Sandbox.
 */
function isValidQrisRef(string $ref): bool {
    return (bool)preg_match('/^QRIS-KK-\d{8}-[A-F0-9]{4,12}$/', $ref);
}

/**
 * Direktori penyimpanan indeks fallback referensi QRIS -> transaction_id
 * (hanya dipakai jika kolom transactions.qris_reference belum dimigrasi).
 */
function qrisRefIndexPath(string $ref): string {
    $dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'kopikita_qris_sandbox';
    if (!is_dir($dir)) {
        @mkdir($dir, 0770, true);
    }
    return $dir . DIRECTORY_SEPARATOR . preg_replace('/[^A-Z0-9-]/', '', $ref) . '.json';
}

function saveQrisRefIndex(string $ref, array $meta): void {
    @file_put_contents(qrisRefIndexPath($ref), json_encode($meta, JSON_UNESCAPED_SLASHES), LOCK_EX);
}

function loadQrisRefIndex(string $ref): ?array {
    $path = qrisRefIndexPath($ref);
    if (!is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        return null;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : null;
}

/**
 * Normalisasi status pembayaran gabungan dari payment_status / transaction_status.
 */
function normalizeTxPaymentStatus(array $tx): string {
    if (!empty($tx['payment_status'])) {
        $ps = strtolower((string)$tx['payment_status']);
        if (in_array($ps, ['paid', 'pending', 'expired', 'cancelled'], true)) {
            return $ps;
        }
    }
    $ts = strtolower((string)($tx['transaction_status'] ?? ''));
    return match ($ts) {
        'completed', 'paid' => 'paid',
        'pending' => 'pending',
        'expired' => 'expired',
        'cancelled' => 'cancelled',
        default => 'paid',
    };
}

/**
 * Helper TLV EMVCo + CRC16-CCITT (poly 0x1021, init 0xFFFF).
 */
function emvTlv(string $id, string $value): string {
    return $id . sprintf('%02d', strlen($value)) . $value;
}

function crc16Ccitt(string $data): string {
    $crc = 0xFFFF;
    $len = strlen($data);
    for ($i = 0; $i < $len; $i++) {
        $crc ^= (ord($data[$i]) << 8);
        for ($j = 0; $j < 8; $j++) {
            if (($crc & 0x8000) !== 0) {
                $crc = (($crc << 1) ^ 0x1021) & 0xFFFF;
            } else {
                $crc = ($crc << 1) & 0xFFFF;
            }
        }
    }
    return strtoupper(sprintf('%04X', $crc));
}

function buildEmvcoQrisPayload(string $outletName, string $invoiceNo, string $qrisRef, float $amount): string {
    $cleanOutlet = preg_replace('/[^A-Za-z0-9 ]/', '', $outletName) ?: 'KOPIKITA';
    $merchantName = substr('KK ' . trim($cleanOutlet), 0, 25);
    $amountStr = number_format($amount, 0, '.', '');
    $merchantInfo = emvTlv('00', 'ID.KOPIKITA.SBX') . emvTlv('01', substr($qrisRef, -12));
    $additionalData = emvTlv('01', substr($invoiceNo, 0, 25));

    $payload = ''
        . emvTlv('00', '01')              // Payload Format Indicator
        . emvTlv('01', '12')              // Dynamic QRIS
        . emvTlv('26', $merchantInfo)     // Merchant Account Info (Sandbox)
        . emvTlv('52', '5814')            // MCC: Coffee Shops / Fast Food
        . emvTlv('53', '360')             // IDR currency
        . emvTlv('54', $amountStr)        // Transaction Amount
        . emvTlv('58', 'ID')              // Country Code
        . emvTlv('59', $merchantName)     // Merchant Name
        . emvTlv('60', 'YOGYAKARTA')      // Merchant City
        . emvTlv('62', $additionalData)   // Reference / Invoice
        . '6304';                         // CRC tag placeholder

    return $payload . crc16Ccitt($payload);
}

/**
 * Bangun URL absolut ke halaman simulasi e-wallet (pay_page).
 */
function buildPayPageUrls(string $qrisRef): array {
    $relative = 'api/qris_sandbox.php?action=pay_page&ref=' . rawurlencode($qrisRef);
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/qris_sandbox.php')), '/');
    $baseDir = preg_replace('#/api$#', '', $scriptDir);
    $absolute = $scheme . '://' . $host . $baseDir . '/' . $relative;
    return [
        'relative' => $relative,
        'absolute' => $absolute,
    ];
}

/**
 * Resolusi transaction_id dari kode qris_reference (via kolom DB atau fallback index).
 */
function resolveTransactionIdByRef(PDO $db, string $ref, array $schema): ?int {
    if ($schema['has_qris_reference']) {
        $stmt = $db->prepare('SELECT id FROM transactions WHERE qris_reference = ? LIMIT 1');
        $stmt->execute([$ref]);
        $row = $stmt->fetch();
        if ($row) {
            return (int)$row['id'];
        }
    }
    $meta = loadQrisRefIndex($ref);
    if ($meta && !empty($meta['transaction_id'])) {
        return (int)$meta['transaction_id'];
    }
    return null;
}

/**
 * Susun payload struk lengkap untuk transaksi (digunakan pada confirm, status, dan pay_page).
 */
function buildReceiptPayload(PDO $db, int $transactionId, string $qrisRef, array $schema, ?int $newPointsBalance = null, ?string $memberTier = null, ?array $criticalAlerts = null): ?array {
    $selectCols = [
        't.id', 't.outlet_id', 't.cashier_id', 't.member_id', 't.invoice_no',
        't.customer_name', 't.payment_method', 't.voucher_code', 't.discount_amount',
        't.points_earned', 't.total_amount', 't.total_hpp', 't.cash_given',
        't.change_due', 't.transaction_status', 't.created_at',
        'o.name AS outlet_name', 'o.code AS outlet_code',
        'u.full_name AS cashier_name',
        'm.name AS member_name', 'm.member_code', 'm.tier AS member_tier', 'm.points_active AS member_points_active',
        'TIMESTAMPDIFF(SECOND, t.created_at, NOW()) AS elapsed_seconds',
    ];
    if ($schema['has_payment_status']) {
        $selectCols[] = 't.payment_status';
    }
    if ($schema['has_qris_reference']) {
        $selectCols[] = 't.qris_reference';
    }

    $sql = '
        SELECT ' . implode(', ', $selectCols) . '
        FROM transactions t
        JOIN outlets o ON t.outlet_id = o.id
        JOIN users u ON t.cashier_id = u.id
        LEFT JOIN members m ON t.member_id = m.id
        WHERE t.id = ?
        LIMIT 1
    ';
    $stmt = $db->prepare($sql);
    $stmt->execute([$transactionId]);
    $tx = $stmt->fetch();
    if (!$tx) {
        return null;
    }

    $canViewHpp = is_logged_in() && has_role(['owner', 'manajer_pusat', 'manajer', 'akuntan']);

    $stmtItems = $db->prepare('
        SELECT ti.menu_id AS product_id, m.name, m.code, ti.quantity, ti.unit_price, ti.unit_hpp, ti.subtotal, ti.subtotal_hpp
        FROM transaction_items ti
        JOIN menus m ON ti.menu_id = m.id
        WHERE ti.transaction_id = ?
        ORDER BY ti.id ASC
    ');
    $stmtItems->execute([$transactionId]);
    $items = array_map(static function (array $it) use ($canViewHpp): array {
        $row = [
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

    $discount = (float)$tx['discount_amount'];
    $total = (float)$tx['total_amount'];
    $totalHpp = (float)$tx['total_hpp'];
    $subtotal = $total + $discount;
    $resolvedRef = ($schema['has_qris_reference'] && !empty($tx['qris_reference']))
        ? (string)$tx['qris_reference']
        : $qrisRef;

    $payload = [
        'transaction_id' => (int)$tx['id'],
        'order_id' => (int)$tx['id'],
        'invoice_no' => (string)$tx['invoice_no'],
        'qris_reference' => $resolvedRef !== '' ? $resolvedRef : null,
        'outlet_id' => (int)$tx['outlet_id'],
        'outlet_name' => (string)$tx['outlet_name'],
        'outlet_code' => (string)$tx['outlet_code'],
        'cashier_name' => (string)$tx['cashier_name'],
        'customer_name' => (string)($tx['customer_name'] ?: 'Pelanggan Walk-in'),
        'payment_method' => (string)$tx['payment_method'],
        'payment_status' => normalizeTxPaymentStatus($tx),
        'transaction_status' => (string)$tx['transaction_status'],
        'subtotal_amount' => $subtotal,
        'discount_amount' => $discount,
        'total_amount' => $total,
        'cash_given' => (float)$tx['cash_given'],
        'change_due' => (float)$tx['change_due'],
        'member_id' => $tx['member_id'] !== null ? (int)$tx['member_id'] : null,
        'member_name' => $tx['member_name'] !== null ? (string)$tx['member_name'] : null,
        'member_code' => $tx['member_code'] !== null ? (string)$tx['member_code'] : null,
        'member_tier' => $memberTier ?? ($tx['member_tier'] !== null ? (string)$tx['member_tier'] : null),
        'voucher_code' => $tx['voucher_code'] !== null ? (string)$tx['voucher_code'] : null,
        'points_earned' => (int)$tx['points_earned'],
        'new_points_balance' => $newPointsBalance ?? ($tx['member_points_active'] !== null ? (int)$tx['member_points_active'] : null),
        'created_at' => (string)$tx['created_at'],
        'elapsed_seconds' => max(0, (int)($tx['elapsed_seconds'] ?? 0)),
        'items' => $items,
        'critical_alerts' => $criticalAlerts ?? [],
    ];
    if ($canViewHpp) {
        $payload['total_hpp'] = $totalHpp;
        $payload['gross_profit'] = $total - $totalHpp;
    }
    return $payload;
}

/**
 * Ambil JSON body atau POST params.
 */
function readRequestBody(): array {
    $raw = file_get_contents('php://input');
    $decoded = $raw !== false ? json_decode($raw, true) : null;
    if (is_array($decoded)) {
        return $decoded;
    }
    return $_POST;
}

/**
 * Tandai transaksi pending sebagai expired jika melewati TTL 5 menit.
 */
function markTxExpired(PDO $db, int $transactionId, array $schema): void {
    if ($schema['has_payment_status']) {
        $stmt = $db->prepare("
            UPDATE transactions
            SET transaction_status = 'expired', payment_status = 'expired'
            WHERE id = ? AND transaction_status = 'pending'
        ");
    } else {
        $stmt = $db->prepare("
            UPDATE transactions
            SET transaction_status = 'expired'
            WHERE id = ? AND transaction_status = 'pending'
        ");
    }
    $stmt->execute([$transactionId]);
}

$schema = detectQrisTransactionSchema($db);

// =========================================================================
// 1. POST ?action=create (Buat Sesi QRIS Sandbox Pending)
// =========================================================================
if ($method === 'POST' && $action === 'create') {
    if (!is_logged_in()) {
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized: Silakan login terlebih dahulu.']);
        exit;
    }
    if (!has_role(['kasir', 'barista'])) {
        http_response_code(403);
        echo json_encode(['error' => 'Forbidden: Hanya peran Kasir atau Barista yang dapat membuat tagihan QRIS POS.']);
        exit;
    }

    $user = current_user();
    $outletId = isset($user['outlet_id']) ? (int)$user['outlet_id'] : 0;
    $cashierId = (int)$user['id'];
    if ($outletId <= 0) {
        http_response_code(403);
        echo json_encode(['error' => 'Akun Anda tidak terhubung ke cabang manapun (outlet_id kosong).']);
        exit;
    }

    $stmtOutlet = $db->prepare('SELECT id, code, name FROM outlets WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmtOutlet->execute([$outletId]);
    $outlet = $stmtOutlet->fetch();
    if (!$outlet) {
        http_response_code(403);
        echo json_encode(['error' => 'Cabang aktif tidak ditemukan atau non-aktif.']);
        exit;
    }

    $body = readRequestBody();
    $customerName = !empty($body['customer_name']) ? trim((string)$body['customer_name']) : 'Pelanggan Walk-in';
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

    $subtotalAmount = 0.0;
    $totalHpp = 0.0;
    $stockDeductionMap = [];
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
            'name' => (string)$product['name'],
            'quantity' => $qty,
            'unit_price' => $unitPrice,
            'unit_hpp' => $unitHpp,
            'subtotal' => $subtotal,
            'subtotal_hpp' => $subtotalHpp,
        ];

        $stmtBom->execute([$menuId]);
        foreach ($stmtBom->fetchAll() as $b) {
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

    // Validasi ketersediaan stok cabang sejak awal (belum dipotong hingga confirm)
    $stmtCheckStock = $db->prepare('SELECT current_stock FROM outlet_stocks WHERE outlet_id = ? AND ingredient_id = ?');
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

    // Validasi member & voucher tanpa mengunci/memotong dulu
    $member = null;
    if ($memberId !== null) {
        $stmtMember = $db->prepare('SELECT id, member_code, name, phone, tier, points_active FROM members WHERE id = ? LIMIT 1');
        $stmtMember->execute([$memberId]);
        $member = $stmtMember->fetch();
        if (!$member) {
            http_response_code(400);
            echo json_encode(['error' => 'Data member tidak ditemukan.']);
            exit;
        }
        if ($customerName === '' || $customerName === 'Pelanggan Walk-in') {
            $customerName = (string)$member['name'];
        }
    }

    $discountAmount = 0.0;
    $appliedVoucherCode = null;
    if ($voucherCode !== null) {
        if ($member === null) {
            http_response_code(400);
            echo json_encode(['error' => 'Voucher hanya dapat digunakan oleh member terdaftar.']);
            exit;
        }
        $stmtVoucher = $db->prepare("
            SELECT mv.id, mv.voucher_code, mv.status, mv.expires_at, vc.discount_type, vc.discount_value, vc.min_purchase
            FROM member_vouchers mv
            JOIN voucher_catalog vc ON mv.catalog_id = vc.id
            WHERE mv.member_id = ? AND mv.voucher_code = ?
            LIMIT 1
        ");
        $stmtVoucher->execute([(int)$member['id'], $voucherCode]);
        $voucherRow = $stmtVoucher->fetch();
        if (!$voucherRow) {
            http_response_code(400);
            echo json_encode(['error' => "Kode voucher '{$voucherCode}' tidak ditemukan pada akun member ini."]);
            exit;
        }
        if ($voucherRow['status'] !== 'active') {
            http_response_code(400);
            echo json_encode(['error' => "Voucher '{$voucherCode}' sudah digunakan atau tidak aktif."]);
            exit;
        }
        if (!empty($voucherRow['expires_at']) && strtotime((string)$voucherRow['expires_at']) < time()) {
            http_response_code(400);
            echo json_encode(['error' => "Voucher '{$voucherCode}' sudah kadaluarsa."]);
            exit;
        }
        $minPurchase = (float)$voucherRow['min_purchase'];
        if ($subtotalAmount < $minPurchase) {
            http_response_code(400);
            echo json_encode([
                'error' => 'Belanja belum memenuhi minimum pembelian voucher sebesar Rp ' . number_format($minPurchase, 0, ',', '.') . '.'
            ]);
            exit;
        }
        if ($voucherRow['discount_type'] === 'percent') {
            $discountAmount = floor($subtotalAmount * ((float)$voucherRow['discount_value'] / 100));
        } else {
            $discountAmount = (float)$voucherRow['discount_value'];
        }
        $discountAmount = max(0.0, min($subtotalAmount, $discountAmount));
        $appliedVoucherCode = (string)$voucherRow['voucher_code'];
    }

    $finalTotal = max(0.0, $subtotalAmount - $discountAmount);
    $invoiceNo = 'KPK-' . sprintf('%02d', $outletId) . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $qrisRef = 'QRIS-KK-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));

    try {
        $db->beginTransaction();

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
            'qris_sandbox',
            $finalTotal,
            $totalHpp,
            0.0,
            0.0,
            'pending',
            $member !== null ? (int)$member['id'] : null,
            $appliedVoucherCode,
            $discountAmount,
            0
        ];
        if ($schema['has_payment_status']) {
            $insertCols[] = 'payment_status';
            $insertVals[] = 'pending';
        }
        if ($schema['has_qris_reference']) {
            $insertCols[] = 'qris_reference';
            $insertVals[] = $qrisRef;
        }

        $placeholders = implode(', ', array_fill(0, count($insertCols), '?'));
        $stmtInsert = $db->prepare(
            'INSERT INTO transactions (' . implode(', ', $insertCols) . ') VALUES (' . $placeholders . ')'
        );
        $stmtInsert->execute($insertVals);
        $transactionId = (int)$db->lastInsertId();

        $stmtItem = $db->prepare('
            INSERT INTO transaction_items (transaction_id, menu_id, quantity, unit_price, unit_hpp, subtotal, subtotal_hpp)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ');
        foreach ($preparedItems as $pi) {
            $stmtItem->execute([
                $transactionId,
                $pi['product_id'],
                $pi['quantity'],
                $pi['unit_price'],
                $pi['unit_hpp'],
                $pi['subtotal'],
                $pi['subtotal_hpp'],
            ]);
        }

        $stmtMeta = $db->prepare('SELECT created_at, DATE_ADD(created_at, INTERVAL ' . QRIS_TTL_SECONDS . ' SECOND) AS expires_at FROM transactions WHERE id = ?');
        $stmtMeta->execute([$transactionId]);
        $tsMeta = $stmtMeta->fetch();
        $createdAt = (string)($tsMeta['created_at'] ?? date('Y-m-d H:i:s'));
        $expiresAt = (string)($tsMeta['expires_at'] ?? date('Y-m-d H:i:s', time() + QRIS_TTL_SECONDS));

        $db->commit();

        // Simpan indeks fallback jika kolom qris_reference belum dimigrasi
        saveQrisRefIndex($qrisRef, [
            'transaction_id' => $transactionId,
            'qris_reference' => $qrisRef,
            'invoice_no' => $invoiceNo,
            'outlet_id' => $outletId,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
        ]);

        $emvcoPayload = buildEmvcoQrisPayload((string)$outlet['name'], $invoiceNo, $qrisRef, $finalTotal);
        $urls = buildPayPageUrls($qrisRef);

        echo json_encode([
            'message' => 'Sesi pembayaran QRIS Sandbox berhasil dibuat.',
            'qris_reference' => $qrisRef,
            'invoice_no' => $invoiceNo,
            'transaction_id' => $transactionId,
            'outlet_id' => $outletId,
            'outlet_name' => (string)$outlet['name'],
            'outlet_code' => (string)$outlet['code'],
            'merchant_name' => 'KOPIKITA COFFEE',
            'customer_name' => $customerName,
            'member_name' => $member !== null ? (string)$member['name'] : null,
            'voucher_code' => $appliedVoucherCode,
            'subtotal_amount' => $subtotalAmount,
            'discount_amount' => $discountAmount,
            'total_amount' => $finalTotal,
            'payment_status' => 'pending',
            'expires_in_seconds' => QRIS_TTL_SECONDS,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'emvco_payload' => $emvcoPayload,
            'pay_page_url' => $urls['relative'],
            'pay_page_absolute_url' => $urls['absolute'],
            'schema_has_qris_columns' => $schema['has_payment_status'] && $schema['has_qris_reference'],
        ]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[KopiKita QRIS] Gagal create sesi: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Gagal membuat sesi pembayaran QRIS Sandbox: ' . $e->getMessage()]);
    }
    exit;
}

// =========================================================================
// 2. POST ?action=confirm (Webhook Simulasi Bayar Berhasil - Atomik!)
// =========================================================================
if ($method === 'POST' && $action === 'confirm') {
    $body = readRequestBody();
    $qrisRef = strtoupper(trim((string)($body['qris_reference'] ?? $body['ref'] ?? $_GET['ref'] ?? '')));

    if (!isValidQrisRef($qrisRef)) {
        http_response_code(400);
        echo json_encode(['error' => 'Kode referensi QRIS tidak valid.']);
        exit;
    }

    $transactionId = resolveTransactionIdByRef($db, $qrisRef, $schema);
    if ($transactionId === null) {
        http_response_code(404);
        echo json_encode(['error' => 'Sesi pembayaran QRIS tidak ditemukan.']);
        exit;
    }

    try {
        $db->beginTransaction();

        $stmtLock = $db->prepare('
            SELECT *, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed_seconds
            FROM transactions
            WHERE id = ?
            LIMIT 1
            FOR UPDATE
        ');
        $stmtLock->execute([$transactionId]);
        $tx = $stmtLock->fetch();

        if (!$tx) {
            $db->rollBack();
            http_response_code(404);
            echo json_encode(['error' => 'Transaksi QRIS tidak ditemukan.']);
            exit;
        }

        if ((string)$tx['payment_method'] !== 'qris_sandbox') {
            $db->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'Transaksi ini bukan transaksi QRIS Sandbox.']);
            exit;
        }

        $currentStatus = normalizeTxPaymentStatus($tx);

        // Idempotent: jika sudah lunas, jangan potong stok atau tambah poin dua kali!
        if ($currentStatus === 'paid') {
            $db->commit();
            $receipt = buildReceiptPayload($db, $transactionId, $qrisRef, $schema);
            echo json_encode(array_merge($receipt ?? [], [
                'message' => 'Pembayaran QRIS sudah dikonfirmasi sebelumnya.',
                'already_paid' => true,
            ]));
            exit;
        }

        if ($currentStatus === 'cancelled') {
            $db->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'Pembayaran QRIS sudah dibatalkan dan tidak dapat dikonfirmasi.']);
            exit;
        }

        if ($currentStatus === 'expired' || (int)$tx['elapsed_seconds'] >= QRIS_TTL_SECONDS) {
            markTxExpired($db, $transactionId, $schema);
            $db->commit();
            http_response_code(400);
            echo json_encode(['error' => 'Sesi QRIS telah kedaluwarsa (melebihi batas waktu 5 menit).']);
            exit;
        }

        $txOutletId = (int)$tx['outlet_id'];
        $txCashierId = (int)$tx['cashier_id'];
        $txInvoiceNo = (string)$tx['invoice_no'];
        $txTotal = (float)$tx['total_amount'];
        $txMemberId = $tx['member_id'] !== null ? (int)$tx['member_id'] : null;
        $txVoucherCode = !empty($tx['voucher_code']) ? (string)$tx['voucher_code'] : null;

        // Ambil item transaksi & agregasi kebutuhan BOM
        $stmtItems = $db->prepare('SELECT menu_id, quantity FROM transaction_items WHERE transaction_id = ?');
        $stmtItems->execute([$transactionId]);
        $txItems = $stmtItems->fetchAll();
        if (empty($txItems)) {
            $db->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'Rincian item transaksi kosong.']);
            exit;
        }

        $stmtBom = $db->prepare('SELECT ingredient_id, dosage FROM recipes_bom WHERE menu_id = ?');
        $stockDeductionMap = [];
        foreach ($txItems as $ti) {
            $stmtBom->execute([(int)$ti['menu_id']]);
            foreach ($stmtBom->fetchAll() as $b) {
                $ingId = (int)$b['ingredient_id'];
                $stockDeductionMap[$ingId] = ($stockDeductionMap[$ingId] ?? 0.0) + ((float)$b['dosage'] * (int)$ti['quantity']);
            }
        }

        // Kunci & verifikasi stok cabang secara atomik
        ksort($stockDeductionMap);
        $stmtLockStock = $db->prepare('SELECT current_stock FROM outlet_stocks WHERE outlet_id = ? AND ingredient_id = ? FOR UPDATE');
        $stmtIngInfo = $db->prepare('SELECT name, unit FROM ingredients WHERE id = ?');
        foreach ($stockDeductionMap as $ingId => $neededQty) {
            $stmtLockStock->execute([$txOutletId, $ingId]);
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

        // Validasi & kunci voucher member (jika ada)
        $appliedVoucherRow = null;
        if ($txVoucherCode !== null) {
            if ($txMemberId === null) {
                $db->rollBack();
                http_response_code(400);
                echo json_encode(['error' => 'Voucher pada transaksi tidak terhubung dengan member.']);
                exit;
            }
            $stmtLockVoucher = $db->prepare('
                SELECT id, status, expires_at
                FROM member_vouchers
                WHERE member_id = ? AND voucher_code = ?
                LIMIT 1
                FOR UPDATE
            ');
            $stmtLockVoucher->execute([$txMemberId, $txVoucherCode]);
            $appliedVoucherRow = $stmtLockVoucher->fetch();
            if (!$appliedVoucherRow || $appliedVoucherRow['status'] !== 'active') {
                $db->rollBack();
                http_response_code(400);
                echo json_encode(['error' => "Voucher '{$txVoucherCode}' sudah digunakan atau tidak aktif."]);
                exit;
            }
            if (!empty($appliedVoucherRow['expires_at']) && strtotime((string)$appliedVoucherRow['expires_at']) < time()) {
                $db->rollBack();
                http_response_code(400);
                echo json_encode(['error' => "Voucher '{$txVoucherCode}' sudah kadaluarsa."]);
                exit;
            }
        }

        // Kunci member (jika ada)
        $member = null;
        if ($txMemberId !== null) {
            $stmtLockMember = $db->prepare('
                SELECT id, name, tier, points_active, points_cumulative
                FROM members
                WHERE id = ?
                LIMIT 1
                FOR UPDATE
            ');
            $stmtLockMember->execute([$txMemberId]);
            $member = $stmtLockMember->fetch() ?: null;
        }

        // Potong stok cabang & catat mutasi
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
            $stmtUpdateStock->execute([$deductedQty, $txOutletId, $ingId]);
            $stmtLogMutation->execute([
                $txOutletId,
                $ingId,
                $deductedQty,
                $txInvoiceNo,
                "Auto-deduct BOM QRIS #{$txInvoiceNo} ({$qrisRef})",
                $txCashierId,
            ]);
        }

        // Tandai voucher terpakai
        if ($appliedVoucherRow !== null) {
            $stmtUseVoucher = $db->prepare("
                UPDATE member_vouchers
                SET status = 'used', redeemed_at = NOW(), transaction_id = ?
                WHERE id = ? AND status = 'active'
            ");
            $stmtUseVoucher->execute([$transactionId, (int)$appliedVoucherRow['id']]);
            if ($stmtUseVoucher->rowCount() !== 1) {
                throw new RuntimeException('Gagal memperbarui status voucher member.');
            }
        }

        // Tambah poin member & perbarui tier otomatis
        $pointsEarned = 0;
        $newPointsBalance = null;
        $newTier = null;
        if ($member !== null) {
            $pointsEarned = (int)floor($txTotal / 1000);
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
                $stmtUpdateMember->execute([$newPointsActive, $newPointsCumulative, $newTier, (int)$member['id']]);

                $stmtLedger = $db->prepare("
                    INSERT INTO member_point_ledger (member_id, outlet_id, transaction_id, type, points, amount, description, expires_at)
                    VALUES (?, ?, ?, 'earn', ?, ?, ?, DATE_ADD(NOW(), INTERVAL 1 YEAR))
                ");
                $stmtLedger->execute([
                    (int)$member['id'],
                    $txOutletId,
                    $transactionId,
                    $pointsEarned,
                    $txTotal,
                    "Perolehan poin transaksi QRIS #{$txInvoiceNo}",
                ]);
            }
            $newPointsBalance = $newPointsActive;
        }

        // Finalisasi status transaksi sebagai paid / completed
        if ($schema['has_payment_status']) {
            $stmtFinalize = $db->prepare("
                UPDATE transactions
                SET transaction_status = 'completed',
                    payment_status = 'paid',
                    cash_given = total_amount,
                    change_due = 0,
                    points_earned = ?
                WHERE id = ?
            ");
        } else {
            $stmtFinalize = $db->prepare("
                UPDATE transactions
                SET transaction_status = 'completed',
                    cash_given = total_amount,
                    change_due = 0,
                    points_earned = ?
                WHERE id = ?
            ");
        }
        $stmtFinalize->execute([$pointsEarned, $transactionId]);

        $db->commit();

        // Ambil alert stok kritis cabang
        $stmtAlerts = $db->prepare('
            SELECT i.name, i.unit, os.current_stock, i.min_stock_alert
            FROM outlet_stocks os
            JOIN ingredients i ON os.ingredient_id = i.id
            WHERE os.outlet_id = ? AND os.current_stock <= i.min_stock_alert
        ');
        $stmtAlerts->execute([$txOutletId]);
        $criticalAlerts = $stmtAlerts->fetchAll();

        $receipt = buildReceiptPayload($db, $transactionId, $qrisRef, $schema, $newPointsBalance, $newTier, $criticalAlerts);

        echo json_encode(array_merge($receipt ?? [], [
            'message' => 'Pembayaran QRIS Berhasil! Stok cabang otomatis terpotong.',
            'already_paid' => false,
        ]));
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[KopiKita QRIS] Gagal confirm: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Gagal memproses konfirmasi pembayaran QRIS: ' . $e->getMessage()]);
    }
    exit;
}

// =========================================================================
// 3. POST ?action=cancel (Batalkan Transaksi Pending tanpa Potong Stok)
// =========================================================================
if ($method === 'POST' && $action === 'cancel') {
    $body = readRequestBody();
    $qrisRef = strtoupper(trim((string)($body['qris_reference'] ?? $body['ref'] ?? $_GET['ref'] ?? '')));

    if (!isValidQrisRef($qrisRef)) {
        http_response_code(400);
        echo json_encode(['error' => 'Kode referensi QRIS tidak valid.']);
        exit;
    }

    $transactionId = resolveTransactionIdByRef($db, $qrisRef, $schema);
    if ($transactionId === null) {
        http_response_code(404);
        echo json_encode(['error' => 'Sesi pembayaran QRIS tidak ditemukan.']);
        exit;
    }

    try {
        $db->beginTransaction();

        $stmtLock = $db->prepare('SELECT * FROM transactions WHERE id = ? LIMIT 1 FOR UPDATE');
        $stmtLock->execute([$transactionId]);
        $tx = $stmtLock->fetch();

        if (!$tx) {
            $db->rollBack();
            http_response_code(404);
            echo json_encode(['error' => 'Transaksi tidak ditemukan.']);
            exit;
        }

        // Jika pengguna sedang login sebagai staf cabang, cegah pembatalan lintas cabang
        if (is_logged_in()) {
            $sessionUser = current_user();
            if (has_role(['kasir', 'barista', 'manajer']) && !empty($sessionUser['outlet_id']) && (int)$sessionUser['outlet_id'] !== (int)$tx['outlet_id']) {
                $db->rollBack();
                http_response_code(403);
                echo json_encode(['error' => 'Forbidden: Anda tidak berhak membatalkan transaksi cabang lain.']);
                exit;
            }
        }

        $currentStatus = normalizeTxPaymentStatus($tx);
        if ($currentStatus === 'paid') {
            $db->rollBack();
            http_response_code(400);
            echo json_encode(['error' => 'Pembayaran sudah lunas, tidak dapat dibatalkan.']);
            exit;
        }

        if ($schema['has_payment_status']) {
            $stmtCancel = $db->prepare("
                UPDATE transactions
                SET transaction_status = 'cancelled', payment_status = 'cancelled'
                WHERE id = ?
            ");
        } else {
            $stmtCancel = $db->prepare("
                UPDATE transactions
                SET transaction_status = 'cancelled'
                WHERE id = ?
            ");
        }
        $stmtCancel->execute([$transactionId]);

        $db->commit();

        echo json_encode([
            'message' => 'Pembayaran QRIS dibatalkan. Stok cabang tidak terpotong.',
            'qris_reference' => $qrisRef,
            'invoice_no' => (string)$tx['invoice_no'],
            'payment_status' => 'cancelled',
        ]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[KopiKita QRIS] Gagal cancel: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Gagal membatalkan pembayaran QRIS.']);
    }
    exit;
}

// =========================================================================
// 4. GET ?action=status&ref=... (Polling Status Real-Time POS Kasir)
// =========================================================================
if ($method === 'GET' && $action === 'status') {
    $qrisRef = strtoupper(trim((string)($_GET['ref'] ?? '')));
    if (!isValidQrisRef($qrisRef)) {
        http_response_code(400);
        echo json_encode(['error' => 'Kode referensi QRIS tidak valid.']);
        exit;
    }

    $transactionId = resolveTransactionIdByRef($db, $qrisRef, $schema);
    if ($transactionId === null) {
        http_response_code(404);
        echo json_encode(['error' => 'Sesi pembayaran QRIS tidak ditemukan.']);
        exit;
    }

    $receipt = buildReceiptPayload($db, $transactionId, $qrisRef, $schema);
    if (!$receipt) {
        http_response_code(404);
        echo json_encode(['error' => 'Transaksi tidak ditemukan.']);
        exit;
    }

    $status = $receipt['payment_status'];
    $elapsed = (int)$receipt['elapsed_seconds'];
    $remaining = max(0, QRIS_TTL_SECONDS - $elapsed);

    if ($status === 'pending' && $elapsed >= QRIS_TTL_SECONDS) {
        markTxExpired($db, $transactionId, $schema);
        $status = 'expired';
        $receipt['payment_status'] = 'expired';
        $receipt['transaction_status'] = 'expired';
        $remaining = 0;
    }

    $response = [
        'qris_reference' => $qrisRef,
        'invoice_no' => $receipt['invoice_no'],
        'payment_status' => $status,
        'remaining_seconds' => $remaining,
        'expires_at' => date('Y-m-d H:i:s', strtotime($receipt['created_at']) + QRIS_TTL_SECONDS),
    ];

    if ($status === 'paid') {
        $response['receipt'] = $receipt;
    }

    echo json_encode($response);
    exit;
}

// =========================================================================
// 5. GET ?action=pay_page&ref=... (Halaman Simulasi E-Wallet Pelanggan)
// =========================================================================
if ($method === 'GET' && $action === 'pay_page') {
    header('Content-Type: text/html; charset=utf-8');
    $qrisRef = strtoupper(trim((string)($_GET['ref'] ?? '')));
    $receipt = null;
    $errorMsg = '';

    if (!isValidQrisRef($qrisRef)) {
        http_response_code(400);
        $errorMsg = 'Kode referensi QRIS tidak valid.';
    } else {
        $transactionId = resolveTransactionIdByRef($db, $qrisRef, $schema);
        if ($transactionId === null) {
            http_response_code(404);
            $errorMsg = 'Sesi pembayaran QRIS tidak ditemukan.';
        } else {
            $receipt = buildReceiptPayload($db, $transactionId, $qrisRef, $schema);
            if (!$receipt) {
                http_response_code(404);
                $errorMsg = 'Data transaksi QRIS tidak ditemukan.';
            } elseif ($receipt['payment_status'] === 'pending' && (int)$receipt['elapsed_seconds'] >= QRIS_TTL_SECONDS) {
                markTxExpired($db, $transactionId, $schema);
                $receipt['payment_status'] = 'expired';
            }
        }
    }

    $h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $rp = static fn($n): string => 'Rp ' . number_format((float)$n, 0, ',', '.');
    $remaining = $receipt ? max(0, QRIS_TTL_SECONDS - (int)$receipt['elapsed_seconds']) : 0;
    $status = $receipt ? (string)$receipt['payment_status'] : 'invalid';
    ?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>KopiKita QRIS Sandbox — Simulasi E-Wallet</title>
  <link rel="icon" type="image/jpeg" href="../public/img/kopikita-logo.jpeg">
  <link rel="stylesheet" href="../public/css/kopikita-notify.css?v=<?= @filemtime(__DIR__ . '/../public/css/kopikita-notify.css') ?: 1 ?>">
  <script src="../public/js/kopikita-notify.js?v=<?= @filemtime(__DIR__ . '/../public/js/kopikita-notify.js') ?: 1 ?>"></script>
  <style>
    :root {
      --bg: #f6f3ed;
      --card: #ffffff;
      --primary: #7d562d;
      --dark: #250f03;
      --accent: #c58940;
      --border: #e5e2dc;
      --muted: #6b5e57;
      --success: #047857;
      --success-bg: #d1fae5;
      --danger: #ba1a1a;
      --danger-bg: #fee2e2;
      --warn: #b45309;
      --warn-bg: #fef3c7;
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
      background: linear-gradient(160deg, #250f03 0%, #3d2314 38%, #f6f3ed 38%, #f6f3ed 100%);
      min-height: 100vh;
      padding: 20px 14px 40px;
      color: var(--dark);
      display: flex;
      justify-content: center;
      align-items: flex-start;
    }
    .wallet-shell {
      width: 100%;
      max-width: 440px;
      background: var(--card);
      border-radius: 20px;
      box-shadow: 0 22px 50px rgba(37, 15, 3, 0.22);
      border: 1px solid var(--border);
      overflow: hidden;
    }
    .wallet-header {
      background: linear-gradient(135deg, #250f03 0%, #4b2d1a 100%);
      color: #fff;
      padding: 20px;
    }
    .qris-pill {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 11px;
      font-weight: 800;
      letter-spacing: 0.6px;
      text-transform: uppercase;
      padding: 4px 10px;
      border-radius: 999px;
      background: rgba(255, 255, 255, 0.14);
      border: 1px solid rgba(255, 255, 255, 0.25);
      margin-bottom: 10px;
    }
    .wallet-header h1 { font-size: 20px; font-weight: 800; }
    .wallet-header p { font-size: 13px; color: #f1e3d8; margin-top: 2px; }
    .wallet-body { padding: 20px; display: flex; flex-direction: column; gap: 14px; }
    .amount-card {
      background: #fcf9f3;
      border: 1px solid #e5d8c8;
      border-radius: 14px;
      padding: 16px;
      text-align: center;
    }
    .amount-label { font-size: 11px; text-transform: uppercase; font-weight: 700; color: var(--muted); }
    .amount-value { font-size: 32px; font-weight: 800; color: var(--primary); margin: 4px 0; }
    .status-chip {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 12px;
      font-weight: 700;
      padding: 5px 12px;
      border-radius: 999px;
      margin-top: 6px;
    }
    .status-pending { background: var(--warn-bg); color: var(--warn); }
    .status-paid { background: var(--success-bg); color: var(--success); }
    .status-cancelled, .status-expired { background: var(--danger-bg); color: var(--danger); }
    .meta-box, .items-box {
      border: 1px solid var(--border);
      border-radius: 12px;
      padding: 12px 14px;
      font-size: 13px;
    }
    .meta-row {
      display: flex;
      justify-content: space-between;
      gap: 10px;
      padding: 4px 0;
    }
    .meta-row span:first-child { color: var(--muted); }
    .meta-row strong { text-align: right; word-break: break-word; }
    .item-row {
      display: flex;
      justify-content: space-between;
      gap: 10px;
      padding: 6px 0;
      border-bottom: 1px dashed var(--border);
    }
    .item-row:last-child { border-bottom: none; }
    .wallet-grid {
      display: grid;
      grid-template-columns: repeat(2, 1fr);
      gap: 8px;
    }
    .wallet-opt {
      border: 1.5px solid var(--border);
      background: #fff;
      border-radius: 10px;
      padding: 10px 8px;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      transition: all 0.15s ease;
    }
    .wallet-opt.active {
      border-color: var(--primary);
      background: #fcf9f3;
      color: var(--primary);
      box-shadow: 0 0 0 2px rgba(125, 86, 45, 0.15);
    }
    .btn-pay {
      width: 100%;
      padding: 14px;
      border: none;
      border-radius: 12px;
      background: linear-gradient(135deg, #059669 0%, #047857 100%);
      color: #fff;
      font-size: 15px;
      font-weight: 800;
      cursor: pointer;
      box-shadow: 0 6px 18px rgba(4, 120, 87, 0.25);
    }
    .btn-pay:disabled { opacity: 0.6; cursor: not-allowed; }
    .btn-cancel {
      width: 100%;
      padding: 11px;
      border: 1px solid #fecaca;
      border-radius: 12px;
      background: #fff;
      color: var(--danger);
      font-size: 13px;
      font-weight: 700;
      cursor: pointer;
    }
    .alert-box {
      padding: 12px 14px;
      border-radius: 12px;
      font-size: 13px;
      line-height: 1.4;
      font-weight: 600;
    }
    .alert-success { background: var(--success-bg); color: var(--success); border: 1px solid #a7f3d0; }
    .alert-danger { background: var(--danger-bg); color: var(--danger); border: 1px solid #fecaca; }
    .footnote { text-align: center; font-size: 11px; color: var(--muted); }
  </style>
</head>
<body>
  <main class="wallet-shell">
    <header class="wallet-header">
      <div class="qris-pill">📱 QRIS Sandbox • Simulasi Pelanggan</div>
      <h1>☕ KopiKita Coffee</h1>
      <p><?= $receipt ? $h($receipt['outlet_name']) : 'Simulasi Pembayaran E-Wallet' ?></p>
    </header>

    <section class="wallet-body">
      <?php if ($errorMsg !== ''): ?>
        <div class="alert-box alert-danger">⚠️ <?= $h($errorMsg) ?></div>
        <p class="footnote">Periksa kembali tautan QRIS atau buat tagihan baru dari halaman POS Kasir.</p>
      <?php else: ?>
        <div class="amount-card">
          <div class="amount-label">Total Tagihan</div>
          <div class="amount-value"><?= $h($rp($receipt['total_amount'])) ?></div>
          <div id="statusBadge" class="status-chip status-<?= $h($status) ?>">
            <?php if ($status === 'pending'): ?>
              ⏳ Menunggu Pembayaran (<span id="countdownText">--:--</span>)
            <?php elseif ($status === 'paid'): ?>
              ✅ Pembayaran Berhasil (LUNAS)
            <?php elseif ($status === 'expired'): ?>
              ⌛ Waktu Pembayaran Kedaluwarsa
            <?php else: ?>
              ❌ Pembayaran Dibatalkan
            <?php endif; ?>
          </div>
        </div>

        <div id="feedbackBox" class="alert-box" style="display:none;"></div>

        <div class="meta-box">
          <div class="meta-row"><span>No. Invoice</span><strong><code><?= $h($receipt['invoice_no']) ?></code></strong></div>
          <div class="meta-row"><span>Ref QRIS</span><strong><code><?= $h($qrisRef) ?></code></strong></div>
          <div class="meta-row"><span>Pelanggan</span><strong><?= $h($receipt['customer_name']) ?></strong></div>
          <div class="meta-row"><span>Kasir</span><strong><?= $h($receipt['cashier_name']) ?></strong></div>
          <?php if ((float)$receipt['discount_amount'] > 0): ?>
            <div class="meta-row"><span>Diskon (<?= $h($receipt['voucher_code']) ?>)</span><strong style="color:var(--success);">-<?= $h($rp($receipt['discount_amount'])) ?></strong></div>
          <?php endif; ?>
        </div>

        <div class="items-box">
          <div style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--muted); margin-bottom:6px;">Rincian Pesanan</div>
          <?php foreach ($receipt['items'] as $it): ?>
            <div class="item-row">
              <div>
                <strong><?= $h($it['name']) ?></strong><br>
                <small style="color:var(--muted);"><?= (int)$it['quantity'] ?> &times; <?= $h($rp($it['unit_price'])) ?></small>
              </div>
              <strong><?= $h($rp($it['subtotal'])) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>

        <?php if ($status === 'pending'): ?>
          <div id="paymentControls" style="display:flex; flex-direction:column; gap:12px;">
            <div>
              <div style="font-size:11px; text-transform:uppercase; font-weight:700; color:var(--muted); margin-bottom:6px;">Pilih Sumber Dana (Simulasi)</div>
              <div class="wallet-grid">
                <button type="button" class="wallet-opt active" data-wallet="GoPay Sandbox">💚 GoPay</button>
                <button type="button" class="wallet-opt" data-wallet="OVO Sandbox">💜 OVO</button>
                <button type="button" class="wallet-opt" data-wallet="DANA Sandbox">💙 DANA</button>
                <button type="button" class="wallet-opt" data-wallet="m-BCA Sandbox">🏦 m-Banking</button>
              </div>
            </div>
            <button type="button" id="btnPayNow" class="btn-pay">💳 Bayar Sekarang (<?= $h($rp($receipt['total_amount'])) ?>)</button>
            <button type="button" id="btnCancelPay" class="btn-cancel">Batalkan Pembayaran</button>
          </div>
        <?php endif; ?>

        <p class="footnote">Halaman ini adalah simulasi webhook QRIS Sandbox untuk demo KopiKita.<br>Layar POS kasir akan otomatis mendeteksi status pembayaran dalam 2 detik.</p>
      <?php endif; ?>
    </section>
  </main>

  <?php if ($receipt && $status === 'pending'): ?>
  <script>
    (() => {
      const qrisRef = <?= json_encode($qrisRef) ?>;
      let remaining = <?= (int)$remaining ?>;
      let selectedWallet = 'GoPay Sandbox';
      const countdownEl = document.getElementById('countdownText');
      const statusBadge = document.getElementById('statusBadge');
      const feedbackBox = document.getElementById('feedbackBox');
      const controls = document.getElementById('paymentControls');
      const btnPay = document.getElementById('btnPayNow');
      const btnCancel = document.getElementById('btnCancelPay');

      const fmt = (sec) => {
        const s = Math.max(0, sec);
        const m = String(Math.floor(s / 60)).padStart(2, '0');
        const r = String(s % 60).padStart(2, '0');
        return `${m}:${r}`;
      };

      const renderTimer = () => {
        if (countdownEl) countdownEl.textContent = fmt(remaining);
      };
      renderTimer();

      const timer = setInterval(() => {
        remaining -= 1;
        renderTimer();
        if (remaining <= 0) {
          clearInterval(timer);
          if (statusBadge) {
            statusBadge.className = 'status-chip status-expired';
            statusBadge.textContent = '⌛ Waktu Pembayaran Kedaluwarsa';
          }
          if (controls) controls.style.display = 'none';
        }
      }, 1000);

      document.querySelectorAll('.wallet-opt').forEach((btn) => {
        btn.addEventListener('click', () => {
          document.querySelectorAll('.wallet-opt').forEach((b) => b.classList.remove('active'));
          btn.classList.add('active');
          selectedWallet = btn.dataset.wallet || 'GoPay Sandbox';
        });
      });

      const showFeedback = (msg, ok) => {
        feedbackBox.style.display = 'block';
        feedbackBox.className = 'alert-box ' + (ok ? 'alert-success' : 'alert-danger');
        feedbackBox.textContent = msg;
      };

      btnPay.addEventListener('click', async () => {
        btnPay.disabled = true;
        btnCancel.disabled = true;
        btnPay.textContent = `⏳ Memproses via ${selectedWallet}...`;
        try {
          const res = await fetch('qris_sandbox.php?action=confirm', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ qris_reference: qrisRef, wallet: selectedWallet })
          });
          const data = await res.json();
          if (!res.ok) {
            showFeedback(data.error || 'Gagal mengonfirmasi pembayaran.', false);
            btnPay.disabled = false;
            btnCancel.disabled = false;
            btnPay.textContent = '💳 Coba Bayar Lagi';
            return;
          }
          clearInterval(timer);
          statusBadge.className = 'status-chip status-paid';
          statusBadge.textContent = '✅ Pembayaran Berhasil (LUNAS)';
          controls.style.display = 'none';
          showFeedback(`Pembayaran berhasil via ${selectedWallet}! Silakan cek layar POS kasir untuk struk.`, true);
        } catch (err) {
          showFeedback('Gagal menghubungi server: ' + err.message, false);
          btnPay.disabled = false;
          btnCancel.disabled = false;
        }
      });

      btnCancel.addEventListener('click', async () => {
        const ok = await KKNotify.confirm('Batalkan pembayaran QRIS ini?', {
          title: 'Batalkan Pembayaran QRIS',
          confirmText: 'Ya, Batalkan',
          cancelText: 'Kembali',
          danger: true
        });
        if (!ok) return;
        btnPay.disabled = true;
        btnCancel.disabled = true;
        try {
          const res = await fetch('qris_sandbox.php?action=cancel', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ qris_reference: qrisRef })
          });
          const data = await res.json();
          if (!res.ok) {
            showFeedback(data.error || 'Gagal membatalkan.', false);
            btnPay.disabled = false;
            btnCancel.disabled = false;
            return;
          }
          clearInterval(timer);
          statusBadge.className = 'status-chip status-cancelled';
          statusBadge.textContent = '❌ Pembayaran Dibatalkan';
          controls.style.display = 'none';
          showFeedback('Pembayaran dibatalkan. Stok cabang tidak terpotong.', false);
        } catch (err) {
          showFeedback('Gagal menghubungi server: ' + err.message, false);
          btnPay.disabled = false;
          btnCancel.disabled = false;
        }
      });
    })();
  </script>
  <?php endif; ?>
</body>
</html>
    <?php
    exit;
}

http_response_code(400);
echo json_encode([
    'error' => 'Aksi tidak dikenali. Gunakan action=create, confirm, cancel, status, atau pay_page.'
]);
