<?php
/**
 * FASTFOOD - SePay Payment & Webhook Helper
 * Tuân thủ chuẩn tài liệu chính thức: https://developer.sepay.vn/vi/sepay-webhooks
 */

/**
 * Tạo URL ảnh VietQR chuẩn SePay
 */
function buildSepayQrUrl(string $orderCode, float $amount, string $template = 'compact'): string
{
    $params = [
        'acc'      => SEPAY_ACCOUNT_NUMBER,
        'bank'     => SEPAY_BANK_CODE,
        'amount'   => (int)round($amount),
        'des'      => strtoupper(trim($orderCode)),
        'template' => $template,
    ];
    return 'https://qr.sepay.vn/img?' . http_build_query($params);
}

/**
 * URL dự phòng từ img.vietqr.io (trong trường hợp qr.sepay.vn chậm/lỗi)
 */
function buildVietQrFallbackUrl(string $orderCode, float $amount): string
{
    $bank = urlencode(SEPAY_BANK_CODE);
    $acc  = urlencode(SEPAY_ACCOUNT_NUMBER);
    $query = http_build_query([
        'amount'      => (int)round($amount),
        'addInfo'     => strtoupper(trim($orderCode)),
        'accountName' => SEPAY_ACCOUNT_NAME,
    ]);
    return "https://img.vietqr.io/image/{$bank}-{$acc}-compact2.png?{$query}";
}

/**
 * Đảm bảo bảng sepay_transactions tồn tại để chống trùng lặp giao dịch Webhook
 */
function ensureSepayTransactionsTable(PDO $db): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $db->exec("CREATE TABLE IF NOT EXISTS `sepay_transactions` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $checked = true;
}

/**
 * Lấy token chứng thực từ Header (Authorization: Apikey <KEY> | Bearer <KEY> | X-Api-Key)
 */
function extractSepayWebhookToken(): string
{
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';

    if ($authHeader === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp((string)$k, 'Authorization') === 0) {
                $authHeader = (string)$v;
                break;
            }
            if (strcasecmp((string)$k, 'X-Api-Key') === 0) {
                return trim((string)$v);
            }
        }
    }

    if ($authHeader !== '') {
        if (preg_match('/^(?:Apikey|Bearer)\s+(.+)$/i', trim($authHeader), $m)) {
            return trim($m[1]);
        }
        return trim($authHeader);
    }

    return trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
}

/**
 * Bóc tách mã đơn hàng FASTFOOD từ payload SePay (ưu tiên trường `code`, sau đó `content` và `description`)
 */
function extractSepayOrderCode(array $payload): ?string
{
    $candidates = [
        strtoupper(trim((string)($payload['code'] ?? ''))),
        strtoupper(trim((string)($payload['content'] ?? ''))),
        strtoupper(trim((string)($payload['description'] ?? ''))),
    ];

    foreach ($candidates as $text) {
        if ($text === '') {
            continue;
        }
        if (preg_match('/FF(?:-\d{8}-\d{4}|-[A-Z0-9]{6,8}|\d{4})/', $text, $matches)) {
            return $matches[0];
        }
    }

    return null;
}

/**
 * Ghi log hoạt động Webhook SePay
 */
function logSepayWebhook(string $level, string $message, array $context = []): void
{
    $logDir = ROOT_PATH . '/logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0777, true);
    }
    $entry = sprintf(
        "[%s] [%s] %s | %s\n",
        date('Y-m-d H:i:s'),
        $level,
        $message,
        json_encode($context, JSON_UNESCAPED_UNICODE)
    );
    @file_put_contents($logDir . '/sepay_webhook.log', $entry, FILE_APPEND);
}
