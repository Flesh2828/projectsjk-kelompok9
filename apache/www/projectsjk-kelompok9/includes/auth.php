<?php
/**
 * Autentikasi & RBAC (Role-Based Access Control) - F01
 * PRD KopiKita Kelompok 9 (Three Musketeers)
 *
 * Mendukung 8 stakeholder (termasuk lapisan Kantor & Gudang Pusat):
 * owner, manajer_pusat, gudang_pusat, manajer, kasir, barista, staff_gudang, akuntan
 * (beserta kompatibilitas alias role bahasa Inggris pada skema lama:
 * manager, cashier, warehouse, accountant).
 */

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => $isHttps,
    ]);
    session_start();
}

require_once __DIR__ . '/../config/db.php';

/**
 * Normalisasi nama role (mendukung kontrak Bahasa Indonesia & alias English lama).
 */
function normalize_role(string $role): string {
    $key = strtolower(trim($role));
    return match ($key) {
        'owner' => 'owner',
        'manajer_pusat', 'central_manager', 'hq_manager' => 'manajer_pusat',
        'gudang_pusat', 'central_warehouse', 'hq_warehouse' => 'gudang_pusat',
        'manajer', 'manager' => 'manajer',
        'kasir', 'cashier' => 'kasir',
        'barista' => 'barista',
        'staff_gudang', 'staf_gudang', 'warehouse' => 'staff_gudang',
        'akuntan', 'accountant', 'auditor' => 'akuntan',
        default => $key,
    };
}

/**
 * Matriks RBAC resmi 6 stakeholder KopiKita.
 */
function get_rbac_matrix(): array {
    return [
        'owner' => [
            'label' => 'Owner',
            'home' => 'dashboard.php',
            'pages' => ['dashboard.php', 'central.php', 'transactions.php', 'recipes.php', 'inventory.php', 'shifts.php', 'audit.php', 'forecast_reports.php'],
        ],
        'manajer_pusat' => [
            'label' => 'Manajer Pusat',
            'home' => 'central.php',
            'pages' => ['central.php', 'dashboard.php', 'transactions.php', 'inventory.php', 'recipes.php', 'shifts.php', 'audit.php', 'forecast_reports.php'],
        ],
        'gudang_pusat' => [
            'label' => 'Gudang Pusat',
            'home' => 'central.php',
            'pages' => ['central.php'],
        ],
        'manajer' => [
            'label' => 'Manajer Outlet',
            'home' => 'dashboard.php',
            'pages' => ['dashboard.php', 'central.php', 'transactions.php', 'recipes.php', 'inventory.php', 'shifts.php', 'audit.php', 'forecast_reports.php'],
        ],
        'kasir' => [
            'label' => 'Kasir',
            'home' => 'pos.php',
            'pages' => ['pos.php', 'transactions.php', 'shifts.php'],
        ],
        'barista' => [
            'label' => 'Barista',
            'home' => 'pos.php',
            'pages' => ['pos.php', 'transactions.php', 'recipes.php', 'inventory.php', 'shifts.php'],
        ],
        'staff_gudang' => [
            'label' => 'Staf Gudang',
            'home' => 'inventory.php',
            'pages' => ['inventory.php', 'central.php', 'shifts.php', 'audit.php', 'forecast_reports.php'],
        ],
        'akuntan' => [
            'label' => 'Akuntan',
            'home' => 'dashboard.php',
            'pages' => ['dashboard.php', 'central.php', 'transactions.php', 'shifts.php', 'audit.php', 'forecast_reports.php'],
        ],
    ];
}

/**
 * Cek apakah user memiliki peran operasional Pusat / Head Office.
 */
function isCentralRole(?array $user = null): bool {
    $user = $user ?? current_user();
    if (!$user || empty($user['role'])) {
        return false;
    }
    return in_array(normalize_role((string)$user['role']), ['owner', 'manajer_pusat', 'gudang_pusat'], true);
}

/**
 * Cek apakah user memiliki akses baca lintas seluruh cabang.
 */
function isCrossOutletRole(?array $user = null): bool {
    $user = $user ?? current_user();
    if (!$user || empty($user['role'])) {
        return false;
    }
    return in_array(normalize_role((string)$user['role']), ['owner', 'manajer_pusat', 'akuntan'], true);
}

