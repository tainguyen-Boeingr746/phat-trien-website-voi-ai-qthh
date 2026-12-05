<?php
/**
 * FASTFOOD - VietQR Quick Link & VietQR.vn Transaction Sync Helper
 * Tuân thủ chuẩn tài liệu chính thức của VietQR:
 * - Quick Link (vietqr.io): https://img.vietqr.io/image/<BANK_ID>-<ACCOUNT_NO>-<TEMPLATE>.svg
 * - Callback Transaction Sync (vietqr.vn): /api/vietqr-token.php + /api/vietqr-webhook.php
 */

/**
 * Bảng ánh xạ mã viết tắt NAPAS phổ biến sang mã BIN chuẩn NHNN
 */
function resolveVietQrBankId(string $bankCode): string
{
    $code = strtoupper(trim($bankCode));
    if (preg_match('/^\d{6}$/', $code)) {
        return $code;
    }
    $bins = [
        'VCB'         => '970436',
        'VIETCOMBANK' => '970436',
        'ICB'         => '970415',
        'VIETINBANK'  => '970415',
        'BIDV'        => '970418',
        'VBA'         => '970405',
        'AGRIBANK'    => '970405',
        'MB'          => '970422',
        'MBBANK'      => '970422',
        'TCB'         => '970407',
        'TECHCOMBANK' => '970407',
        'ACB'         => '970416',
        'VPB'         => '970432',
        'VPBANK'      => '970432',
        'TPB'         => '970423',
        'TPBANK'      => '970423',
        'STB'         => '970403',
        'SACOMBANK'   => '970403',
        'VIB'         => '970441',
        'HDB'         => '970437',
        'HDBANK'      => '970437',
        'OCB'         => '970448',
        'MSB'         => '970426',
        'SHB'         => '970443',
        'EIB'         => '970431',
        'EXIMBANK'    => '970431',
    ];
    return $bins[$code] ?? $code;
}

/**
 * Tạo URL Quick Link chuẩn VietQR (`img.vietqr.io`, khuyến nghị SVG-first)
 * Template hỗ trợ: compact2, compact, qr_only, print, payos
 */
function buildVietQrUrl(string $orderCode, float $amount, ?string $template = null, ?string $ext = null): string
{
    $bankId      = resolveVietQrBankId(VIETQR_BANK_CODE);
    $accountNo   = trim(VIETQR_ACCOUNT_NUMBER);
    $tpl         = $template ?: (defined('VIETQR_TEMPLATE') ? VIETQR_TEMPLATE : 'compact2');
    $format      = strtolower($ext ?: (defined('VIETQR_IMAGE_EXT') ? VIETQR_IMAGE_EXT : 'svg'));
    if (!in_array($format, ['svg', 'png'], true)) {
        $format = 'svg';
    }

    $query = http_build_query([
        'amount'      => (int)round($amount),
        'addInfo'     => strtoupper(trim($orderCode)),
        'accountName' => VIETQR_ACCOUNT_NAME,
    ]);

    return "https://img.vietqr.io/image/{$bankId}-{$accountNo}-{$tpl}.{$format}?{$query}";
}

/**
 * Base64URL encode / decode cho JWT-style HMAC token
 */
function vietqrBase64UrlEncode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function vietqrBase64UrlDecode(string $data): string|false
{
    $pad = strlen($data) % 4;
    if ($pad > 0) {
        $data .= str_repeat('=', 4 - $pad);
    }
    return base64_decode(strtr($data, '-_', '+/'), true);
}

/**
 * Sinh Access Token cho API token_generate (theo chuẩn VietQR.vn Callback)
 */
function generateVietQrAccessToken(string $username, int $ttlSeconds = 300): string
{
    $header  = vietqrBase64UrlEncode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $now     = time();
    $payload = vietqrBase64UrlEncode(json_encode([
        'sub' => $username,
        'iat' => $now,
        'exp' => $now + $ttlSeconds,
        'iss' => 'fastfood-vietqr',
    ]));
    $sig = vietqrBase64UrlEncode(hash_hmac('sha256', "$header.$payload", VIETQR_TOKEN_SECRET, true));
    return "$header.$payload.$sig";
}

/**
 * Xác thực Bearer Access Token từ header Authorization: Bearer <token>
 */
function verifyVietQrAccessToken(string $token): array|false
{
    $parts = explode('.', trim($token));
    if (count($parts) !== 3) {
        return false;
    }
    [$headerB64, $payloadB64, $sigB64] = $parts;
    $expectedSig = vietqrBase64UrlEncode(hash_hmac('sha256', "$headerB64.$payloadB64", VIETQR_TOKEN_SECRET, true));
    if (!hash_equals($expectedSig, $sigB64)) {
        return false;
    }
    $payloadJson = vietqrBase64UrlDecode($payloadB64);
    if ($payloadJson === false) {
        return false;
    }
    $payload = json_decode($payloadJson, true);
    if (!is_array($payload) || empty($payload['exp']) || time() > (int)$payload['exp']) {
        return false;
    }
    return $payload;
}

/**
 * Lấy header Authorization từ Apache / Nginx / PHP
 */
function getAuthorizationHeaderValue(): string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $k => $v) {
            if (strcasecmp((string)$k, 'Authorization') === 0) {
                return trim((string)$v);
            }
        }
    }
    return trim((string)$header);
}

/**
 * Bóc tách mã đơn hàng FASTFOOD từ payload VietQR.vn (orderId -> content -> additionalData)
 */
function extractVietQrOrderCode(array $payload): ?string
{
    $candidates = [
        strtoupper(trim((string)($payload['orderId'] ?? ''))),
        strtoupper(trim((string)($payload['content'] ?? ''))),
    ];

    if (!empty($payload['additionalData']) && is_array($payload['additionalData'])) {
        foreach ($payload['additionalData'] as $item) {
            if (is_string($item)) {
                $candidates[] = strtoupper(trim($item));
            } elseif (is_array($item)) {
                $candidates[] = strtoupper(trim((string)($item['value'] ?? $item['orderId'] ?? '')));
            }
        }
    }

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
 * Ghi log hoạt động Callback / Webhook VietQR
 */
function logVietQrWebhook(string $level, string $message, array $context = []): void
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
    @file_put_contents($logDir . '/vietqr_webhook.log', $entry, FILE_APPEND);
}
