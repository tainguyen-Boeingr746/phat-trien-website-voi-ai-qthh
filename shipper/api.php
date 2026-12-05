<?php
/**
 * FASTFOOD - Shipper delivery orders API
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/response.php';
require_once ROOT_PATH . '/helpers/notifications.php';
header('Cache-Control: no-store');

if (!isShipper()) {
    jsonError('Chỉ tài xế mới có quyền truy cập chức năng này.', 403);
}

$currentUser = currentUser();
$shipperId = (int)$currentUser['id'];
$db = getDB();
$activeShipperStmt = $db->prepare("SELECT 1 FROM users WHERE id = ? AND role_id = 4 AND status = 'active' LIMIT 1");
$activeShipperStmt->execute([$shipperId]);
if (!$activeShipperStmt->fetchColumn()) {
    jsonError('Tài khoản tài xế không hoạt động hoặc đã bị khóa.', 403);
}
$action = trim((string)($_GET['action'] ?? 'orders'));

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'orders') {
    $ordersStmt = $db->prepare(
        "SELECT o.id, o.order_code, o.order_status, o.recipient_name, o.recipient_phone,
                o.delivery_address, o.note_for_shipper, o.total_amount, o.payment_method,
                o.payment_status, o.created_at, o.updated_at, r.name AS restaurant_name,
                r.address AS restaurant_address
         FROM orders o
         LEFT JOIN restaurants r ON r.id = o.restaurant_id
         WHERE o.shipper_id = ?
         ORDER BY CASE WHEN o.order_status IN ('completed', 'cancelled') THEN 1 ELSE 0 END,
                  o.created_at DESC"
    );
    $ordersStmt->execute([$shipperId]);
    $orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);

    $itemsByOrder = [];
    if ($orders) {
        $orderIds = array_map(static function ($order) {
            return (int)$order['id'];
        }, $orders);
        $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
        $itemsStmt = $db->prepare(
            "SELECT order_id, product_name, quantity, unit_price, special_instructions
             FROM order_items
             WHERE order_id IN ($placeholders)
             ORDER BY id ASC"
        );
        $itemsStmt->execute($orderIds);
        foreach ($itemsStmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $itemsByOrder[(int)$item['order_id']][] = $item;
        }
    }

    foreach ($orders as &$order) {
        $order['id'] = (int)$order['id'];
        $order['total_amount'] = (float)$order['total_amount'];
        $order['items'] = $itemsByOrder[$order['id']] ?? [];
    }
    unset($order);

    jsonSuccess('Lấy danh sách đơn giao thành công.', ['orders' => $orders]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $action !== 'update_status') {
    jsonError('Phương thức hoặc hành động không hợp lệ.', 405);
}

$body = json_decode(file_get_contents('php://input'), true) ?: [];
$sessionToken = (string)($_SESSION['shipper_csrf_token'] ?? '');
$requestToken = (string)($body['csrfToken'] ?? '');
if ($sessionToken === '' || $requestToken === '' || !hash_equals($sessionToken, $requestToken)) {
    jsonError('Phiên thao tác không hợp lệ. Vui lòng tải lại trang.', 403);
}

$orderCode = trim((string)($body['orderCode'] ?? ''));
$newStatus = strtolower(trim((string)($body['status'] ?? '')));
if ($orderCode === '' || !in_array($newStatus, ['delivering', 'completed'], true)) {
    jsonError('Mã đơn hàng hoặc trạng thái không hợp lệ.', 400);
}

$db->beginTransaction();
try {
    $orderStmt = $db->prepare(
        'SELECT id, order_code, customer_id, order_status, payment_method
         FROM orders
         WHERE order_code = ? AND shipper_id = ?
         LIMIT 1 FOR UPDATE'
    );
    $orderStmt->execute([$orderCode, $shipperId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        $db->rollBack();
        jsonError('Không tìm thấy đơn hàng được giao cho tài khoản này.', 404);
    }

    $currentStatus = strtolower((string)$order['order_status']);
    $allowedTransitions = [
        'confirmed' => ['delivering'],
        'preparing' => ['delivering'],
        'delivering' => ['completed'],
    ];
    if (!in_array($newStatus, $allowedTransitions[$currentStatus] ?? [], true)) {
        $db->rollBack();
        jsonError('Trạng thái đơn đã thay đổi hoặc chưa sẵn sàng cho thao tác này.', 409);
    }

    if ($newStatus === 'delivering') {
        $updateStmt = $db->prepare(
            "UPDATE orders
             SET order_status = 'delivering', delivering_at = IFNULL(delivering_at, NOW()), updated_at = NOW()
             WHERE id = ? AND shipper_id = ? AND order_status = ?"
        );
    } else {
        $updateStmt = $db->prepare(
            "UPDATE orders
             SET order_status = 'completed',
                 payment_status = CASE WHEN LOWER(payment_method) = 'cod' THEN 'completed' ELSE payment_status END,
                 completed_at = IFNULL(completed_at, NOW()), updated_at = NOW()
             WHERE id = ? AND shipper_id = ? AND order_status = 'delivering'"
        );
    }
    $updateParams = $newStatus === 'delivering'
        ? [(int)$order['id'], $shipperId, $currentStatus]
        : [(int)$order['id'], $shipperId];
    $updateStmt->execute($updateParams);
    if ($updateStmt->rowCount() !== 1) {
        $db->rollBack();
        jsonError('Đơn hàng vừa được cập nhật ở nơi khác. Vui lòng tải lại danh sách.', 409);
    }

    $realtimeStatus = $newStatus === 'completed' ? 'delivered' : 'delivering';
    $realtimeStmt = $db->prepare('UPDATE realtime_orders SET status = ?, updated_at = NOW() WHERE order_code = ?');
    $realtimeStmt->execute([$realtimeStatus, $orderCode]);

    $loyaltyResult = null;
    if ($newStatus === 'completed') {
        require_once ROOT_PATH . '/helpers/loyalty.php';
        $loyaltyResult = processOrderEarnPoints((int)$order['id']);
        if (empty($loyaltyResult['success']) && empty($loyaltyResult['already_awarded'])) {
            throw new RuntimeException('Không thể hoàn tất cập nhật điểm thưởng: ' . ($loyaltyResult['error'] ?? 'lỗi không xác định'));
        }
    }

    $statusLabels = [
        'delivering' => 'Tài xế đang giao đơn hàng',
        'completed' => 'Đơn hàng đã được giao thành công',
    ];
    createUserNotification(
        $db,
        (int)$order['customer_id'],
        "Cập nhật đơn hàng #{$orderCode}",
        $statusLabels[$newStatus],
        'order_status',
        [
            'category' => 'shipper_update',
            'orderCode' => $orderCode,
            'url' => 'order-tracking.php?id=' . urlencode($orderCode),
        ]
    );

    $db->commit();
    jsonSuccess('Đã cập nhật trạng thái giao hàng.', [
        'orderCode' => $orderCode,
        'order_status' => $newStatus,
        'loyalty' => $loyaltyResult,
    ]);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[Shipper API update_status] ' . $e->getMessage());
    jsonError('Không thể cập nhật trạng thái giao hàng lúc này. Vui lòng thử lại.', 500);
}
