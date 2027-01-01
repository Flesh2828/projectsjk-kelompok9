<?php
/**
 * API Resep BOM
 */
ini_set('display_errors', '0');
ini_set('html_errors', '0');
if (ob_get_level() === 0) {
    ob_start();
}

header('Content-Type: application/json; charset=utf-8');

function kk_recipes_send_json(array $payload, int $statusCode = 200): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    require_once __DIR__ . '/../config/db.php';

    $productId = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($productId <= 0) {
        kk_recipes_send_json([
            'success' => false,
            'error' => 'Parameter ID menu wajib diisi',
            'message' => 'Parameter ID menu wajib diisi',
        ], 400);
    }

    $db = getDb();

    $stmtMenu = $db->prepare('
        SELECT p.*, c.name as category_name
        FROM menus p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.id = ?
    ');
    $stmtMenu->execute([$productId]);
    $product = $stmtMenu->fetch();

    if (!$product) {
        kk_recipes_send_json([
            'success' => false,
            'error' => 'Menu tidak ditemukan',
            'message' => 'Menu tidak ditemukan',
        ], 404);
    }

    $imgUrl = isset($product['image_url']) && is_scalar($product['image_url']) ? trim((string)$product['image_url']) : '';
    if ($imgUrl !== '' && !preg_match('#^https?://#i', $imgUrl)) {
        $projectRoot = realpath(__DIR__ . '/..');
        $candidate = $projectRoot ? realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($imgUrl, '/'))) : false;
        if ($projectRoot && $candidate && is_file($candidate) && strpos($candidate, $projectRoot . DIRECTORY_SEPARATOR) === 0) {
            $product['image_url'] = ltrim(str_replace('\\', '/', $imgUrl), '/');
        } else {
            $product['image_url'] = null;
        }
    } elseif ($imgUrl === '') {
        $product['image_url'] = null;
    }
    $product['image_fit'] = strtolower(trim((string)($product['image_fit'] ?? 'cover'))) === 'contain' ? 'contain' : 'cover';
    $product['image_scale'] = max(60, min(180, (int)round((float)($product['image_scale'] ?? 100))));
    $product['image_pos_y'] = max(0, min(100, (int)round((float)($product['image_pos_y'] ?? 50))));

    $stmtBOM = $db->prepare('
        SELECT r.id, r.dosage, i.id as ingredient_id, i.name as ingredient_name, i.unit, i.cost_per_unit,
               (r.dosage * i.cost_per_unit) as subtotal_cost
        FROM recipes_bom r
        JOIN ingredients i ON r.ingredient_id = i.id
        WHERE r.menu_id = ?
    ');
    $stmtBOM->execute([$productId]);
    $recipes = $stmtBOM->fetchAll();

    $totalHpp = calculateProductHpp($productId, $db);

    kk_recipes_send_json([
        'product' => $product,
        'recipes' => $recipes,
        'total_hpp' => $totalHpp,
    ]);
} catch (Throwable $e) {
    error_log('[KopiKita api/recipes.php] ' . $e->getMessage());
    kk_recipes_send_json([
        'success' => false,
        'error' => 'Terjadi kesalahan server: ' . $e->getMessage(),
        'message' => 'Terjadi kesalahan server: ' . $e->getMessage(),
    ], 500);
}
