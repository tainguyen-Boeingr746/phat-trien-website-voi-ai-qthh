<?php
/**
 * FASTFOOD - SePay Webhook Endpoint
 * Tuân thủ chuẩn tài liệu chính thức: https://developer.sepay.vn/vi/sepay-webhooks
 * - Response Contract: HTTP 200 + JSON {"success": true} trong < 30s
 * - Deduplication: Chống trùng lặp dựa trên `id` duy nhất của SePay (bảng sepay_transactions)
 * - Authentication: Hỗ trợ chế độ Không chứng thực hoặc API Key (Authorization: Apikey <KEY>)
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/response.php';

$raw           = file_get_contents('php://input');
$method        = $_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN';
$incomingToken = extractSepayWebhookToken();

logSepayWebhook('REQ', "Incoming $method", [
    'hasToken' => $incomingToken !== '',
    'raw'      => $raw,
]);

if ($method !== 'POST') {
    jsonError('Method Not Allowed.', 405);
}

// 1. Chứng thực Webhook (Authentication)
$requireAuth   = defined('SEPAY_WEBHOOK_AUTH') && SEPAY_WEBHOOK_AUTH === true;
$configuredKey = defined('SEPAY_API_KEY') ? trim((string)SEPAY_API_KEY) : '';

if ($requireAuth && $configuredKey !== '') {
    if ($incomingToken === '' || !hash_equals($configuredKey, $incomingToken)) {
        logSepayWebhook('401', 'Unauthorized webhook request', ['hasToken' => $incomingToken !== '']);
        jsonError('Unauthorized: Invalid SePay API Key.', 401);
    }
} elseif ($incomingToken !== '' && $configuredKey !== '' && !hash_equals($configuredKey, $incomingToken)) {
    logSepayWebhook('401', 'Invalid incoming API Key', ['hasToken' => true]);
    jsonError('Unauthorized: Invalid SePay API Key.', 401);
}

// 2. Đọc & kiểm tra JSON Payload chuẩn SePay
$payload = json_decode($raw, true);
if (!is_array($payload) || empty($payload['id'])) {
    logSepayWebhook('400', 'Invalid SePay JSON payload', ['raw' => $raw]);
    jsonError('Invalid JSON payload.', 400);
}

$sepayId         = (int)$payload['id'];
$gateway         = trim((string)($payload['gateway'] ?? ''));
$transactionDate = trim((string)($payload['transactionDate'] ?? ''));
$accountNumber   = trim((string)($payload['accountNumber'] ?? ''));
$subAccount      = trim((string)($payload['subAccount'] ?? ''));
$codeField       = trim((string)($payload['code'] ?? ''));
$content         = trim((string)($payload['content'] ?? ''));
$transferType    = strtolower(trim((string)($payload['transferType'] ?? '')));
$description     = trim((string)($payload['description'] ?? ''));
$transferAmount  = (float)($payload['transferAmount'] ?? 0);
$accumulated     = (float)($payload['accumulated'] ?? 0);
$referenceCode   = trim((string)($payload['referenceCode'] ?? ''));

$db = getDB();
ensureSepayTransactionsTable($db);

// 3. Chống trùng lặp giao dịch (Deduplication) theo trường `id` của SePay
$txDateDb = ($transactionDate !== '' && strtotime($transactionDate) !== false)
    ? date('Y-m-d H:i:s', strtotime($transactionDate))
    : null;

$dedupStmt = $db->prepare("INSERT IGNORE INTO sepay_transactions
    (sepay_id, gateway, transaction_date, account_number, sub_account, code, content, transfer_type, description, transfer_amount, accumulated, reference_code, process_status, raw_payload)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ignored', ?)");
$dedupStmt->execute([
    $sepayId,
    $gateway,
    $txDateDb,
    $accountNumber,
    $subAccount,
    $codeField ?: null,
    $content,
    $transferType ?: 'in',
    $description,
    $transferAmount,
    $accumulated,
    $referenceCode ?: null,
    $raw,
]);

if ($dedupStmt->rowCount() === 0) {
    logSepayWebhook('200', 'Duplicate sepay_id ignored', ['sepayId' => $sepayId]);
    jsonSuccess('Duplicate transaction ignored.', [
        'sepayId'   => $sepayId,
        'duplicate' => true,
    ]);
}

// Helper cập nhật kết quả xử lý vào sepay_transactions
$updateTxLog = function (string $status, string $note, ?string $orderCode = null) use ($db, $sepayId): void {
    $u = $db->prepare("UPDATE sepay_transactions SET process_status = ?, process_note = ?, order_code = ? WHERE sepay_id = ?");
    $u->execute([$status, $note, $orderCode, $sepayId]);
};

// 4. Chỉ xử lý giao dịch tiền vào (`transferType === 'in'`)
if ($transferType !== 'in' || $transferAmount <= 0) {
    $updateTxLog('ignored', "Skipped non-incoming or zero amount ($transferType / $transferAmount)");
    logSepayWebhook('200', 'Ignored non-incoming transaction', ['sepayId' => $sepayId, 'transferType' => $transferType]);
    jsonSuccess('Ignored non-incoming transaction.', ['sepayId' => $sepayId, 'ignored' => true]);
}

// 5. Đối chiếu tài khoản nhận tiền cấu hình trong .env (hỗ trợ cả accountNumber & subAccount VA)
$expectedAcc = defined('SEPAY_ACCOUNT_NUMBER') ? trim((string)SEPAY_ACCOUNT_NUMBER) : '';
if ($expectedAcc !== '' && ($accountNumber !== '' || $subAccount !== '')) {
    if (strcasecmp($accountNumber, $expectedAcc) !== 0 && strcasecmp($subAccount, $expectedAcc) !== 0) {
        $updateTxLog('ignored', "Account mismatch: $accountNumber / $subAccount != $expectedAcc");
        logSepayWebhook('200', 'Ignored: account mismatch', ['sepayId' => $sepayId, 'accountNumber' => $accountNumber, 'subAccount' => $subAccount]);
        jsonSuccess('Account mismatch ignored.', ['sepayId' => $sepayId, 'ignored' => true]);
    }
}

// 6. Bóc tách mã đơn hàng từ `code`, `content`, `description`
$orderCode = extractSepayOrderCode($payload);
if (!$orderCode) {
    $updateTxLog('ignored', 'No FASTFOOD order code found in transfer content');
    logSepayWebhook('200', 'Ignored: no order code', ['sepayId' => $sepayId, 'content' => $content]);
    jsonSuccess('No matching order code in content.', ['sepayId' => $sepayId, 'ignored' => true]);
}

// 7. Tìm đơn hàng và đối soát số tiền
$orderStmt = $db->prepare("SELECT id, total_amount, payment_status, order_status FROM orders WHERE order_code = ? LIMIT 1");
$orderStmt->execute([$orderCode]);
$order = $orderStmt->fetch();

if (!$order) {
    $updateTxLog('order_not_found', "Order $orderCode not found", $orderCode);
    logSepayWebhook('200', "Order $orderCode not found", ['sepayId' => $sepayId, 'orderCode' => $orderCode]);
    jsonSuccess("Order $orderCode not found.", [
        'sepayId'   => $sepayId,
        'orderCode' => $orderCode,
        'processed' => false,
    ]);
}

if (in_array(strtolower((string)$order['payment_status']), ['completed', 'paid'], true)) {
    $updateTxLog('processed', 'Order was already paid previously', $orderCode);
    logSepayWebhook('200', 'Order already paid', ['sepayId' => $sepayId, 'orderCode' => $orderCode]);
    jsonSuccess("Order $orderCode already paid.", [
        'sepayId'     => $sepayId,
        'orderCode'   => $orderCode,
        'alreadyPaid' => true,
    ]);
}

$expectedAmount = (float)$order['total_amount'];
if ($transferAmount < $expectedAmount) {
    $note = "Underpaid: received $transferAmount / expected $expectedAmount";
    $updateTxLog('underpaid', $note, $orderCode);
    logSepayWebhook('200', $note, ['sepayId' => $sepayId, 'orderCode' => $orderCode]);
    jsonSuccess($note, [
        'sepayId'   => $sepayId,
        'orderCode' => $orderCode,
        'processed' => false,
        'underpaid' => true,
    ]);
}

// 8. Cập nhật trạng thái thanh toán & đơn hàng trong Transaction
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
    $upPayment->execute([(string)$sepayId, $orderCode]);

    $upRt = $db->prepare("UPDATE realtime_orders
                          SET status = CASE WHEN status IN ('awaiting_payment', 'pending', 'placed') THEN 'preparing' ELSE status END,
                              updated_at = NOW()
                          WHERE order_code = ?");
    $upRt->execute([$orderCode]);

    $updateTxLog('processed', "Payment confirmed ($transferAmount VND)", $orderCode);

    $db->commit();
    logSepayWebhook('200', 'Payment confirmed', [
        'sepayId'   => $sepayId,
        'orderCode' => $orderCode,
        'amount'    => $transferAmount,
    ]);

    jsonSuccess('Xác nhận thanh toán SePay thành công!', [
        'sepayId'   => $sepayId,
        'orderCode' => $orderCode,
        'amount'    => $transferAmount,
        'processed' => true,
    ]);
} catch (Exception $e) {
    $db->rollBack();
    $updateTxLog('error', $e->getMessage(), $orderCode);
    logSepayWebhook('500', 'DB transaction failed', ['sepayId' => $sepayId, 'error' => $e->getMessage()]);
    jsonError('Internal Server Error: ' . $e->getMessage(), 500);
}
