<?php
namespace FastFood\Controllers;

use FastFood\Config\Database;
use FastFood\Config\VietQrConfig;
use FastFood\Constants\HttpStatusCodes;

/**
 * Payment & VietQR Controller
 */
class PaymentController extends BaseController {
    public function getPaymentStatus(string $orderCode): void {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT order_code, payment_method, status, amount, qr_url, paid_at FROM realtime_payments WHERE order_code = ? LIMIT 1");
        $stmt->execute([$orderCode]);
        $payment = $stmt->fetch();

        if (!$payment) {
            $this->sendError('Không tìm thấy thông tin thanh toán cho đơn hàng này.', HttpStatusCodes::NOT_FOUND);
        }

        $this->sendSuccess('Lấy trạng thái thanh toán thành công!', $payment);
    }

    public function createVietQr(): void {
        $body = $this->getJsonBody();
        $orderCode = trim($body['orderCode'] ?? '');
        $amount = (int)($body['amount'] ?? 0);

        if (!$orderCode || $amount <= 0) {
            $this->sendError('Mã đơn hoặc số tiền không hợp lệ.', HttpStatusCodes::BAD_REQUEST);
        }

        $qrUrl = VietQrConfig::getQrUrl($orderCode, $amount);
        $this->sendSuccess('Tạo mã VietQR thành công!', [
            'orderCode'     => $orderCode,
            'amount'        => $amount,
            'qrUrl'         => $qrUrl,
            'bank'          => VietQrConfig::getBankCode(),
            'accountNumber' => VietQrConfig::getAccountNumber(),
            'accountName'   => VietQrConfig::getAccountName(),
        ]);
    }

    public function handleVietQrWebhook(): void {
        $raw = file_get_contents('php://input');
        $body = json_decode($raw, true) ?: [];

        $content       = trim((string)($body['orderId'] ?? ($body['content'] ?? '')));
        $amount        = (float)($body['amount'] ?? 0);
        $transactionId = trim((string)($body['transactionId'] ?? ($body['transactionRefId'] ?? '')));

        if (!$content || $amount <= 0) {
            $this->sendError('Dữ liệu webhook VietQR không hợp lệ.', HttpStatusCodes::BAD_REQUEST);
        }

        if (preg_match('/(FF(?:-\d{8}-\d{4}|-[A-Z0-9]{6,8}|\d{4}))/i', $content, $matches)) {
            $orderCode = strtoupper($matches[1]);
            $db = Database::getConnection();

            $stmt = $db->prepare("UPDATE orders SET payment_status = 'completed', order_status = CASE WHEN order_status IN ('awaiting_payment', 'pending', 'placed') THEN 'preparing' ELSE order_status END, confirmed_at = COALESCE(confirmed_at, NOW()), updated_at = NOW() WHERE order_code = ?");
            $stmt->execute([$orderCode]);

            $pStmt = $db->prepare("UPDATE realtime_payments SET status = 'completed', provider_transaction_id = ?, paid_at = NOW(), updated_at = NOW() WHERE order_code = ?");
            $pStmt->execute([$transactionId, $orderCode]);

            $rStmt = $db->prepare("UPDATE realtime_orders SET status = CASE WHEN status IN ('awaiting_payment', 'pending', 'placed') THEN 'preparing' ELSE status END, updated_at = NOW() WHERE order_code = ?");
            $rStmt->execute([$orderCode]);

            $this->sendSuccess('Xử lý webhook VietQR thành công!', ['orderCode' => $orderCode]);
        }

        $this->sendSuccess('Đã nhận callback VietQR nhưng không khớp mã đơn hàng.');
    }
}
