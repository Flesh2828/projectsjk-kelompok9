<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../includes/auth.php';

$user = requireApiAuth(['owner', 'manajer_pusat', 'manager', 'accountant', 'cashier', 'barista', 'warehouse']);
$db = getDb();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? '';

function shiftsRespond(array $payload, int $status = 200): void
{
    global $db;
    if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function shiftsReadInput(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return $_POST;
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        shiftsRespond(['error' => 'Body request harus berupa JSON object yang valid.'], 400);
    }
    return $data;
}

function shiftsPositiveInt($value): ?int
{
    if (!is_scalar($value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
        return null;
    }

    $number = (int) $value;
    return $number > 0 ? $number : null;
}

function shiftsDate(string $value): ?DateTimeImmutable
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (
        $date === false
        || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        || $date->format('Y-m-d') !== $value
    ) {
        return null;
    }
    return $date;
}

function shiftsWeekStart($value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $date = shiftsDate($value);
    return $date !== null && $date->format('N') === '1' ? $date->format('Y-m-d') : null;
}

function shiftsResolveOutlet(PDO $db, array $user, $requestedOutlet): ?int
{
    $role = normalize_role((string) ($user['role'] ?? ''));
    $sessionOutlet = shiftsPositiveInt($user['outlet_id'] ?? null);

    if (in_array($role, ['owner', 'manajer_pusat', 'manajer', 'akuntan'], true)) {
        if ($requestedOutlet === null || $requestedOutlet === '') {
            return null;
        }
        $outletId = shiftsPositiveInt($requestedOutlet);
        if ($outletId === null) {
            shiftsRespond(['error' => 'ID cabang tidak valid.'], 400);
        }
    } else {
        if ($sessionOutlet === null) {
            shiftsRespond(['error' => 'Akun ini belum memiliki cabang yang valid.'], 403);
        }
        if ($requestedOutlet !== null && $requestedOutlet !== '' && shiftsPositiveInt($requestedOutlet) !== $sessionOutlet) {
            shiftsRespond(['error' => 'Anda tidak memiliki akses ke cabang tersebut.'], 403);
        }
        $outletId = $sessionOutlet;
    }

    $stmt = $db->prepare('SELECT id FROM outlets WHERE id = ? AND is_active = 1');
    $stmt->execute([$outletId]);
    if (!$stmt->fetchColumn()) {
        shiftsRespond(['error' => 'Cabang tidak ditemukan atau tidak aktif.'], 404);
    }
    return $outletId;
}

function shiftsRequireManager(array $user): void
{
    if (!in_array(normalize_role((string) ($user['role'] ?? '')), ['owner', 'manajer_pusat', 'manajer'], true)) {
        shiftsRespond(['error' => 'Hanya owner, manajer pusat, atau manager yang dapat mengelola roster.'], 403);
    }
}

function shiftsValidateStaff(PDO $db, int $userId, int $outletId): array
{
    $stmt = $db->prepare('
        SELECT id, outlet_id, role, is_active
        FROM users
        WHERE id = ?
    ');
    $stmt->execute([$userId]);
    $staff = $stmt->fetch();
    if (
        !$staff
        || (int) $staff['is_active'] !== 1
        || (int) $staff['outlet_id'] !== $outletId
        || !in_array($staff['role'], ['manager', 'cashier', 'barista', 'warehouse'], true)
    ) {
        shiftsRespond(['error' => 'Staf tidak aktif, bukan staf roster, atau berada di cabang lain.'], 400);
    }
    return $staff;
}

function shiftsTime($value): ?string
{
    if (!is_string($value) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $value)) {
        return null;
    }
    return strlen($value) === 5 ? $value . ':00' : $value;
}

