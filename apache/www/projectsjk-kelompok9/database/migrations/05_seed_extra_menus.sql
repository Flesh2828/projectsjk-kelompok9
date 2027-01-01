-- =====================================================================
-- MIGRASI 05: SEED 17 BAHAN BAKU, STOK AWAL, 13 MENU BARU & RESEP BOM
--             (ING-09 s.d. ING-25, PRD-07 s.d. PRD-19)
-- KopiKita - MariaDB 12.3 / MySQL 8.x (Idempotent: aman dijalankan ulang)
--
-- Prasyarat:
-- - Jalankan migrasi 04_menu_images.sql terlebih dahulu agar kolom
--   image_fit, image_scale, dan image_pos_y tersedia pada tabel `menus`.
--
-- Catatan:
-- - Menyertakan seed idempotent bahan baku ING-09 s.d. ING-25 serta stok
--   awal di `outlet_stocks` untuk seluruh outlet agar anggota tim yang
--   baru `git pull` langsung mendapatkan bahan baku + menu + BOM lengkap.
-- - Tidak menghapus atau mengubah data lama (ING-01 s.d. ING-08, PRD-01
--   s.d. PRD-06, maupun stok existing di `outlet_stocks`).
-- - Pada re-run, kolom image_url, image_fit, image_scale, dan image_pos_y
--   TIDAK ditimpa agar foto menu yang sudah diunggah lewat UI tetap aman.
-- - Lookup category_id dan ingredient_id dilakukan berdasarkan nama aktual
--   di database `kopikita`.
-- - Tabel `recipes_bom` belum memiliki UNIQUE KEY pada (menu_id, ingredient_id),
--   sehingga insert BOM dijaga dengan WHERE NOT EXISTS agar bebas duplikat.
-- =====================================================================

SET NAMES utf8mb4;

START TRANSACTION;

-- 1. INSERT 17 BAHAN BAKU BARU (ING-09 s.d. ING-25) - Idempotent
INSERT IGNORE INTO `ingredients` (
    `sku`,
    `name`,
    `unit`,
    `cost_per_unit`,
    `min_stock_alert`
) VALUES
('ING-09', 'Bubuk Matcha Jepang', 'gram', 450.0000, 150.00),
('ING-10', 'Bubuk Cokelat Premium', 'gram', 160.0000, 250.00),
('ING-11', 'Bubuk Red Velvet', 'gram', 140.0000, 250.00),
('ING-12', 'Sirup Pandan', 'ml', 85.0000, 250.00),
('ING-13', 'Sirup Hazelnut', 'ml', 90.0000, 250.00),
('ING-14', 'Sirup Leci (Lychee)', 'ml', 80.0000, 250.00),
('ING-15', 'Sirup Yuzu / Lemon', 'ml', 85.0000, 250.00),
('ING-16', 'Simple Syrup (Gula Cair)', 'ml', 20.0000, 500.00),
('ING-17', 'Susu Oat (Oat Milk)', 'ml', 45.0000, 1000.00),
('ING-18', 'Air Soda (Sparkling Water)', 'ml', 15.0000, 1000.00),
('ING-19', 'Daun Teh Hitam (Black Tea)', 'gram', 120.0000, 100.00),
('ING-20', 'Buah Leci Kaleng', 'pcs', 1000.0000, 20.00),
('ING-21', 'Kertas Filter V60', 'pcs', 500.0000, 30.00),
('ING-22', 'Pain au Chocolat (Bakery)', 'pcs', 11000.0000, 8.00),
('ING-23', 'Fudgy Brownies (Slice)', 'pcs', 9500.0000, 8.00),
('ING-24', 'Kentang Goreng (Shoestring)', 'gram', 45.0000, 1000.00),
('ING-25', 'Saus Sambal / Tomat Sachet', 'pcs', 400.0000, 30.00);

-- 2. INISIALISASI STOK AWAL DI OUTLET_STOCKS (SELURUH OUTLET) - Idempotent
INSERT IGNORE INTO `outlet_stocks` (`outlet_id`, `ingredient_id`, `current_stock`)
SELECT o.`id`, i.`id`, GREATEST(1000.00, i.`min_stock_alert` * 2)
FROM `outlets` o
CROSS JOIN `ingredients` i
WHERE i.`sku` IN (
    'ING-09', 'ING-10', 'ING-11', 'ING-12', 'ING-13',
    'ING-14', 'ING-15', 'ING-16', 'ING-17', 'ING-18',
    'ING-19', 'ING-20', 'ING-21', 'ING-22', 'ING-23',
    'ING-24', 'ING-25'
);

