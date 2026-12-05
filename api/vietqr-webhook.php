<?php
/**
 * FASTFOOD - VietQR.vn Transaction Sync Webhook (transaction-sync)
 * Chuẩn tài liệu chính thức VietQR.vn:
 *   POST /api/vietqr-webhook.php
 *   Header: Authorization: Bearer <access_token> (từ /api/vietqr-token.php)
 *   Response thành công: { "error": false, "errorReason": null, "toastMessage": "Thành công", "object": { "reftransactionid": "..." } }
 *   Response lỗi:        { "error": true,  "errorReason": "...",  "toastMessage": "...",        "object": null }
 */
require_once dirname(__DIR__) . '/config/config.php';

header('Content-Type: application/json; charset=utf-8');

function vietqrJsonSuccess(string $refTransactionId, string $toastMessage = 'Thành công'): void
{
    http_response_code(200);
    echo json_encode([
        'error'        => false,
        'errorReason'  => null,
        'toastMessage' => $toastMessage,
        'object'       => [
            'reftransactionid' => $refTransactionId,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

function vietqrJsonError(string $errorReason, string $toastMessage, int $httpCode = 400): void
{
    http_response_code($httpCode);
    echo json_encode([
        'error'        => true,
        'errorReason'  => $errorReason,
        'toastMessage' => $toastMessage,
        'object'       => null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$raw        = file_get_contents('php://input');
$method     = $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN';
$authHeader = getAuthorizationHeaderValue();

logVietQrWebhook('REQ', "Incoming $method", [
    'hasAuth' => $authHeader !== '',
    'raw'     => $raw,
]);

if ($method !== 'POST') {
    vietqrJsonError('METHOD_NOT_ALLOWED', 'Chỉ hỗ trợ phương thức POST.', 405);
}

// 1. Xác thực Bearer Token từ header Authorization: Bearer <token>
$verifyCallback = defined('VIETQR_VERIFY_CALLBACK') ? VIETQR_VERIFY_CALLBACK : true;
if ($verifyCallback) {
    if (!preg_match('/^Bearer\s+(.+)$/i', $authHeader, $m)) {
        logVietQrWebhook('401', 'Missing or invalid Authorization Bearer header');
        vietqrJsonError('INVALID_AUTH_HEADER', 'Thiếu hoặc sai định dạng header Authorization Bearer.', 401);
    }
    $tokenPayload = verifyVietQrAccessToken($m[1]);
    if ($tokenPayload === false) {
        logVietQrWebhook('401', 'Invalid or expired Bearer token');
        vietqrJsonError('INVALID_TOKEN', 'Access token không hợp lệ hoặc đã hết hạn.', 401);
    }
}

// 2. Đọc & kiểm tra Payload JSON chuẩn VietQR.vn Transaction Sync
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    logVietQrWebhook('400', 'Invalid JSON payload', ['raw' => $raw]);
    vietqrJsonError('INVALID_PAYLOAD', 'Dữ liệu JSON không hợp lệ.', 400);
}

$bankCode         = trim((string)($payload['bankCode'] ?? ''));
$bankName         = trim((string)($payload['bankName'] ?? ''));
$bankAccount      = trim((string)($payload['bankAccount'] ?? ''));
$userBankName     = trim((string)($payload['userBankName'] ?? ''));
$amount           = (float)($payload['amount'] ?? 0);
$content          = trim((string)($payload['content'] ?? ''));
$transactionId    = trim((string)($payload['transactionId'] ?? ($payload['transactionRefId'] ?? '')));
$transactionRefId = trim((string)($payload['transactionRefId'] ?? ''));
$orderIdRaw       = trim((string)($payload['orderId'] ?? ''));
$terminalCode     = trim((string)($payload['terminalCode'] ?? ''));
$subTerminalCode  = trim((string)($payload['subTerminalCode'] ?? ''));

if ($transactionId === '' || $amount <= 0) {
    logVietQrWebhook('400', 'Missing transactionId or invalid amount', $payload);
    vietqrJsonError('INVALID_TRANSACTION', 'Thiếu transactionId hoặc số tiền không hợp lệ.', 400);
}

$db = getDB();

// 3. Chống trùng lặp giao dịch (Deduplication) bằng transaction_id UNIQUE
$dedupStmt = $db->prepare("INSERT IGNORE INTO vietqr_transactions
    (transaction_id, transaction_ref_id, bank_code, bank_name, bank_account, user_bank_name, amount, content, order_id_raw, terminal_code, sub_terminal_code, process_status, raw_payload)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ignored', ?)");
$dedupStmt->execute([
    $transactionId,
    $transactionRefId ?: null,
    $bankCode ?: null,
    $bankName ?: null,
    $bankAccount ?: null,
    $userBankName ?: null,
    $amount,
    $content ?: null,
    $orderIdRaw ?: null,
    $terminalCode ?: null,
    $subTerminalCode ?: null,
    $raw,
]);

if ($dedupStmt->rowCount() === 0) {
    logVietQrWebhook('200', 'Duplicate transactionId ignored', ['transactionId' => $transactionId]);
    vietqrJsonSuccess($transactionId, 'Giao dịch đã được xử lý trước đó.');
}

$updateTxLog = function (string $status, string $note, ?string $orderCode = null) use ($db, $transactionId): void {
    $u = $db->prepare("UPDATE vietqr_transactions SET process_status = ?, process_note = ?, order_code = ? WHERE transaction_id = ?");
    $u->execute([$status, $note, $orderCode, $transactionId]);
};

// 4. Bóc tách mã đơn hàng (ưu tiên orderId -> content -> additionalData)
$orderCode = extractVietQrOrderCode($payload);
if (!$orderCode) {
    $updateTxLog('ignored', 'Không tìm thấy mã đơn hàng FFxxxx trong nội dung');
    logVietQrWebhook('200', 'Ignored: no order code', ['transactionId' => $transactionId, 'content' => $content]);
    vietqrJsonSuccess($transactionId, 'Đã nhận thông báo giao dịch (không khớp mã đơn).');
}

// 5. Đối chiếu đơn hàng trong bảng orders
$orderStmt = $db->prepare("SELECT id, total_amount, payment_status, order_status FROM orders WHERE order_code = ? LIMIT 1");
$orderStmt->execute([$orderCode]);
$order = $orderStmt->fetch();

if (!$order) {
    $updateTxLog('order_not_found', "Không tìm thấy đơn hàng $orderCode", $orderCode);
    logVietQrWebhook('400', "Order $orderCode not found", ['transactionId' => $transactionId, 'orderCode' => $orderCode]);
    vietqrJsonError('ORDER_NOT_FOUND', "Không tìm thấy đơn hàng $orderCode.", 404);
}

if (in_array(strtolower((string)$order['payment_status']), ['completed', 'paid'], true)) {
    $updateTxLog('processed', 'Đơn hàng đã được thanh toán trước đó', $orderCode);
    logVietQrWebhook('200', 'Order already paid', ['transactionId' => $transactionId, 'orderCode' => $orderCode]);
    vietqrJsonSuccess($transactionId, 'Đơn hàng đã được thanh toán trước đó.');
}

$expectedAmount = (float)$order['total_amount'];
if ($amount < $expectedAmount) {
    $note = "Số tiền nhận ($amount) nhỏ hơn giá trị đơn hàng ($expectedAmount)";
    $updateTxLog('underpaid', $note, $orderCode);
    logVietQrWebhook('400', $note, ['transactionId' => $transactionId, 'orderCode' => $orderCode]);
    vietqrJsonError('INSUFFICIENT_AMOUNT', $note, 400);
}

// 6. Cập nhật đơn hàng & trạng thái thanh toán trong Transaction
$db->beginTransaction();
try {
    $upOrder = $db->prepare("UPDATE orders
                             SET payment_status = 'completed',
                                 order_status = CASE WHEN order_status IN ('awaiting_payment', 'pending', 'placed') THEN 'preparing' ELSE order_status END,
                                 confirmed_at = COALESCE(confirmed_at, NOW()),
                                 updated_at = NOW()
                             WHERE order_code = ?");
    $upOrder->execute([$orderCode]);

    $upPayment = $db->prepare("UPDATE realtime_payments
                               SET status = 'completed',
                                   provider_transaction_id = ?,
                                   paid_at = NOW(),
                                   updated_at = NOW()
                               WHERE order_code = ?");
    $upPayment->execute([$transactionId, $orderCode]);

    $upRt = $db->prepare("UPDATE realtime_orders
                          SET status = CASE WHEN status IN ('awaiting_payment', 'pending') THEN 'preparing' ELSE status END,
                              updated_at = NOW()
                          WHERE order_code = ?");
    $upRt->execute([$orderCode]);

    $updateTxLog('processed', "Xác nhận thanh toán VietQR ($amount VND)", $orderCode);

    $db->commit();
    logVietQrWebhook('200', 'Payment confirmed via VietQR', [
        'transactionId' => $transactionId,
        'orderCode'     => $orderCode,
        'amount'        => $amount,
    ]);

    vietqrJsonSuccess($transactionId, 'Thành công');
} catch (Exception $e) {
    $db->rollBack();
    $updateTxLog('error', $e->getMessage(), $orderCode);
    logVietQrWebhook('500', 'DB transaction failed', ['transactionId' => $transactionId, 'error' => $e->getMessage()]);
    vietqrJsonError('INTERNAL_ERROR', 'Lỗi cập nhật cơ sở dữ liệu.', 500);
}
