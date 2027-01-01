-- =====================================================================
-- MIGRASI 04: FOTO MENU & PENGATURAN FRAMING KATALOG POS
-- KopiKita - MariaDB 12.3 / MySQL 8.x (Idempotent: aman dijalankan ulang)
--
-- Catatan:
-- - Tabel target adalah `menus` (`products` adalah VIEW alias ke `menus`).
-- - Menambahkan kolom image_url (bila belum ada), image_fit, image_scale,
--   dan image_pos_y untuk kontrol tampilan foto pada katalog POS.
-- - Membersihkan placeholder dummy seed lama yang tidak memiliki file fisik.
-- =====================================================================

SET NAMES utf8mb4;

-- 1. Pastikan kolom image_url ada pada tabel menus
SET @col_img_url := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'menus'
      AND COLUMN_NAME = 'image_url'
);
SET @sql_img_url := IF(
    @col_img_url = 0,
    'ALTER TABLE `menus` ADD COLUMN `image_url` VARCHAR(255) NULL DEFAULT NULL AFTER `price`',
    'SELECT 1'
);
PREPARE stmt_img_url FROM @sql_img_url;
EXECUTE stmt_img_url;
DEALLOCATE PREPARE stmt_img_url;

-- 2. Kolom image_fit (cover / contain)
SET @col_img_fit := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'menus'
      AND COLUMN_NAME = 'image_fit'
);
SET @sql_img_fit := IF(
    @col_img_fit = 0,
    "ALTER TABLE `menus` ADD COLUMN `image_fit` ENUM('cover','contain') NOT NULL DEFAULT 'cover' AFTER `image_url`",
    'SELECT 1'
);
PREPARE stmt_img_fit FROM @sql_img_fit;
EXECUTE stmt_img_fit;
DEALLOCATE PREPARE stmt_img_fit;

-- 3. Kolom image_scale (60 - 180 persen)
SET @col_img_scale := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'menus'
      AND COLUMN_NAME = 'image_scale'
);
SET @sql_img_scale := IF(
    @col_img_scale = 0,
    'ALTER TABLE `menus` ADD COLUMN `image_scale` INT NOT NULL DEFAULT 100 AFTER `image_fit`',
    'SELECT 1'
);
PREPARE stmt_img_scale FROM @sql_img_scale;
EXECUTE stmt_img_scale;
DEALLOCATE PREPARE stmt_img_scale;

-- 4. Kolom image_pos_y (0 - 100 persen)
SET @col_img_pos_y := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'menus'
      AND COLUMN_NAME = 'image_pos_y'
);
SET @sql_img_pos_y := IF(
    @col_img_pos_y = 0,
    'ALTER TABLE `menus` ADD COLUMN `image_pos_y` INT NOT NULL DEFAULT 50 AFTER `image_scale`',
    'SELECT 1'
);
PREPARE stmt_img_pos_y FROM @sql_img_pos_y;
EXECUTE stmt_img_pos_y;
DEALLOCATE PREPARE stmt_img_pos_y;

-- 5. Bersihkan placeholder dummy seed lama yang tidak ada filenya
UPDATE `menus`
SET `image_url` = NULL
WHERE `image_url` IS NOT NULL
  AND `image_url` <> ''
  AND `image_url` NOT LIKE 'public/uploads/%'
  AND `image_url` NOT LIKE 'http://%'
  AND `image_url` NOT LIKE 'https://%'
  AND `image_url` NOT LIKE '/%';

-- 6. Perbarui VIEW products agar menyertakan kolom foto & framing
CREATE OR REPLACE VIEW `products` AS
    SELECT `id`, `category_id`, `code`, `name`, `description`, `price`,
           `image_url`, `image_fit`, `image_scale`, `image_pos_y`,
           `is_active`, `created_at`
    FROM `menus`;