-- 3. INSERT 13 MENU BARU (PRD-07 s.d. PRD-19)
INSERT INTO `menus` (
    `category_id`,
    `code`,
    `name`,
    `description`,
    `price`,
    `image_url`,
    `image_fit`,
    `image_scale`,
    `image_pos_y`,
    `is_active`
) VALUES
-- A. Kategori: Non-Coffee & Mocktails
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Non-Coffee & Mocktails' LIMIT 1),
    'PRD-07',
    'Matcha Latte (Es)',
    'Pure Japanese matcha beraroma earthy dipadu susu segar creamy.',
    25000.00,
    NULL,
    'cover',
    100,
    50,
    1
),
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Non-Coffee & Mocktails' LIMIT 1),
    'PRD-08',
    'Signature Chocolate (Es)',
    'Dark cocoa pekat dengan tekstur lembut dan rasa cokelat seimbang.',
    24000.00,
    NULL,
    'cover',
    100,
    50,
    1
),
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Non-Coffee & Mocktails' LIMIT 1),
    'PRD-09',
    'Red Velvet Latte (Es)',
    'Minuman red velvet manis lembut dengan sentuhan cokelat dan susu segar.',
    24000.00,
    NULL,
    'cover',
    100,
    50,
    1
),
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Non-Coffee & Mocktails' LIMIT 1),
    'PRD-10',
    'Lychee Yuzu Sparkle (Mocktail)',
    'Mocktail soda segar dengan perpaduan manis leci, asam yuzu, dan buah leci utuh.',
    22000.00,
    NULL,
    'cover',
    100,
    50,
    1
),
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Non-Coffee & Mocktails' LIMIT 1),
    'PRD-11',
    'Iced Lychee Tea',
    'Seduhan teh hitam aromatik dengan sirup dan potongan buah leci segar.',
    20000.00,
    NULL,
    'cover',
    100,
    50,
    1
),

-- B. Kategori: Coffee Espresso Based
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Coffee Espresso Based' LIMIT 1),
    'PRD-12',
    'Kopi Susu Pandan Aren (Es)',
    'Signature espresso dengan ekstrak pandan wangi, gula aren murni, dan susu segar.',
    23000.00,
    NULL,
    'cover',
    100,
    50,
    1
),
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Coffee Espresso Based' LIMIT 1),
    'PRD-13',
    'Hazelnut Latte (Es)',
    'Espresso lembut dipadu susu segar dan aroma kacang hazelnut panggang.',
    26000.00,
    NULL,
    'cover',
    100,
    50,
    1
),
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Coffee Espresso Based' LIMIT 1),
    'PRD-14',
    'Oat Milk Latte (Es)',
    'Alternatif ramah laktosa dengan double shot espresso dan susu oat gurih.',
    29000.00,
    NULL,
    'cover',
    100,
    50,
    1
),

-- C. Kategori: Manual Brew
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Manual Brew' LIMIT 1),
    'PRD-15',
    'Japanese Iced Coffee (V60)',
    'Kopi seduh manual langsung di atas es batu untuk mempertahankan aroma floral dan rasa bersih.',
    27000.00,
    NULL,
    'cover',
    100,
    50,
    1
),
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Manual Brew' LIMIT 1),
    'PRD-16',
    'Cold Brew Yuzu (Es)',
    'Ekstraksi cold brew rendah asam dipadukan kesegaran citrus yuzu.',
    26000.00,
    NULL,
    'cover',
    100,
    50,
    1
),

-- D. Kategori: Pastry & Snacks
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Pastry & Snacks' LIMIT 1),
    'PRD-17',
    'Pain au Chocolat',
    'Pastry berlapis renyah dengan isian batang cokelat hitam lumer.',
    22000.00,
    NULL,
    'cover',
    100,
    50,
    1
),
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Pastry & Snacks' LIMIT 1),
    'PRD-18',
    'Fudgy Brownies Slice',
    'Potongan brownies cokelat padat dengan permukaan shiny crust.',
    20000.00,
    NULL,
    'cover',
    100,
    50,
    1
),
(
    (SELECT `id` FROM `categories` WHERE `name` = 'Pastry & Snacks' LIMIT 1),
    'PRD-19',
    'French Fries Original',
    'Kentang goreng shoestring renyah disajikan hangat dengan saus sambal dan tomat.',
    18000.00,
    NULL,
    'cover',
    100,
    50,
    1
)
ON DUPLICATE KEY UPDATE
    `category_id` = VALUES(`category_id`),
    `name`        = VALUES(`name`),
    `description` = VALUES(`description`),
    `price`       = VALUES(`price`),
    `is_active`   = VALUES(`is_active`);

