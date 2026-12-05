-- Migration: Bảng lưu lịch sử Webhook / Transaction Sync từ VietQR.vn
-- Chống trùng lặp dựa trên transaction_id & transaction_ref_id

CREATE TABLE IF NOT EXISTS `vietqr_transactions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `transaction_id` VARCHAR(100) NOT NULL UNIQUE COMMENT 'Mã giao dịch duy nhất từ VietQR',
    `transaction_ref_id` VARCHAR(120) NULL COMMENT 'Mã tham chiếu giao dịch phía ngân hàng',
    `bank_code` VARCHAR(30) NULL COMMENT 'Mã ngân hàng (BIDV, MB, VCB...)',
    `bank_name` VARCHAR(150) NULL,
    `bank_account` VARCHAR(50) NULL,
    `user_bank_name` VARCHAR(150) NULL,
    `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `content` TEXT NULL,
    `order_id_raw` VARCHAR(100) NULL COMMENT 'Trường orderId từ payload VietQR',
    `order_code` VARCHAR(50) NULL COMMENT 'Mã đơn hàng FASTFOOD đối soát được',
    `terminal_code` VARCHAR(100) NULL,
    `sub_terminal_code` VARCHAR(100) NULL,
    `process_status` ENUM('processed', 'ignored', 'underpaid', 'order_not_found', 'error') NOT NULL DEFAULT 'processed',
    `process_note` VARCHAR(255) NULL,
    `raw_payload` LONGTEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_vietqr_order_code` (`order_code`),
    INDEX `idx_vietqr_status` (`process_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
