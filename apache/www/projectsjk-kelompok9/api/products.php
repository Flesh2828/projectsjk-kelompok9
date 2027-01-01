<?php
/**
 * API Katalog Menu & Resep HPP Dinamis
 * Mendukung Create, Read, Update, Delete Menu, Resep BOM & Upload Foto Menu
 */

ini_set('display_errors', '0');
ini_set('html_errors', '0');
if (ob_get_level() === 0) {
    ob_start();
}

header('Content-Type: application/json; charset=utf-8');

function kk_send_json(array $payload, int $statusCode = 200): void {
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

function kk_send_json_error(string $message, int $statusCode = 500): void {
    kk_send_json([
        'success' => false,
        'error' => $message,
        'message' => $message,
    ], $statusCode);
}

function kk_str($val): string {
    return is_scalar($val) ? trim((string)$val) : '';
}

function kk_parse_recipes_field(array $body): array {
    $rawRecipes = $body['recipes'] ?? ($body['recipe_items'] ?? ($body['ingredients'] ?? ($body['bom'] ?? [])));
    if (is_string($rawRecipes)) {
        $trimmed = trim($rawRecipes);
        if ($trimmed === '') {
            return [];
        }
        $decoded = json_decode($trimmed, true);
        return is_array($decoded) ? $decoded : [];
    }
    return is_array($rawRecipes) ? $rawRecipes : [];
}

/**
 * Cek apakah kolom framing gambar (migrasi 04) sudah tersedia pada tabel menus.
 */
function kk_menu_image_cols_ready(PDO $db): bool {
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    try {
        $stmt = $db->query("
            SELECT COUNT(*) AS cnt
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'menus'
              AND COLUMN_NAME IN ('image_fit', 'image_scale', 'image_pos_y')
        ");
        $row = $stmt ? $stmt->fetch() : false;
        $ready = ((int)($row['cnt'] ?? 0)) === 3;
    } catch (Throwable $e) {
        $ready = false;
    }
    return $ready;
}

function kk_clamp_int($val, int $min, int $max, int $default): int {
    if ($val === null || $val === '' || is_array($val) || is_object($val) || !is_numeric($val)) {
        return $default;
    }
    $n = (int)round((float)$val);
    if ($n < $min) return $min;
    if ($n > $max) return $max;
    return $n;
}

function kk_sanitize_image_fit($val): string {
    $fit = strtolower(kk_str($val));
    return $fit === 'contain' ? 'contain' : 'cover';
}

function kk_normalize_menu_image_fields(array $row): array {
    $url = kk_str($row['image_url'] ?? '');
    if ($url !== '') {
        if (preg_match('#^https?://#i', $url)) {
            $row['image_url'] = $url;
        } else {
            $projectRoot = realpath(__DIR__ . '/..');
            $candidate = $projectRoot ? realpath($projectRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($url, '/'))) : false;
            if (
                $projectRoot &&
                $candidate &&
                is_file($candidate) &&
                strpos($candidate, $projectRoot . DIRECTORY_SEPARATOR) === 0
            ) {
                $row['image_url'] = ltrim(str_replace('\\', '/', $url), '/');
            } else {
                $row['image_url'] = null;
            }
        }
    } else {
        $row['image_url'] = null;
    }

    $row['image_fit'] = kk_sanitize_image_fit($row['image_fit'] ?? 'cover');
    $row['image_scale'] = kk_clamp_int($row['image_scale'] ?? 100, 60, 180, 100);
    $row['image_pos_y'] = kk_clamp_int($row['image_pos_y'] ?? 50, 0, 100, 50);
    return $row;
}

function kk_parse_menu_request_body(): array {
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($contentType, 'application/json')) {
        $inputRaw = file_get_contents('php://input');
        $decoded = json_decode($inputRaw ?: '', true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }
    if (!empty($_POST)) {
        return $_POST;
    }
    $inputRaw = file_get_contents('php://input');
    $decoded = json_decode($inputRaw ?: '', true);
    return is_array($decoded) ? $decoded : [];
}

function kk_ensure_menu_upload_dir(): string {
    $uploadsRoot = __DIR__ . '/../public/uploads';
    $menusDir = $uploadsRoot . '/menus';
    $relPath = 'public/uploads/menus/';

    if (!is_dir($menusDir)) {
        if (!@mkdir($menusDir, 0775, true) && !is_dir($menusDir)) {
            throw new RuntimeException(
                "Gagal membuat direktori penyimpanan foto menu di {$relPath} (path absolut: {$menusDir}). Periksa izin folder server."
            );
        }
    }

    $htaccessPath = $uploadsRoot . '/.htaccess';
    if (!is_file($htaccessPath)) {
        $rules = "# Blokir eksekusi skrip di direktori uploads demi keamanan\n"
            . "<FilesMatch \"\\.(?i:php|phtml|php3|php4|php5|php7|php8|phar|pl|py|cgi|sh|exe)$\">\n"
            . "    Require all denied\n"
            . "</FilesMatch>\n"
            . "Options -Indexes -ExecCGI\n";
        @file_put_contents($htaccessPath, $rules);
    }

    if (!is_writable($menusDir)) {
        $absMenusDir = realpath($menusDir) ?: $menusDir;
        throw new RuntimeException(
            "Direktori upload {$relPath} (path absolut: {$absMenusDir}) tidak dapat ditulisi. Periksa permission/ownership folder untuk user Apache (www-data)."
        );
    }

    return $menusDir;
}

function kk_handle_menu_image_upload(array $file): string {
    if (!isset($file['error']) || is_array($file['error'])) {
        throw new InvalidArgumentException('Struktur file upload tidak valid.');
    }

    $err = (int)$file['error'];
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        $serverMax = ini_get('upload_max_filesize') ?: '2M';
        throw new InvalidArgumentException("Ukuran foto terlalu besar. Batas upload server saat ini: {$serverMax} (maks. aplikasi 3 MB).");
    }
    if ($err !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Gagal mengunggah file foto (kode error PHP: ' . $err . ').');
    }

    $maxBytes = 3 * 1024 * 1024;
    $size = isset($file['size']) && is_numeric($file['size']) ? (int)$file['size'] : 0;
    if ($size <= 0 || $size > $maxBytes) {
        throw new InvalidArgumentException('Ukuran file foto wajib antara 1 byte hingga 3 MB.');
    }

    $tmpName = isset($file['tmp_name']) && is_string($file['tmp_name']) ? $file['tmp_name'] : '';
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new InvalidArgumentException('File upload sementara tidak valid atau tidak ditemukan.');
    }

    $allowedMimeToExt = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    // Validasi tipe gambar menggunakan getimagesize() bawaan inti PHP (tanpa ekstensi fileinfo)
    $imgInfo = @getimagesize($tmpName);
    if (!is_array($imgInfo) || empty($imgInfo['mime'])) {
        throw new InvalidArgumentException('File yang diunggah bukan gambar valid (JPG, PNG, atau WEBP).');
    }
    $detectedMime = strtolower(trim((string)$imgInfo['mime']));

    if (!isset($allowedMimeToExt[$detectedMime])) {
        throw new InvalidArgumentException('Format foto tidak didukung. Hanya menerima JPG, PNG, atau WEBP.');
    }

    $ext = $allowedMimeToExt[$detectedMime];
    $menusDir = kk_ensure_menu_upload_dir();
    $filename = 'menu_' . time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    $destPath = $menusDir . DIRECTORY_SEPARATOR . $filename;

    if (!@move_uploaded_file($tmpName, $destPath)) {
        $absMenusDir = realpath($menusDir) ?: $menusDir;
        throw new RuntimeException(
            "Gagal memindahkan file foto ke folder public/uploads/menus/ (path absolut: {$absMenusDir}). Periksa ruang disk dan izin tulis."
        );
    }
    @chmod($destPath, 0664);

    return 'public/uploads/menus/' . $filename;
}