-- 4. INSERT 46 BARIS RESEP BOM (Idempotent dengan WHERE NOT EXISTS)
INSERT INTO `recipes_bom` (`menu_id`, `ingredient_id`, `dosage`)
SELECT m.`id`, i.`id`, b.`dosage`
FROM (
    -- PRD-07: Matcha Latte (Es)
    SELECT 'PRD-07' AS `menu_code`, 'Bubuk Matcha Jepang%' AS `ing_pattern`, 8.0000 AS `dosage`
    UNION ALL SELECT 'PRD-07', 'Susu Segar UHT Fresh Milk%', 160.0000
    UNION ALL SELECT 'PRD-07', 'Simple Syrup%', 20.0000
    UNION ALL SELECT 'PRD-07', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-08: Signature Chocolate (Es)
    UNION ALL SELECT 'PRD-08', 'Bubuk Cokelat Premium%', 25.0000
    UNION ALL SELECT 'PRD-08', 'Susu Segar UHT Fresh Milk%', 160.0000
    UNION ALL SELECT 'PRD-08', 'Simple Syrup%', 15.0000
    UNION ALL SELECT 'PRD-08', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-09: Red Velvet Latte (Es)
    UNION ALL SELECT 'PRD-09', 'Bubuk Red Velvet%', 25.0000
    UNION ALL SELECT 'PRD-09', 'Susu Segar UHT Fresh Milk%', 160.0000
    UNION ALL SELECT 'PRD-09', 'Simple Syrup%', 15.0000
    UNION ALL SELECT 'PRD-09', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-10: Lychee Yuzu Sparkle (Mocktail)
    UNION ALL SELECT 'PRD-10', 'Air Soda%', 180.0000
    UNION ALL SELECT 'PRD-10', 'Sirup Leci%', 20.0000
    UNION ALL SELECT 'PRD-10', 'Sirup Yuzu%', 15.0000
    UNION ALL SELECT 'PRD-10', 'Buah Leci Kaleng%', 2.0000
    UNION ALL SELECT 'PRD-10', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-11: Iced Lychee Tea
    UNION ALL SELECT 'PRD-11', 'Daun Teh Hitam%', 5.0000
    UNION ALL SELECT 'PRD-11', 'Sirup Leci%', 25.0000
    UNION ALL SELECT 'PRD-11', 'Simple Syrup%', 10.0000
    UNION ALL SELECT 'PRD-11', 'Buah Leci Kaleng%', 2.0000
    UNION ALL SELECT 'PRD-11', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-12: Kopi Susu Pandan Aren (Es)
    UNION ALL SELECT 'PRD-12', 'Biji Kopi House Blend%', 18.0000
    UNION ALL SELECT 'PRD-12', 'Susu Segar UHT Fresh Milk%', 140.0000
    UNION ALL SELECT 'PRD-12', 'Sirup Gula Aren Asli%', 15.0000
    UNION ALL SELECT 'PRD-12', 'Sirup Pandan%', 15.0000
    UNION ALL SELECT 'PRD-12', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-13: Hazelnut Latte (Es)
    UNION ALL SELECT 'PRD-13', 'Biji Kopi House Blend%', 18.0000
    UNION ALL SELECT 'PRD-13', 'Susu Segar UHT Fresh Milk%', 150.0000
    UNION ALL SELECT 'PRD-13', 'Sirup Hazelnut%', 20.0000
    UNION ALL SELECT 'PRD-13', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-14: Oat Milk Latte (Es)
    UNION ALL SELECT 'PRD-14', 'Biji Kopi House Blend%', 18.0000
    UNION ALL SELECT 'PRD-14', 'Susu Oat%', 160.0000
    UNION ALL SELECT 'PRD-14', 'Simple Syrup%', 10.0000
    UNION ALL SELECT 'PRD-14', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-15: Japanese Iced Coffee (V60)
    UNION ALL SELECT 'PRD-15', 'Biji Kopi Single Origin Gayo%', 16.0000
    UNION ALL SELECT 'PRD-15', 'Kertas Filter V60%', 1.0000
    UNION ALL SELECT 'PRD-15', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-16: Cold Brew Yuzu (Es)
    UNION ALL SELECT 'PRD-16', 'Biji Kopi Single Origin Gayo%', 20.0000
    UNION ALL SELECT 'PRD-16', 'Sirup Yuzu%', 20.0000
    UNION ALL SELECT 'PRD-16', 'Simple Syrup%', 10.0000
    UNION ALL SELECT 'PRD-16', 'Cup Plastic Cold 16oz%', 1.0000

    -- PRD-17: Pain au Chocolat
    UNION ALL SELECT 'PRD-17', 'Pain au Chocolat%', 1.0000

    -- PRD-18: Fudgy Brownies Slice
    UNION ALL SELECT 'PRD-18', 'Fudgy Brownies%', 1.0000

    -- PRD-19: French Fries Original
    UNION ALL SELECT 'PRD-19', 'Kentang Goreng%', 150.0000
    UNION ALL SELECT 'PRD-19', 'Saus Sambal / Tomat Sachet%', 2.0000
) AS b
INNER JOIN `menus` m ON m.`code` = b.`menu_code`
INNER JOIN `ingredients` i ON i.`id` = (
    SELECT ing.`id`
    FROM `ingredients` ing
    WHERE ing.`name` LIKE b.`ing_pattern`
    ORDER BY ing.`id`
    LIMIT 1
)
WHERE NOT EXISTS (
    SELECT 1
    FROM `recipes_bom` rb
    WHERE rb.`menu_id` = m.`id`
      AND rb.`ingredient_id` = i.`id`
);

COMMIT;
