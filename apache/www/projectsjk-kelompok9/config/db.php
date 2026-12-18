<?php
/**
 * Konfigurasi Koneksi Basis Data MySQL / MariaDB (PDO)
 * Mendukung file .env (native PHP parser) dan environment variables Docker (getenv).
 */

if (!function_exists('loadDotEnv')) {
    /**
     * Parser file .env sederhana menggunakan PHP native tanpa library eksternal.
     */
    function loadDotEnv(string $path): array {
        if (!is_file($path) || !is_readable($path)) {
            return [];
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return [];
        }

        $vars = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            if (str_starts_with($key, 'export ')) {
                $key = trim(substr($key, 7));
            }
            if ($key === '') {
                continue;
            }

            $value = trim($value);
            $len = strlen($value);
            if ($len >= 2) {
                $first = $value[0];
                $last = $value[$len - 1];
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                }
            }

            $vars[$key] = $value;
            if (!array_key_exists($key, $_ENV)) {
                $_ENV[$key] = $value;
            }
        }

        return $vars;
    }
}

if (!function_exists('getEnvConfig')) {
    /**
     * Mengambil nilai konfigurasi dari .env terlebih dahulu, lalu getenv() Docker, lalu fallback default.
     */
    function getEnvConfig(array $keys, array $dotEnv, string $default = ''): string {
        foreach ($keys as $key) {
            if (array_key_exists($key, $dotEnv)) {
                return (string) $dotEnv[$key];
            }
        }
        foreach ($keys as $key) {
            $val = getenv($key);
            if ($val !== false) {
                return (string) $val;
            }
        }
        return $default;
    }
}

$dotEnv   = loadDotEnv(dirname(__DIR__) . '/.env');
$host     = getEnvConfig(['DB_HOST'], $dotEnv, 'dbserver');
$port     = getEnvConfig(['DB_PORT'], $dotEnv, '3306');
$dbname   = $dotEnv['KOPIKITA_DB_NAME'] ?? $dotEnv['DB_NAME'] ?? (getenv('KOPIKITA_DB_NAME') ?: 'kopikita');
$user     = getEnvConfig(['DB_USER'], $dotEnv, 'appuser');
$password = getEnvConfig(['DB_PASS', 'DB_PASSWORD'], $dotEnv, '');

try {
    $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, $user, $password, $options);
} catch (PDOException $e) {
    error_log('[KopiKita DB] Koneksi database gagal: ' . $e->getMessage());
    $isApiRequest = php_sapi_name() !== 'cli' && (
        (!empty($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json')) ||
        (!empty($_SERVER['SCRIPT_NAME']) && str_contains($_SERVER['SCRIPT_NAME'], '/api/'))
    );
    if ($isApiRequest) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode(['error' => 'Koneksi database gagal. Silakan hubungi administrator.']);
        exit;
    }
    if (php_sapi_name() !== 'cli') {
        http_response_code(500);
    }
    die('Koneksi database gagal. Silakan periksa konfigurasi server atau hubungi administrator.');
}

/**
 * Helper untuk mendapatkan instance PDO
 */
function getDb(): PDO {
    global $pdo;
    return $pdo;
}

/**
 * Menghitung HPP Dinamis per Porsi Produk/Menu berdasarkan BOM dan harga beli bahan baku saat ini (F03)
 */
function calculateProductHpp(int $menuId, ?PDO $db = null): int {
    if (!$db) {
        $db = getDb();
    }
    $stmt = $db->prepare('
        SELECT r.dosage, i.cost_per_unit 
        FROM recipes_bom r
        JOIN ingredients i ON r.ingredient_id = i.id
        WHERE r.menu_id = ?
    ');
    $stmt->execute([$menuId]);
    $items = $stmt->fetchAll();

    $hpp = 0.0;
    foreach ($items as $item) {
        $hpp += ((float)$item['dosage'] * (float)$item['cost_per_unit']);
    }
    return (int) round($hpp);
}

