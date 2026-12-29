CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    outlet_id INT NULL,
    user_id INT NOT NULL,
    username VARCHAR(100) NOT NULL,
    user_role VARCHAR(50) NOT NULL,
    action_type ENUM(
        'void_transaction',
        'stock_opname',
        'stock_adjust',
        'other'
    ) NOT NULL DEFAULT 'other',
    target_table VARCHAR(100) NULL,
    target_id BIGINT NULL,
    before_data JSON NULL,
    after_data JSON NULL,
    reason TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_audit_outlet_created (outlet_id, created_at),
    INDEX idx_audit_user_created (user_id, created_at),
    INDEX idx_audit_action_created (action_type, created_at),
    INDEX idx_audit_target (target_table, target_id),

    CONSTRAINT fk_audit_outlet
        FOREIGN KEY (outlet_id)
        REFERENCES outlets(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,

    CONSTRAINT fk_audit_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS stock_opnames (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    opname_code VARCHAR(50) NOT NULL UNIQUE,
    outlet_id INT NOT NULL,
    ingredient_id INT NOT NULL,
    system_stock DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    physical_stock DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    diff_qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    diff_pct DECIMAL(12,4) NOT NULL DEFAULT 0.0000,
    cost_impact DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    reason TEXT NULL,
    created_by INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_opname_outlet_created (outlet_id, created_at),
    INDEX idx_opname_ingredient (ingredient_id),
    INDEX idx_opname_creator (created_by),

    CONSTRAINT fk_opname_outlet
        FOREIGN KEY (outlet_id)
        REFERENCES outlets(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_opname_ingredient
        FOREIGN KEY (ingredient_id)
        REFERENCES ingredients(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_opname_creator
        FOREIGN KEY (created_by)
        REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB
DEFAULT CHARSET=utf8mb4
COLLATE=utf8mb4_unicode_ci;
