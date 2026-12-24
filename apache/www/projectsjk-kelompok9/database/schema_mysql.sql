-- =====================================================================
-- SKEMA BASIS DATA KOPIKITA (MySQL 8.x / MariaDB Murni - XAMPP)
-- Berdasarkan Dokumen PRD KopiKita (Kelompok 9 - Three Musketeers)
-- Bagian 7.1: PHP Native 8.x & MySQL via PDO
-- Mencakup F01 - F06 Multi-Outlet, BOM, Resep, Stok Mutasi, Transaksi POS
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `kopikita` 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

USE `kopikita`;

-- Pembersihan view dan tabel lama agar idempotent saat dijalankan ulang

DROP VIEW IF EXISTS `order_items`;
DROP VIEW IF EXISTS `orders`;
DROP VIEW IF EXISTS `product_recipes`;
DROP VIEW IF EXISTS `products`;

DROP TABLE IF EXISTS `member_vouchers`;
DROP TABLE IF EXISTS `member_point_ledger`;
DROP TABLE IF EXISTS `voucher_catalog`;
DROP TABLE IF EXISTS `transaction_items`;
DROP TABLE IF EXISTS `transactions`;
DROP TABLE IF EXISTS `members`;
DROP TABLE IF EXISTS `inventory_mutations`;
DROP TABLE IF EXISTS `outlet_stocks`;
DROP TABLE IF EXISTS `recipes_bom`;
DROP TABLE IF EXISTS `menus`;
DROP TABLE IF EXISTS `ingredients`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `outlets`;

-- 1. TABEL OUTLETS (Multi-Cabang)
CREATE TABLE `outlets` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(20) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `address` TEXT,
    `phone` VARCHAR(20),
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. TABEL USERS (6 Peran Pengguna Sesuai RBAC F01)
-- Peran: 'owner', 'manager', 'cashier', 'barista', 'warehouse', 'accountant'
CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `outlet_id` INT NULL,
    `username` VARCHAR(50) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `role` ENUM('owner', 'manager', 'cashier', 'barista', 'warehouse', 'accountant') NOT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_users_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. TABEL CATEGORIES (Kategori Menu)
CREATE TABLE `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE,
    `description` TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. TABEL MENUS (Katalog Produk/Menu Jual)
CREATE TABLE `menus` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT NULL,
    `code` VARCHAR(30) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `price` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    `image_url` VARCHAR(255) DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_menus_category` FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. TABEL INGREDIENTS (Bahan Baku Inventori)
CREATE TABLE `ingredients` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `sku` VARCHAR(30) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `unit` VARCHAR(20) NOT NULL COMMENT 'gram, ml, pcs, dll.',
    `cost_per_unit` DECIMAL(12, 4) NOT NULL DEFAULT 0.0000 COMMENT 'Harga beli per unit untuk kalkulasi HPP dinamis',
    `min_stock_alert` DECIMAL(12, 2) NOT NULL DEFAULT 100.00 COMMENT 'Ambang batas stok kritis (F05)',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. TABEL RECIPES_BOM (Bill of Materials Resep Menu - F03)
