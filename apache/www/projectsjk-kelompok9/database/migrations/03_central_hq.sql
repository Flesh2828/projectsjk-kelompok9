-- =====================================================================
-- MIGRASI 03: LAPISAN KANTOR & GUDANG PUSAT (HEAD OFFICE / HQ)
-- KopiKita - MariaDB 12.3 / MySQL 8.x (Idempotent: aman dijalankan ulang)
--
-- Catatan:
-- - ID 1, 2, 3 milik cabang Kaliurang (OUT-01), Gejayan (OUT-02), dan
--   Malioboro (OUT-03) TIDAK diubah agar seluruh relasi transaksi, stok,
--   resep, member, audit, dan shift tetap utuh.
-- - Kolom outlets.code sudah ada pada skema awal (OUT-01, OUT-02, OUT-03).
-- - Tabel users.role awal bertipe ENUM('owner','manager','cashier',
--   'barista','warehouse','accountant').
-- =====================================================================

SET NAMES utf8mb4;

-- =====================================================================
-- 1. MODIFIKASI TABEL OUTLETS (TAMBAH KOLOM code BILA BELUM ADA & type)
-- =====================================================================
SET @col_code_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'outlets'
      AND COLUMN_NAME = 'code'
);
SET @sql_add_code := IF(
    @col_code_exists = 0,
    'ALTER TABLE `outlets` ADD COLUMN `code` VARCHAR(20) NULL AFTER `id`',
    'SELECT 1'
);
PREPARE stmt_add_code FROM @sql_add_code;
EXECUTE stmt_add_code;
DEALLOCATE PREPARE stmt_add_code;

SET @col_type_exists := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'outlets'
      AND COLUMN_NAME = 'type'
);
SET @sql_add_type := IF(
    @col_type_exists = 0,
    "ALTER TABLE `outlets` ADD COLUMN `type` ENUM('pusat', 'cabang') NOT NULL DEFAULT 'cabang' AFTER `code`",
    'SELECT 1'
);
PREPARE stmt_add_type FROM @sql_add_type;
EXECUTE stmt_add_type;
DEALLOCATE PREPARE stmt_add_type;

-- Pastikan seluruh cabang ritel yang ada (ID 1, 2, 3) bertipe 'cabang'
-- dan hilangkan teks '(Pusat)' dari nama KopiKita Kaliurang agar tidak rancu
UPDATE `outlets`
SET `name` = 'KopiKita Kaliurang',
    `type` = 'cabang'
WHERE `id` = 1;

UPDATE `outlets`
SET `type` = 'cabang'
WHERE `id` IN (2, 3);

-- Tambahkan 1 entitas baru KopiKita HQ (Pusat) tanpa menimpa ID 1/2/3
INSERT INTO `outlets` (`code`, `type`, `name`, `address`, `phone`, `is_active`)
SELECT 'HQ', 'pusat', 'KopiKita HQ (Pusat)', 'Kantor & Gudang Pusat KopiKita, Jl. Ring Road Utara No. 88, Sleman, Yogyakarta', '0274-889900', 1
WHERE NOT EXISTS (
    SELECT 1 FROM `outlets` WHERE `type` = 'pusat' OR `code` = 'HQ'
);

-- =====================================================================
-- 2. MODIFIKASI TABEL USERS (PERLUAS ENUM ROLE & SEED AKUN PUSAT)
-- =====================================================================
ALTER TABLE `users`
MODIFY COLUMN `role` ENUM(
    'owner',
    'manager',
    'cashier',
    'barista',
    'warehouse',
    'accountant',
    'manajer_pusat',
    'gudang_pusat'
) NOT NULL;

-- Akun Demo Pusat (password: password123, hash bcrypt sama dengan seed existing)
INSERT INTO `users` (`outlet_id`, `username`, `password_hash`, `full_name`, `role`, `is_active`)
SELECT
    NULL,
    'manajer_pusat',
    '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6',
    'Rendra Manajer Operasional (Pusat)',
    'manajer_pusat',
    1
WHERE NOT EXISTS (
    SELECT 1 FROM `users` WHERE `username` = 'manajer_pusat'
);

INSERT INTO `users` (`outlet_id`, `username`, `password_hash`, `full_name`, `role`, `is_active`)
SELECT
    (SELECT `id` FROM `outlets` WHERE `type` = 'pusat' LIMIT 1),
    'gudang_pusat',
    '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6',
    'Bima Admin Gudang Pusat (HQ)',
    'gudang_pusat',
    1
WHERE NOT EXISTS (
    SELECT 1 FROM `users` WHERE `username` = 'gudang_pusat'
);

