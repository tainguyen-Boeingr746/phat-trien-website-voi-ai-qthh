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
    return "https://img.vietqr.io/image/{$bank}-{$acc}-compact.png?{$query}";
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
