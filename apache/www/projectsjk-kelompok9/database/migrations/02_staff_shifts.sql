CREATE TABLE IF NOT EXISTS `staff_shifts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `outlet_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `shift_date` DATE NOT NULL,
    `shift_type` ENUM('pagi', 'siang', 'malam', 'full') NOT NULL,
    `start_time` TIME NOT NULL,
    `end_time` TIME NOT NULL,
    `status` ENUM('scheduled', 'checked_in', 'completed', 'absent') NOT NULL DEFAULT 'scheduled',
    `check_in_at` DATETIME NULL,
    `check_out_at` DATETIME NULL,
    `notes` VARCHAR(255) NULL,
    `created_by` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_staff_shifts_outlet_date` (`outlet_id`, `shift_date`),
    INDEX `idx_staff_shifts_user_date` (`user_id`, `shift_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed roster untuk minggu berjalan. Username dan role merujuk schema_mysql.sql.
INSERT INTO `staff_shifts`
    (`outlet_id`, `user_id`, `shift_date`, `shift_type`, `start_time`, `end_time`, `created_by`, `notes`)
SELECT
    (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1),
    (SELECT `id` FROM `users` WHERE `username` = 'manager1' LIMIT 1),
    DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 0 DAY),
    'pagi', '08:00:00', '14:00:00',
    (SELECT `id` FROM `users` WHERE `username` = 'manager1' LIMIT 1),
    'Seed roster mingguan'
WHERE EXISTS (
    SELECT 1 FROM `outlets` WHERE `code` = 'OUT-01' AND `is_active` = 1
)
AND EXISTS (
    SELECT 1 FROM `users`
    WHERE `username` = 'manager1' AND `role` = 'manager' AND `is_active` = 1
)
AND NOT EXISTS (
    SELECT 1 FROM `staff_shifts`
    WHERE `outlet_id` = (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1)
      AND `user_id` = (SELECT `id` FROM `users` WHERE `username` = 'manager1' LIMIT 1)
      AND `shift_date` = DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)
      AND `shift_type` = 'pagi' AND `start_time` = '08:00:00' AND `end_time` = '14:00:00'
);

INSERT INTO `staff_shifts`
    (`outlet_id`, `user_id`, `shift_date`, `shift_type`, `start_time`, `end_time`, `created_by`, `notes`)
SELECT
    (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1),
    (SELECT `id` FROM `users` WHERE `username` = 'kasir1' LIMIT 1),
    DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 1 DAY),
    'siang', '14:00:00', '20:00:00',
    (SELECT `id` FROM `users` WHERE `username` = 'manager1' LIMIT 1),
    'Seed roster mingguan'
WHERE EXISTS (
    SELECT 1 FROM `outlets` WHERE `code` = 'OUT-01' AND `is_active` = 1
)
AND EXISTS (
    SELECT 1 FROM `users`
    WHERE `username` = 'kasir1' AND `role` = 'cashier' AND `is_active` = 1
      AND `outlet_id` = (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1)
)
AND EXISTS (
    SELECT 1 FROM `users`
    WHERE `username` = 'manager1' AND `role` = 'manager' AND `is_active` = 1
)
AND NOT EXISTS (
    SELECT 1 FROM `staff_shifts`
    WHERE `outlet_id` = (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1)
      AND `user_id` = (SELECT `id` FROM `users` WHERE `username` = 'kasir1' LIMIT 1)
      AND `shift_date` = DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 1 DAY)
      AND `shift_type` = 'siang' AND `start_time` = '14:00:00' AND `end_time` = '20:00:00'
);

INSERT INTO `staff_shifts`
    (`outlet_id`, `user_id`, `shift_date`, `shift_type`, `start_time`, `end_time`, `created_by`, `notes`)
SELECT
    (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1),
    (SELECT `id` FROM `users` WHERE `username` = 'barista1' LIMIT 1),
    DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 2 DAY),
    'pagi', '08:00:00', '14:00:00',
    (SELECT `id` FROM `users` WHERE `username` = 'manager1' LIMIT 1),
    'Seed roster mingguan'
WHERE EXISTS (
    SELECT 1 FROM `outlets` WHERE `code` = 'OUT-01' AND `is_active` = 1
)
AND EXISTS (
    SELECT 1 FROM `users`
    WHERE `username` = 'barista1' AND `role` = 'barista' AND `is_active` = 1
      AND `outlet_id` = (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1)
)
AND EXISTS (
    SELECT 1 FROM `users`
    WHERE `username` = 'manager1' AND `role` = 'manager' AND `is_active` = 1
)
AND NOT EXISTS (
    SELECT 1 FROM `staff_shifts`
    WHERE `outlet_id` = (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1)
      AND `user_id` = (SELECT `id` FROM `users` WHERE `username` = 'barista1' LIMIT 1)
      AND `shift_date` = DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 2 DAY)
      AND `shift_type` = 'pagi' AND `start_time` = '08:00:00' AND `end_time` = '14:00:00'
);

INSERT INTO `staff_shifts`
    (`outlet_id`, `user_id`, `shift_date`, `shift_type`, `start_time`, `end_time`, `created_by`, `notes`)
SELECT
    (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1),
    (SELECT `id` FROM `users` WHERE `username` = 'gudang1' LIMIT 1),
    DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 3 DAY),
    'siang', '12:00:00', '18:00:00',
    (SELECT `id` FROM `users` WHERE `username` = 'manager1' LIMIT 1),
    'Seed roster mingguan'
WHERE EXISTS (
    SELECT 1 FROM `outlets` WHERE `code` = 'OUT-01' AND `is_active` = 1
)
AND EXISTS (
    SELECT 1 FROM `users`
    WHERE `username` = 'gudang1' AND `role` = 'warehouse' AND `is_active` = 1
      AND `outlet_id` = (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1)
)
AND EXISTS (
    SELECT 1 FROM `users`
    WHERE `username` = 'manager1' AND `role` = 'manager' AND `is_active` = 1
)
AND NOT EXISTS (
    SELECT 1 FROM `staff_shifts`
    WHERE `outlet_id` = (SELECT `id` FROM `outlets` WHERE `code` = 'OUT-01' LIMIT 1)
      AND `user_id` = (SELECT `id` FROM `users` WHERE `username` = 'gudang1' LIMIT 1)
      AND `shift_date` = DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 3 DAY)
      AND `shift_type` = 'siang' AND `start_time` = '12:00:00' AND `end_time` = '18:00:00'
);