CREATE TABLE `recipes_bom` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `menu_id` INT NOT NULL,
    `ingredient_id` INT NOT NULL,
    `dosage` DECIMAL(12, 4) NOT NULL COMMENT 'Takaran bahan per porsi',
    CONSTRAINT `fk_bom_menu` FOREIGN KEY (`menu_id`) REFERENCES `menus`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_bom_ingredient` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients`(`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. TABEL OUTLET_STOCKS (Stok Bahan Baku Riil Tiap Cabang - F04)
CREATE TABLE `outlet_stocks` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `outlet_id` INT NOT NULL,
    `ingredient_id` INT NOT NULL,
    `current_stock` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `unique_outlet_ingredient` (`outlet_id`, `ingredient_id`),
    CONSTRAINT `fk_stocks_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_stocks_ingredient` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients`(`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. TABEL INVENTORY_MUTATIONS (Riwayat Mutasi Stok Masuk/Keluar)
CREATE TABLE `inventory_mutations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `outlet_id` INT NOT NULL,
    `ingredient_id` INT NOT NULL,
    `mutation_type` ENUM('IN', 'OUT_SALE', 'ADJUSTMENT', 'WASTE') NOT NULL,
    `quantity` DECIMAL(12, 2) NOT NULL,
    `reference_id` VARCHAR(50) DEFAULT NULL COMMENT 'No. Invoice atau No. PO Restok',
    `notes` TEXT,
    `created_by` INT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_mutations_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets`(`id`) ON UPDATE CASCADE,
    CONSTRAINT `fk_mutations_ingredient` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients`(`id`) ON UPDATE CASCADE,
    CONSTRAINT `fk_mutations_user` FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. TABEL MEMBERS (Program Loyalitas Pelanggan)
CREATE TABLE `members` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `member_code` VARCHAR(30) NOT NULL UNIQUE,
    `name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL UNIQUE,
    `pin_hash` VARCHAR(255) NOT NULL,
    `tier` ENUM('Bronze', 'Silver', 'Gold') NOT NULL DEFAULT 'Bronze',
    `points_active` INT NOT NULL DEFAULT 0,
    `points_cumulative` INT NOT NULL DEFAULT 0,
    `failed_attempts` INT NOT NULL DEFAULT 0,
    `locked_until` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. TABEL TRANSACTIONS (Pencatatan Transaksi Penjualan POS - F02, F06)
CREATE TABLE `transactions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `outlet_id` INT NOT NULL,
    `cashier_id` INT NOT NULL,
    `member_id` INT NULL DEFAULT NULL,
    `invoice_no` VARCHAR(50) NOT NULL UNIQUE,
    `customer_name` VARCHAR(100) DEFAULT 'Pelanggan Walk-in',
    `payment_method` VARCHAR(30) NOT NULL COMMENT 'cash, qris_sandbox',
    `voucher_code` VARCHAR(50) NULL DEFAULT NULL,
    `discount_amount` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    `points_earned` INT NOT NULL DEFAULT 0,
    `total_amount` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    `total_hpp` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    `cash_given` DECIMAL(12, 2) DEFAULT 0.00,
    `change_due` DECIMAL(12, 2) DEFAULT 0.00,
    `transaction_status` VARCHAR(20) NOT NULL DEFAULT 'completed' COMMENT 'completed, cancelled',
    `payment_status` ENUM('paid','pending','expired','cancelled') NOT NULL DEFAULT 'paid',
    `qris_reference` VARCHAR(100) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_trans_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets`(`id`) ON UPDATE CASCADE,
    CONSTRAINT `fk_trans_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `users`(`id`) ON UPDATE CASCADE,
    CONSTRAINT `fk_trans_member` FOREIGN KEY (`member_id`) REFERENCES `members`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. TABEL TRANSACTION_ITEMS (Rincian Item Belanja per Transaksi)
CREATE TABLE `transaction_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `transaction_id` INT NOT NULL,
    `menu_id` INT NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `unit_price` DECIMAL(12, 2) NOT NULL,
    `unit_hpp` DECIMAL(12, 4) NOT NULL,
    `subtotal` DECIMAL(12, 2) NOT NULL,
    `subtotal_hpp` DECIMAL(12, 2) NOT NULL,
    CONSTRAINT `fk_items_trans` FOREIGN KEY (`transaction_id`) REFERENCES `transactions`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_items_menu` FOREIGN KEY (`menu_id`) REFERENCES `menus`(`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. TABEL MEMBER_POINT_LEDGER (Buku Besar Mutasi Poin Member)
CREATE TABLE `member_point_ledger` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `member_id` INT NOT NULL,
    `outlet_id` INT NULL DEFAULT NULL,
    `transaction_id` INT NULL DEFAULT NULL,
    `type` ENUM('earn', 'redeem', 'adjust') NOT NULL,
    `points` INT NOT NULL,
    `amount` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    `description` VARCHAR(255) NOT NULL DEFAULT '',
    `expires_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ledger_member` FOREIGN KEY (`member_id`) REFERENCES `members`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ledger_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets`(`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_ledger_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `transactions`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. TABEL VOUCHER_CATALOG (Katalog Voucher Penukaran Poin)
CREATE TABLE `voucher_catalog` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(30) NOT NULL UNIQUE,
    `category` VARCHAR(50) NOT NULL,
    `title` VARCHAR(100) NOT NULL,
    `description` TEXT,
    `discount_type` ENUM('fixed', 'percent') NOT NULL DEFAULT 'fixed',
    `discount_value` DECIMAL(12, 2) NOT NULL,
    `min_purchase` DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    `cost_points` INT NOT NULL,
    `min_tier` ENUM('Bronze', 'Silver', 'Gold') NOT NULL DEFAULT 'Bronze',
    `valid_days` INT NOT NULL DEFAULT 30,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. TABEL MEMBER_VOUCHERS (Voucher yang Dimiliki Member)
CREATE TABLE `member_vouchers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `member_id` INT NOT NULL,
    `catalog_id` INT NOT NULL,
    `voucher_code` VARCHAR(30) NOT NULL UNIQUE,
    `status` ENUM('active', 'used', 'expired') NOT NULL DEFAULT 'active',
    `issued_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME NOT NULL,
    `redeemed_at` DATETIME NULL DEFAULT NULL,
    `transaction_id` INT NULL DEFAULT NULL,
    CONSTRAINT `fk_mv_member` FOREIGN KEY (`member_id`) REFERENCES `members`(`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_mv_catalog` FOREIGN KEY (`catalog_id`) REFERENCES `voucher_catalog`(`id`) ON UPDATE CASCADE,
    CONSTRAINT `fk_mv_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `transactions`(`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- VIEW UNTUK KOMPATIBILITAS QUERY (ALIASED ACCESS)
-- =====================================================================
CREATE OR REPLACE VIEW `products` AS 
    SELECT `id`, `category_id`, `code`, `name`, `description`, `price`, `image_url`, `is_active`, `created_at` 
    FROM `menus`;

CREATE OR REPLACE VIEW `product_recipes` AS 
    SELECT `id`, `menu_id` AS `product_id`, `ingredient_id`, `dosage` 
    FROM `recipes_bom`;

CREATE OR REPLACE VIEW `orders` AS 
    SELECT `id`, `outlet_id`, `cashier_id`, `invoice_no`, `customer_name`, `payment_method`, `total_amount`, `total_hpp`, `cash_given`, `change_due`, `transaction_status` AS `order_status`, `created_at` 
    FROM `transactions`;

CREATE OR REPLACE VIEW `order_items` AS 
    SELECT `id`, `transaction_id` AS `order_id`, `menu_id` AS `product_id`, `quantity`, `unit_price`, `unit_hpp`, `subtotal`, `subtotal_hpp` 
    FROM `transaction_items`;

-- =====================================================================
-- DATA DUMMY / INITIAL SEED DATA
-- =====================================================================

-- 1. Outlets
INSERT INTO `outlets` (`id`, `code`, `name`, `address`, `phone`, `is_active`) VALUES
(1, 'OUT-01', 'KopiKita Kaliurang (Pusat)', 'Jl. Kaliurang KM 14.5, Sleman, Yogyakarta', '081234567890', 1),
(2, 'OUT-02', 'KopiKita Gejayan', 'Jl. Gejayan No. 45, Sleman, Yogyakarta', '081298765432', 1),
(3, 'OUT-03', 'KopiKita Malioboro', 'Jl. Malioboro No. 12, Kota Yogyakarta', '081311223344', 1);

-- 2. Users (Multi-Outlet 6 Peran Pengguna, semua password: password123)
-- Password plain: password123 (bcrypt cost 10, valid untuk PHP password_verify)
INSERT INTO `users` (`id`, `outlet_id`, `username`, `password_hash`, `full_name`, `role`, `is_active`) VALUES
-- Pusat (Lintas Cabang, outlet_id = NULL)
(1, NULL, 'owner', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Hafidz Taufiqurrahman (Owner)', 'owner', 1),
(2, NULL, 'akuntan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Siti Akuntan & Auditor (Pusat)', 'accountant', 1),
-- Cabang 1: KopiKita Kaliurang (Pusat) (outlet_id = 1)
(3, 1, 'manajer_kaliurang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Hanif Hanan (Manajer Kaliurang)', 'manager', 1),
(4, 1, 'kasir_kaliurang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Dzaky Kasir (Kaliurang)', 'cashier', 1),
(5, 1, 'barista_kaliurang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Rafie Barista (Kaliurang)', 'barista', 1),
(6, 1, 'gudang_kaliurang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Imad Gudang (Kaliurang)', 'warehouse', 1),
-- Cabang 2: KopiKita Gejayan (outlet_id = 2)
(7, 2, 'manajer_gejayan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Rizky Manajer (Gejayan)', 'manager', 1),
(8, 2, 'kasir_gejayan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Nadia Kasir (Gejayan)', 'cashier', 1),
(9, 2, 'barista_gejayan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Bagas Barista (Gejayan)', 'barista', 1),
(10, 2, 'gudang_gejayan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Fajar Gudang (Gejayan)', 'warehouse', 1),
-- Cabang 3: KopiKita Malioboro (outlet_id = 3)
(11, 3, 'manajer_malioboro', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Dewi Manajer (Malioboro)', 'manager', 1),
(12, 3, 'kasir_malioboro', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Taufik Kasir (Malioboro)', 'cashier', 1),
(13, 3, 'barista_malioboro', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Alya Barista (Malioboro)', 'barista', 1),
(14, 3, 'gudang_malioboro', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Ilham Gudang (Malioboro)', 'warehouse', 1),
-- Alias Username Lama (Kompatibilitas Cabang 1 Kaliurang)
(15, 1, 'manajer', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Hanif Hanan (Manajer Kaliurang)', 'manager', 1),
(16, 1, 'kasir', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Dzaky Kasir (Kaliurang)', 'cashier', 1),
(17, 1, 'barista', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Rafie Barista (Kaliurang)', 'barista', 1),
(18, 1, 'staff_gudang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Imad Gudang (Kaliurang)', 'warehouse', 1);

-- 3. Categories
INSERT INTO `categories` (`id`, `name`, `description`) VALUES
(1, 'Coffee Espresso Based', 'Olahan kopi mesin espresso'),
(2, 'Manual Brew', 'Kopi seduh manual V60, Aeropress, Japanese'),
(3, 'Non-Coffee & Mocktails', 'Minuman segar teh, susu, dan buah'),
(4, 'Pastry & Snacks', 'Camilan pendamping kopi');

-- 4. Ingredients (Bahan Baku)
INSERT INTO `ingredients` (`id`, `sku`, `name`, `unit`, `cost_per_unit`, `min_stock_alert`) VALUES
(1, 'ING-01', 'Biji Kopi House Blend (Arabica-Robusta)', 'gram', 220.0000, 500.00),
(2, 'ING-02', 'Biji Kopi Single Origin Gayo', 'gram', 350.0000, 300.00),
(3, 'ING-03', 'Susu Segar UHT Fresh Milk', 'ml', 20.0000, 2000.00),
(4, 'ING-04', 'Sirup Gula Aren Asli', 'ml', 40.0000, 500.00),
(5, 'ING-05', 'Sirup Karamel Monin', 'ml', 90.0000, 250.00),
(6, 'ING-06', 'Cup Paper 12oz & Lid', 'pcs', 750.0000, 50.00),
(7, 'ING-07', 'Cup Plastic Cold 16oz + Straw', 'pcs', 850.0000, 50.00),
(8, 'ING-08', 'Croissant Butter Mentega', 'pcs', 9000.0000, 10.00);

-- 5. Outlet Stocks (Stok Awal Cabang 1, 2, 3)
-- Catatan Demo F05: outlet_id 1 untuk ingredient_id 3 (1200 < 2000) & 5 (150 < 250) diset di bawah min_stock_alert
INSERT INTO `outlet_stocks` (`outlet_id`, `ingredient_id`, `current_stock`) VALUES
(1, 1, 3000.00),
(1, 2, 1500.00),
(1, 3, 1200.00),
(1, 4, 3000.00),
(1, 5, 150.00),
(1, 6, 200.00),
(1, 7, 250.00),
(1, 8, 25.00),
(2, 1, 3000.00),
(2, 2, 1500.00),
(2, 3, 10000.00),
(2, 4, 3000.00),
(2, 5, 1000.00),
(2, 6, 200.00),
(2, 7, 250.00),
(2, 8, 25.00),
(3, 1, 3000.00),
(3, 2, 1500.00),
(3, 3, 10000.00),
(3, 4, 3000.00),
(3, 5, 1000.00),
(3, 6, 200.00),
(3, 7, 250.00),
(3, 8, 25.00);

-- 6. Menus
INSERT INTO `menus` (`id`, `category_id`, `code`, `name`, `description`, `price`, `image_url`, `is_active`) VALUES
(1, 1, 'PRD-01', 'Kopi Susu Gula Aren (Es)', 'Signature espresso dengan susu segar dan aren murni khas KopiKita', 20000.00, 'kopsus-aren.jpg', 1),
(2, 1, 'PRD-02', 'Caffe Latte (Hot)', 'Double shot espresso dipadu silky steamed milk', 24000.00, 'latte.jpg', 1),
(3, 1, 'PRD-03', 'Caramel Macchiato (Es)', 'Espresso creamy dengan saus vanilla dan drizzle karamel', 28000.00, 'caramel-macchiato.jpg', 1),
(4, 1, 'PRD-04', 'Americano / Long Black', 'Double shot espresso dicairkan air murni panas/dingin', 18000.00, 'americano.jpg', 1),
(5, 2, 'PRD-05', 'Manual Brew V60 Gayo', 'Filter coffee dengan notes fruity dan aroma floral khas Aceh Gayo', 26000.00, 'v60.jpg', 1),
(6, 4, 'PRD-06', 'Butter Croissant Premium', 'Pastry renyah wangi butter Prancis hangat', 18000.00, 'croissant.jpg', 1);

-- 7. Recipes BOM (Bill of Materials)
-- Menu 1: Kopsus Aren (18g kopi house, 120ml susu, 30ml aren, 1 cup cold) -> HPP Rp 8.410
INSERT INTO `recipes_bom` (`menu_id`, `ingredient_id`, `dosage`) VALUES
(1, 1, 18.0000),
(1, 3, 120.0000),
(1, 4, 30.0000),
(1, 7, 1.0000);

-- Menu 2: Caffe Latte Hot (18g kopi house, 180ml susu, 1 cup hot) -> HPP Rp 8.310
INSERT INTO `recipes_bom` (`menu_id`, `ingredient_id`, `dosage`) VALUES
(2, 1, 18.0000),
(2, 3, 180.0000),
(2, 6, 1.0000);

-- Menu 3: Caramel Macchiato (18g kopi house, 130ml susu, 25ml karamel, 1 cup cold) -> HPP Rp 9.660
INSERT INTO `recipes_bom` (`menu_id`, `ingredient_id`, `dosage`) VALUES
(3, 1, 18.0000),
(3, 3, 130.0000),
(3, 5, 25.0000),
(3, 7, 1.0000);

-- Menu 4: Americano (18g kopi house, 1 cup cold) -> HPP Rp 4.810
INSERT INTO `recipes_bom` (`menu_id`, `ingredient_id`, `dosage`) VALUES
(4, 1, 18.0000),
(4, 7, 1.0000);

-- Menu 5: V60 Gayo (15g single origin Gayo, 1 cup paper) -> HPP Rp 6.000
INSERT INTO `recipes_bom` (`menu_id`, `ingredient_id`, `dosage`) VALUES
(5, 2, 15.0000),
(5, 6, 1.0000);

-- Menu 6: Croissant (1 pcs croissant mentega) -> HPP Rp 9.000
INSERT INTO `recipes_bom` (`menu_id`, `ingredient_id`, `dosage`) VALUES
(6, 8, 1.0000);

-- 8. Sample Transactions (Data Penjualan Riil Multi-Outlet untuk Dashboard F06)
INSERT INTO `transactions` (`id`, `outlet_id`, `cashier_id`, `invoice_no`, `customer_name`, `payment_method`, `total_amount`, `total_hpp`, `cash_given`, `change_due`, `transaction_status`, `payment_status`, `qris_reference`, `created_at`) VALUES
-- Cabang 1: KopiKita Kaliurang (Pusat)
(1, 1, 4, 'KPK-01-20261220-001', 'Budi Santoso', 'cash', 44000.00, 16720.00, 50000.00, 6000.00, 'completed', 'paid', NULL, '2026-12-20 10:15:00'),
(2, 1, 4, 'KPK-01-20261221-002', 'Siti Rahma', 'qris_sandbox', 28000.00, 9660.00, 28000.00, 0.00, 'completed', 'paid', 'QRIS-01-20261221-002', '2026-12-21 11:30:00'),
(3, 1, 4, 'KPK-01-20261222-003', 'Raka Pratama', 'qris_sandbox', 58000.00, 25820.00, 58000.00, 0.00, 'completed', 'paid', 'QRIS-01-20261222-003', '2026-12-22 14:20:00'),
(4, 1, 4, 'KPK-01-20261223-004', 'Daffa Putra', 'cash', 44000.00, 10810.00, 50000.00, 6000.00, 'completed', 'paid', NULL, '2026-12-23 16:05:00'),
-- Cabang 2: KopiKita Gejayan
(5, 2, 8, 'KPK-02-20261220-001', 'Ahmad Fadil', 'cash', 38000.00, 17410.00, 50000.00, 12000.00, 'completed', 'paid', NULL, '2026-12-20 12:45:00'),
(6, 2, 8, 'KPK-02-20261221-002', 'Nadia Kusuma', 'qris_sandbox', 76000.00, 26280.00, 76000.00, 0.00, 'completed', 'paid', 'QRIS-02-20261221-002', '2026-12-21 15:10:00'),
(7, 2, 8, 'KPK-02-20261222-003', 'Dimas Wijaya', 'cash', 54000.00, 18620.00, 60000.00, 6000.00, 'completed', 'paid', NULL, '2026-12-22 18:30:00'),
(8, 2, 8, 'KPK-02-20261223-004', 'Clara Putri', 'qris_sandbox', 52000.00, 12000.00, 52000.00, 0.00, 'completed', 'paid', 'QRIS-02-20261223-004', '2026-12-23 19:15:00'),
-- Cabang 3: KopiKita Malioboro
(9, 3, 12, 'KPK-03-20261220-001', 'Siti Aisyah', 'qris_sandbox', 68000.00, 26480.00, 68000.00, 0.00, 'completed', 'paid', 'QRIS-03-20261220-001', '2026-12-20 13:20:00'),
(10, 3, 12, 'KPK-03-20261221-002', 'Hendra Gunawan', 'cash', 60000.00, 26310.00, 100000.00, 40000.00, 'completed', 'paid', NULL, '2026-12-21 17:40:00'),
(11, 3, 12, 'KPK-03-20261222-003', 'Maya Lestari', 'qris_sandbox', 44000.00, 10810.00, 44000.00, 0.00, 'completed', 'paid', 'QRIS-03-20261222-003', '2026-12-22 20:05:00');

-- 9. Sample Transaction Items
INSERT INTO `transaction_items` (`transaction_id`, `menu_id`, `quantity`, `unit_price`, `unit_hpp`, `subtotal`, `subtotal_hpp`) VALUES
(1, 1, 1, 20000.00, 8410.0000, 20000.00, 8410.00),
(1, 2, 1, 24000.00, 8310.0000, 24000.00, 8310.00),
(2, 3, 1, 28000.00, 9660.0000, 28000.00, 9660.00),
(3, 1, 2, 20000.00, 8410.0000, 40000.00, 16820.00),
(3, 6, 1, 18000.00, 9000.0000, 18000.00, 9000.00),
(4, 5, 1, 26000.00, 6000.0000, 26000.00, 6000.00),
(4, 4, 1, 18000.00, 4810.0000, 18000.00, 4810.00),
(5, 1, 1, 20000.00, 8410.0000, 20000.00, 8410.00),
(5, 6, 1, 18000.00, 9000.0000, 18000.00, 9000.00),
(6, 2, 2, 24000.00, 8310.0000, 48000.00, 16620.00),
(6, 3, 1, 28000.00, 9660.0000, 28000.00, 9660.00),
(7, 4, 2, 18000.00, 4810.0000, 36000.00, 9620.00),
(7, 6, 1, 18000.00, 9000.0000, 18000.00, 9000.00),
(8, 5, 2, 26000.00, 6000.0000, 52000.00, 12000.00),
(9, 1, 2, 20000.00, 8410.0000, 40000.00, 16820.00),
(9, 3, 1, 28000.00, 9660.0000, 28000.00, 9660.00),
(10, 2, 1, 24000.00, 8310.0000, 24000.00, 8310.00),
(10, 6, 2, 18000.00, 9000.0000, 36000.00, 18000.00),
(11, 4, 1, 18000.00, 4810.0000, 18000.00, 4810.00),
(11, 5, 1, 26000.00, 6000.0000, 26000.00, 6000.00);

-- 10. Seed Data Members (PIN demo: 123456)
-- Catatan: Verifikasi / regenerasi hash PIN di Docker bila diperlukan via php -r "echo password_hash('123456', PASSWORD_BCRYPT);"
INSERT INTO `members` (`id`, `member_code`, `name`, `phone`, `pin_hash`, `tier`, `points_active`, `points_cumulative`) VALUES
(1, 'KK-MBR-0001', 'Raka Pratama', '081234567890', '$2y$12$N5hGVHjsOJlW.EGcPJ4iFOWtj/Y7kWaUZCn1lMFt/zM1PzkWBo0xe', 'Gold', 250, 250),
(2, 'KK-MBR-0002', 'Siti Aisyah', '081298765432', '$2y$12$N5hGVHjsOJlW.EGcPJ4iFOWtj/Y7kWaUZCn1lMFt/zM1PzkWBo0xe', 'Bronze', 60, 60);

-- 11. Seed Data Katalog Voucher
INSERT INTO `voucher_catalog` (`id`, `code`, `category`, `title`, `description`, `discount_type`, `discount_value`, `min_purchase`, `cost_points`, `min_tier`, `valid_days`, `is_active`) VALUES
(1, 'CAT-01', 'Minuman', 'Potongan Rp5.000', 'Potongan langsung Rp5.000 untuk pembelian menu minuman apa saja di semua gerai KopiKita.', 'fixed', 5000.00, 15000.00, 50, 'Bronze', 30, 1),
(2, 'CAT-02', 'Minuman', 'Potongan Rp10.000', 'Potongan langsung Rp10.000 dengan minimum belanja Rp25.000 di seluruh gerai KopiKita.', 'fixed', 10000.00, 25000.00, 100, 'Bronze', 30, 1),
(3, 'CAT-03', 'Minuman', 'Gratis 1 Americano', 'Nikmati 1 cup Americano / Long Black gratis tanpa minimum pembelian.', 'fixed', 18000.00, 0.00, 150, 'Silver', 14, 1),
(4, 'CAT-04', 'Biji Kopi', 'Diskon 20% Menu & Biji Kopi', 'Diskon 20% untuk pembelian biji kopi atau menu pilihan. Khusus member Gold.', 'percent', 20.00, 30000.00, 200, 'Gold', 30, 1);

-- 12. Seed Data Riwayat Poin Member
INSERT INTO `member_point_ledger` (`member_id`, `outlet_id`, `transaction_id`, `type`, `points`, `amount`, `description`, `expires_at`, `created_at`) VALUES
(1, 1, 1, 'earn', 120, 120000.00, 'Pembelian di gerai Kaliurang', DATE_ADD(NOW(), INTERVAL 180 DAY), DATE_SUB(NOW(), INTERVAL 14 DAY)),
(1, 2, NULL, 'earn', 180, 180000.00, 'Pembelian di gerai Gejayan', DATE_ADD(NOW(), INTERVAL 180 DAY), DATE_SUB(NOW(), INTERVAL 7 DAY)),
(1, NULL, NULL, 'redeem', -50, 0.00, 'Penukaran voucher: Potongan Rp5.000', NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(2, 3, NULL, 'earn', 60, 60000.00, 'Pembelian di gerai Malioboro', DATE_ADD(NOW(), INTERVAL 180 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY));

-- 13. Seed Data Voucher Milik Member
INSERT INTO `member_vouchers` (`member_id`, `catalog_id`, `voucher_code`, `status`, `issued_at`, `expires_at`, `redeemed_at`) VALUES
(1, 1, 'VCR-DEMO01', 'active', DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_ADD(NOW(), INTERVAL 27 DAY), NULL),
(1, 2, 'VCR-DEMO02', 'used', DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_ADD(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 10 DAY));

SET FOREIGN_KEY_CHECKS = 1;

