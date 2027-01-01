-- =====================================================================
-- MIGRASI 06: SEED FOTO MENU & PENGATURAN FRAMING KATALOG POS
--             (PRD-01 s.d. PRD-19)
-- KopiKita - MariaDB 12.3 / MySQL 8.x (Idempotent: aman dijalankan ulang)
--
-- Prasyarat:
-- - Jalankan migrasi 04_menu_images.sql terlebih dahulu agar kolom
--   image_url, image_fit, image_scale, dan image_pos_y tersedia pada
--   tabel `menus`.
-- - Jalankan migrasi 05_seed_extra_menus.sql terlebih dahulu agar menu
--   PRD-07 s.d. PRD-19 sudah tersedia pada tabel `menus`.
--
-- Catatan:
-- - Hanya memperbarui kolom image_url, image_fit, image_scale, dan
--   image_pos_y berdasarkan `code` menu tanpa mengubah kolom atau data
--   lainnya.
-- - Pastikan seluruh file gambar berada pada direktori:
--   public/uploads/menus/
-- =====================================================================

SET NAMES utf8mb4;

START TRANSACTION;

-- PRD-01: Kopi Susu Gula Aren (Es)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798805528_3fd9c73ee36d.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 60
WHERE `code` = 'PRD-01';

-- PRD-02: Caffe Latte (Hot)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798809830_5455f36805d4.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 32
WHERE `code` = 'PRD-02';

-- PRD-03: Caramel Macchiato (Es)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798809906_3a5f42c70ab2.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 20
WHERE `code` = 'PRD-03';

-- PRD-04: Americano / Long Black
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798809974_8fadf5e163bb.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 50
WHERE `code` = 'PRD-04';

-- PRD-05: Manual Brew V60 Gayo
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798810554_1e9ee907fdfa.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 10
WHERE `code` = 'PRD-05';

-- PRD-06: Butter Croissant Premium
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798810605_cd25a0836973.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 50
WHERE `code` = 'PRD-06';

-- PRD-07: Matcha Latte (Es)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798810677_41279361f6a5.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 38
WHERE `code` = 'PRD-07';

-- PRD-08: Signature Chocolate (Es)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798810722_f72173c6f2fb.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 48
WHERE `code` = 'PRD-08';

-- PRD-09: Red Velvet Latte (Es)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798810774_3b5961bb5902.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 63
WHERE `code` = 'PRD-09';

-- PRD-10: Lychee Yuzu Sparkle (Mocktail)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798810864_af678ae8cd90.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 40
WHERE `code` = 'PRD-10';

-- PRD-11: Iced Lychee Tea
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798810878_54bdb4fc4658.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 59
WHERE `code` = 'PRD-11';

-- PRD-12: Kopi Susu Pandan Aren (Es)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798810922_3972f55888fa.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 31
WHERE `code` = 'PRD-12';

-- PRD-13: Hazelnut Latte (Es)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798810992_3b141e57b1b6.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 67
WHERE `code` = 'PRD-13';

-- PRD-14: Oat Milk Latte (Es)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798811053_408380d06479.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 35
WHERE `code` = 'PRD-14';

-- PRD-15: Japanese Iced Coffee (V60)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798811085_1b49d6943bea.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 62
WHERE `code` = 'PRD-15';

-- PRD-16: Cold Brew Yuzu (Es)
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798811134_84959310331c.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 40
WHERE `code` = 'PRD-16';

-- PRD-17: Pain au Chocolat
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798811168_d5a63cb50d20.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 33
WHERE `code` = 'PRD-17';

-- PRD-18: Fudgy Brownies Slice
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798811214_3d112c396eed.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 38
WHERE `code` = 'PRD-18';

-- PRD-19: French Fries Original
UPDATE `menus`
SET `image_url` = 'public/uploads/menus/menu_1798811271_37bcab606edf.jpg',
    `image_fit` = 'cover',
    `image_scale` = 100,
    `image_pos_y` = 52
WHERE `code` = 'PRD-19';

COMMIT;