function shiftsValidateSchedule(array $input): array
{
    $staffId = shiftsPositiveInt($input['user_id'] ?? null);
    $date = is_string($input['shift_date'] ?? null) ? shiftsDate($input['shift_date']) : null;
    $type = $input['shift_type'] ?? '';
    $start = shiftsTime($input['start_time'] ?? null);
    $end = shiftsTime($input['end_time'] ?? null);
    $notesValue = $input['notes'] ?? null;
    if ($notesValue !== null && !is_string($notesValue)) {
        shiftsRespond(['error' => 'Catatan harus berupa teks.'], 400);
    }
    $notes = $notesValue !== null ? trim($notesValue) : null;

    if ($staffId === null || $date === null) {
        shiftsRespond(['error' => 'Staf dan tanggal shift yang valid wajib diisi.'], 400);
    }
    if (!in_array($type, ['pagi', 'siang', 'malam', 'full'], true)) {
        shiftsRespond(['error' => 'Tipe shift tidak valid.'], 400);
    }
    if ($start === null || $end === null || $end <= $start) {
        shiftsRespond(['error' => 'Jam selesai harus lebih besar dari jam mulai; shift lintas tengah malam tidak didukung.'], 400);
    }
    if ($notes !== null && strlen($notes) > 255) {
        shiftsRespond(['error' => 'Catatan tidak boleh lebih dari 255 byte.'], 400);
    }

    return [
        'user_id' => $staffId,
        'shift_date' => $date->format('Y-m-d'),
        'shift_type' => $type,
        'start_time' => $start,
        'end_time' => $end,
        'notes' => $notes !== '' ? $notes : null,
    ];
}

function shiftsLockStaff(PDO $db, int $userId): void
{
    $stmt = $db->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
    $stmt->execute([$userId]);
    if (!$stmt->fetchColumn()) {
        shiftsRespond(['error' => 'Staf tidak ditemukan.'], 404);
    }
}

function shiftsHasOverlap(
    PDO $db,
    int $outletId,
    int $userId,
    string $date,
    string $start,
    string $end,
    ?int $excludeId = null
): bool {
    $sql = '
        SELECT id
        FROM staff_shifts
        WHERE outlet_id = ? AND user_id = ? AND shift_date = ?
          AND start_time < ? AND end_time > ?
    ';
    $params = [$outletId, $userId, $date, $end, $start];
    if ($excludeId !== null) {
        $sql .= ' AND id <> ?';
        $params[] = $excludeId;
    }
    $sql .= ' LIMIT 1 FOR UPDATE';

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return (bool) $stmt->fetchColumn();
}

