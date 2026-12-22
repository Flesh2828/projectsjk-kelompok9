<?php
/**
 * REST API Member & Voucher KopiKita
 * Endpoint terpadu untuk Portal Member (register, login, session, dashboard, ledger, vouchers,
 * claim_voucher, update_profile, change_pin) dan POS Kasir (lookup).
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$db = getDb();
$action = trim((string) ($_GET['action'] ?? ''));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function jsonResponse(array $payload, int $statusCode = 200): never {
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function readJsonBody(): array {
    $raw = file_get_contents('php://input');
    if ($raw !== false && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    return is_array($_POST) ? $_POST : [];
}

function normalizePhone(string $raw): string {
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    return preg_replace('/^62/', '0', $digits) ?? $digits;
}

function computeTier(int $pointsCumulative): string {
    if ($pointsCumulative >= 100) {
        return 'Gold';
    }
    if ($pointsCumulative >= 50) {
        return 'Silver';
    }
    return 'Bronze';
}

function tierRank(string $tier): int {
    return match ($tier) {
        'Gold' => 3,
        'Silver' => 2,
        default => 1,
    };
}

function syncMemberTier(PDO $db, array $member): array {
    $expectedTier = computeTier((int) $member['points_cumulative']);
    if ($member['tier'] !== $expectedTier) {
        $upd = $db->prepare('UPDATE members SET tier = ? WHERE id = ?');
        $upd->execute([$expectedTier, (int) $member['id']]);
        $member['tier'] = $expectedTier;
    }
    return $member;
}

function formatMember(array $row, PDO $db): array {
    $row = syncMemberTier($db, $row);
    $stmtExp = $db->prepare('
        SELECT COALESCE(SUM(points), 0) AS expiring_soon
        FROM member_point_ledger
        WHERE member_id = ?
          AND points > 0
          AND expires_at IS NOT NULL
          AND expires_at >= NOW()
          AND expires_at <= DATE_ADD(NOW(), INTERVAL 30 DAY)
    ');
    $stmtExp->execute([(int) $row['id']]);
    $expiringSoon = (int) ($stmtExp->fetchColumn() ?: 0);

    return [
        'id' => $row['member_code'],
        'db_id' => (int) $row['id'],
        'member_code' => $row['member_code'],
        'name' => $row['name'],
        'phone' => $row['phone'],
        'tier' => $row['tier'],
        'pointsActive' => (int) $row['points_active'],
        'pointsCumulative' => (int) $row['points_cumulative'],
        'pointsExpiringSoon' => $expiringSoon,
        'joinDate' => substr((string) $row['created_at'], 0, 10),
    ];
}

function requireMemberSession(PDO $db): array {
    $sessionMember = $_SESSION['member'] ?? null;
    if (!is_array($sessionMember) || empty($sessionMember['id'])) {
        jsonResponse(['success' => false, 'error' => 'Sesi berakhir. Silakan masuk lagi.'], 401);
    }

    $stmt = $db->prepare('SELECT * FROM members WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $sessionMember['id']]);
    $member = $stmt->fetch();
    if (!$member) {
        unset($_SESSION['member']);
        jsonResponse(['success' => false, 'error' => 'Sesi berakhir. Silakan masuk lagi.'], 401);
    }

    return syncMemberTier($db, $member);
}

function generateUniqueMemberCode(PDO $db): string {
    $stmt = $db->prepare('SELECT 1 FROM members WHERE member_code = ? LIMIT 1');
    for ($i = 0; $i < 20; $i++) {
        $code = 'KK-MBR-' . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
        $stmt->execute([$code]);
        if (!$stmt->fetchColumn()) {
            return $code;
        }
    }
    return 'KK-MBR-' . strtoupper(bin2hex(random_bytes(3)));
}

function generateUniqueVoucherCode(PDO $db): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $maxIdx = strlen($alphabet) - 1;
    $stmt = $db->prepare('SELECT 1 FROM member_vouchers WHERE voucher_code = ? LIMIT 1');
    for ($i = 0; $i < 30; $i++) {
        $suffix = '';
        for ($j = 0; $j < 6; $j++) {
            $suffix .= $alphabet[random_int(0, $maxIdx)];
        }
        $code = 'VCR-' . $suffix;
        $stmt->execute([$code]);
        if (!$stmt->fetchColumn()) {
            return $code;
        }
    }
    return 'VCR-' . strtoupper(bin2hex(random_bytes(3)));
}

function mapLedgerTypeLabel(string $dbType, string $description = ''): string {
    return match ($dbType) {
        'earn' => 'Pembelian',
        'redeem' => 'Penukaran voucher',
        'adjust' => stripos($description, 'kedaluwarsa') !== false ? 'Kedaluwarsa' : 'Koreksi void',
        default => 'Koreksi void',
    };
}

function mapVoucherStatusUpper(string $dbStatus, string $expiresAt): string {
    if ($dbStatus === 'used') {
        return 'REDEEMED';
    }
    if ($dbStatus === 'expired' || ($dbStatus === 'active' && strtotime($expiresAt) < time())) {
        return 'EXPIRED';
    }
    return 'ACTIVE';
}

try {
    switch ($action) {
        case 'register':
            if ($method !== 'POST') {
                jsonResponse(['success' => false, 'error' => 'Metode tidak diizinkan.'], 405);
            }
            $body = readJsonBody();
            $name = preg_replace('/\s+/', ' ', trim((string) ($body['name'] ?? ''))) ?? '';
            $phone = normalizePhone((string) ($body['phone'] ?? ''));
            $pin = trim((string) ($body['pin'] ?? ''));

            if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
                jsonResponse(['success' => false, 'error' => 'Nama harus 2 sampai 100 karakter.'], 400);
            }
            if (!str_starts_with($phone, '08') || strlen($phone) < 10 || strlen($phone) > 14) {
                jsonResponse(['success' => false, 'error' => 'Nomor HP harus diawali 08 dan 10–14 digit.'], 400);
            }
            if (!preg_match('/^\d{6}$/', $pin)) {
                jsonResponse(['success' => false, 'error' => 'PIN harus 6 digit angka.'], 400);
            }

            $check = $db->prepare('SELECT id FROM members WHERE phone = ? LIMIT 1');
            $check->execute([$phone]);
            if ($check->fetchColumn()) {
                jsonResponse(['success' => false, 'error' => 'Nomor HP sudah terdaftar.'], 409);
            }

            $memberCode = generateUniqueMemberCode($db);
            $pinHash = password_hash($pin, PASSWORD_BCRYPT);

            $ins = $db->prepare('
                INSERT INTO members (member_code, name, phone, pin_hash, tier, points_active, points_cumulative)
                VALUES (?, ?, ?, ?, "Bronze", 0, 0)
            ');
            $ins->execute([$memberCode, $name, $phone, $pinHash]);
            $newId = (int) $db->lastInsertId();

            $stmt = $db->prepare('SELECT * FROM members WHERE id = ? LIMIT 1');
            $stmt->execute([$newId]);
            $created = $stmt->fetch();

            jsonResponse([
                'success' => true,
                'member' => formatMember($created, $db),
            ], 201);

        case 'login':
            if ($method !== 'POST') {
                jsonResponse(['success' => false, 'error' => 'Metode tidak diizinkan.'], 405);
            }
            $body = readJsonBody();
            $phone = normalizePhone((string) ($body['phone'] ?? ''));
            $pin = trim((string) ($body['pin'] ?? ''));

            if ($phone === '' || $pin === '') {
                jsonResponse(['success' => false, 'error' => 'Nomor HP dan PIN wajib diisi.'], 400);
            }

            $stmt = $db->prepare('SELECT * FROM members WHERE phone = ? LIMIT 1');
            $stmt->execute([$phone]);
            $member = $stmt->fetch();

            if (!$member) {
                jsonResponse(['success' => false, 'error' => 'PIN atau nomor HP salah.'], 401);
            }

            if (!empty($member['locked_until']) && strtotime((string) $member['locked_until']) > time()) {
                $mins = max(1, (int) ceil((strtotime((string) $member['locked_until']) - time()) / 60));
                jsonResponse([
                    'success' => false,
                    'error' => "Akun terkunci. Coba lagi dalam {$mins} menit.",
                ], 423);
            }

            if (!password_verify($pin, (string) $member['pin_hash'])) {
                $attempts = (int) $member['failed_attempts'] + 1;
                if ($attempts >= 5) {
                    $lockStmt = $db->prepare('
                        UPDATE members
                        SET failed_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE)
                        WHERE id = ?
                    ');
                    $lockStmt->execute([(int) $member['id']]);
                    jsonResponse([
                        'success' => false,
                        'error' => 'Terlalu banyak percobaan salah. Akun terkunci selama 15 menit.',
                    ], 423);
                }

                $failStmt = $db->prepare('UPDATE members SET failed_attempts = ?, locked_until = NULL WHERE id = ?');
                $failStmt->execute([$attempts, (int) $member['id']]);
                jsonResponse(['success' => false, 'error' => 'PIN atau nomor HP salah.'], 401);
            }

            $resetStmt = $db->prepare('UPDATE members SET failed_attempts = 0, locked_until = NULL WHERE id = ?');
            $resetStmt->execute([(int) $member['id']]);

            $_SESSION['member'] = [
                'id' => (int) $member['id'],
                'member_code' => $member['member_code'],
                'phone' => $member['phone'],
            ];

            $member['failed_attempts'] = 0;
            $member['locked_until'] = null;

            jsonResponse([
                'success' => true,
                'member' => formatMember($member, $db),
            ]);

        case 'logout':
            unset($_SESSION['member']);
            jsonResponse(['success' => true]);

        case 'session':
            $sessionMember = $_SESSION['member'] ?? null;
            if (!is_array($sessionMember) || empty($sessionMember['id'])) {
                jsonResponse(['authenticated' => false, 'member' => null]);
            }

            $stmt = $db->prepare('SELECT * FROM members WHERE id = ? LIMIT 1');
            $stmt->execute([(int) $sessionMember['id']]);
            $member = $stmt->fetch();
            if (!$member) {
                unset($_SESSION['member']);
                jsonResponse(['authenticated' => false, 'member' => null]);
            }

            jsonResponse([
                'authenticated' => true,
                'member' => formatMember($member, $db),
            ]);

        case 'dashboard':
            $member = requireMemberSession($db);
            $memberId = (int) $member['id'];

            $vStmt = $db->prepare('
                SELECT mv.id, mv.voucher_code, mv.status, mv.issued_at, mv.expires_at,
                       vc.code AS catalog_code, vc.title, vc.description, vc.category
                FROM member_vouchers mv
                JOIN voucher_catalog vc ON mv.catalog_id = vc.id
                WHERE mv.member_id = ? AND mv.status = "active" AND mv.expires_at >= NOW()
                ORDER BY mv.expires_at ASC
            ');
            $vStmt->execute([$memberId]);
            $activeVouchers = $vStmt->fetchAll();

            jsonResponse([
                'success' => true,
                'member' => formatMember($member, $db),
                'activeVoucherCount' => count($activeVouchers),
                'activeVouchers' => $activeVouchers,
            ]);

        case 'ledger':
            $member = requireMemberSession($db);
            $memberId = (int) $member['id'];

            $outletId = isset($_GET['outlet_id']) && $_GET['outlet_id'] !== '' ? (int) $_GET['outlet_id'] : null;
            $direction = trim((string) ($_GET['direction'] ?? ''));
            $typeFilter = trim((string) ($_GET['type'] ?? ''));
            $page = max(1, (int) ($_GET['page'] ?? 1));
            $pageSize = min(100, max(1, (int) ($_GET['pageSize'] ?? 10)));
            $offset = ($page - 1) * $pageSize;

            // Summary dihitung untuk outlet terpilih (tidak terpengaruh filter arah/halaman)
            $sumSql = '
                SELECT
                    COALESCE(SUM(CASE WHEN points > 0 THEN points ELSE 0 END), 0) AS total_in,
                    COALESCE(SUM(CASE WHEN points < 0 THEN -points ELSE 0 END), 0) AS total_out
                FROM member_point_ledger
                WHERE member_id = ?
            ';
            $sumParams = [$memberId];
            if ($outletId !== null) {
                $sumSql .= ' AND outlet_id = ?';
                $sumParams[] = $outletId;
            }
            $sumStmt = $db->prepare($sumSql);
            $sumStmt->execute($sumParams);
            $sumRow = $sumStmt->fetch() ?: ['total_in' => 0, 'total_out' => 0];

            $where = ['member_id = ?'];
            $params = [$memberId];
            if ($outletId !== null) {
                $where[] = 'outlet_id = ?';
                $params[] = $outletId;
            }
            if ($direction === 'in') {
                $where[] = 'points > 0';
            } elseif ($direction === 'out') {
                $where[] = 'points < 0';
            }
            if ($typeFilter !== '' && $typeFilter !== 'Semua') {
                if (in_array($typeFilter, ['earn', 'redeem', 'adjust'], true)) {
                    $where[] = 'type = ?';
                    $params[] = $typeFilter;
                } elseif ($typeFilter === 'Pembelian') {
                    $where[] = 'type = "earn"';
                } elseif ($typeFilter === 'Penukaran voucher') {
                    $where[] = 'type = "redeem"';
                }
            }

            $whereSql = implode(' AND ', $where);
            $countStmt = $db->prepare("SELECT COUNT(*) FROM member_point_ledger WHERE {$whereSql}");
            $countStmt->execute($params);
            $total = (int) $countStmt->fetchColumn();

            $listStmt = $db->prepare("
                SELECT id, outlet_id, type, points, amount, description, created_at
                FROM member_point_ledger
                WHERE {$whereSql}
                ORDER BY created_at DESC, id DESC
                LIMIT {$pageSize} OFFSET {$offset}
            ");
            $listStmt->execute($params);
            $rows = $listStmt->fetchAll();

            $data = array_map(static function (array $r): array {
                $item = [
                    'id' => (int) $r['id'],
                    'type' => mapLedgerTypeLabel((string) $r['type'], (string) ($r['description'] ?? '')),
                    'rawType' => $r['type'],
                    'points' => (int) $r['points'],
                    'outlet' => $r['outlet_id'] !== null ? (string) $r['outlet_id'] : null,
                    'date' => substr((string) $r['created_at'], 0, 10),
                    'description' => $r['description'] ?? '',
                ];
                if ((float) $r['amount'] > 0) {
                    $item['amount'] = (float) $r['amount'];
                }
                return $item;
            }, $rows);

            jsonResponse([
                'total' => $total,
                'page' => $page,
                'pageSize' => $pageSize,
                'summary' => [
                    'totalIn' => (int) $sumRow['total_in'],
                    'totalOut' => (int) $sumRow['total_out'],
                ],
                'data' => $data,
            ]);

        case 'vouchers':
            $catStmt = $db->query('
                SELECT id, code, category, title, description, discount_type, discount_value,
                       min_purchase, cost_points, min_tier, valid_days
                FROM voucher_catalog
                WHERE is_active = 1
                ORDER BY cost_points ASC, id ASC
            ');
            $catalogRows = $catStmt->fetchAll();
            $catalog = array_map(static function (array $c): array {
                $lockedFor = $c['min_tier'] !== 'Bronze' ? $c['min_tier'] : null;
                return [
                    'id' => (int) $c['id'],
                    'code' => $c['code'],
                    'category' => $c['category'],
                    'title' => $c['title'],
                    'description' => $c['description'] ?? '',
                    'discountType' => $c['discount_type'],
                    'discountValue' => (float) $c['discount_value'],
                    'minPurchase' => (float) $c['min_purchase'],
                    'cost' => (int) $c['cost_points'],
                    'minTier' => $c['min_tier'],
                    'lockedFor' => $lockedFor,
                    'validDays' => (int) $c['valid_days'],
                    'status' => 'ACTIVE',
                ];
            }, $catalogRows);

            $mine = [];
            if (!empty($_SESSION['member']['id'])) {
                $memberId = (int) $_SESSION['member']['id'];
                // Tandai voucher kedaluwarsa secara otomatis
                $db->prepare('
                    UPDATE member_vouchers
                    SET status = "expired"
                    WHERE member_id = ? AND status = "active" AND expires_at < NOW()
                ')->execute([$memberId]);

                $mvStmt = $db->prepare('
                    SELECT mv.id, mv.catalog_id, mv.voucher_code, mv.status, mv.issued_at, mv.expires_at, mv.redeemed_at,
                           vc.title, vc.description
                    FROM member_vouchers mv
                    JOIN voucher_catalog vc ON mv.catalog_id = vc.id
                    WHERE mv.member_id = ?
                    ORDER BY mv.issued_at DESC, mv.id DESC
                ');
                $mvStmt->execute([$memberId]);
                $mineRows = $mvStmt->fetchAll();

                $mine = array_map(static function (array $v): array {
                    return [
                        'id' => (int) $v['id'],
                        'code' => $v['voucher_code'],
                        'catalogId' => (int) $v['catalog_id'],
                        'title' => $v['title'],
                        'description' => $v['description'] ?? '',
                        'status' => mapVoucherStatusUpper((string) $v['status'], (string) $v['expires_at']),
                        'issuedAt' => substr((string) $v['issued_at'], 0, 10),
                        'expiresAt' => substr((string) $v['expires_at'], 0, 10),
                        'redeemedAt' => $v['redeemed_at'] ? substr((string) $v['redeemed_at'], 0, 10) : null,
                    ];
                }, $mineRows);
            }

            jsonResponse([
                'success' => true,
                'catalog' => $catalog,
                'mine' => $mine,
            ]);

        case 'claim_voucher':
            if ($method !== 'POST') {
                jsonResponse(['success' => false, 'error' => 'Metode tidak diizinkan.'], 405);
            }
            $sessionMember = requireMemberSession($db);
            $memberId = (int) $sessionMember['id'];
            $body = readJsonBody();
            $catalogId = (int) ($body['catalog_id'] ?? $body['catalogId'] ?? 0);

            if ($catalogId <= 0) {
                jsonResponse(['success' => false, 'error' => 'Voucher tidak valid.'], 400);
            }

            $db->beginTransaction();
            try {
                $mStmt = $db->prepare('SELECT * FROM members WHERE id = ? FOR UPDATE');
                $mStmt->execute([$memberId]);
                $member = $mStmt->fetch();
                if (!$member) {
                    $db->rollBack();
                    jsonResponse(['success' => false, 'error' => 'Member tidak ditemukan.'], 404);
                }
                $member = syncMemberTier($db, $member);

                $cStmt = $db->prepare('SELECT * FROM voucher_catalog WHERE id = ? AND is_active = 1 LIMIT 1');
                $cStmt->execute([$catalogId]);
                $catalog = $cStmt->fetch();
                if (!$catalog) {
                    $db->rollBack();
                    jsonResponse(['success' => false, 'error' => 'Voucher tidak ditemukan atau sudah tidak aktif.'], 404);
                }

                if (tierRank((string) $member['tier']) < tierRank((string) $catalog['min_tier'])) {
                    $db->rollBack();
                    jsonResponse([
                        'success' => false,
                        'error' => 'Voucher ini khusus member ' . $catalog['min_tier'] . '.',
                    ], 403);
                }

                $cost = (int) $catalog['cost_points'];
                $activePoints = (int) $member['points_active'];
                if ($activePoints < $cost) {
                    $db->rollBack();
                    $kurang = $cost - $activePoints;
                    jsonResponse([
                        'success' => false,
                        'error' => "Poin belum cukup. Kurang {$kurang} poin.",
                    ], 400);
                }

                $newBalance = $activePoints - $cost;
                $updPoints = $db->prepare('UPDATE members SET points_active = ? WHERE id = ?');
                $updPoints->execute([$newBalance, $memberId]);

                $voucherCode = generateUniqueVoucherCode($db);
                $validDays = max(1, (int) $catalog['valid_days']);

                $insMv = $db->prepare('
                    INSERT INTO member_vouchers (member_id, catalog_id, voucher_code, status, expires_at)
                    VALUES (?, ?, ?, "active", DATE_ADD(NOW(), INTERVAL ? DAY))
                ');
                $insMv->execute([$memberId, $catalogId, $voucherCode, $validDays]);
                $mvId = (int) $db->lastInsertId();

                $insLedger = $db->prepare('
                    INSERT INTO member_point_ledger (member_id, outlet_id, transaction_id, type, points, amount, description)
                    VALUES (?, NULL, NULL, "redeem", ?, 0.00, ?)
                ');
                $insLedger->execute([$memberId, -$cost, 'Penukaran voucher: ' . $catalog['title']]);

                $mvRowStmt = $db->prepare('SELECT issued_at, expires_at FROM member_vouchers WHERE id = ? LIMIT 1');
                $mvRowStmt->execute([$mvId]);
                $mvRow = $mvRowStmt->fetch();

                $db->commit();

                jsonResponse([
                    'success' => true,
                    'voucher' => [
                        'id' => $mvId,
                        'code' => $voucherCode,
                        'title' => $catalog['title'],
                        'expiresAt' => substr((string) $mvRow['expires_at'], 0, 10),
                    ],
                    'balance' => $newBalance,
                ]);
            } catch (Throwable $txErr) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                throw $txErr;
            }

        case 'update_profile':
            if ($method !== 'POST') {
                jsonResponse(['success' => false, 'error' => 'Metode tidak diizinkan.'], 405);
            }
            $member = requireMemberSession($db);
            $body = readJsonBody();
            $name = preg_replace('/\s+/', ' ', trim((string) ($body['name'] ?? ''))) ?? '';

            if (mb_strlen($name) < 2 || mb_strlen($name) > 50) {
                jsonResponse(['success' => false, 'error' => 'Nama harus 2 sampai 50 karakter.'], 400);
            }
            if (!preg_match('/^[\p{L}][\p{L} .\'\-]*$/u', $name)) {
                jsonResponse([
                    'success' => false,
                    'error' => 'Nama hanya boleh berisi huruf, spasi, titik, apostrof, atau tanda hubung.',
                ], 400);
            }

            $upd = $db->prepare('UPDATE members SET name = ? WHERE id = ?');
            $upd->execute([$name, (int) $member['id']]);
            $member['name'] = $name;

            jsonResponse([
                'success' => true,
                'member' => formatMember($member, $db),
            ]);

        case 'change_pin':
            if ($method !== 'POST') {
                jsonResponse(['success' => false, 'error' => 'Metode tidak diizinkan.'], 405);
            }
            $member = requireMemberSession($db);
            $body = readJsonBody();
            $oldPin = trim((string) ($body['old_pin'] ?? $body['oldPin'] ?? ''));
            $newPin = trim((string) ($body['new_pin'] ?? $body['newPin'] ?? ''));

            if (!preg_match('/^\d{6}$/', $newPin)) {
                jsonResponse(['success' => false, 'error' => 'PIN baru harus 6 digit angka.'], 400);
            }
            if ($newPin === $oldPin) {
                jsonResponse(['success' => false, 'error' => 'PIN baru tidak boleh sama dengan PIN lama.'], 400);
            }

            if (!empty($member['locked_until']) && strtotime((string) $member['locked_until']) > time()) {
                $mins = max(1, (int) ceil((strtotime((string) $member['locked_until']) - time()) / 60));
                jsonResponse([
                    'success' => false,
                    'error' => "Terlalu banyak percobaan. Coba lagi dalam {$mins} menit.",
                ], 423);
            }

            if (!password_verify($oldPin, (string) $member['pin_hash'])) {
                $attempts = (int) $member['failed_attempts'] + 1;
                if ($attempts >= 5) {
                    $db->prepare('
                        UPDATE members
                        SET failed_attempts = 0, locked_until = DATE_ADD(NOW(), INTERVAL 15 MINUTE)
                        WHERE id = ?
                    ')->execute([(int) $member['id']]);
                    jsonResponse([
                        'success' => false,
                        'error' => 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.',
                    ], 423);
                }

                $db->prepare('UPDATE members SET failed_attempts = ?, locked_until = NULL WHERE id = ?')
                    ->execute([$attempts, (int) $member['id']]);
                $left = 5 - $attempts;
                jsonResponse([
                    'success' => false,
                    'error' => "PIN saat ini salah. Sisa percobaan: {$left}.",
                ], 401);
            }

            $newHash = password_hash($newPin, PASSWORD_BCRYPT);
            $db->prepare('
                UPDATE members
                SET pin_hash = ?, failed_attempts = 0, locked_until = NULL
                WHERE id = ?
            ')->execute([$newHash, (int) $member['id']]);

            jsonResponse(['success' => true]);

        case 'lookup':
            $q = trim((string) ($_GET['q'] ?? ''));
            if ($q === '') {
                jsonResponse(['success' => false, 'error' => 'Parameter pencarian q wajib diisi.'], 400);
            }

            $normPhone = normalizePhone($q);
            $stmt = $db->prepare('
                SELECT * FROM members
                WHERE member_code = ? OR phone = ?
                LIMIT 1
            ');
            $stmt->execute([strtoupper($q), $normPhone !== '' ? $normPhone : $q]);
            $member = $stmt->fetch();

            if (!$member) {
                jsonResponse([
                    'success' => false,
                    'found' => false,
                    'error' => 'Member tidak ditemukan.',
                ], 404);
            }

            $member = syncMemberTier($db, $member);
            $memberId = (int) $member['id'];

            // Pastikan voucher yang lewat masa berlaku berstatus expired
            $db->prepare('
                UPDATE member_vouchers
                SET status = "expired"
                WHERE member_id = ? AND status = "active" AND expires_at < NOW()
            ')->execute([$memberId]);

            $vStmt = $db->prepare('
                SELECT mv.id, mv.voucher_code, mv.status, mv.issued_at, mv.expires_at,
                       vc.id AS catalog_id, vc.code AS catalog_code, vc.title, vc.category,
                       vc.discount_type, vc.discount_value, vc.min_purchase
                FROM member_vouchers mv
                JOIN voucher_catalog vc ON mv.catalog_id = vc.id
                WHERE mv.member_id = ? AND mv.status = "active" AND mv.expires_at >= NOW()
                ORDER BY mv.expires_at ASC
            ');
            $vStmt->execute([$memberId]);
            $activeVouchers = $vStmt->fetchAll();

            jsonResponse([
                'success' => true,
                'found' => true,
                'member' => formatMember($member, $db),
                'active_vouchers' => $activeVouchers,
            ]);

        default:
            jsonResponse(['success' => false, 'error' => 'Action API tidak dikenal.'], 400);
    }
} catch (Throwable $e) {
    error_log('[KopiKita Member API] ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Terjadi kesalahan pada server.'], 500);
}
