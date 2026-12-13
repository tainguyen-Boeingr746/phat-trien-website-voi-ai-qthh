<?php
namespace FastFood\Controllers;

use FastFood\Config\Database;
use FastFood\Config\SepayConfig;
use FastFood\Constants\HttpStatusCodes;

/**
 * Payment & SePay Controller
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

    public function createSepayQr(): void {
        $body = $this->getJsonBody();
        $orderCode = trim($body['orderCode'] ?? '');
        $amount = (int)($body['amount'] ?? 0);

        if (!$orderCode || $amount <= 0) {
            $this->sendError('Mã đơn hoặc số tiền không hợp lệ.', HttpStatusCodes::BAD_REQUEST);
        }

        $qrUrl = SepayConfig::getQrUrl($orderCode, $amount);
        $this->sendSuccess('Tạo mã SePay VietQR thành công!', [
            'orderCode'     => $orderCode,
            'amount'        => $amount,
            'qrUrl'         => $qrUrl,
            'bank'          => SepayConfig::getBankCode(),
            'accountNumber' => SepayConfig::getAccountNumber(),
            'accountName'   => SepayConfig::getAccountName(),
        ]);
    }

    public function handleWebhook(): void {
        require dirname(__DIR__, 3) . '/api/sepay-webhook.php';
        exit;
    }
}
