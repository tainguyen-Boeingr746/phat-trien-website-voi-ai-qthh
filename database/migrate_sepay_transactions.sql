-- Migration: Bảng lưu lịch sử Webhook SePay & Chống trùng lặp giao dịch (Deduplication)
-- Chuẩn SePay Webhooks: https://developer.sepay.vn/vi/sepay-webhooks

CREATE TABLE IF NOT EXISTS `sepay_transactions` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `sepay_id` BIGINT UNSIGNED NOT NULL UNIQUE COMMENT 'ID giao dịch duy nhất từ SePay',
    `gateway` VARCHAR(50) NULL COMMENT 'Ngân hàng (BIDV, Vietcombank, MBBank...)',
    `transaction_date` DATETIME NULL COMMENT 'Thời gian giao dịch phía ngân hàng',
    `account_number` VARCHAR(50) NULL COMMENT 'Số tài khoản ngân hàng',
    `sub_account` VARCHAR(50) NULL COMMENT 'Tài khoản ảo VA nếu có',
    `code` VARCHAR(50) NULL COMMENT 'Mã thanh toán SePay bóc tách',
    `content` TEXT NULL COMMENT 'Nội dung chuyển khoản',
    `transfer_type` VARCHAR(10) NOT NULL DEFAULT 'in' COMMENT 'in hoặc out',
    `description` TEXT NULL COMMENT 'Mô tả chi tiết từ ngân hàng',
    `transfer_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Số tiền giao dịch',
    `accumulated` DECIMAL(15,2) NOT NULL DEFAULT 0.00 COMMENT 'Số dư sau giao dịch',
    `reference_code` VARCHAR(100) NULL COMMENT 'Mã tham chiếu ngân hàng',
    `order_code` VARCHAR(50) NULL COMMENT 'Mã đơn hàng đối soát được (FFxxxx)',
    `process_status` ENUM('processed', 'ignored', 'underpaid', 'order_not_found', 'error') NOT NULL DEFAULT 'processed',
    `process_note` VARCHAR(255) NULL,
    `raw_payload` LONGTEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_order_code` (`order_code`),
    INDEX `idx_process_status` (`process_status`),
    INDEX `idx_transaction_date` (`transaction_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
