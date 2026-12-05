<?php
/**
 * FASTFOOD - API Cấp Token cho VietQR.vn Callback (token_generate)
 * Chuẩn tài liệu VietQR.vn:
 *   POST /api/vietqr-token.php
 *   Header: Authorization: Basic base64(VIETQR_BASIC_USER:VIETQR_BASIC_PASS)
 *   Response: { "access_token": "...", "token_type": "Bearer", "expires_in": 300 }
 */
require_once dirname(__DIR__) . '/config/config.php';

header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'error'        => true,
        'errorReason'  => 'METHOD_NOT_ALLOWED',
        'toastMessage' => 'Chỉ hỗ trợ phương thức POST.',
        'object'       => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// Lấy thông tin Basic Auth
$user = $_SERVER['PHP_AUTH_USER'] ?? '';
$pass = $_SERVER['PHP_AUTH_PW'] ?? '';

if ($user === '' && $pass === '') {
    $authHeader = getAuthorizationHeaderValue();
    if (preg_match('/^Basic\s+(.+)$/i', $authHeader, $m)) {
        $decoded = base64_decode($m[1], true);
        if ($decoded !== false && strpos($decoded, ':') !== false) {
            [$user, $pass] = explode(':', $decoded, 2);
        }
    }
}

$expectedUser = defined('VIETQR_BASIC_USER') ? (string)VIETQR_BASIC_USER : '';
$expectedPass = defined('VIETQR_BASIC_PASS') ? (string)VIETQR_BASIC_PASS : '';

if ($user === '' || $pass === '' || !hash_equals($expectedUser, $user) || !hash_equals($expectedPass, $pass)) {
    logVietQrWebhook('401', 'Token generate failed: invalid Basic credentials', ['user' => $user]);
    http_response_code(401);
    echo json_encode([
        'error'        => true,
        'errorReason'  => 'INVALID_CREDENTIALS',
        'toastMessage' => 'Sai thông tin xác thực Basic Auth.',
        'object'       => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$ttl         = 300;
$accessToken = generateVietQrAccessToken($user, $ttl);

logVietQrWebhook('200', 'Token generated', ['user' => $user, 'expires_in' => $ttl]);

http_response_code(200);
echo json_encode([
    'access_token' => $accessToken,
    'token_type'   => 'Bearer',
    'expires_in'   => $ttl,
], JSON_UNESCAPED_UNICODE);