function shiftsRequireEditable(PDO $db, int $shiftId, int $outletId): array
{
    $stmt = $db->prepare('
        SELECT id, user_id, status, check_in_at, check_out_at
        FROM staff_shifts
        WHERE id = ? AND outlet_id = ?
        FOR UPDATE
    ');
    $stmt->execute([$shiftId, $outletId]);
    $shift = $stmt->fetch();
    if (!$shift) {
        shiftsRespond(['error' => 'Shift tidak ditemukan pada cabang tersebut.'], 404);
    }
    if ($shift['status'] !== 'scheduled' || $shift['check_in_at'] !== null || $shift['check_out_at'] !== null) {
        shiftsRespond(['error' => 'Shift yang sudah berjalan atau selesai tidak dapat diedit atau dihapus.'], 409);
    }
    return $shift;
}

try {
    if ($method === 'GET' && $action === 'staff') {
        if (!in_array(normalize_role((string) ($user['role'] ?? '')), ['owner', 'manajer_pusat', 'manajer', 'akuntan'], true)) {
            shiftsRespond(['error' => 'Anda tidak memiliki akses untuk melihat daftar staf roster.'], 403);
        }
        $outletId = shiftsResolveOutlet($db, $user, $_GET['outlet_id'] ?? null);
        if ($outletId === null) {
            shiftsRespond(['error' => 'Pilih cabang untuk mengambil daftar staf.'], 400);
        }

        $stmt = $db->prepare("
            SELECT id, full_name, username, role, outlet_id
            FROM users
            WHERE outlet_id = ? AND is_active = 1
              AND role IN ('manager', 'cashier', 'barista', 'warehouse')
            ORDER BY full_name ASC, id ASC
        ");
        $stmt->execute([$outletId]);
        shiftsRespond(['staff' => $stmt->fetchAll()]);
    }

    if ($method === 'GET' && $action === 'roster') {
        $weekStart = shiftsWeekStart($_GET['week_start'] ?? null);
        if ($weekStart === null) {
            shiftsRespond(['error' => 'week_start harus berupa tanggal Senin dengan format YYYY-MM-DD.'], 400);
        }
        $outletId = shiftsResolveOutlet($db, $user, $_GET['outlet_id'] ?? null);
        $mineOnly = ($_GET['mine_only'] ?? '') === '1';
        $weekEnd = (new DateTimeImmutable($weekStart))->modify('+7 days')->format('Y-m-d');

        $where = ['ss.shift_date >= ?', 'ss.shift_date < ?'];
        $params = [$weekStart, $weekEnd];
        if ($outletId !== null) {
            $where[] = 'ss.outlet_id = ?';
            $params[] = $outletId;
        }
        if ($mineOnly) {
            $where[] = 'ss.user_id = ?';
            $params[] = (int) $user['id'];
        }

        $stmt = $db->prepare('
            SELECT ss.id, ss.outlet_id, o.name AS outlet_name,
                   ss.user_id, u.full_name, u.username, u.role AS user_role,
                   ss.shift_date, ss.shift_type, ss.start_time, ss.end_time,
                   ss.status, ss.check_in_at, ss.check_out_at, ss.notes
            FROM staff_shifts ss
            JOIN users u ON u.id = ss.user_id
            JOIN outlets o ON o.id = ss.outlet_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY ss.shift_date ASC, ss.start_time ASC, u.full_name ASC
        ');
        $stmt->execute($params);
        $shifts = $stmt->fetchAll();

        $summaryWhere = ['u.is_active = 1', "u.role IN ('manager', 'cashier', 'barista', 'warehouse')"];
        $summaryParams = [$weekStart, $weekEnd];
        if ($outletId !== null) {
            $summaryWhere[] = 'u.outlet_id = ?';
            $summaryParams[] = $outletId;
        }
        if ($mineOnly) {
            $summaryWhere[] = 'u.id = ?';
            $summaryParams[] = (int) $user['id'];
        }

        $summaryStmt = $db->prepare('
            SELECT u.id AS user_id, u.full_name, u.username, u.role AS user_role, u.outlet_id,
                   o.name AS outlet_name,
                   COUNT(ss.id) AS shift_count,
                   COALESCE(SUM(TIME_TO_SEC(TIMEDIFF(ss.end_time, ss.start_time)) / 3600), 0) AS scheduled_hours,
                   COALESCE(SUM(ss.status = \'checked_in\'), 0) AS checked_in_count,
                   COALESCE(SUM(ss.status = \'completed\'), 0) AS completed_count,
                   COALESCE(SUM(ss.status = \'absent\'), 0) AS absent_count
            FROM users u
            JOIN outlets o ON o.id = u.outlet_id
            LEFT JOIN staff_shifts ss
              ON ss.user_id = u.id AND ss.shift_date >= ? AND ss.shift_date < ?
            WHERE ' . implode(' AND ', $summaryWhere) . '
            GROUP BY u.id, u.full_name, u.username, u.role, u.outlet_id, o.name
            ORDER BY o.id ASC, u.full_name ASC
        ');
        $summaryStmt->execute($summaryParams);
        shiftsRespond([
            'week_start' => $weekStart,
            'week_end' => (new DateTimeImmutable($weekStart))->modify('+6 days')->format('Y-m-d'),
            'outlet_id' => $outletId,
            'mine_only' => $mineOnly,
            'shifts' => $shifts,
            'summary' => $summaryStmt->fetchAll(),
        ]);
    }

    if ($method === 'POST') {
        $input = shiftsReadInput();
        $action = $input['action'] ?? $action;

        if (in_array($action, ['create', 'update', 'delete', 'copy_prev_week'], true)) {
            shiftsRequireManager($user);
        }

        if ($action === 'create' || $action === 'update') {
            $outletId = shiftsResolveOutlet($db, $user, $input['outlet_id'] ?? null);
            if ($outletId === null) {
                shiftsRespond(['error' => 'ID cabang wajib diisi untuk mengelola roster.'], 400);
            }
            $schedule = shiftsValidateSchedule($input);
            shiftsValidateStaff($db, $schedule['user_id'], $outletId);

            $db->beginTransaction();
            shiftsLockStaff($db, $schedule['user_id']);

            if ($action === 'create') {
                if (shiftsHasOverlap(
                    $db,
                    $outletId,
                    $schedule['user_id'],
                    $schedule['shift_date'],
                    $schedule['start_time'],
                    $schedule['end_time']
                )) {
                    $db->rollBack();
                    shiftsRespond(['error' => 'Jadwal staf bertumpang tindih dengan shift lain pada tanggal tersebut.'], 409);
                }
                $stmt = $db->prepare('
                    INSERT INTO staff_shifts
                        (outlet_id, user_id, shift_date, shift_type, start_time, end_time, notes, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $outletId,
                    $schedule['user_id'],
                    $schedule['shift_date'],
                    $schedule['shift_type'],
                    $schedule['start_time'],
                    $schedule['end_time'],
                    $schedule['notes'],
                    (int) $user['id'],
                ]);
                $shiftId = (int) $db->lastInsertId();
                $db->commit();
                shiftsRespond(['message' => 'Shift berhasil dibuat.', 'id' => $shiftId], 201);
            }

            $shiftId = shiftsPositiveInt($input['id'] ?? null);
            if ($shiftId === null) {
                $db->rollBack();
                shiftsRespond(['error' => 'ID shift tidak valid.'], 400);
            }
            $existingShift = shiftsRequireEditable($db, $shiftId, $outletId);
            if (shiftsHasOverlap(
                $db,
                $outletId,
                $schedule['user_id'],
                $schedule['shift_date'],
                $schedule['start_time'],
                $schedule['end_time'],
                $shiftId
            )) {
                $db->rollBack();
                shiftsRespond(['error' => 'Jadwal staf bertumpang tindih dengan shift lain pada tanggal tersebut.'], 409);
            }
            $stmt = $db->prepare('
                UPDATE staff_shifts
                SET user_id = ?, shift_date = ?, shift_type = ?, start_time = ?, end_time = ?, notes = ?
                WHERE id = ? AND outlet_id = ?
            ');
            $stmt->execute([
                $schedule['user_id'],
                $schedule['shift_date'],
                $schedule['shift_type'],
                $schedule['start_time'],
                $schedule['end_time'],
                $schedule['notes'],
                $shiftId,
                $outletId,
            ]);
            $db->commit();
            shiftsRespond(['message' => 'Shift berhasil diperbarui.', 'id' => (int) $existingShift['id']]);
        }

        if ($action === 'delete') {
            $outletId = shiftsResolveOutlet($db, $user, $input['outlet_id'] ?? null);
            if ($outletId === null) {
                shiftsRespond(['error' => 'ID cabang wajib diisi untuk mengelola roster.'], 400);
            }
            $shiftId = shiftsPositiveInt($input['id'] ?? null);
            if ($shiftId === null) {
                shiftsRespond(['error' => 'ID shift tidak valid.'], 400);
            }

            $db->beginTransaction();
            shiftsRequireEditable($db, $shiftId, $outletId);
            $stmt = $db->prepare('DELETE FROM staff_shifts WHERE id = ? AND outlet_id = ?');
            $stmt->execute([$shiftId, $outletId]);
            $db->commit();
            shiftsRespond(['message' => 'Shift berhasil dihapus.']);
        }

        if ($action === 'copy_prev_week') {
            $outletId = shiftsResolveOutlet($db, $user, $input['outlet_id'] ?? null);
            if ($outletId === null) {
                shiftsRespond(['error' => 'ID cabang wajib diisi untuk menyalin roster.'], 400);
            }
            $weekStart = shiftsWeekStart($input['week_start'] ?? null);
            if ($weekStart === null) {
                shiftsRespond(['error' => 'week_start harus berupa tanggal Senin dengan format YYYY-MM-DD.'], 400);
            }
            $previousWeekStart = (new DateTimeImmutable($weekStart))->modify('-7 days')->format('Y-m-d');
            $previousWeekEnd = $weekStart;

            $previousStmt = $db->prepare("
                SELECT ss.user_id, ss.shift_date, ss.shift_type, ss.start_time, ss.end_time, ss.notes
                FROM staff_shifts ss
                JOIN users u ON u.id = ss.user_id
                WHERE ss.outlet_id = ? AND ss.shift_date >= ? AND ss.shift_date < ?
                  AND u.is_active = 1 AND u.outlet_id = ?
                  AND u.role IN ('manager', 'cashier', 'barista', 'warehouse')
                ORDER BY ss.user_id ASC, ss.shift_date ASC, ss.start_time ASC
            ");
            $previousStmt->execute([$outletId, $previousWeekStart, $previousWeekEnd, $outletId]);
            $previousShifts = $previousStmt->fetchAll();

            $db->beginTransaction();
            $staffIds = array_values(array_unique(array_map(
                static fn(array $shift): int => (int) $shift['user_id'],
                $previousShifts
            )));
            sort($staffIds);
            if ($staffIds !== []) {
                $placeholders = implode(',', array_fill(0, count($staffIds), '?'));
                $lockStmt = $db->prepare("
                    SELECT id FROM users
                    WHERE id IN ($placeholders) AND is_active = 1 AND outlet_id = ?
                    ORDER BY id FOR UPDATE
                ");
                $lockStmt->execute(array_merge($staffIds, [$outletId]));
                $lockedIds = array_map('intval', $lockStmt->fetchAll(PDO::FETCH_COLUMN));
                $staffIds = array_values(array_intersect($staffIds, $lockedIds));
            }

            $copied = 0;
            $skipped = 0;
            $insertStmt = $db->prepare('
                INSERT INTO staff_shifts
                    (outlet_id, user_id, shift_date, shift_type, start_time, end_time, notes, created_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            foreach ($previousShifts as $shift) {
                $staffId = (int) $shift['user_id'];
                if (!in_array($staffId, $staffIds, true)) {
                    $skipped++;
                    continue;
                }
                $targetDate = (new DateTimeImmutable($shift['shift_date']))->modify('+7 days')->format('Y-m-d');
                if (shiftsHasOverlap(
                    $db,
                    $outletId,
                    $staffId,
                    $targetDate,
                    $shift['start_time'],
                    $shift['end_time']
                )) {
                    $skipped++;
                    continue;
                }
                $insertStmt->execute([
                    $outletId,
                    $staffId,
                    $targetDate,
                    $shift['shift_type'],
                    $shift['start_time'],
                    $shift['end_time'],
                    $shift['notes'],
                    (int) $user['id'],
                ]);
                $copied++;
            }
            $db->commit();
            shiftsRespond([
                'message' => 'Roster minggu sebelumnya selesai disalin.',
                'copied' => $copied,
                'skipped' => $skipped,
            ]);
        }

        if ($action === 'check_in' || $action === 'check_out') {
            if (!in_array(normalize_role((string) ($user['role'] ?? '')), ['kasir', 'barista', 'staff_gudang'], true)) {
                shiftsRespond(['error' => 'Hanya staf roster yang dapat melakukan presensi sendiri.'], 403);
            }
            $outletId = shiftsResolveOutlet($db, $user, $input['outlet_id'] ?? null);
            if ($outletId === null) {
                shiftsRespond(['error' => 'Cabang akun tidak valid.'], 403);
            }
            $shiftId = shiftsPositiveInt($input['id'] ?? null);
            if ($shiftId === null) {
                shiftsRespond(['error' => 'ID shift tidak valid.'], 400);
            }

            $db->beginTransaction();
            $stmt = $db->prepare('
                SELECT id, status, check_in_at, check_out_at
                FROM staff_shifts
                WHERE id = ? AND user_id = ? AND outlet_id = ? AND shift_date = CURDATE()
                FOR UPDATE
            ');
            $stmt->execute([$shiftId, (int) $user['id'], $outletId]);
            $shift = $stmt->fetch();
            if (!$shift) {
                $db->rollBack();
                shiftsRespond(['error' => 'Shift hari ini milik Anda tidak ditemukan.'], 404);
            }

            if ($action === 'check_in') {
                if ($shift['status'] !== 'scheduled' || $shift['check_in_at'] !== null) {
                    $db->rollBack();
                    shiftsRespond(['error' => 'Shift ini tidak dapat di-check-in lagi.'], 409);
                }
                $update = $db->prepare("
                    UPDATE staff_shifts
                    SET check_in_at = NOW(), status = 'checked_in'
                    WHERE id = ? AND status = 'scheduled' AND check_in_at IS NULL
                ");
                $update->execute([$shiftId]);
                $message = 'Check-in berhasil dicatat.';
            } else {
                if ($shift['status'] !== 'checked_in' || $shift['check_in_at'] === null || $shift['check_out_at'] !== null) {
                    $db->rollBack();
                    shiftsRespond(['error' => 'Shift ini belum check-in atau sudah check-out.'], 409);
                }
                $update = $db->prepare("
                    UPDATE staff_shifts
                    SET check_out_at = NOW(), status = 'completed'
                    WHERE id = ? AND status = 'checked_in' AND check_out_at IS NULL
                ");
                $update->execute([$shiftId]);
                $message = 'Check-out berhasil dicatat.';
            }

            if ($update->rowCount() !== 1) {
                $db->rollBack();
                shiftsRespond(['error' => 'Status shift berubah. Muat ulang roster lalu coba lagi.'], 409);
            }
            $db->commit();
            shiftsRespond(['message' => $message, 'id' => $shiftId]);
        }
    }

    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        shiftsRespond(['error' => 'Metode request tidak diizinkan.'], 405);
    }
    shiftsRespond(['error' => 'Action tidak dikenal.'], 400);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[KopiKita Shifts API] ' . $e->getMessage());
    shiftsRespond(['error' => 'Terjadi kesalahan saat memproses roster.'], 500);
}