function kk_delete_old_menu_image(?string $oldPath): void {
    if ($oldPath === null || $oldPath === '') {
        return;
    }
    $normalized = ltrim(str_replace('\\', '/', trim($oldPath)), '/');
    if (!str_starts_with($normalized, 'public/uploads/menus/')) {
        return;
    }
    $baseDir = realpath(__DIR__ . '/../public/uploads/menus');
    $target = realpath(__DIR__ . '/../' . str_replace('/', DIRECTORY_SEPARATOR, $normalized));
    if ($baseDir && $target && is_file($target) && strpos($target, $baseDir . DIRECTORY_SEPARATOR) === 0) {
        @unlink($target);
    }
}

$db = null;
$uploadedImageUrl = null;

try {
    require_once __DIR__ . '/../includes/auth.php';

    // Pengamanan seluruh request POST
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!is_logged_in()) {
            kk_send_json_error('Silakan login terlebih dahulu.', 401);
        }
        if (!has_role(['owner', 'manajer_pusat', 'manager'])) {
            kk_send_json_error('Anda tidak memiliki izin untuk mengelola produk.', 403);
        }
    }

    require_once __DIR__ . '/../config/db.php';

    $db = getDb();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $action = kk_str($_GET['action'] ?? '');

    // ==========================================
    // 1. DETAIL MENU & RESEP BOM (GET ?id=X)
    // ==========================================
    if ($method === 'GET' && isset($_GET['id']) && is_numeric($_GET['id'])) {
        $productId = (int)$_GET['id'];

        $stmtMenu = $db->prepare('
            SELECT p.*, c.name as category_name
            FROM menus p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE p.id = ?
        ');
        $stmtMenu->execute([$productId]);
        $product = $stmtMenu->fetch();

        if (!$product) {
            kk_send_json_error('Produk tidak ditemukan', 404);
        }

        $product = kk_normalize_menu_image_fields($product);

        $stmtBOM = $db->prepare('
            SELECT r.id, r.dosage, i.id as ingredient_id, i.sku as ingredient_sku, i.name as ingredient_name, i.unit, i.cost_per_unit,
                   (r.dosage * i.cost_per_unit) as subtotal_cost
            FROM recipes_bom r
            JOIN ingredients i ON r.ingredient_id = i.id
            WHERE r.menu_id = ?
            ORDER BY r.id ASC
        ');
        $stmtBOM->execute([$productId]);
        $recipes = $stmtBOM->fetchAll();

        $totalHpp = calculateProductHpp($productId, $db);

        kk_send_json([
            'product' => $product,
            'recipes' => $recipes,
            'total_hpp' => $totalHpp,
        ]);
    }

    // ==========================================
    // 2. CREATE MENU BARU BESERTA RESEP BOM (POST ?action=create)
    // ==========================================
    if ($method === 'POST' && ($action === 'create' || kk_str($_POST['action'] ?? '') === 'create')) {
        $body = kk_parse_menu_request_body();

        $name = kk_str($body['name'] ?? '');
        $categoryId = (isset($body['category_id']) && is_numeric($body['category_id']) && (int)$body['category_id'] > 0)
            ? (int)$body['category_id']
            : 1;
        $price = (isset($body['price']) && is_numeric($body['price'])) ? (float)$body['price'] : 0.0;
        $description = kk_str($body['description'] ?? '');
        $code = kk_str($body['code'] ?? '');
        $imageFit = kk_sanitize_image_fit($body['image_fit'] ?? 'cover');
        $imageScale = kk_clamp_int($body['image_scale'] ?? 100, 60, 180, 100);
        $imagePosY = kk_clamp_int($body['image_pos_y'] ?? 50, 0, 100, 50);
        $recipes = kk_parse_recipes_field($body);

        if ($name === '') {
            kk_send_json_error('Nama menu wajib diisi.', 400);
        }

        if ($price < 0) {
            kk_send_json_error('Harga jual tidak boleh negatif.', 400);
        }

        if (isset($_FILES['image']) && is_array($_FILES['image']) && !is_array($_FILES['image']['error'] ?? null) && (int)($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $uploadedImageUrl = kk_handle_menu_image_upload($_FILES['image']);
            } catch (InvalidArgumentException $e) {
                kk_send_json_error($e->getMessage(), 400);
            } catch (Throwable $e) {
                kk_send_json_error($e->getMessage(), 500);
            }
        }

        $db->beginTransaction();

        if ($code === '') {
            $stmtCount = $db->query('SELECT COUNT(*) as cnt FROM menus');
            $cnt = (int)($stmtCount->fetch()['cnt'] ?? 0) + 1;
            $code = 'PRD-' . sprintf('%02d', $cnt);

            $stmtCheck = $db->prepare('SELECT id FROM menus WHERE code = ?');
            $stmtCheck->execute([$code]);
            if ($stmtCheck->fetch()) {
                $code = 'PRD-' . sprintf('%02d', $cnt) . '-' . time();
            }
        } else {
            $stmtCheck = $db->prepare('SELECT id FROM menus WHERE code = ?');
            $stmtCheck->execute([$code]);
            if ($stmtCheck->fetch()) {
                $db->rollBack();
                if ($uploadedImageUrl !== null) {
                    kk_delete_old_menu_image($uploadedImageUrl);
                    $uploadedImageUrl = null;
                }
                kk_send_json_error("Kode menu {$code} sudah digunakan. Gunakan kode lain.", 400);
            }
        }

        if (kk_menu_image_cols_ready($db)) {
            $stmtInsert = $db->prepare('
                INSERT INTO menus (category_id, code, name, description, price, image_url, image_fit, image_scale, image_pos_y, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ');
            $stmtInsert->execute([
                $categoryId,
                $code,
                $name,
                $description,
                $price,
                $uploadedImageUrl,
                $imageFit,
                $imageScale,
                $imagePosY,
            ]);
        } else {
            $stmtInsert = $db->prepare('
                INSERT INTO menus (category_id, code, name, description, price, image_url, is_active)
                VALUES (?, ?, ?, ?, ?, ?, 1)
            ');
            $stmtInsert->execute([$categoryId, $code, $name, $description, $price, $uploadedImageUrl]);
        }
        $menuId = (int)$db->lastInsertId();

        if (!empty($recipes)) {
            $stmtRecipe = $db->prepare('
                INSERT INTO recipes_bom (menu_id, ingredient_id, dosage)
                VALUES (?, ?, ?)
            ');
            foreach ($recipes as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $ingId = (isset($r['ingredient_id']) && is_numeric($r['ingredient_id'])) ? (int)$r['ingredient_id'] : 0;
                $dosage = (isset($r['dosage']) && is_numeric($r['dosage'])) ? (float)$r['dosage'] : 0.0;
                if ($ingId > 0 && $dosage > 0) {
                    $stmtRecipe->execute([$menuId, $ingId, $dosage]);
                }
            }
        }

        $db->commit();

        $newHpp = calculateProductHpp($menuId, $db);
        kk_send_json([
            'success' => true,
            'message' => 'Menu baru dan resep BOM berhasil ditambahkan!',
            'menu_id' => $menuId,
            'code' => $code,
            'name' => $name,
            'hpp' => $newHpp,
            'image_url' => $uploadedImageUrl,
            'image_fit' => $imageFit,
            'image_scale' => $imageScale,
            'image_pos_y' => $imagePosY,
        ]);
    }

    // ==========================================
    // 3. UPDATE MENU & RESEP BOM (POST ?action=update)
    // ==========================================
    if ($method === 'POST' && ($action === 'update' || kk_str($_POST['action'] ?? '') === 'update')) {
        $body = kk_parse_menu_request_body();

        $id = (isset($body['id']) && is_numeric($body['id'])) ? (int)$body['id'] : 0;
        $name = kk_str($body['name'] ?? '');
        $categoryId = (isset($body['category_id']) && is_numeric($body['category_id']) && (int)$body['category_id'] > 0)
            ? (int)$body['category_id']
            : 1;
        $price = (isset($body['price']) && is_numeric($body['price'])) ? (float)$body['price'] : 0.0;
        $description = kk_str($body['description'] ?? '');
        $code = kk_str($body['code'] ?? '');
        $imageFit = kk_sanitize_image_fit($body['image_fit'] ?? 'cover');
        $imageScale = kk_clamp_int($body['image_scale'] ?? 100, 60, 180, 100);
        $imagePosY = kk_clamp_int($body['image_pos_y'] ?? 50, 0, 100, 50);
        $removeImage = in_array(strtolower(kk_str($body['remove_image'] ?? '0')), ['1', 'true', 'yes'], true);
        $recipes = kk_parse_recipes_field($body);

        if ($id <= 0 || $name === '') {
            kk_send_json_error('ID menu dan nama menu wajib diisi.', 400);
        }

        if ($price < 0) {
            kk_send_json_error('Harga jual tidak boleh negatif.', 400);
        }

        $stmtExisting = $db->prepare('SELECT id, image_url FROM menus WHERE id = ? LIMIT 1');
        $stmtExisting->execute([$id]);
        $existingMenu = $stmtExisting->fetch();
        if (!$existingMenu) {
            kk_send_json_error('Menu yang akan diperbarui tidak ditemukan.', 404);
        }
        $oldImageUrl = isset($existingMenu['image_url']) ? (string)$existingMenu['image_url'] : null;

        $hasNewUpload = isset($_FILES['image']) && is_array($_FILES['image']) && !is_array($_FILES['image']['error'] ?? null) && (int)($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($hasNewUpload) {
            try {
                $uploadedImageUrl = kk_handle_menu_image_upload($_FILES['image']);
            } catch (InvalidArgumentException $e) {
                kk_send_json_error($e->getMessage(), 400);
            } catch (Throwable $e) {
                kk_send_json_error($e->getMessage(), 500);
            }
        }

        $finalImageUrl = $oldImageUrl;
        $oldImageToDelete = null;
        if ($uploadedImageUrl !== null) {
            $finalImageUrl = $uploadedImageUrl;
            $oldImageToDelete = $oldImageUrl;
        } elseif ($removeImage) {
            $finalImageUrl = null;
            $oldImageToDelete = $oldImageUrl;
        }

        $db->beginTransaction();

        if ($code !== '') {
            $stmtCheck = $db->prepare('SELECT id FROM menus WHERE code = ? AND id != ?');
            $stmtCheck->execute([$code, $id]);
            if ($stmtCheck->fetch()) {
                $db->rollBack();
                if ($uploadedImageUrl !== null) {
                    kk_delete_old_menu_image($uploadedImageUrl);
                    $uploadedImageUrl = null;
                }
                kk_send_json_error("Kode menu {$code} sudah digunakan oleh menu lain.", 400);
            }
        }

        if (kk_menu_image_cols_ready($db)) {
            $sql = 'UPDATE menus SET name = ?, category_id = ?, price = ?, description = ?, image_url = ?, image_fit = ?, image_scale = ?, image_pos_y = ?';
            $params = [$name, $categoryId, $price, $description, $finalImageUrl, $imageFit, $imageScale, $imagePosY];
        } else {
            $sql = 'UPDATE menus SET name = ?, category_id = ?, price = ?, description = ?, image_url = ?';
            $params = [$name, $categoryId, $price, $description, $finalImageUrl];
        }
        if ($code !== '') {
            $sql .= ', code = ?';
            $params[] = $code;
        }
        $sql .= ' WHERE id = ?';
        $params[] = $id;
        $stmtUpdate = $db->prepare($sql);
        $stmtUpdate->execute($params);

        $stmtDelBom = $db->prepare('DELETE FROM recipes_bom WHERE menu_id = ?');
        $stmtDelBom->execute([$id]);

        if (!empty($recipes)) {
            $stmtInsertBom = $db->prepare('
                INSERT INTO recipes_bom (menu_id, ingredient_id, dosage)
                VALUES (?, ?, ?)
            ');
            foreach ($recipes as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $ingId = (isset($r['ingredient_id']) && is_numeric($r['ingredient_id'])) ? (int)$r['ingredient_id'] : 0;
                $dosage = (isset($r['dosage']) && is_numeric($r['dosage'])) ? (float)$r['dosage'] : 0.0;
                if ($ingId > 0 && $dosage > 0) {
                    $stmtInsertBom->execute([$id, $ingId, $dosage]);
                }
            }
        }

        $db->commit();

        if ($oldImageToDelete !== null && $oldImageToDelete !== '' && $oldImageToDelete !== $finalImageUrl) {
            kk_delete_old_menu_image($oldImageToDelete);
        }

        $updatedHpp = calculateProductHpp($id, $db);
        kk_send_json([
            'success' => true,
            'message' => 'Menu dan resep BOM berhasil diperbarui!',
            'menu_id' => $id,
            'hpp' => $updatedHpp,
            'image_url' => $finalImageUrl,
            'image_fit' => $imageFit,
            'image_scale' => $imageScale,
            'image_pos_y' => $imagePosY,
        ]);
    }

    // ==========================================
    // 4. DELETE / DEACTIVATE MENU (POST ?action=delete)
    // ==========================================
    if ($method === 'POST' && ($action === 'delete' || kk_str($_POST['action'] ?? '') === 'delete')) {
        $body = kk_parse_menu_request_body();

        $id = (isset($body['id']) && is_numeric($body['id'])) ? (int)$body['id'] : 0;
        if ($id <= 0) {
            kk_send_json_error('ID menu tidak valid.', 400);
        }

        $db->beginTransaction();

        $stmtCheckSold = $db->prepare('SELECT COUNT(*) as count FROM transaction_items WHERE menu_id = ?');
        $stmtCheckSold->execute([$id]);
        $hasSold = (int)($stmtCheckSold->fetch()['count'] ?? 0) > 0;

        if ($hasSold) {
            $stmtDeactivate = $db->prepare('UPDATE menus SET is_active = 0 WHERE id = ?');
            $stmtDeactivate->execute([$id]);
            $msg = 'Menu telah dinonaktifkan (diarsipkan) karena terdapat riwayat transaksi penjualan.';
        } else {
            $stmtDelBom = $db->prepare('DELETE FROM recipes_bom WHERE menu_id = ?');
            $stmtDelBom->execute([$id]);

            $stmtDel = $db->prepare('DELETE FROM menus WHERE id = ?');
            $stmtDel->execute([$id]);
            $msg = 'Menu dan resep BOM berhasil dihapus permanen.';
        }

        $db->commit();
        kk_send_json([
            'success' => true,
            'message' => $msg,
        ]);
    }

    // ==========================================
    // 5. GET ALL MENUS WITH DYNAMIC HPP & MARGIN
    // ==========================================
    $stmt = $db->prepare('
        SELECT p.*, c.name as category_name
        FROM menus p
        LEFT JOIN categories c ON p.category_id = c.id
        WHERE p.is_active = 1
        ORDER BY p.id ASC
    ');
    $stmt->execute();
    $products = $stmt->fetchAll();

    $canViewHpp = is_logged_in() && has_role(['owner', 'manajer_pusat', 'manajer', 'akuntan']);

    $result = [];
    foreach ($products as $p) {
        $p = kk_normalize_menu_image_fields($p);
        if ($canViewHpp) {
            $dynamicHpp = calculateProductHpp((int)$p['id'], $db);
            $price = (float)$p['price'];
            $grossMargin = $price - $dynamicHpp;
            $marginPct = $price > 0 ? round(($grossMargin / $price) * 100, 1) : 0;

            $p['dynamic_hpp'] = $dynamicHpp;
            $p['gross_margin'] = $grossMargin;
            $p['margin_pct'] = $marginPct;
        }
        $result[] = $p;
    }

    kk_send_json($result);
} catch (Throwable $e) {
    if ($db instanceof PDO && $db->inTransaction()) {
        $db->rollBack();
    }
    if ($uploadedImageUrl !== null) {
        kk_delete_old_menu_image($uploadedImageUrl);
    }
    error_log('[KopiKita api/products.php] ' . $e->getMessage());
    kk_send_json_error('Terjadi kesalahan server: ' . $e->getMessage(), 500);
}
