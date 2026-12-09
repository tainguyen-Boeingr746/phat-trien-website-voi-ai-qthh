<?php
/**
 * FASTFOOD - Shipper delivery orders API
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/response.php';
require_once ROOT_PATH . '/helpers/notifications.php';
require_once ROOT_PATH . '/helpers/shipper_earnings.php';
require_once ROOT_PATH . '/helpers/reviews.php';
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
    ensureShipperReviewsSchema($db);
    $ordersStmt = $db->prepare(
        "SELECT o.id, o.order_code, o.order_status, o.recipient_name, o.recipient_phone,
                o.delivery_address, o.note_for_shipper, o.total_amount, o.payment_method,
                o.payment_status, o.delivery_distance_km, o.shipper_rate_per_km, o.shipper_earning,
                o.created_at, o.updated_at, r.name AS restaurant_name,
                r.address AS restaurant_address
         FROM orders o
         LEFT JOIN restaurants r ON r.id = o.restaurant_id
         WHERE o.shipper_id = ?
         ORDER BY CASE WHEN o.order_status IN ('completed', 'delivered', 'cancelled') THEN 1 ELSE 0 END,
                  o.created_at DESC"
    );
    $ordersStmt->execute([$shipperId]);
    $orders = $ordersStmt->fetchAll(PDO::FETCH_ASSOC);
    $ratingStmt = $db->prepare(
        'SELECT COUNT(*) AS rating_count, COALESCE(AVG(rating), 0) AS rating_average
         FROM shipper_reviews WHERE shipper_id = ?'
    );
    $ratingStmt->execute([$shipperId]);
    $shipperRating = $ratingStmt->fetch(PDO::FETCH_ASSOC) ?: ['rating_count' => 0, 'rating_average' => 0];
    $shipperRating = [
        'count' => (int)$shipperRating['rating_count'],
        'average' => (float)$shipperRating['rating_average'],
    ];
    $reviewsStmt = $db->prepare(
        'SELECT sr.id, sr.order_id, sr.rating, sr.comment, sr.created_at,
                o.order_code, u.full_name AS customer_name
         FROM shipper_reviews sr
         LEFT JOIN orders o ON o.id = sr.order_id
         LEFT JOIN users u ON u.id = sr.user_id
         WHERE sr.shipper_id = ?
         ORDER BY sr.created_at DESC, sr.id DESC'
    );
    $reviewsStmt->execute([$shipperId]);
    $shipperReviews = array_map(static function (array $review): array {
        return [
            'id' => (int)$review['id'],
            'orderCode' => $review['order_code'] ?: '',
            'customerName' => $review['customer_name'] ?: 'Khách hàng',
            'rating' => (int)$review['rating'],
            'comment' => $review['comment'] ?: '',
            'createdAt' => $review['created_at'],
        ];
    }, $reviewsStmt->fetchAll(PDO::FETCH_ASSOC));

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
        $order['delivery_distance_km'] = $order['delivery_distance_km'] !== null
            ? (float)$order['delivery_distance_km']
            : null;
        $order['shipper_rate_per_km'] = $order['shipper_rate_per_km'] !== null
            ? (int)$order['shipper_rate_per_km']
            : null;
        $order['shipper_earning'] = $order['shipper_earning'] !== null
            ? (float)$order['shipper_earning']
            : null;
        $order['items'] = $itemsByOrder[$order['id']] ?? [];
    }
    unset($order);

    jsonSuccess('Lấy danh sách đơn giao thành công.', [
        'orders' => $orders,
        'rate_per_km' => getShipperRatePerKm($db),
        'shipper_rating' => $shipperRating,
        'shipper_reviews' => $shipperReviews,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !in_array($action, ['update_status', 'cancel_order'], true)) {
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
if ($orderCode === '') {
    jsonError('Thiếu mã đơn hàng.', 400);
}

if ($action === 'cancel_order') {
    $reason = trim((string)($body['reason'] ?? ''));
    if (mb_strlen($reason) < 5) {
        jsonError('Vui lòng nhập lý do hủy đơn (ít nhất 5 ký tự).', 400);
    }
    $reason = mb_substr('Tài xế hủy: ' . $reason, 0, 255);

    $db->beginTransaction();
    try {
        $cancelOrderStmt = $db->prepare(
            'SELECT id, customer_id, order_status
             FROM orders
             WHERE order_code = ? AND shipper_id = ?
             LIMIT 1 FOR UPDATE'
        );
        $cancelOrderStmt->execute([$orderCode, $shipperId]);
        $order = $cancelOrderStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            throw new DomainException('Không tìm thấy đơn hàng được giao cho tài khoản này.', 404);
        }

        $currentStatus = strtolower((string)$order['order_status']);
        if (in_array($currentStatus, ['completed', 'delivered', 'cancelled'], true)) {
            throw new DomainException('Không thể hủy đơn đã giao hoặc đã hủy.', 409);
        }

        $cancelStmt = $db->prepare(
            "UPDATE orders
             SET order_status = 'cancelled', cancellation_reason = ?,
                 cancelled_at = IFNULL(cancelled_at, NOW()), updated_at = NOW()
             WHERE id = ? AND shipper_id = ? AND order_status = ?"
        );
        $cancelStmt->execute([$reason, (int)$order['id'], $shipperId, $currentStatus]);
        if ($cancelStmt->rowCount() !== 1) {
            throw new DomainException('Đơn hàng vừa được cập nhật ở nơi khác. Tải lại danh sách và thử lại.', 409);
        }

        $realtimeStmt = $db->prepare(
            "UPDATE realtime_orders SET status = 'cancelled', updated_at = NOW() WHERE order_code = ?"
        );
        $realtimeStmt->execute([$orderCode]);

        $loyaltyResult = null;
        if ((int)$order['customer_id'] > 0) {
            require_once ROOT_PATH . '/helpers/loyalty.php';
            $loyaltyResult = handleOrderCancellation((int)$order['id']);
            if (empty($loyaltyResult['success'])) {
                throw new RuntimeException('Không thể hoàn lại điểm thưởng của đơn: ' . ($loyaltyResult['error'] ?? 'lỗi không xác định'));
            }
        }

        if ((int)$order['customer_id'] > 0) {
            createUserNotification(
                $db,
                (int)$order['customer_id'],
                "Đơn hàng #{$orderCode} đã bị hủy",
                'Tài xế đã hủy đơn hàng. Vui lòng xem chi tiết đơn hoặc liên hệ hỗ trợ nếu cần.',
                'order_status',
                [
                    'category' => 'shipper_cancellation',
                    'orderCode' => $orderCode,
                    'url' => 'order-tracking.php?id=' . urlencode($orderCode),
                ]
            );
        }

        $db->commit();
        jsonSuccess('Đã hủy đơn hàng và thông báo cho khách.', [
            'orderCode' => $orderCode,
            'order_status' => 'cancelled',
            'cancellation_reason' => $reason,
            'loyalty' => $loyaltyResult,
        ]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[Shipper API cancel_order] ' . $e->getMessage());
        if ($e instanceof DomainException) {
            jsonError($e->getMessage(), $e->getCode() ?: 409);
        }
        jsonError('Không thể hủy đơn hàng lúc này. Vui lòng thử lại.', 500);
    }
}

if (!in_array($newStatus, ['delivering', 'completed'], true)) {
    jsonError('Trạng thái đơn hàng không hợp lệ.', 400);
}

$db->beginTransaction();
try {
    $orderStmt = $db->prepare(
        'SELECT id, order_code, customer_id, shipper_id, restaurant_id, order_status, payment_method,
                delivery_address, delivery_latitude, delivery_longitude, delivery_distance_km,
                shipper_rate_per_km, shipper_earning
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

    $earningSnapshot = null;
    if ($newStatus === 'completed') {
        $earningSnapshot = persistShipperEarning($db, $order);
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
        'delivery_distance_km' => $earningSnapshot['distance_km'] ?? null,
        'shipper_rate_per_km' => $earningSnapshot['rate_per_km'] ?? null,
        'shipper_earning' => $earningSnapshot['earning'] ?? null,
        'loyalty' => $loyaltyResult,
    ]);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('[Shipper API update_status] ' . $e->getMessage());
    if ($e instanceof DomainException) {
        jsonError($e->getMessage(), $e->getCode() ?: 409);
    }
    jsonError('Không thể cập nhật trạng thái giao hàng lúc này. Vui lòng thử lại.', 500);
}