/**
 * Deteksi apakah migrasi 03_central_hq.sql sudah menambahkan kolom outlets.type.
 */
function hasOutletTypeColumn(?PDO $db = null): bool {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $pdo = $db ?? getDb();
        $stmt = $pdo->query("
            SELECT 1
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'outlets'
              AND COLUMN_NAME = 'type'
            LIMIT 1
        ");
        $cached = (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        error_log('[KopiKita Auth] Gagal memeriksa kolom outlets.type: ' . $e->getMessage());
        $cached = false;
    }
    return $cached;
}

/**
 * Ambil ID outlet bertipe 'pusat' (KopiKita HQ) bila tersedia.
 */
function getHqOutletId(?PDO $db = null): ?int {
    try {
        $pdo = $db ?? getDb();
        if (!hasOutletTypeColumn($pdo)) {
            return null;
        }
        $stmt = $pdo->query("SELECT id FROM outlets WHERE type = 'pusat' AND is_active = 1 ORDER BY id ASC LIMIT 1");
        $id = $stmt->fetchColumn();
        return $id !== false ? (int)$id : null;
    } catch (Throwable $e) {
        error_log('[KopiKita Auth] Gagal mengambil ID HQ outlet: ' . $e->getMessage());
        return null;
    }
}

/**
 * Label tampilan role yang rapi untuk UI.
 */
function get_role_label(string $role): string {
    $canonical = normalize_role($role);
    $matrix = get_rbac_matrix();
    return $matrix[$canonical]['label'] ?? strtoupper($role);
}

/**
 * Halaman utama (redirect setelah login) berdasarkan role.
 */
function get_role_home_page(string $role): string {
    $canonical = normalize_role($role);
    $matrix = get_rbac_matrix();
    return $matrix[$canonical]['home'] ?? 'index.php';
}

/**
 * Periksa apakah user saat ini (atau user tertentu) boleh mengakses halaman tertentu.
 */
function can_access_page(string $page, ?array $user = null): bool {
    $user = $user ?? current_user();
    if (!$user || empty($user['role'])) {
        return false;
    }
    $canonical = normalize_role((string)$user['role']);
    $matrix = get_rbac_matrix();
    if (!isset($matrix[$canonical])) {
        return false;
    }
    return in_array(basename($page), $matrix[$canonical]['pages'], true);
}

/**
 * No-op stub untuk kompatibilitas mundur dengan halaman lama (dashboard.php, recipes.php, inventory.php).
 * Auto-login demo sebagai Owner telah dihapus permanen demi keamanan.
 */
function init_default_session(): void {
    // Sengaja kosong: tidak ada auto-login demo.
}

/**
 * Cek apakah pengguna sudah login dengan sesi valid.
 */
function is_logged_in(): bool {
    return isset($_SESSION['user']) && !empty($_SESSION['user']['id']) && !empty($_SESSION['user']['role']);
}

/**
 * Ambil data user yang sedang login.
 */
function current_user(): ?array {
    return is_logged_in() ? $_SESSION['user'] : null;
}

/**
 * Wajibkan login untuk mengakses halaman.
 */
function require_login(string $redirect = 'index.php'): void {
    if (!is_logged_in()) {
        $_SESSION['flash_error'] = 'Silakan login terlebih dahulu untuk mengakses halaman ini.';
        header("Location: $redirect");
        exit;
    }
}

/**
 * Periksa apakah user memiliki salah satu peran yang diizinkan (mendukung alias ID/EN).
 */
function has_role(array|string $roles): bool {
    $user = current_user();
    if (!$user || empty($user['role'])) {
        return false;
    }

    if (is_string($roles)) {
        $roles = [$roles];
    }

    $userRole = normalize_role((string)$user['role']);
    $normalizedAllowed = array_map(
        static fn($r): string => normalize_role((string)$r),
        $roles
    );

    return in_array($userRole, $normalizedAllowed, true);
}

/**
 * Batasi akses berdasarkan peran RBAC dan matriks halaman terpusat.
 */
function require_role(array|string $roles, string $redirect = 'index.php'): void {
    require_login($redirect);

    $user = current_user();
    $currentPage = basename($_SERVER['PHP_SELF'] ?? '');
    $managedPages = ['dashboard.php', 'central.php', 'pos.php', 'recipes.php', 'inventory.php', 'transactions.php', 'shifts.php', 'audit.php', 'forecast_reports.php'];

    $allowedByRoleArg = has_role($roles);
    $allowedByPageMatrix = !in_array($currentPage, $managedPages, true) || can_access_page($currentPage, $user);

    if (!$allowedByRoleArg || !$allowedByPageMatrix) {
        $roleLabel = get_role_label((string)($user['role'] ?? ''));
        $_SESSION['flash_error'] = "Akses ditolak: Peran {$roleLabel} tidak memiliki hak akses ke halaman {$currentPage}.";

        $homePage = get_role_home_page((string)($user['role'] ?? ''));
        $target = ($homePage !== '' && $homePage !== $currentPage) ? $homePage : $redirect;
        if ($target === $currentPage) {
            $target = 'index.php';
        }
        header("Location: $target");
        exit;
    }
}

/**
 * Wajibkan autentikasi dan opsional validasi peran RBAC untuk endpoint API (mengembalikan JSON 401/403).
 */
function requireApiAuth(array|string $allowedRoles = []): array {
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $isHttps,
        ]);
        session_start();
    }

    if (!is_logged_in()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(401);
        echo json_encode(['error' => 'Unauthorized: Silakan login terlebih dahulu.']);
        exit;
    }

    if (!empty($allowedRoles) && !has_role($allowedRoles)) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(403);
        echo json_encode(['error' => 'Forbidden: Anda tidak memiliki hak akses untuk tindakan ini.']);
        exit;
    }

    return current_user();
}

