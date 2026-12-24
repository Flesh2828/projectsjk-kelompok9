-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 27 Nov 2026 pada 09.02
-- Versi server: 10.11.16-MariaDB
-- Versi PHP: 8.3.36

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Basis data: `kopikita`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `categories`
--

CREATE TABLE `categories` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `categories`
--

INSERT INTO `categories` (`id`, `name`, `description`) VALUES
(1, 'Coffee Espresso Based', 'Olahan kopi mesin espresso'),
(2, 'Manual Brew', 'Kopi seduh manual V60, Aeropress, Japanese'),
(3, 'Non-Coffee & Mocktails', 'Minuman segar teh, susu, dan buah'),
(4, 'Pastry & Snacks', 'Camilan pendamping kopi');

-- --------------------------------------------------------

--
-- Struktur dari tabel `ingredients`
--

CREATE TABLE `ingredients` (
  `id` int(11) NOT NULL,
  `sku` varchar(30) NOT NULL,
  `name` varchar(100) NOT NULL,
  `unit` varchar(20) NOT NULL COMMENT 'gram, ml, pcs, dll.',
  `cost_per_unit` decimal(12,4) NOT NULL DEFAULT 0.0000 COMMENT 'Harga beli per unit untuk kalkulasi HPP dinamis',
  `min_stock_alert` decimal(12,2) NOT NULL DEFAULT 100.00 COMMENT 'Ambang batas stok kritis (F05)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `ingredients`
--

INSERT INTO `ingredients` (`id`, `sku`, `name`, `unit`, `cost_per_unit`, `min_stock_alert`, `created_at`) VALUES
(1, 'ING-01', 'Biji Kopi House Blend (Arabica-Robusta)', 'gram', 220.0000, 500.00, '2026-11-12 14:49:41'),
(2, 'ING-02', 'Biji Kopi Single Origin Gayo', 'gram', 350.0000, 300.00, '2026-11-12 14:49:41'),
(3, 'ING-03', 'Susu Segar UHT Fresh Milk', 'ml', 20.0000, 2000.00, '2026-11-12 14:49:41'),
(4, 'ING-04', 'Sirup Gula Aren Asli', 'ml', 40.0000, 500.00, '2026-11-12 14:49:41'),
(5, 'ING-05', 'Sirup Karamel Monin', 'ml', 90.0000, 250.00, '2026-11-12 14:49:41'),
(6, 'ING-06', 'Cup Paper 12oz & Lid', 'pcs', 750.0000, 50.00, '2026-11-12 14:49:41'),
(7, 'ING-07', 'Cup Plastic Cold 16oz + Straw', 'pcs', 850.0000, 50.00, '2026-11-12 14:49:41'),
(8, 'ING-08', 'Croissant Butter Mentega', 'pcs', 9000.0000, 10.00, '2026-11-12 14:49:41'),
(9, 'ING-TEST-01', 'Sirup Pandan Premium', 'ml', 45.0000, 200.00, '2026-11-13 15:22:51');

-- --------------------------------------------------------

--
-- Struktur dari tabel `inventory_mutations`
--

CREATE TABLE `inventory_mutations` (
  `id` int(11) NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL,
  `mutation_type` enum('IN','OUT_SALE','ADJUSTMENT','WASTE') NOT NULL,
  `quantity` decimal(12,2) NOT NULL,
  `reference_id` varchar(50) DEFAULT NULL COMMENT 'No. Invoice atau No. PO Restok',
  `notes` text DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `inventory_mutations`
--

INSERT INTO `inventory_mutations` (`id`, `outlet_id`, `ingredient_id`, `mutation_type`, `quantity`, `reference_id`, `notes`, `created_by`, `created_at`) VALUES
(1, 1, 1, 'OUT_SALE', 36.00, 'KPK-01-20261112-5148', 'Auto-deduct BOM penjualan order #KPK-01-20261112-5148', 3, '2026-11-12 14:56:58'),
(2, 1, 3, 'OUT_SALE', 240.00, 'KPK-01-20261112-5148', 'Auto-deduct BOM penjualan order #KPK-01-20261112-5148', 3, '2026-11-12 14:56:58'),
(3, 1, 4, 'OUT_SALE', 60.00, 'KPK-01-20261112-5148', 'Auto-deduct BOM penjualan order #KPK-01-20261112-5148', 3, '2026-11-12 14:56:58'),
(4, 1, 7, 'OUT_SALE', 2.00, 'KPK-01-20261112-5148', 'Auto-deduct BOM penjualan order #KPK-01-20261112-5148', 3, '2026-11-12 14:56:58'),
(5, 1, 1, 'OUT_SALE', 18.00, 'KPK-01-20261112-4680', 'Auto-deduct BOM penjualan order #KPK-01-20261112-4680', 3, '2026-11-12 14:58:17'),
(6, 1, 3, 'OUT_SALE', 180.00, 'KPK-01-20261112-4680', 'Auto-deduct BOM penjualan order #KPK-01-20261112-4680', 3, '2026-11-12 14:58:17'),
(7, 1, 6, 'OUT_SALE', 1.00, 'KPK-01-20261112-4680', 'Auto-deduct BOM penjualan order #KPK-01-20261112-4680', 3, '2026-11-12 14:58:17'),
(8, 1, 1, 'OUT_SALE', 18.00, 'KPK-01-20261112-8823', 'Auto-deduct BOM penjualan order #KPK-01-20261112-8823', 3, '2026-11-12 15:09:49'),
(9, 1, 3, 'OUT_SALE', 130.00, 'KPK-01-20261112-8823', 'Auto-deduct BOM penjualan order #KPK-01-20261112-8823', 3, '2026-11-12 15:09:49'),
(10, 1, 5, 'OUT_SALE', 25.00, 'KPK-01-20261112-8823', 'Auto-deduct BOM penjualan order #KPK-01-20261112-8823', 3, '2026-11-12 15:09:49'),
(11, 1, 7, 'OUT_SALE', 1.00, 'KPK-01-20261112-8823', 'Auto-deduct BOM penjualan order #KPK-01-20261112-8823', 3, '2026-11-12 15:09:49'),
(12, 1, 1, 'OUT_SALE', 18.00, 'KPK-01-20261113-3131', 'Auto-deduct BOM penjualan order #KPK-01-20261113-3131', 3, '2026-11-13 15:01:57'),
(13, 1, 3, 'OUT_SALE', 120.00, 'KPK-01-20261113-3131', 'Auto-deduct BOM penjualan order #KPK-01-20261113-3131', 3, '2026-11-13 15:01:57'),
(14, 1, 4, 'OUT_SALE', 30.00, 'KPK-01-20261113-3131', 'Auto-deduct BOM penjualan order #KPK-01-20261113-3131', 3, '2026-11-13 15:01:57'),
(15, 1, 7, 'OUT_SALE', 1.00, 'KPK-01-20261113-3131', 'Auto-deduct BOM penjualan order #KPK-01-20261113-3131', 3, '2026-11-13 15:01:57'),
(16, 1, 1, 'OUT_SALE', 18.00, 'KPK-01-20261113-8207', 'Auto-deduct BOM penjualan order #KPK-01-20261113-8207', 1, '2026-11-13 15:07:59'),
(17, 1, 3, 'OUT_SALE', 180.00, 'KPK-01-20261113-8207', 'Auto-deduct BOM penjualan order #KPK-01-20261113-8207', 1, '2026-11-13 15:07:59'),
(18, 1, 6, 'OUT_SALE', 1.00, 'KPK-01-20261113-8207', 'Auto-deduct BOM penjualan order #KPK-01-20261113-8207', 1, '2026-11-13 15:07:59'),
(19, 1, 9, 'IN', 1000.00, 'INIT-20261113-9', 'Stok Awal Bahan Baku Baru', 1, '2026-11-13 15:22:51'),
(20, 2, 9, 'IN', 1000.00, 'INIT-20261113-9', 'Stok Awal Bahan Baku Baru', 1, '2026-11-13 15:22:51'),
(21, 3, 9, 'IN', 1000.00, 'INIT-20261113-9', 'Stok Awal Bahan Baku Baru', 1, '2026-11-13 15:22:51'),
(29, 1, 2, 'OUT_SALE', 15.00, 'KPK-01-20261113-5530', 'Auto-deduct BOM penjualan order #KPK-01-20261113-5530', 1, '2026-11-13 15:29:53'),
(30, 1, 6, 'OUT_SALE', 1.00, 'KPK-01-20261113-5530', 'Auto-deduct BOM penjualan order #KPK-01-20261113-5530', 1, '2026-11-13 15:29:53'),
(31, 1, 1, 'OUT_SALE', 18.00, 'KPK-01-20261113-5530', 'Auto-deduct BOM penjualan order #KPK-01-20261113-5530', 1, '2026-11-13 15:29:53'),
(32, 1, 3, 'OUT_SALE', 130.00, 'KPK-01-20261113-5530', 'Auto-deduct BOM penjualan order #KPK-01-20261113-5530', 1, '2026-11-13 15:29:53'),
(33, 1, 5, 'OUT_SALE', 25.00, 'KPK-01-20261113-5530', 'Auto-deduct BOM penjualan order #KPK-01-20261113-5530', 1, '2026-11-13 15:29:53'),
(34, 1, 7, 'OUT_SALE', 1.00, 'KPK-01-20261113-5530', 'Auto-deduct BOM penjualan order #KPK-01-20261113-5530', 1, '2026-11-13 15:29:53'),
(35, 1, 1, 'OUT_SALE', 18.00, 'KPK-01-20261113-3007', 'Auto-deduct BOM penjualan order #KPK-01-20261113-3007', 1, '2026-11-13 15:31:47'),
(36, 1, 3, 'OUT_SALE', 120.00, 'KPK-01-20261113-3007', 'Auto-deduct BOM penjualan order #KPK-01-20261113-3007', 1, '2026-11-13 15:31:47'),
(37, 1, 4, 'OUT_SALE', 30.00, 'KPK-01-20261113-3007', 'Auto-deduct BOM penjualan order #KPK-01-20261113-3007', 1, '2026-11-13 15:31:47'),
(38, 1, 7, 'OUT_SALE', 1.00, 'KPK-01-20261113-3007', 'Auto-deduct BOM penjualan order #KPK-01-20261113-3007', 1, '2026-11-13 15:31:47'),
(39, 1, 1, 'OUT_SALE', 18.00, 'KPK-01-20261116-5312', 'Auto-deduct BOM penjualan order #KPK-01-20261116-5312', 1, '2026-11-16 13:42:50'),
(40, 1, 3, 'OUT_SALE', 130.00, 'KPK-01-20261116-5312', 'Auto-deduct BOM penjualan order #KPK-01-20261116-5312', 1, '2026-11-16 13:42:50'),
(41, 1, 5, 'OUT_SALE', 25.00, 'KPK-01-20261116-5312', 'Auto-deduct BOM penjualan order #KPK-01-20261116-5312', 1, '2026-11-16 13:42:50'),
(42, 1, 7, 'OUT_SALE', 1.00, 'KPK-01-20261116-5312', 'Auto-deduct BOM penjualan order #KPK-01-20261116-5312', 1, '2026-11-16 13:42:50');

-- --------------------------------------------------------

--
-- Struktur dari tabel `menus`
--

CREATE TABLE `menus` (
  `id` int(11) NOT NULL,
  `category_id` int(11) DEFAULT NULL,
  `code` varchar(30) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `price` decimal(12,2) NOT NULL DEFAULT 0.00,
  `image_url` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `menus`
--

INSERT INTO `menus` (`id`, `category_id`, `code`, `name`, `description`, `price`, `image_url`, `is_active`, `created_at`) VALUES
(1, 1, 'PRD-01', 'Kopi Susu Gula Aren (Es)', 'Signature espresso dengan susu segar dan aren murni khas KopiKita', 20000.00, 'kopsus-aren.jpg', 1, '2026-11-12 14:49:41'),
(2, 1, 'PRD-02', 'Caffe Latte (Hot)', 'Double shot espresso dipadu silky steamed milk', 24000.00, 'latte.jpg', 1, '2026-11-12 14:49:41'),
(3, 1, 'PRD-03', 'Caramel Macchiato (Es)', 'Espresso creamy dengan saus vanilla dan drizzle karamel', 28000.00, 'caramel-macchiato.jpg', 1, '2026-11-12 14:49:41'),
(4, 1, 'PRD-04', 'Americano / Long Black', 'Double shot espresso dicairkan air murni panas/dingin', 18000.00, 'americano.jpg', 1, '2026-11-12 14:49:41'),
(5, 2, 'PRD-05', 'Manual Brew V60 Gayo', 'Filter coffee dengan notes fruity dan aroma floral khas Aceh Gayo', 26000.00, 'v60.jpg', 1, '2026-11-12 14:49:41'),
(6, 4, 'PRD-06', 'Butter Croissant Premium', 'Pastry renyah wangi butter Prancis hangat', 18000.00, 'croissant.jpg', 1, '2026-11-12 14:49:41');

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `orders`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `orders` (
`id` int(11)
,`outlet_id` int(11)
,`cashier_id` int(11)
,`invoice_no` varchar(50)
,`customer_name` varchar(100)
,`payment_method` varchar(30)
,`total_amount` decimal(12,2)
,`total_hpp` decimal(12,2)
,`cash_given` decimal(12,2)
,`change_due` decimal(12,2)
,`order_status` varchar(20)
,`created_at` datetime
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `order_items`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `order_items` (
`id` int(11)
,`order_id` int(11)
,`product_id` int(11)
,`quantity` int(11)
,`unit_price` decimal(12,2)
,`unit_hpp` decimal(12,4)
,`subtotal` decimal(12,2)
,`subtotal_hpp` decimal(12,2)
);

-- --------------------------------------------------------

--
-- Struktur dari tabel `outlets`
--

CREATE TABLE `outlets` (
  `id` int(11) NOT NULL,
  `code` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `address` text DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `outlets`
--

INSERT INTO `outlets` (`id`, `code`, `name`, `address`, `phone`, `is_active`, `created_at`) VALUES
(1, 'OUT-01', 'KopiKita Kaliurang (Pusat)', 'Jl. Kaliurang KM 14.5, Sleman, Yogyakarta', '081234567890', 1, '2026-11-12 14:49:41'),
(2, 'OUT-02', 'KopiKita Gejayan', 'Jl. Gejayan No. 45, Sleman, Yogyakarta', '081298765432', 1, '2026-11-12 14:49:41'),
(3, 'OUT-03', 'KopiKita Malioboro', 'Jl. Malioboro No. 12, Kota Yogyakarta', '081311223344', 1, '2026-11-12 14:49:41');

-- --------------------------------------------------------

--
-- Struktur dari tabel `outlet_stocks`
--

CREATE TABLE `outlet_stocks` (
  `id` int(11) NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL,
  `current_stock` decimal(12,2) NOT NULL DEFAULT 0.00,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `outlet_stocks`
--

INSERT INTO `outlet_stocks` (`id`, `outlet_id`, `ingredient_id`, `current_stock`, `updated_at`) VALUES
(1, 1, 1, 2838.00, '2026-11-16 13:42:50'),
(2, 1, 2, 1485.00, '2026-11-13 15:29:53'),
(3, 1, 3, 8770.00, '2026-11-16 13:42:50'),
(4, 1, 4, 2880.00, '2026-11-13 15:31:47'),
(5, 1, 5, 925.00, '2026-11-16 13:42:50'),
(6, 1, 6, 197.00, '2026-11-13 15:29:53'),
(7, 1, 7, 243.00, '2026-11-16 13:42:50'),
(8, 1, 8, 25.00, '2026-11-12 14:49:41'),
(9, 2, 1, 3000.00, '2026-11-12 14:49:41'),
(10, 2, 2, 1500.00, '2026-11-12 14:49:41'),
(11, 2, 3, 10000.00, '2026-11-12 14:49:41'),
(12, 2, 4, 3000.00, '2026-11-12 14:49:41'),
(13, 2, 5, 1000.00, '2026-11-12 14:49:41'),
(14, 2, 6, 200.00, '2026-11-12 14:49:41'),
(15, 2, 7, 250.00, '2026-11-12 14:49:41'),
(16, 2, 8, 25.00, '2026-11-12 14:49:41'),
(17, 3, 1, 3000.00, '2026-11-12 14:49:41'),
(18, 3, 2, 1500.00, '2026-11-12 14:49:41'),
(19, 3, 3, 10000.00, '2026-11-12 14:49:41'),
(20, 3, 4, 3000.00, '2026-11-12 14:49:41'),
(21, 3, 5, 1000.00, '2026-11-12 14:49:41'),
(22, 3, 6, 200.00, '2026-11-12 14:49:41'),
(23, 3, 7, 250.00, '2026-11-12 14:49:41'),
(24, 3, 8, 25.00, '2026-11-12 14:49:41'),
(25, 1, 9, 1000.00, '2026-11-13 15:22:51'),
(26, 2, 9, 1000.00, '2026-11-13 15:22:51'),
(27, 3, 9, 1000.00, '2026-11-13 15:22:51');

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `products`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `products` (
`id` int(11)
,`category_id` int(11)
,`code` varchar(30)
,`name` varchar(100)
,`description` text
,`price` decimal(12,2)
,`image_url` varchar(255)
,`is_active` tinyint(1)
,`created_at` datetime
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `product_recipes`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `product_recipes` (
`id` int(11)
,`product_id` int(11)
,`ingredient_id` int(11)
,`dosage` decimal(12,4)
);

-- --------------------------------------------------------

--
-- Struktur dari tabel `recipes_bom`
--

CREATE TABLE `recipes_bom` (
  `id` int(11) NOT NULL,
  `menu_id` int(11) NOT NULL,
  `ingredient_id` int(11) NOT NULL,
  `dosage` decimal(12,4) NOT NULL COMMENT 'Takaran bahan per porsi'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `recipes_bom`
--

INSERT INTO `recipes_bom` (`id`, `menu_id`, `ingredient_id`, `dosage`) VALUES
(1, 1, 1, 18.0000),
(2, 1, 3, 120.0000),
(3, 1, 4, 30.0000),
(4, 1, 7, 1.0000),
(5, 2, 1, 18.0000),
(6, 2, 3, 180.0000),
(7, 2, 6, 1.0000),
(8, 3, 1, 18.0000),
(9, 3, 3, 130.0000),
(10, 3, 5, 25.0000),
(11, 3, 7, 1.0000),
(12, 4, 1, 18.0000),
(13, 4, 7, 1.0000),
(14, 5, 2, 15.0000),
(15, 5, 6, 1.0000),
(16, 6, 8, 1.0000);

-- --------------------------------------------------------

--
-- Struktur dari tabel `transactions`
--

CREATE TABLE `transactions` (
  `id` int(11) NOT NULL,
  `outlet_id` int(11) NOT NULL,
  `cashier_id` int(11) NOT NULL,
  `member_id` int(11) DEFAULT NULL,
  `invoice_no` varchar(50) NOT NULL,
  `customer_name` varchar(100) DEFAULT 'Pelanggan Walk-in',
  `payment_method` varchar(30) NOT NULL COMMENT 'cash, qris_sandbox',
  `voucher_code` varchar(50) DEFAULT NULL,
  `discount_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `points_earned` int(11) NOT NULL DEFAULT 0,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_hpp` decimal(12,2) NOT NULL DEFAULT 0.00,
  `cash_given` decimal(12,2) DEFAULT 0.00,
  `change_due` decimal(12,2) DEFAULT 0.00,
  `transaction_status` varchar(20) NOT NULL DEFAULT 'completed' COMMENT 'completed, cancelled',
  `payment_status` enum('paid','pending','expired','cancelled') NOT NULL DEFAULT 'paid',
  `qris_reference` varchar(100) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `transactions`
--

INSERT INTO `transactions` (`id`, `outlet_id`, `cashier_id`, `invoice_no`, `customer_name`, `payment_method`, `total_amount`, `total_hpp`, `cash_given`, `change_due`, `transaction_status`, `payment_status`, `qris_reference`, `created_at`) VALUES
(1, 1, 3, 'KPK-01-20261101', 'Budi Santoso', 'cash', 44000.00, 16720.00, 50000.00, 6000.00, 'completed', 'paid', NULL, '2026-11-11 10:15:00'),
(2, 1, 3, 'KPK-01-20261102', 'Siti Rahma', 'qris_sandbox', 28000.00, 9660.00, 28000.00, 0.00, 'completed', 'paid', 'QRIS-01-20261102', '2026-11-11 11:30:00'),
(3, 2, 12, 'KPK-02-20261101', 'Ahmad Fadil', 'cash', 38000.00, 17410.00, 50000.00, 12000.00, 'completed', 'paid', NULL, '2026-11-11 12:45:00'),
(4, 1, 3, 'KPK-01-20261112-5148', 'Budi Pembeli PHP', 'cash', 40000.00, 16820.00, 50000.00, 10000.00, 'completed', 'paid', NULL, '2026-11-12 14:56:58'),
(5, 1, 3, 'KPK-01-20261112-4680', 'Pelanggan Apache Live', 'cash', 24000.00, 8310.00, 50000.00, 26000.00, 'completed', 'paid', NULL, '2026-11-12 14:58:17'),
(6, 1, 3, 'KPK-01-20261112-8823', 'Pelanggan Walk-in', 'cash', 28000.00, 9660.00, 28000.00, 0.00, 'completed', 'paid', NULL, '2026-11-12 15:09:49'),
(7, 1, 3, 'KPK-01-20261113-3131', 'Pelanggan Figma UI Test', 'cash', 20000.00, 8410.00, 30000.00, 10000.00, 'completed', 'paid', NULL, '2026-11-13 15:01:57'),
(8, 1, 1, 'KPK-01-20261113-8207', 'Pelanggan Walk-in', 'qris_sandbox', 24000.00, 8310.00, 24000.00, 0.00, 'completed', 'paid', 'QRIS-01-20261113-8207', '2026-11-13 15:07:59'),
(9, 1, 1, 'KPK-01-20261113-5530', 'Satya', 'qris_sandbox', 54000.00, 15660.00, 54000.00, 0.00, 'completed', 'paid', 'QRIS-01-20261113-5530', '2026-11-13 15:29:53'),
(10, 1, 1, 'KPK-01-20261113-3007', 'satya', 'cash', 20000.00, 8410.00, 50000.00, 30000.00, 'completed', 'paid', NULL, '2026-11-13 15:31:47'),
(11, 1, 1, 'KPK-01-20261116-5312', 'daffa', 'cash', 28000.00, 9660.00, 50000.00, 22000.00, 'completed', 'paid', NULL, '2026-11-16 13:42:50'),
(12, 2, 12, 'KPK-02-20261221-002', 'Nadia Kusuma', 'qris_sandbox', 76000.00, 26280.00, 76000.00, 0.00, 'completed', 'paid', 'QRIS-02-20261221-002', '2026-12-21 15:10:00'),
(13, 2, 12, 'KPK-02-20261222-003', 'Dimas Wijaya', 'cash', 54000.00, 18620.00, 60000.00, 6000.00, 'completed', 'paid', NULL, '2026-12-22 18:30:00'),
(14, 2, 12, 'KPK-02-20261223-004', 'Clara Putri', 'qris_sandbox', 52000.00, 12000.00, 52000.00, 0.00, 'completed', 'paid', 'QRIS-02-20261223-004', '2026-12-23 19:15:00'),
(15, 3, 16, 'KPK-03-20261220-001', 'Siti Aisyah', 'qris_sandbox', 68000.00, 26480.00, 68000.00, 0.00, 'completed', 'paid', 'QRIS-03-20261220-001', '2026-12-20 13:20:00'),
(16, 3, 16, 'KPK-03-20261221-002', 'Hendra Gunawan', 'cash', 60000.00, 26310.00, 100000.00, 40000.00, 'completed', 'paid', NULL, '2026-12-21 17:40:00'),
(17, 3, 16, 'KPK-03-20261222-003', 'Maya Lestari', 'qris_sandbox', 44000.00, 10810.00, 44000.00, 0.00, 'completed', 'paid', 'QRIS-03-20261222-003', '2026-12-22 20:05:00');

-- --------------------------------------------------------

--
-- Struktur dari tabel `transaction_items`
--

CREATE TABLE `transaction_items` (
  `id` int(11) NOT NULL,
  `transaction_id` int(11) NOT NULL,
  `menu_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(12,2) NOT NULL,
  `unit_hpp` decimal(12,4) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `subtotal_hpp` decimal(12,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `transaction_items`
--

INSERT INTO `transaction_items` (`id`, `transaction_id`, `menu_id`, `quantity`, `unit_price`, `unit_hpp`, `subtotal`, `subtotal_hpp`) VALUES
(1, 1, 1, 1, 20000.00, 8410.0000, 20000.00, 8410.00),
(2, 1, 2, 1, 24000.00, 8310.0000, 24000.00, 8310.00),
(3, 2, 3, 1, 28000.00, 9660.0000, 28000.00, 9660.00),
(4, 3, 1, 1, 20000.00, 8410.0000, 20000.00, 8410.00),
(5, 3, 6, 1, 18000.00, 9000.0000, 18000.00, 9000.00),
(6, 4, 1, 2, 20000.00, 8410.0000, 40000.00, 16820.00),
(7, 5, 2, 1, 24000.00, 8310.0000, 24000.00, 8310.00),
(8, 6, 3, 1, 28000.00, 9660.0000, 28000.00, 9660.00),
(9, 7, 1, 1, 20000.00, 8410.0000, 20000.00, 8410.00),
(10, 8, 2, 1, 24000.00, 8310.0000, 24000.00, 8310.00),
(11, 9, 5, 1, 26000.00, 6000.0000, 26000.00, 6000.00),
(12, 9, 3, 1, 28000.00, 9660.0000, 28000.00, 9660.00),
(13, 10, 1, 1, 20000.00, 8410.0000, 20000.00, 8410.00),
(14, 11, 3, 1, 28000.00, 9660.0000, 28000.00, 9660.00),
(15, 12, 2, 2, 24000.00, 8310.0000, 48000.00, 16620.00),
(16, 12, 3, 1, 28000.00, 9660.0000, 28000.00, 9660.00),
(17, 13, 4, 2, 18000.00, 4810.0000, 36000.00, 9620.00),
(18, 13, 6, 1, 18000.00, 9000.0000, 18000.00, 9000.00),
(19, 14, 5, 2, 26000.00, 6000.0000, 52000.00, 12000.00),
(20, 15, 1, 2, 20000.00, 8410.0000, 40000.00, 16820.00),
(21, 15, 3, 1, 28000.00, 9660.0000, 28000.00, 9660.00),
(22, 16, 2, 1, 24000.00, 8310.0000, 24000.00, 8310.00),
(23, 16, 6, 2, 18000.00, 9000.0000, 36000.00, 18000.00),
(24, 17, 4, 1, 18000.00, 4810.0000, 18000.00, 4810.00),
(25, 17, 5, 1, 26000.00, 6000.0000, 26000.00, 6000.00);

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `outlet_id` int(11) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `role` enum('owner','manager','cashier','barista','warehouse','accountant') NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id`, `outlet_id`, `username`, `password_hash`, `full_name`, `role`, `is_active`, `created_at`) VALUES
(1, NULL, 'owner', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Hafidz Taufiqurrahman (Owner)', 'owner', 1, '2026-11-12 14:49:41'),
(2, 1, 'manajer', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Hanif Hanan (Manajer Kaliurang)', 'manager', 1, '2026-11-12 14:49:41'),
(3, 1, 'kasir', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Dzaky Kasir (Kaliurang)', 'cashier', 1, '2026-11-12 14:49:41'),
(4, 1, 'barista', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Rafie Barista (Kaliurang)', 'barista', 1, '2026-11-12 14:49:41'),
(5, 1, 'staff_gudang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Imad Gudang (Kaliurang)', 'warehouse', 1, '2026-11-12 14:49:41'),
(6, NULL, 'akuntan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Siti Akuntan & Auditor (Pusat)', 'accountant', 1, '2026-11-12 14:49:41'),
(7, 1, 'manajer_kaliurang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Hanif Hanan (Manajer Kaliurang)', 'manager', 1, '2026-11-12 14:49:41'),
(8, 1, 'kasir_kaliurang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Dzaky Kasir (Kaliurang)', 'cashier', 1, '2026-11-12 14:49:41'),
(9, 1, 'barista_kaliurang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Rafie Barista (Kaliurang)', 'barista', 1, '2026-11-12 14:49:41'),
(10, 1, 'gudang_kaliurang', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Imad Gudang (Kaliurang)', 'warehouse', 1, '2026-11-12 14:49:41'),
(11, 2, 'manajer_gejayan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Rizky Manajer (Gejayan)', 'manager', 1, '2026-11-12 14:49:41'),
(12, 2, 'kasir_gejayan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Nadia Kasir (Gejayan)', 'cashier', 1, '2026-11-12 14:49:41'),
(13, 2, 'barista_gejayan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Bagas Barista (Gejayan)', 'barista', 1, '2026-11-12 14:49:41'),
(14, 2, 'gudang_gejayan', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Fajar Gudang (Gejayan)', 'warehouse', 1, '2026-11-12 14:49:41'),
(15, 3, 'manajer_malioboro', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Dewi Manajer (Malioboro)', 'manager', 1, '2026-11-12 14:49:41'),
(16, 3, 'kasir_malioboro', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Taufik Kasir (Malioboro)', 'cashier', 1, '2026-11-12 14:49:41'),
(17, 3, 'barista_malioboro', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Alya Barista (Malioboro)', 'barista', 1, '2026-11-12 14:49:41'),
(18, 3, 'gudang_malioboro', '$2y$10$99FCExyl/8kUTh4WpDPIs.5PNb6Ub2sRl.P1zf.DsgPL0XkHsQTo6', 'Ilham Gudang (Malioboro)', 'warehouse', 1, '2026-11-12 14:49:41');

-- --------------------------------------------------------

--
-- Struktur dari tabel `members`
--

CREATE TABLE `members` (
  `id` int(11) NOT NULL,
  `member_code` varchar(30) NOT NULL,
  `name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `pin_hash` varchar(255) NOT NULL,
  `tier` enum('Bronze','Silver','Gold') NOT NULL DEFAULT 'Bronze',
  `points_active` int(11) NOT NULL DEFAULT 0,
  `points_cumulative` int(11) NOT NULL DEFAULT 0,
  `failed_attempts` int(11) NOT NULL DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `members` (`id`, `member_code`, `name`, `phone`, `pin_hash`, `tier`, `points_active`, `points_cumulative`) VALUES
(1, 'KK-MBR-0001', 'Raka Pratama', '081234567890', '$2y$10$vI8aWBnW3fID.ZQ4/zo1G.q1lRps.9cGLcZEiGDMVr5yUP1KUOYTa', 'Gold', 250, 250),
(2, 'KK-MBR-0002', 'Siti Aisyah', '081298765432', '$2y$10$vI8aWBnW3fID.ZQ4/zo1G.q1lRps.9cGLcZEiGDMVr5yUP1KUOYTa', 'Bronze', 60, 60);

-- --------------------------------------------------------

--
-- Struktur dari tabel `voucher_catalog`
--

CREATE TABLE `voucher_catalog` (
  `id` int(11) NOT NULL,
  `code` varchar(30) NOT NULL,
  `category` varchar(50) NOT NULL,
  `title` varchar(100) NOT NULL,
  `description` text DEFAULT NULL,
  `discount_type` enum('fixed','percent') NOT NULL DEFAULT 'fixed',
  `discount_value` decimal(12,2) NOT NULL,
  `min_purchase` decimal(12,2) NOT NULL DEFAULT 0.00,
  `cost_points` int(11) NOT NULL,
  `min_tier` enum('Bronze','Silver','Gold') NOT NULL DEFAULT 'Bronze',
  `valid_days` int(11) NOT NULL DEFAULT 30,
  `is_active` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `voucher_catalog` (`id`, `code`, `category`, `title`, `description`, `discount_type`, `discount_value`, `min_purchase`, `cost_points`, `min_tier`, `valid_days`, `is_active`) VALUES
(1, 'CAT-01', 'Minuman', 'Potongan Rp5.000', 'Potongan langsung Rp5.000 untuk pembelian menu minuman apa saja di semua gerai KopiKita.', 'fixed', 5000.00, 15000.00, 50, 'Bronze', 30, 1),
(2, 'CAT-02', 'Minuman', 'Potongan Rp10.000', 'Potongan langsung Rp10.000 dengan minimum belanja Rp25.000 di seluruh gerai KopiKita.', 'fixed', 10000.00, 25000.00, 100, 'Bronze', 30, 1),
(3, 'CAT-03', 'Minuman', 'Gratis 1 Americano', 'Nikmati 1 cup Americano / Long Black gratis tanpa minimum pembelian.', 'fixed', 18000.00, 0.00, 150, 'Silver', 14, 1),
(4, 'CAT-04', 'Biji Kopi', 'Diskon 20% Menu & Biji Kopi', 'Diskon 20% untuk pembelian biji kopi atau menu pilihan. Khusus member Gold.', 'percent', 20.00, 30000.00, 200, 'Gold', 30, 1);

-- --------------------------------------------------------

--
-- Struktur dari tabel `member_point_ledger`
--

CREATE TABLE `member_point_ledger` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `outlet_id` int(11) DEFAULT NULL,
  `transaction_id` int(11) DEFAULT NULL,
  `type` enum('earn','redeem','adjust') NOT NULL,
  `points` int(11) NOT NULL,
  `amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `description` varchar(255) NOT NULL DEFAULT '',
  `expires_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `member_point_ledger` (`id`, `member_id`, `outlet_id`, `transaction_id`, `type`, `points`, `amount`, `description`, `expires_at`, `created_at`) VALUES
(1, 1, 1, 1, 'earn', 120, 120000.00, 'Pembelian di gerai Kaliurang', DATE_ADD(NOW(), INTERVAL 180 DAY), DATE_SUB(NOW(), INTERVAL 14 DAY)),
(2, 1, 2, NULL, 'earn', 180, 180000.00, 'Pembelian di gerai Gejayan', DATE_ADD(NOW(), INTERVAL 180 DAY), DATE_SUB(NOW(), INTERVAL 7 DAY)),
(3, 1, NULL, NULL, 'redeem', -50, 0.00, 'Penukaran voucher: Potongan Rp5.000', NULL, DATE_SUB(NOW(), INTERVAL 3 DAY)),
(4, 2, 3, NULL, 'earn', 60, 60000.00, 'Pembelian di gerai Malioboro', DATE_ADD(NOW(), INTERVAL 180 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY));

-- --------------------------------------------------------

--
-- Struktur dari tabel `member_vouchers`
--

CREATE TABLE `member_vouchers` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `catalog_id` int(11) NOT NULL,
  `voucher_code` varchar(30) NOT NULL,
  `status` enum('active','used','expired') NOT NULL DEFAULT 'active',
  `issued_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime NOT NULL,
  `redeemed_at` datetime DEFAULT NULL,
  `transaction_id` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `member_vouchers` (`id`, `member_id`, `catalog_id`, `voucher_code`, `status`, `issued_at`, `expires_at`, `redeemed_at`) VALUES
(1, 1, 1, 'VCR-DEMO01', 'active', DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_ADD(NOW(), INTERVAL 27 DAY), NULL),
(2, 1, 2, 'VCR-DEMO02', 'used', DATE_SUB(NOW(), INTERVAL 20 DAY), DATE_ADD(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 10 DAY));

--
-- Indeks untuk tabel yang dibuang
--

--
-- Indeks untuk tabel `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indeks untuk tabel `ingredients`
--
ALTER TABLE `ingredients`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `sku` (`sku`);

--
-- Indeks untuk tabel `inventory_mutations`
--
ALTER TABLE `inventory_mutations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_mutations_outlet` (`outlet_id`),
  ADD KEY `fk_mutations_ingredient` (`ingredient_id`),
  ADD KEY `fk_mutations_user` (`created_by`);

--
-- Indeks untuk tabel `menus`
--
ALTER TABLE `menus`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`),
  ADD KEY `fk_menus_category` (`category_id`);

--
-- Indeks untuk tabel `outlets`
--
ALTER TABLE `outlets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indeks untuk tabel `outlet_stocks`
--
ALTER TABLE `outlet_stocks`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_outlet_ingredient` (`outlet_id`,`ingredient_id`),
  ADD KEY `fk_stocks_ingredient` (`ingredient_id`);

--
-- Indeks untuk tabel `recipes_bom`
--
ALTER TABLE `recipes_bom`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_bom_menu` (`menu_id`),
  ADD KEY `fk_bom_ingredient` (`ingredient_id`);

--
-- Indeks untuk tabel `transactions`
--
ALTER TABLE `transactions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `invoice_no` (`invoice_no`),
  ADD KEY `fk_trans_outlet` (`outlet_id`),
  ADD KEY `fk_trans_cashier` (`cashier_id`),
  ADD KEY `fk_trans_member` (`member_id`);

--
-- Indeks untuk tabel `members`, `voucher_catalog`, `member_point_ledger`, `member_vouchers`
--
ALTER TABLE `members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `member_code` (`member_code`),
  ADD UNIQUE KEY `phone` (`phone`);

ALTER TABLE `voucher_catalog`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `code` (`code`);

ALTER TABLE `member_point_ledger`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_ledger_member` (`member_id`),
  ADD KEY `fk_ledger_outlet` (`outlet_id`),
  ADD KEY `fk_ledger_transaction` (`transaction_id`);

ALTER TABLE `member_vouchers`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `voucher_code` (`voucher_code`),
  ADD KEY `fk_mv_member` (`member_id`),
  ADD KEY `fk_mv_catalog` (`catalog_id`),
  ADD KEY `fk_mv_transaction` (`transaction_id`);

--
-- Indeks untuk tabel `transaction_items`
--
ALTER TABLE `transaction_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_items_trans` (`transaction_id`),
  ADD KEY `fk_items_menu` (`menu_id`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `fk_users_outlet` (`outlet_id`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `categories`
--
ALTER TABLE `categories`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `ingredients`
--
ALTER TABLE `ingredients`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT untuk tabel `inventory_mutations`
--
ALTER TABLE `inventory_mutations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=43;

--
-- AUTO_INCREMENT untuk tabel `menus`
--
ALTER TABLE `menus`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT untuk tabel `outlets`
--
ALTER TABLE `outlets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT untuk tabel `outlet_stocks`
--
ALTER TABLE `outlet_stocks`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT untuk tabel `recipes_bom`
--
ALTER TABLE `recipes_bom`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT untuk tabel `transactions`
--
ALTER TABLE `transactions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT untuk tabel `transaction_items`
--
ALTER TABLE `transaction_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=26;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

ALTER TABLE `members`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

ALTER TABLE `voucher_catalog`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

ALTER TABLE `member_point_ledger`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

ALTER TABLE `member_vouchers`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

-- --------------------------------------------------------

--
-- Struktur untuk view `orders`
--
DROP TABLE IF EXISTS `orders`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `orders`  AS SELECT `transactions`.`id` AS `id`, `transactions`.`outlet_id` AS `outlet_id`, `transactions`.`cashier_id` AS `cashier_id`, `transactions`.`invoice_no` AS `invoice_no`, `transactions`.`customer_name` AS `customer_name`, `transactions`.`payment_method` AS `payment_method`, `transactions`.`total_amount` AS `total_amount`, `transactions`.`total_hpp` AS `total_hpp`, `transactions`.`cash_given` AS `cash_given`, `transactions`.`change_due` AS `change_due`, `transactions`.`transaction_status` AS `order_status`, `transactions`.`created_at` AS `created_at` FROM `transactions` ;

-- --------------------------------------------------------

--
-- Struktur untuk view `order_items`
--
DROP TABLE IF EXISTS `order_items`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `order_items`  AS SELECT `transaction_items`.`id` AS `id`, `transaction_items`.`transaction_id` AS `order_id`, `transaction_items`.`menu_id` AS `product_id`, `transaction_items`.`quantity` AS `quantity`, `transaction_items`.`unit_price` AS `unit_price`, `transaction_items`.`unit_hpp` AS `unit_hpp`, `transaction_items`.`subtotal` AS `subtotal`, `transaction_items`.`subtotal_hpp` AS `subtotal_hpp` FROM `transaction_items` ;

-- --------------------------------------------------------

--
-- Struktur untuk view `products`
--
DROP TABLE IF EXISTS `products`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `products`  AS SELECT `menus`.`id` AS `id`, `menus`.`category_id` AS `category_id`, `menus`.`code` AS `code`, `menus`.`name` AS `name`, `menus`.`description` AS `description`, `menus`.`price` AS `price`, `menus`.`image_url` AS `image_url`, `menus`.`is_active` AS `is_active`, `menus`.`created_at` AS `created_at` FROM `menus` ;

-- --------------------------------------------------------

--
-- Struktur untuk view `product_recipes`
--
DROP TABLE IF EXISTS `product_recipes`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `product_recipes`  AS SELECT `recipes_bom`.`id` AS `id`, `recipes_bom`.`menu_id` AS `product_id`, `recipes_bom`.`ingredient_id` AS `ingredient_id`, `recipes_bom`.`dosage` AS `dosage` FROM `recipes_bom` ;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `inventory_mutations`
--
ALTER TABLE `inventory_mutations`
  ADD CONSTRAINT `fk_mutations_ingredient` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_mutations_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_mutations_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `menus`
--
ALTER TABLE `menus`
  ADD CONSTRAINT `fk_menus_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `outlet_stocks`
--
ALTER TABLE `outlet_stocks`
  ADD CONSTRAINT `fk_stocks_ingredient` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_stocks_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `recipes_bom`
--
ALTER TABLE `recipes_bom`
  ADD CONSTRAINT `fk_bom_ingredient` FOREIGN KEY (`ingredient_id`) REFERENCES `ingredients` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_bom_menu` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `transactions`
--
ALTER TABLE `transactions`
  ADD CONSTRAINT `fk_trans_cashier` FOREIGN KEY (`cashier_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_trans_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_trans_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE `member_point_ledger`
  ADD CONSTRAINT `fk_ledger_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ledger_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_ledger_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

ALTER TABLE `member_vouchers`
  ADD CONSTRAINT `fk_mv_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_mv_catalog` FOREIGN KEY (`catalog_id`) REFERENCES `voucher_catalog` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_mv_transaction` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `transaction_items`
--
ALTER TABLE `transaction_items`
  ADD CONSTRAINT `fk_items_menu` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_items_trans` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `fk_users_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