-- =====================================================================
-- 3. TABEL DISTRIBUSI & PERMINTAAN RESTOK PUSAT <-> CABANG
-- =====================================================================
CREATE TABLE IF NOT EXISTS `stock_transfers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `transfer_code` VARCHAR(40) NOT NULL UNIQUE,
    `from_outlet_id` INT NOT NULL,
    `to_outlet_id` INT NOT NULL,
    `requested_by` INT NOT NULL,
    `approved_by` INT NULL,
    `received_by` INT NULL,
    `status` ENUM('requested', 'in_transit', 'received', 'rejected', 'cancelled') NOT NULL DEFAULT 'requested',
    `notes` VARCHAR(255) NULL,
    `reject_reason` VARCHAR(255) NULL,
    `requested_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `approved_at` DATETIME NULL,
    `received_at` DATETIME NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_transfers_status` (`status`),
    INDEX `idx_transfers_to_status` (`to_outlet_id`, `status`),
    INDEX `idx_transfers_from` (`from_outlet_id`),
    CONSTRAINT `fk_transfers_from_outlet`
        FOREIGN KEY (`from_outlet_id`) REFERENCES `outlets`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_transfers_to_outlet`
        FOREIGN KEY (`to_outlet_id`) REFERENCES `outlets`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_transfers_requested_by`
        FOREIGN KEY (`requested_by`) REFERENCES `users`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_transfers_approved_by`
        FOREIGN KEY (`approved_by`) REFERENCES `users`(`id`)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT `fk_transfers_received_by`
        FOREIGN KEY (`received_by`) REFERENCES `users`(`id`)
        ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `stock_transfer_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `transfer_id` INT NOT NULL,
    `ingredient_id` INT NOT NULL,
    `qty_requested` DECIMAL(12, 2) NOT NULL,
    `qty_sent` DECIMAL(12, 2) NULL,
    `qty_received` DECIMAL(12, 2) NULL,
    `item_note` VARCHAR(255) NULL,
    INDEX `idx_transfer_items_transfer` (`transfer_id`),
    INDEX `idx_transfer_items_ingredient` (`ingredient_id`),
    CONSTRAINT `fk_transfer_items_transfer`
        FOREIGN KEY (`transfer_id`) REFERENCES `stock_transfers`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT `fk_transfer_items_ingredient`
        FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `central_stock_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `outlet_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `ingredient_id` INT NOT NULL,
    `change_type` ENUM('supplier_in', 'opname_adjust', 'transfer_out', 'transfer_return') NOT NULL,
    `qty_change` DECIMAL(12, 2) NOT NULL,
    `stock_before` DECIMAL(12, 2) NOT NULL,
    `stock_after` DECIMAL(12, 2) NOT NULL,
    `reference_code` VARCHAR(50) NULL,
    `notes` VARCHAR(255) NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_central_logs_outlet_created` (`outlet_id`, `created_at`),
    INDEX `idx_central_logs_ingredient` (`ingredient_id`),
    INDEX `idx_central_logs_type` (`change_type`),
    CONSTRAINT `fk_central_logs_outlet`
        FOREIGN KEY (`outlet_id`) REFERENCES `outlets`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_central_logs_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT `fk_central_logs_ingredient`
        FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients`(`id`)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 4. SEED STOK INDUK GUDANG PUSAT (HQ) UNTUK SELURUH INGREDIENTS
--    Skala besar (sekitar 10x–15x min_stock_alert) siap distribusi
-- =====================================================================
INSERT IGNORE INTO `outlet_stocks` (`outlet_id`, `ingredient_id`, `current_stock`)
SELECT
    hq.`id`,
    i.`id`,
    CASE
        WHEN LOWER(i.`unit`) IN ('gram', 'ml') THEN GREATEST(i.`min_stock_alert` * 15, 5000.00)
        ELSE GREATEST(i.`min_stock_alert` * 10, 100.00)
    END AS `initial_hq_stock`
FROM `ingredients` i
CROSS JOIN (
    SELECT `id` FROM `outlets` WHERE `type` = 'pusat' LIMIT 1
) hq;

-- Log awal stok induk HQ (idempotent)
INSERT INTO `central_stock_logs`
    (`outlet_id`, `user_id`, `ingredient_id`, `change_type`, `qty_change`, `stock_before`, `stock_after`, `reference_code`, `notes`)
SELECT
    hq.`id`,
    COALESCE((SELECT `id` FROM `users` WHERE `username` = 'gudang_pusat' LIMIT 1), 1),
    os.`ingredient_id`,
    'supplier_in',
    os.`current_stock`,
    0.00,
    os.`current_stock`,
    'PO-HQ-INIT-001',
    'Saldo awal gudang pusat dari supplier induk'
FROM `outlet_stocks` os
JOIN (SELECT `id` FROM `outlets` WHERE `type` = 'pusat' LIMIT 1) hq ON os.`outlet_id` = hq.`id`
WHERE NOT EXISTS (
    SELECT 1 FROM `central_stock_logs` WHERE `reference_code` = 'PO-HQ-INIT-001'
);

-- =====================================================================
-- 5. SEED 3 CONTOH STOCK TRANSFERS & ITEMS (IDEMPOTENT)
--    1. TRF-20261228-001 (requested)  : Gejayan (id 2) -> minta restok ke HQ
--    2. TRF-20261229-002 (in_transit) : HQ -> Malioboro (id 3) sedang dikirim
--    3. TRF-20261227-003 (received)   : HQ -> Kaliurang (id 1) sudah diterima
-- =====================================================================

-- Transfer 1: REQUESTED (dari cabang Gejayan)
INSERT INTO `stock_transfers`
    (`transfer_code`, `from_outlet_id`, `to_outlet_id`, `requested_by`, `status`, `notes`, `requested_at`)
SELECT
    'TRF-20261228-001',
    (SELECT `id` FROM `outlets` WHERE `type` = 'pusat' LIMIT 1),
    2,
    COALESCE(
        (SELECT `id` FROM `users` WHERE `username` = 'gudang_gejayan' LIMIT 1),
        (SELECT `id` FROM `users` WHERE `outlet_id` = 2 LIMIT 1),
        1
    ),
    'requested',
    'Permintaan restok rutin akhir pekan untuk cabang Gejayan',
    DATE_SUB(NOW(), INTERVAL 1 DAY)
WHERE EXISTS (SELECT 1 FROM `outlets` WHERE `id` = 2)
  AND EXISTS (SELECT 1 FROM `outlets` WHERE `type` = 'pusat')
  AND NOT EXISTS (SELECT 1 FROM `stock_transfers` WHERE `transfer_code` = 'TRF-20261228-001');

INSERT INTO `stock_transfer_items`
    (`transfer_id`, `ingredient_id`, `qty_requested`, `qty_sent`, `qty_received`, `item_note`)
SELECT
    t.`id`,
    i.`id`,
    4000.00,
    NULL,
    NULL,
    'Susu UHT cadangan weekend'
FROM `stock_transfers` t
JOIN `ingredients` i ON i.`sku` = 'ING-03'
WHERE t.`transfer_code` = 'TRF-20261228-001'
  AND NOT EXISTS (
      SELECT 1 FROM `stock_transfer_items` sti
      WHERE sti.`transfer_id` = t.`id` AND sti.`ingredient_id` = i.`id`
  );

INSERT INTO `stock_transfer_items`
    (`transfer_id`, `ingredient_id`, `qty_requested`, `qty_sent`, `qty_received`, `item_note`)
SELECT
    t.`id`,
    i.`id`,
    500.00,
    NULL,
    NULL,
    'Sirup karamel untuk menu signature'
FROM `stock_transfers` t
JOIN `ingredients` i ON i.`sku` = 'ING-05'
WHERE t.`transfer_code` = 'TRF-20261228-001'
  AND NOT EXISTS (
      SELECT 1 FROM `stock_transfer_items` sti
      WHERE sti.`transfer_id` = t.`id` AND sti.`ingredient_id` = i.`id`
  );

-- Transfer 2: IN_TRANSIT (sedang dikirim dari HQ ke Malioboro)
INSERT INTO `stock_transfers`
    (`transfer_code`, `from_outlet_id`, `to_outlet_id`, `requested_by`, `approved_by`, `status`, `notes`, `requested_at`, `approved_at`)
SELECT
    'TRF-20261229-002',
    (SELECT `id` FROM `outlets` WHERE `type` = 'pusat' LIMIT 1),
    3,
    COALESCE(
        (SELECT `id` FROM `users` WHERE `username` = 'gudang_malioboro' LIMIT 1),
        (SELECT `id` FROM `users` WHERE `outlet_id` = 3 LIMIT 1),
        1
    ),
    COALESCE((SELECT `id` FROM `users` WHERE `username` = 'gudang_pusat' LIMIT 1), 1),
    'in_transit',
    'Pengiriman kurir internal HQ ke cabang Malioboro (estimasi tiba sore ini)',
    DATE_SUB(NOW(), INTERVAL 8 HOUR),
    DATE_SUB(NOW(), INTERVAL 3 HOUR)
WHERE EXISTS (SELECT 1 FROM `outlets` WHERE `id` = 3)
  AND EXISTS (SELECT 1 FROM `outlets` WHERE `type` = 'pusat')
  AND NOT EXISTS (SELECT 1 FROM `stock_transfers` WHERE `transfer_code` = 'TRF-20261229-002');

INSERT INTO `stock_transfer_items`
    (`transfer_id`, `ingredient_id`, `qty_requested`, `qty_sent`, `qty_received`, `item_note`)
SELECT
    t.`id`,
    i.`id`,
    2000.00,
    2000.00,
    NULL,
    'Biji kopi roast batch baru'
FROM `stock_transfers` t
JOIN `ingredients` i ON i.`sku` = 'ING-01'
WHERE t.`transfer_code` = 'TRF-20261229-002'
  AND NOT EXISTS (
      SELECT 1 FROM `stock_transfer_items` sti
      WHERE sti.`transfer_id` = t.`id` AND sti.`ingredient_id` = i.`id`
  );

INSERT INTO `stock_transfer_items`
    (`transfer_id`, `ingredient_id`, `qty_requested`, `qty_sent`, `qty_received`, `item_note`)
SELECT
    t.`id`,
    i.`id`,
    150.00,
    150.00,
    NULL,
    'Stok cup dingin 16oz'
FROM `stock_transfers` t
JOIN `ingredients` i ON i.`sku` = 'ING-07'
WHERE t.`transfer_code` = 'TRF-20261229-002'
  AND NOT EXISTS (
      SELECT 1 FROM `stock_transfer_items` sti
      WHERE sti.`transfer_id` = t.`id` AND sti.`ingredient_id` = i.`id`
  );

-- Transfer 3: RECEIVED (selesai diterima cabang Kaliurang)
INSERT INTO `stock_transfers`
    (`transfer_code`, `from_outlet_id`, `to_outlet_id`, `requested_by`, `approved_by`, `received_by`, `status`, `notes`, `requested_at`, `approved_at`, `received_at`)
SELECT
    'TRF-20261227-003',
    (SELECT `id` FROM `outlets` WHERE `type` = 'pusat' LIMIT 1),
    1,
    COALESCE(
        (SELECT `id` FROM `users` WHERE `username` = 'gudang_kaliurang' LIMIT 1),
        (SELECT `id` FROM `users` WHERE `outlet_id` = 1 LIMIT 1),
        1
    ),
    COALESCE((SELECT `id` FROM `users` WHERE `username` = 'gudang_pusat' LIMIT 1), 1),
    COALESCE(
        (SELECT `id` FROM `users` WHERE `username` = 'gudang_kaliurang' LIMIT 1),
        (SELECT `id` FROM `users` WHERE `outlet_id` = 1 LIMIT 1),
        1
    ),
    'received',
    'Pengiriman bahan susu dan sirup karamel ke Kaliurang selesai lengkap',
    DATE_SUB(NOW(), INTERVAL 3 DAY),
    DATE_SUB(NOW(), INTERVAL 3 DAY),
    DATE_SUB(NOW(), INTERVAL 2 DAY)
WHERE EXISTS (SELECT 1 FROM `outlets` WHERE `id` = 1)
  AND EXISTS (SELECT 1 FROM `outlets` WHERE `type` = 'pusat')
  AND NOT EXISTS (SELECT 1 FROM `stock_transfers` WHERE `transfer_code` = 'TRF-20261227-003');

INSERT INTO `stock_transfer_items`
    (`transfer_id`, `ingredient_id`, `qty_requested`, `qty_sent`, `qty_received`, `item_note`)
SELECT
    t.`id`,
    i.`id`,
    3000.00,
    3000.00,
    3000.00,
    'Diterima lengkap, segel baik'
FROM `stock_transfers` t
JOIN `ingredients` i ON i.`sku` = 'ING-03'
WHERE t.`transfer_code` = 'TRF-20261227-003'
  AND NOT EXISTS (
      SELECT 1 FROM `stock_transfer_items` sti
      WHERE sti.`transfer_id` = t.`id` AND sti.`ingredient_id` = i.`id`
  );

INSERT INTO `stock_transfer_items`
    (`transfer_id`, `ingredient_id`, `qty_requested`, `qty_sent`, `qty_received`, `item_note`)
SELECT
    t.`id`,
    i.`id`,
    400.00,
    400.00,
    400.00,
    'Diterima sesuai surat jalan'
FROM `stock_transfers` t
JOIN `ingredients` i ON i.`sku` = 'ING-05'
WHERE t.`transfer_code` = 'TRF-20261227-003'
  AND NOT EXISTS (
      SELECT 1 FROM `stock_transfer_items` sti
      WHERE sti.`transfer_id` = t.`id` AND sti.`ingredient_id` = i.`id`
  );