/**
 * Login user berdasarkan username dan password (wajib bcrypt password_verify + session_regenerate_id).
 */
function login_user(string $username, string $password): bool|array {
    $db = getDb();
    $stmt = $db->prepare('
        SELECT u.id, u.username, u.password_hash, u.full_name, u.role, u.outlet_id, o.name AS outlet_name
        FROM users u
        LEFT JOIN outlets o ON u.outlet_id = o.id
        WHERE u.username = ? AND u.is_active = 1
        LIMIT 1
    ');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user) {
        return false;
    }

    if (empty($user['password_hash']) || !password_verify($password, (string)$user['password_hash'])) {
        return false;
    }

    // Regenerasi ID sesi setelah autentikasi sukses untuk mencegah session fixation
    session_regenerate_id(true);

    unset($user['password_hash']);
    $canonicalRole = normalize_role((string)$user['role']);
    $user['role_canonical'] = $canonicalRole;
    $user['role_label'] = get_role_label($canonicalRole);

    if ($canonicalRole === 'owner') {
        $user['outlet_id'] = null;
        $user['outlet_name'] = 'Owner (Semua Cabang)';
    } elseif ($canonicalRole === 'akuntan') {
        $user['outlet_id'] = null;
        $user['outlet_name'] = 'Akuntan (Semua Cabang)';
    } elseif ($canonicalRole === 'manajer_pusat') {
        $user['outlet_id'] = null;
        $user['outlet_name'] = 'KopiKita HQ (Pusat)';
    } elseif ($canonicalRole === 'gudang_pusat') {
        $user['outlet_id'] = $user['outlet_id'] !== null ? (int)$user['outlet_id'] : getHqOutletId($db);
        $user['outlet_name'] = !empty($user['outlet_name']) ? (string)$user['outlet_name'] : 'KopiKita HQ (Pusat)';
    } else {
        $user['outlet_id'] = $user['outlet_id'] !== null ? (int)$user['outlet_id'] : null;
        if (empty($user['outlet_name'])) {
            $user['outlet_name'] = 'Cabang Tidak Terdaftar';
        }
    }

    $_SESSION['user'] = $user;
    return $user;
}

/**
 * Logout user staf secara bersih tanpa menghapus sesi Portal Member di tab lain.
 */
function logout_user(): void {
    unset($_SESSION['user']);

    if (empty($_SESSION)) {
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool)$params['secure'],
                (bool)$params['httponly']
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}
