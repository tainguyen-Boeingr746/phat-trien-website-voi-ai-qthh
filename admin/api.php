<?php
/**
 * FASTFOOD - Admin AJAX API Controller
 */
require_once dirname(__DIR__) . '/config/config.php';
require_once ROOT_PATH . '/helpers/response.php';
require_once ROOT_PATH . '/helpers/ad_popups.php';
require_once ROOT_PATH . '/helpers/notifications.php';
require_once ROOT_PATH . '/helpers/shipper_earnings.php';

if (!isLoggedIn()) {
    jsonError('Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.', 401);
}
if (!isAdminOrStaff()) {
    jsonError('Bạn không có quyền sử dụng API quản trị.', 403);
}
$currentUser = currentUser();
$db = getDB();

$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];
$action = $body['action'] ?? $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'get_lifetime_order_stats':
        jsonSuccess('Lấy thống kê toàn thời gian thành công', getLifetimeOrderStats($db));
        break;

    case 'get_shipper_earnings_settings':
        $earningsSummary = $db->query(
            "SELECT COUNT(*) AS completed_orders, COALESCE(SUM(shipper_earning), 0) AS total_earnings
             FROM orders
             WHERE LOWER(order_status) IN ('completed', 'delivered') AND shipper_earning IS NOT NULL"
        )->fetch(PDO::FETCH_ASSOC);
        jsonSuccess('Lấy cấu hình thu nhập tài xế thành công.', [
            'ratePerKm' => getShipperRatePerKm($db),
            'completedOrders' => (int)($earningsSummary['completed_orders'] ?? 0),
            'totalEarnings' => (float)($earningsSummary['total_earnings'] ?? 0),
        ]);
        break;

    case 'save_shipper_earnings_settings':
        if (!isAdmin()) {
            jsonError('Chỉ quản trị viên mới được thay đổi đơn giá tài xế.', 403);
        }
        $ratePerKm = filter_var($body['ratePerKm'] ?? null, FILTER_VALIDATE_INT);
        if ($ratePerKm === false || $ratePerKm < 1 || $ratePerKm > 100000) {
            jsonError('Đơn giá cần là số nguyên từ 1 đến 100.000 đồng/km.', 400);
        }
        $content = json_encode(['rate_per_km' => $ratePerKm], JSON_UNESCAPED_UNICODE);
        if ($content === false) {
            jsonError('Không thể mã hóa cấu hình đơn giá.', 500);
        }
        $saveRateStmt = $db->prepare(
            "INSERT INTO website_content (collection_name, content, updated_at)
             VALUES ('shipper_earnings', ?, NOW())
             ON DUPLICATE KEY UPDATE content = VALUES(content), updated_at = NOW()"
        );
        $saveRateStmt->execute([$content]);
        jsonSuccess('Đã lưu đơn giá tài xế.', ['ratePerKm' => $ratePerKm]);
        break;

    case 'get_all_data':
        require_once ROOT_PATH . '/helpers/reviews.php';
        ensureOrderReviewModerationSchema($db);
        $categories = $db->query("SELECT id, name, slug, icon_url, display_order, is_active FROM categories ORDER BY display_order ASC, id ASC")->fetchAll();
        $products = $db->query("SELECT p.id, p.product_code, p.name, p.slug, p.description, p.base_price, p.discount_price, p.is_available, p.is_featured, p.prep_time_minutes, p.image_url, p.category_id, p.restaurant_id, p.options, c.name AS category_name, r.name AS restaurant_name 
                                FROM products p 
                                LEFT JOIN categories c ON p.category_id = c.id 
                                LEFT JOIN restaurants r ON p.restaurant_id = r.id 
                                ORDER BY p.id DESC")->fetchAll();
        
        foreach ($products as &$prod) {
            if (!empty($prod['options']) && is_string($prod['options'])) {
                $prod['options'] = json_decode($prod['options'], true);
            }
        }
        unset($prod);

        $ordersRaw = $db->query(
            "SELECT o.order_code, o.order_status, o.shipper_id, o.delivery_distance_km,
                    o.shipper_rate_per_km, o.shipper_earning, o.created_at, o.recipient_name,
                    o.recipient_phone, o.delivery_address, o.total_amount, o.payment_method,
                    o.payment_status, ro.order_data, ro.status AS realtime_status,
                    r.name AS restaurant_name, shipper.full_name AS shipper_name,
                    shipper.phone AS shipper_phone
             FROM orders o
             LEFT JOIN realtime_orders ro ON ro.order_code = o.order_code
             LEFT JOIN restaurants r ON r.id = o.restaurant_id
             LEFT JOIN users shipper ON shipper.id = o.shipper_id
             ORDER BY o.id DESC LIMIT 200"
        )->fetchAll(PDO::FETCH_ASSOC);
        $orders = [];
        foreach ($ordersRaw as $row) {
            $data = json_decode((string)($row['order_data'] ?? ''), true) ?: [];
            $status = strtolower((string)($row['order_status'] ?: $row['realtime_status'] ?: 'pending'));
            if ($status === 'placed') {
                $status = 'pending';
            } elseif ($status === 'completed') {
                $status = 'delivered';
            }
            $data['id'] = $row['order_code'];
            $data['orderNo'] = '#' . $row['order_code'];
            $data['orderCode'] = $row['order_code'];
            $data['customer'] = $row['recipient_name'];
            $data['recipient'] = [
                'name' => $row['recipient_name'],
                'phone' => $row['recipient_phone'],
                'address' => $row['delivery_address'],
            ];
            $data['total'] = (float)$row['total_amount'];
            $data['paymentMethod'] = $row['payment_method'];
            $data['paymentStatus'] = $row['payment_status'];
            $data['restaurantName'] = $row['restaurant_name'] ?? '';
            $data['status'] = $status;
            $data['createdAt'] = $row['created_at'];
            $data['shipperId'] = $row['shipper_id'] ? (int)$row['shipper_id'] : null;
            $data['shipperName'] = $row['shipper_name'] ?? '';
            $data['shipperPhone'] = $row['shipper_phone'] ?? '';
            $data['deliveryDistanceKm'] = $row['delivery_distance_km'] !== null ? (float)$row['delivery_distance_km'] : null;
            $data['shipperRatePerKm'] = $row['shipper_rate_per_km'] !== null ? (int)$row['shipper_rate_per_km'] : null;
            $data['shipperEarning'] = $row['shipper_earning'] !== null ? (float)$row['shipper_earning'] : null;
            $orders[] = $data;
        }

        $users = [];
        if (isAdmin()) {
            $users = $db->query("SELECT id, full_name, email, phone, role_id, status, created_at FROM users ORDER BY id ASC")->fetchAll();
        } else {
            // Staff chỉ thấy danh sách tóm tắt
            $users = $db->query("SELECT id, full_name, email, role_id, status FROM users ORDER BY id ASC")->fetchAll();
        }

        $restaurants = $db->query("SELECT id, name, address, phone, rating_avg, is_active FROM restaurants ORDER BY id ASC")->fetchAll();
        $reviews = $db->query("SELECT r.*, u.full_name FROM reviews r LEFT JOIN users u ON r.user_id = u.id ORDER BY r.id DESC LIMIT 100")->fetchAll();

        jsonSuccess('Lấy dữ liệu thành công', [
            'categories'  => $categories,
            'products'    => $products,
            'orders'      => $orders,
            'users'       => $users,
            'restaurants' => $restaurants,
            'reviews'     => $reviews,
            'currentUser' => $currentUser,
        ]);
        break;

    case 'assign_shipper':
        $orderCode = preg_replace('/^#/', '', trim((string)($body['orderCode'] ?? '')));
        $shipperId = array_key_exists('shipperId', $body) ? filter_var($body['shipperId'], FILTER_VALIDATE_INT) : false;
        if ($orderCode === '' || $shipperId === false || $shipperId < 0) {
            jsonError('Mã đơn hàng hoặc tài xế không hợp lệ.', 400);
        }

        $orderStmt = $db->prepare('SELECT id, order_status, shipper_id FROM orders WHERE order_code = ? LIMIT 1');
        $orderStmt->execute([$orderCode]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            jsonError('Không tìm thấy đơn hàng.', 404);
        }
        if (in_array(strtolower((string)$order['order_status']), ['completed', 'delivered', 'cancelled'], true)) {
            jsonError('Không thể phân công lại đơn đã hoàn tất hoặc đã hủy.', 409);
        }

        $shipper = null;
        if ($shipperId > 0) {
            $shipperStmt = $db->prepare(
                "SELECT id, full_name, phone FROM users WHERE id = ? AND role_id = 4 AND status = 'active' LIMIT 1"
            );
            $shipperStmt->execute([$shipperId]);
            $shipper = $shipperStmt->fetch(PDO::FETCH_ASSOC);
            if (!$shipper) {
                jsonError('Tài khoản tài xế không tồn tại hoặc đang bị khóa.', 400);
            }
        }

        $assignStmt = $db->prepare(
            "UPDATE orders SET shipper_id = ?, updated_at = NOW()
             WHERE id = ? AND order_status NOT IN ('completed', 'delivered', 'cancelled')"
        );
        $assignStmt->execute([$shipperId > 0 ? $shipperId : null, (int)$order['id']]);
        if ($assignStmt->rowCount() === 0) {
            $currentStmt = $db->prepare('SELECT order_status, shipper_id FROM orders WHERE id = ? LIMIT 1');
            $currentStmt->execute([(int)$order['id']]);
            $currentOrder = $currentStmt->fetch(PDO::FETCH_ASSOC);
            if (!$currentOrder || in_array(strtolower((string)$currentOrder['order_status']), ['completed', 'delivered', 'cancelled'], true)) {
                jsonError('Không thể phân công lại đơn đã hoàn tất hoặc đã hủy.', 409);
            }
            if ((int)($currentOrder['shipper_id'] ?? 0) !== $shipperId) {
                jsonError('Đơn hàng vừa được phân công ở nơi khác. Vui lòng tải lại danh sách.', 409);
            }
        }
        $realtimeStmt = $db->prepare('UPDATE realtime_orders SET updated_at = NOW() WHERE order_code = ?');
        $realtimeStmt->execute([$orderCode]);

        if ($shipper && (int)($order['shipper_id'] ?? 0) !== $shipperId) {
            createUserNotification(
                $db,
                $shipperId,
                "Đơn giao mới #{$orderCode}",
                "Bạn được phân công giao đơn hàng #{$orderCode}.",
                'order_status',
                [
                    'category' => 'shipper_assignment',
                    'orderCode' => $orderCode,
                    'url' => 'shipper/index.php',
                ]
            );
        }

        jsonSuccess('Đã cập nhật phân công tài xế.', [
            'orderCode' => $orderCode,
            'shipperId' => $shipper ? $shipperId : null,
            'shipperName' => $shipper['full_name'] ?? '',
            'shipperPhone' => $shipper['phone'] ?? '',
        ]);
        break;

    case 'update_order_recipient':
        $orderCode = preg_replace('/^#/', '', trim((string)($body['orderCode'] ?? '')));
        $recipientName = trim((string)($body['name'] ?? ''));
        $recipientPhone = trim((string)($body['phone'] ?? ''));
        $deliveryAddress = trim((string)($body['address'] ?? ''));
        $customerNotes = trim((string)($body['notes'] ?? ''));
        $compactPhone = preg_replace('/[\s().-]+/', '', $recipientPhone);

        if ($orderCode === '' || $recipientName === '' || $recipientPhone === '' || $deliveryAddress === '') {
            jsonError('Vui lòng nhập mã đơn hàng, tên, số điện thoại và địa chỉ giao.', 400);
        }
        if (strlen($recipientName) > 450 || strlen($recipientPhone) > 60 || strlen($deliveryAddress) > 1500 || strlen($customerNotes) > 3000) {
            jsonError('Thông tin người nhận, địa chỉ hoặc ghi chú vượt quá độ dài cho phép.', 400);
        }
        if (!is_string($compactPhone) || !preg_match('/^\+?[0-9]{9,15}$/', $compactPhone)) {
            jsonError('Số điện thoại người nhận không hợp lệ.', 400);
        }

        $db->beginTransaction();
        try {
            $orderStmt = $db->prepare('SELECT id FROM orders WHERE order_code = ? LIMIT 1 FOR UPDATE');
            $orderStmt->execute([$orderCode]);
            $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                throw new DomainException('Không tìm thấy đơn hàng.', 404);
            }

            $realtimeStmt = $db->prepare('SELECT order_data FROM realtime_orders WHERE order_code = ? LIMIT 1 FOR UPDATE');
            $realtimeStmt->execute([$orderCode]);
            $realtimeOrder = $realtimeStmt->fetch(PDO::FETCH_ASSOC);
            if (!$realtimeOrder && $customerNotes !== '') {
                throw new DomainException('Không thể lưu ghi chú vì đơn hàng thiếu dữ liệu đồng bộ.', 409);
            }

            $updateOrderStmt = $db->prepare(
                'UPDATE orders
                 SET recipient_name = ?, recipient_phone = ?, delivery_address = ?, updated_at = NOW()
                 WHERE id = ?'
            );
            $updateOrderStmt->execute([$recipientName, $recipientPhone, $deliveryAddress, (int)$order['id']]);

            if ($realtimeOrder) {
                $orderData = json_decode((string)$realtimeOrder['order_data'], true);
                if (!is_array($orderData)) {
                    throw new RuntimeException('Không thể đọc dữ liệu realtime của đơn hàng.');
                }
                $recipient = isset($orderData['recipient']) && is_array($orderData['recipient'])
                    ? $orderData['recipient']
                    : [];
                $recipient['name'] = $recipientName;
                $recipient['phone'] = $recipientPhone;
                $recipient['address'] = $deliveryAddress;
                $orderData['customerName'] = $recipientName;
                $orderData['recipient'] = $recipient;
                $orderData['phone'] = $recipientPhone;
                $orderData['address'] = $deliveryAddress;
                $orderData['deliveryAddress'] = $deliveryAddress;
                $orderData['notes'] = $customerNotes;

                $encodedOrderData = json_encode($orderData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($encodedOrderData === false) {
                    throw new RuntimeException('Không thể mã hóa dữ liệu đơn hàng.');
                }
                $updateRealtimeStmt = $db->prepare(
                    'UPDATE realtime_orders SET order_data = ?, updated_at = NOW() WHERE order_code = ?'
                );
                $updateRealtimeStmt->execute([$encodedOrderData, $orderCode]);
            }

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($e instanceof DomainException) {
                jsonError($e->getMessage(), $e->getCode() ?: 409);
            }
            error_log('[Admin API update_order_recipient] ' . $e->getMessage());
            jsonError('Không thể cập nhật thông tin người nhận lúc này.', 500);
        }

        jsonSuccess('Đã cập nhật thông tin người nhận.', [
            'orderCode' => $orderCode,
            'name' => $recipientName,
            'phone' => $recipientPhone,
            'address' => $deliveryAddress,
            'notes' => $customerNotes,
        ]);
        break;

    case 'update_order_status':
        $rawOrderCode = trim($body['orderCode'] ?? $body['order_code'] ?? $_POST['orderCode'] ?? $_POST['order_code'] ?? $_GET['orderCode'] ?? '');
        $rawStatus = trim($body['status'] ?? $body['order_status'] ?? $_POST['status'] ?? $_POST['order_status'] ?? $_GET['status'] ?? '');

        if (!$rawOrderCode || !$rawStatus) {
            jsonError('Thiếu mã đơn hàng hoặc trạng thái mới.');
        }

        $orderCode = preg_replace('/^#/', '', $rawOrderCode);
        $newStatus = strtolower($rawStatus);

        // Map status for orders vs realtime_orders ENUM differences
        $orderDbStatus = ($newStatus === 'delivered') ? 'completed' : $newStatus;
        $rtDbStatus    = ($newStatus === 'completed') ? 'delivered' : $newStatus;

        $orderId = 0;
        $previousStatus = '';
        $earningSnapshot = null;
        $db->beginTransaction();
        try {
            $ordStmt = $db->prepare(
                'SELECT id, order_code, customer_id, shipper_id, restaurant_id, total_amount, order_status,
                        points_earned, points_used, delivery_address, delivery_latitude, delivery_longitude,
                        delivery_distance_km, shipper_rate_per_km, shipper_earning, payment_method
                 FROM orders WHERE order_code = ? LIMIT 1 FOR UPDATE'
            );
            $ordStmt->execute([$orderCode]);
            $order = $ordStmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                throw new DomainException('Không tìm thấy đơn hàng: ' . $orderCode, 404);
            }

            $orderId = (int)$order['id'];
            $previousStatus = strtolower($order['order_status'] ?? '');
            if (in_array($previousStatus, ['completed', 'delivered'], true)) {
                $db->rollBack();
                if ($orderDbStatus === 'completed') {
                    jsonSuccess('Đơn hàng đã hoàn thành; trạng thái được giữ nguyên.', [
                        'order_id' => $orderId,
                        'order_code' => $orderCode,
                        'previous_status' => $previousStatus,
                        'order_status' => $previousStatus,
                    ]);
                }
                jsonError('Đơn hàng đã hoàn thành, không thể thay đổi trạng thái.', 409);
            }
            if ($previousStatus === 'cancelled') {
                $db->rollBack();
                if ($orderDbStatus === 'cancelled') {
                    jsonSuccess('Đơn hàng đã hủy; trạng thái được giữ nguyên.', [
                        'order_id' => $orderId,
                        'order_code' => $orderCode,
                        'previous_status' => $previousStatus,
                        'order_status' => $previousStatus,
                    ]);
                }
                jsonError('Đơn hàng đã hủy, không thể thay đổi trạng thái.', 409);
            }
            $rankMap = [
                'pending' => 1,
                'placed' => 1,
                'awaiting_payment' => 1,
                'confirmed' => 1,
                'preparing' => 2,
                'delivering' => 3,
                'completed' => 4,
                'delivered' => 4,
                'cancelled' => 99,
            ];
            if (isset($rankMap[$previousStatus], $rankMap[$orderDbStatus]) && $rankMap[$orderDbStatus] < $rankMap[$previousStatus]) {
                $db->rollBack();
                jsonError('Không thể chuyển ngược trạng thái đơn hàng về bước trước đó.', 409);
            }
            if ($orderDbStatus === 'completed') {
                $upStmt = $db->prepare("UPDATE orders SET order_status = ?, payment_status = CASE WHEN LOWER(payment_method) = 'cod' THEN 'completed' ELSE payment_status END, completed_at = IFNULL(completed_at, NOW()), updated_at = NOW() WHERE id = ?");
            } elseif ($orderDbStatus === 'cancelled') {
                $upStmt = $db->prepare("UPDATE orders SET order_status = ?, cancelled_at = IFNULL(cancelled_at, NOW()), cancellation_reason = IFNULL(cancellation_reason, 'Quản trị viên hủy đơn hàng'), updated_at = NOW() WHERE id = ?");
            } else {
                $upStmt = $db->prepare("UPDATE orders SET order_status = ?, updated_at = NOW() WHERE id = ?");
            }
            $upStmt->execute([$orderDbStatus, $orderId]);
            if ($orderDbStatus === 'completed' && !empty($order['shipper_id'])) {
                $earningSnapshot = persistShipperEarning($db, $order);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($e instanceof DomainException) {
                jsonError($e->getMessage(), $e->getCode() ?: 409);
            }
            error_log('[Admin API update_order_status] ' . $e->getMessage());
            jsonError('Không thể cập nhật trạng thái và thu nhập tài xế lúc này.', 500);
        }

        // Sync realtime_orders
        $rtStmt = $db->prepare("UPDATE realtime_orders SET status = ?, updated_at = NOW() WHERE order_code = ?");
        $rtStmt->execute([$rtDbStatus, $orderCode]);

        // Invoke Loyalty hooks
        require_once ROOT_PATH . '/helpers/loyalty.php';
        $loyaltyResult = null;

        if (!empty($order['customer_id']) && (int)$order['customer_id'] > 0) {
            if ($orderDbStatus === 'completed') {
                $loyaltyResult = processOrderEarnPoints($orderId);
            } elseif ($orderDbStatus === 'cancelled') {
                $loyaltyResult = handleOrderCancellation($orderId);
            }
            if ($orderDbStatus !== $previousStatus) {
                $statusTextMap = [
                    'pending'          => 'Chờ xác nhận',
                    'confirmed'        => 'Đã xác nhận',
                    'preparing'        => 'Nhà bếp đang chuẩn bị món',
                    'delivering'       => 'Shipper đang giao hàng',
                    'completed'        => 'Đã giao thành công',
                    'delivered'        => 'Đã giao thành công',
                    'cancelled'        => 'Đã hủy',
                    'awaiting_payment' => 'Chờ thanh toán',
                ];
                $stLabel = $statusTextMap[$orderDbStatus] ?? $orderDbStatus;
                createUserNotification(
                    $db,
                    (int)$order['customer_id'],
                    "Cập nhật đơn hàng #{$orderCode}",
                    "Admin vừa cập nhật trạng thái đơn hàng #{$orderCode}: {$stLabel}.",
                    'order_status',
                    [
                        'category'  => 'admin_update',
                        'orderCode' => $orderCode,
                        'url'       => 'order-tracking.php?id=' . urlencode($orderCode),
                    ]
                );
            }
        }

        jsonSuccess('Cập nhật trạng thái đơn hàng thành công!', [
            'order_id'        => $orderId,
            'order_code'      => $orderCode,
            'previous_status' => $previousStatus,
            'order_status'    => $orderDbStatus,
            'delivery_distance_km' => $earningSnapshot['distance_km'] ?? ($order['delivery_distance_km'] !== null ? (float)$order['delivery_distance_km'] : null),
            'shipper_rate_per_km' => $earningSnapshot['rate_per_km'] ?? ($order['shipper_rate_per_km'] !== null ? (int)$order['shipper_rate_per_km'] : null),
            'shipper_earning' => $earningSnapshot['earning'] ?? ($order['shipper_earning'] !== null ? (float)$order['shipper_earning'] : null),
            'loyalty'         => $loyaltyResult
        ]);
        break;

    case 'save_product':
        $id          = (int)($body['id'] ?? 0);
        $name        = trim($body['name'] ?? '');
        $description = trim((string)($body['description'] ?? ''));
        $basePrice   = (float)($body['basePrice'] ?? $body['price'] ?? 0);
        $discountPrice = (float)($body['discountPrice'] ?? 0);
        $categoryId  = (int)($body['categoryId'] ?? 1);
        $restaurantId = !empty($body['restaurantId']) ? (int)$body['restaurantId'] : 1;
        $imageUrl    = trim($body['imageUrl'] ?? $body['image'] ?? '');
        $isAvailable = isset($body['isAvailable']) ? (int)$body['isAvailable'] : 1;

        if (!$name || $basePrice <= 0) {
            jsonError('Vui lòng nhập tên món và giá tiền hợp lệ.');
        }

        // Xử lý biến thể & tùy chọn (Options: sizes, toppings, attributes)
        $optionsRaw = $body['options'] ?? null;
        $optionsJson = null;
        if (!empty($optionsRaw)) {
            if (is_string($optionsRaw)) {
                $optionsJson = $optionsRaw;
            } elseif (is_array($optionsRaw)) {
                $optionsJson = json_encode($optionsRaw, JSON_UNESCAPED_UNICODE);
            }
        }

        $normalizeProductImg = static function (string $rawUrl): string {
            $u = trim($rawUrl);
            if ($u === '') return '';
            $basePrefix = rtrim((string)BASE_URL, '/') . '/';
            if ($basePrefix !== '/' && stripos($u, $basePrefix) === 0) {
                $rel = '/' . ltrim(substr($u, strlen($basePrefix)), '/');
                if (strpos($rel, '/assets/') === 0 || strpos($rel, '/uploads/') === 0) {
                    return $rel;
                }
            }
            if (preg_match('#^https?://(?:127\.0\.0\.1|localhost)(?::\d+)?(?:/phat-trien-website-voi-ai-qthh)?(/(?:assets|uploads)/.+)$#i', $u, $m)) {
                return $m[1];
            }
            return $u;
        };

        $imageUrl = $normalizeProductImg($imageUrl);
        $galleryRaw = $body['gallery'] ?? $body['images'] ?? [];
        $galleryList = [];
        $seenGallery = [];
        if ($imageUrl !== '') {
            $galleryList[] = $imageUrl;
            $seenGallery[$imageUrl] = true;
        }
        if (is_array($galleryRaw)) {
            foreach ($galleryRaw as $gUrl) {
                if (!is_string($gUrl)) continue;
                $cleanG = $normalizeProductImg($gUrl);
                if ($cleanG !== '' && !isset($seenGallery[$cleanG])) {
                    $galleryList[] = $cleanG;
                    $seenGallery[$cleanG] = true;
                }
            }
        }
        $hasGalleryPayload = array_key_exists('gallery', $body) || array_key_exists('images', $body);

        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));
        if (!$slug) $slug = 'mon-' . time();

        $syncGallery = static function (PDO $pdo, int $productId, array $urls, bool $replaceAll) {
            if ($productId <= 0 || empty($urls)) return;
            if ($replaceAll) {
                $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$productId]);
                $ins = $pdo->prepare("INSERT INTO product_images (product_id, image_url, is_primary, display_order) VALUES (?, ?, ?, ?)");
                foreach ($urls as $idx => $u) {
                    $ins->execute([$productId, $u, $idx === 0 ? 1 : 0, $idx + 1]);
                }
            } else {
                $primary = $urls[0];
                $hasPi = $pdo->query("SELECT id FROM product_images WHERE product_id = $productId AND is_primary = 1 LIMIT 1")->fetchColumn();
                if ($hasPi) {
                    $pdo->prepare("UPDATE product_images SET image_url = ? WHERE product_id = ? AND is_primary = 1")->execute([$primary, $productId]);
                } else {
                    $pdo->prepare("INSERT INTO product_images (product_id, image_url, is_primary, display_order) VALUES (?, ?, 1, 1)")->execute([$productId, $primary]);
                }
            }
        };

        if ($id > 0) {
            if ($optionsJson !== null) {
                $stmt = $db->prepare("UPDATE products SET name = ?, description = ?, base_price = ?, discount_price = ?, category_id = ?, restaurant_id = ?, image_url = ?, is_available = ?, options = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$name, $description, $basePrice, $discountPrice, $categoryId, $restaurantId, $imageUrl, $isAvailable, $optionsJson, $id]);
            } else {
                $stmt = $db->prepare("UPDATE products SET name = ?, description = ?, base_price = ?, discount_price = ?, category_id = ?, restaurant_id = ?, image_url = ?, is_available = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$name, $description, $basePrice, $discountPrice, $categoryId, $restaurantId, $imageUrl, $isAvailable, $id]);
            }
            $syncGallery($db, $id, $galleryList, $hasGalleryPayload);
            if ($isAvailable === 1) {
                broadcastCustomerNotification(
                    $db,
                    "Admin vừa cập nhật món: {$name}",
                    "Thông tin món {$name} vừa được Admin cập nhật. Xem ngay trong thực đơn!",
                    'admin_update',
                    ['category' => 'admin_update', 'url' => 'food-detail.php?id=' . $id]
                );
            }
            jsonSuccess('Cập nhật món ăn và biến thể tùy chọn thành công!', ['id' => $id, 'gallery' => $galleryList]);
        } else {
            $stmt = $db->prepare("INSERT INTO products (name, slug, description, restaurant_id, category_id, base_price, discount_price, image_url, is_available, options, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$name, $slug, $description, $restaurantId, $categoryId, $basePrice, $discountPrice, $imageUrl, $isAvailable, $optionsJson]);
            $newId = (int)$db->lastInsertId();
            $syncGallery($db, $newId, $galleryList, true);
            if ($isAvailable === 1 && $newId > 0) {
                broadcastCustomerNotification(
                    $db,
                    "Món mới từ Admin: {$name}",
                    "FASTFOOD vừa ra mắt món mới {$name}. Bấm để khám phá ngay!",
                    'admin_update',
                    ['category' => 'admin_update', 'url' => 'food-detail.php?id=' . $newId]
                );
            }
            jsonSuccess('Thêm món ăn mới kèm biến thể thành công!', ['id' => $newId, 'gallery' => $galleryList]);
        }
        break;

    case 'delete_product':
        $id = (int)($body['id'] ?? 0);
        if ($id <= 0) jsonError('Thiếu ID sản phẩm cần xóa.');
        $stmt = $db->prepare("DELETE FROM products WHERE id = ?");
        $stmt->execute([$id]);
        jsonSuccess('Đã xóa món ăn thành công!');
        break;

    case 'apply_bulk_discount':
        $requestedScope = $body['scope'] ?? 'bestseller';
        $scope = in_array($requestedScope, ['all', 'bestseller', 'flash_sale'], true) ? $requestedScope : 'bestseller';
        $mode = ($body['mode'] ?? 'markup') === 'discount' ? 'discount' : 'markup';
        $percent = (int)round((float)($body['percent'] ?? 20));
        if ($percent < 0 || $percent > 70) {
            jsonError('Tỷ lệ giảm giá phải từ 0% đến 70%.');
        }

        $targetIds = [];
        if ($scope === 'bestseller' || $scope === 'flash_sale') {
            $rawIds = $body['productIds'] ?? [];
            if (is_array($rawIds)) {
                $targetIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0)));
            }
            if ($scope === 'bestseller' && empty($targetIds)) {
                $bsContent = $db->query("SELECT content FROM website_content WHERE collection_name = 'bestseller' LIMIT 1")->fetchColumn();
                $bsCfg = $bsContent ? json_decode($bsContent, true) : null;
                if (!empty($bsCfg['product_ids']) && is_array($bsCfg['product_ids'])) {
                    $targetIds = array_values(array_unique(array_filter(array_map('intval', $bsCfg['product_ids']), fn($v) => $v > 0)));
                }
            }
            if (empty($targetIds) && $scope === 'bestseller') {
                jsonError('Chưa có món ăn Best Seller nào được chọn.');
            }
            if (empty($targetIds) && $scope === 'flash_sale') {
                jsonError('Vui lòng chọn ít nhất 1 món cho Flash Sale.');
            }
            if ($scope === 'flash_sale' && count($targetIds) > 5) {
                jsonError('Flash Sale chỉ được chọn tối đa 5 món.');
            }
        }

        if ($scope === 'all') {
            $rows = $db->query("SELECT id, base_price, discount_price FROM products ORDER BY id ASC")->fetchAll();
        } else {
            $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
            $selStmt = $db->prepare("SELECT id, base_price, discount_price FROM products WHERE id IN ($placeholders)");
            $selStmt->execute($targetIds);
            $rows = $selStmt->fetchAll();
        }

        if (empty($rows)) {
            jsonError('Không tìm thấy sản phẩm phù hợp để cập nhật.');
        }

        $updStmt = $db->prepare("UPDATE products SET base_price = ?, discount_price = ?, updated_at = NOW() WHERE id = ?");
        $updatedList = [];

        $db->beginTransaction();
        try {
            foreach ($rows as $row) {
                $pid = (int)$row['id'];
                $curBase = (int)round((float)$row['base_price']);
                $curDisc = (int)round((float)($row['discount_price'] ?? 0));
                $sellPrice = ($curDisc > 0 && $curDisc < $curBase) ? $curDisc : ($curDisc > 0 ? $curDisc : $curBase);
                if ($sellPrice <= 0 && $curBase <= 0) continue;

                if ($percent === 0) {
                    $newBase = $sellPrice > 0 ? $sellPrice : $curBase;
                    $newDisc = $newBase;
                } elseif ($mode === 'discount') {
                    $refBase = max($curBase, $sellPrice);
                    $newDisc = (int)(round(($refBase * (100 - $percent) / 100) / 1000) * 1000);
                    $newDisc = max(1000, min($refBase - 1000, $newDisc));
                    $newBase = $refBase;
                } else {
                    $newBase = (int)(ceil(($sellPrice / (1 - $percent / 100)) / 1000) * 1000);
                    $minGap = $sellPrice < 25000 ? 3000 : 5000;
                    if ($newBase - $sellPrice < $minGap) {
                        $newBase = (int)(ceil(($sellPrice + $minGap) / 1000) * 1000);
                    }
                    $newDisc = $sellPrice;
                }

                $updStmt->execute([$newBase, $newDisc, $pid]);
                $updatedList[] = [
                    'id' => $pid,
                    'base_price' => $newBase,
                    'discount_price' => $newDisc,
                ];
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            jsonError('Không thể cập nhật giá ưu đãi hàng loạt: ' . $e->getMessage());
        }

        $msg = $percent === 0
            ? 'Đã gỡ giảm giá gốc cho ' . count($updatedList) . ' sản phẩm.'
            : 'Đã áp dụng mức giảm ' . $percent . '% cho ' . count($updatedList) . ' sản phẩm.';

        if ($percent > 0 && !empty($updatedList)) {
            broadcastCustomerNotification(
                $db,
                "Ưu đãi mới từ Admin: Giảm {$percent}%",
                "Admin vừa cập nhật chương trình giảm {$percent}% cho " . count($updatedList) . " món ăn nổi bật. Đặt món ngay!",
                'admin_update',
                ['category' => 'admin_update', 'url' => 'foods.php']
            );

            if (!empty($body['sendEmail'])) {
                require_once ROOT_PATH . '/helpers/mailer.php';
                require_once ROOT_PATH . '/helpers/voucher.php';
                if (isSmtpConfigured()) {
                    $scopeLabel = $scope === 'flash_sale' ? 'Flash Sale' : ($scope === 'bestseller' ? 'Top Best Seller' : 'Thực đơn FASTFOOD');
                    $customers = getEligibleCustomersByTier($db, 'ALL');
                    $mailRes = sendPromoOrVoucherEmails($customers, [
                        'subject'   => "[FASTFOOD] Ưu đãi giảm nóng {$percent}% cho {$scopeLabel}!",
                        'badge'     => "🔥 ƯU ĐÃI {$scopeLabel}",
                        'title'     => "Giảm ngay {$percent}% cho " . count($updatedList) . " món ngon nổi bật!",
                        'message'   => "FASTFOOD vừa mở đợt ưu đãi giảm giá {$percent}% cho " . count($updatedList) . " món ăn trong mục {$scopeLabel}.\nSố lượng và thời gian có hạn — mời bạn ghé website chọn món nóng hổi ngay hôm nay!",
                        'cta_path'  => $scope === 'flash_sale' ? 'index.php#flash-sale' : 'foods.php',
                        'cta_label' => 'Đặt Món Ưu Đãi Ngay →',
                    ]);
                    if (!empty($mailRes['sent'])) {
                        $msg .= " (Đã gửi Email tới {$mailRes['sent']} khách hàng)";
                    }
                } else {
                    $msg .= ' (Chưa cấu hình SMTP nên chưa gửi Email)';
                }
            }
        }

        jsonSuccess($msg, [
            'updated' => count($updatedList),
            'percent' => $percent,
            'scope' => $scope,
            'mode' => $mode,
            'products' => $updatedList,
        ]);
        break;

    case 'save_category':
        $id   = (int)($body['id'] ?? 0);
        $name = trim($body['name'] ?? '');
        $icon = trim($body['icon'] ?? '🍔');
        if (!$name) jsonError('Tên danh mục không được để trống.');

        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name), '-'));
        if (!$slug) $slug = 'cat-' . time();

        if ($id > 0) {
            $stmt = $db->prepare("UPDATE categories SET name = ?, icon_url = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$name, $icon, $id]);
            jsonSuccess('Cập nhật danh mục thành công!');
        } else {
            $stmt = $db->prepare("INSERT INTO categories (name, slug, icon_url, is_active, created_at) VALUES (?, ?, ?, 1, NOW())");
            $stmt->execute([$name, $slug, $icon]);
            jsonSuccess('Thêm danh mục mới thành công!');
        }
        break;

    case 'delete_category':
        $id = (int)($body['id'] ?? 0);
        if ($id <= 0) jsonError('Thiếu ID danh mục.');
        $stmt = $db->prepare("DELETE FROM categories WHERE id = ?");
        $stmt->execute([$id]);
        jsonSuccess('Đã xóa danh mục!');
        break;

    case 'save_user':
        requireAdmin(); // Chỉ Admin mới có quyền sửa người dùng
        $id     = (int)($body['id'] ?? 0);
        $name   = trim((string)($body['name'] ?? ''));
        $email  = strtolower(trim((string)($body['email'] ?? '')));
        $phone  = trim((string)($body['phone'] ?? ''));
        $roleId = (int)($body['roleId'] ?? 2);
        $status = trim($body['status'] ?? 'active');

        if ($id <= 0) jsonError('Thiếu ID người dùng.');
        if ($id === (int)($currentUser['id'] ?? 0)) jsonError('Không thể tự hạ quyền của chính bạn.');
        if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
            jsonError('Họ tên không được để trống và tối đa 150 ký tự.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 191) {
            jsonError('Email không hợp lệ.');
        }
        if (strlen($phone) > 20) {
            jsonError('Số điện thoại không được vượt quá 20 ký tự.');
        }
        if (!in_array($status, ['active', 'inactive', 'banned'], true)) {
            jsonError('Trạng thái người dùng không hợp lệ.');
        }

        $emailStmt = $db->prepare("SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1");
        $emailStmt->execute([$email, $id]);
        if ($emailStmt->fetchColumn()) {
            jsonError('Email này đã được sử dụng bởi tài khoản khác.');
        }
        if ($phone !== '') {
            $phoneStmt = $db->prepare("SELECT id FROM users WHERE phone = ? AND id <> ? LIMIT 1");
            $phoneStmt->execute([$phone, $id]);
            if ($phoneStmt->fetchColumn()) {
                jsonError('Số điện thoại này đã được sử dụng bởi tài khoản khác.');
            }
        }

        $stmt = $db->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, role_id = ?, status = ?, updated_at = NOW() WHERE id = ?");
        $stmt->execute([$name, $email, $phone !== '' ? $phone : null, $roleId, $status, $id]);
        jsonSuccess('Cập nhật thông tin người dùng thành công!');
        break;

    case 'upload_image':
        if (ezmpty($_FILES['image'])) {
            jsonError('Không tìm thấy tệp ảnh tải lên.');
        }
        $file = $_FILES['image'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            jsonError('Định dạng ảnh không được hỗ trợ. Vui lòng chọn JPG, PNG hoặc WebP.');
        }
        $newFilename = 'prod_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
        $targetDir = ROOT_PATH . '/uploads/products';
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        $htaccessPath = $targetDir . '/.htaccess';
        if (!file_exists($htaccessPath)) {
            @file_put_contents($htaccessPath, "<FilesMatch \"(?i)\\.(php|phtml|php3|php4|php5|php7|php8|phar|inc|pl|py|cgi|sh|bash|exe|bat|cmd)$\">\n    Order Deny,Allow\n    Deny from all\n</FilesMatch>\nOptions -Indexes\n");
        }
        $destPath = $targetDir . '/' . $newFilename;
        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            jsonError('Không thể lưu tệp ảnh.');
        }
        $relativeUrl = '/uploads/products/' . $newFilename;
        $url = getAssetUrl('uploads/products/' . $newFilename);
        jsonSuccess('Tải ảnh thành công!', ['url' => $url, 'relative_url' => $relativeUrl]);
        break;

    case 'get_banners':
        $bannerRow = null;
        try {
            $bannerRow = $db->query("SELECT content FROM website_content WHERE collection_name = 'banners' LIMIT 1")->fetchColumn();
        } catch (Exception $e) {}

        $bannerData = $bannerRow ? json_decode($bannerRow, true) : null;
        if (!$bannerData || !is_array($bannerData)) {
            $bannerData = [
                'interval' => 1800,
                'banners' => [
                    [
                        'id' => 'banner-1',
                        'title' => 'Burger Bò Nướng Phô Mai',
                        'subtitle' => 'Burger King Station • Nóng hổi giao 15 phút',
                        'badge' => 'ƯU ĐÃI GIẢM 50%',
                        'image' => 'https://images.unsplash.com/photo-1550547660-d9450f859349?w=1600&auto=format&fit=crop&q=85',
                        'link' => 'foods.php?search=Burger',
                        'order' => 1,
                        'active' => true
                    ],
                    [
                        'id' => 'banner-2',
                        'title' => 'Pizza Hải Sản Pesto Ý',
                        'subtitle' => 'Pizza Hut Italia • Phô mai kéo sợi thơm lừng',
                        'badge' => 'MUA 1 TẶNG 1 HÔM NAY',
                        'image' => 'https://images.unsplash.com/photo-1513104890138-7c749659a591?w=1600&auto=format&fit=crop&q=85',
                        'link' => 'foods.php?search=Pizza',
                        'order' => 2,
                        'active' => true
                    ],
                    [
                        'id' => 'banner-3',
                        'title' => 'Cơm Tấm Sườn Bì Chả',
                        'subtitle' => 'Cơm Tấm Sài Gòn Xưa • Chuẩn vị truyền thống',
                        'badge' => 'FREESHIP 0Đ ĐƠN TỪ 50K',
                        'image' => 'assets/images/foods/com-tam-suon-bi-cha.jpg',
                        'link' => 'foods.php?search=Cơm',
                        'order' => 3,
                        'active' => true
                    ],
                    [
                        'id' => 'banner-4',
                        'title' => 'Trà Sữa Trân Châu Hoàng Gia',
                        'subtitle' => 'GongCha Tea • Trân châu đường đen dẻo dai',
                        'badge' => 'GIẢM 30K GIỜ VÀNG',
                        'image' => 'assets/images/foods/tra-sua-duong-den.jpg',
                        'link' => 'foods.php?search=Trà sữa',
                        'order' => 4,
                        'active' => true
                    ]
                ]
            ];
        }
        jsonSuccess('Lấy danh sách banner thành công!', $bannerData);
        break;

    case 'save_banners':
        $banners = $body['banners'] ?? [];
        $interval = (int)($body['interval'] ?? 1800);
        if ($interval < 500) $interval = 500;
        if ($interval > 60000) $interval = 60000;

        $saveData = [
            'interval'   => $interval,
            'banners'    => $banners,
            'updated_at' => date('Y-m-d H:i:s')
        ];
        $jsonStr = json_encode($saveData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $stmt = $db->prepare("INSERT INTO website_content (collection_name, content, updated_at) 
                             VALUES ('banners', ?, NOW()) 
                             ON DUPLICATE KEY UPDATE content = VALUES(content), updated_at = NOW()");
        $stmt->execute([$jsonStr]);
        if (!empty($banners)) {
            broadcastCustomerNotification(
                $db,
                'Cập nhật ưu đãi mới trên Trang Chủ',
                'Admin FASTFOOD vừa cập nhật banner & chương trình khuyến mãi mới nhất.',
                'admin_update',
                ['category' => 'admin_update', 'url' => 'index.php']
            );
        }
        jsonSuccess('Đã lưu cấu hình banner và tốc độ chuyển slide thành công!', $saveData);
        break;

    case 'get_ad_popups':
        $popupData = getAdPopupsConfig($db);
        jsonSuccess('Lấy danh sách pop-up quảng cáo thành công!', $popupData);
        break;

    case 'save_ad_popups':
        $popups = $body['popups'] ?? [];
        if (!is_array($popups)) $popups = [];
        $frequency = $body['frequency'] ?? 'session';
        if (!in_array($frequency, ['session', 'daily', 'always'], true)) {
            $frequency = 'session';
        }
        $delayMs = (int)($body['delay_ms'] ?? 1200);
        if ($delayMs < 300) $delayMs = 300;
        if ($delayMs > 30000) $delayMs = 30000;

        $saveData = [
            'frequency'  => $frequency,
            'delay_ms'   => $delayMs,
            'popups'     => array_values($popups),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $jsonStr = json_encode($saveData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        $stmt = $db->prepare("INSERT INTO website_content (collection_name, content, updated_at)
                             VALUES ('ad_popups', ?, NOW())
                             ON DUPLICATE KEY UPDATE content = VALUES(content), updated_at = NOW()");
        $stmt->execute([$jsonStr]);
        if (!empty($popups)) {
            broadcastCustomerNotification(
                $db,
                'Thông báo khuyến mãi nổi bật từ Admin',
                'Admin vừa cập nhật chương trình ưu đãi mới. Bấm để xem chi tiết trên Trang Chủ!',
                'admin_update',
                ['category' => 'admin_update', 'url' => 'index.php']
            );
        }
        jsonSuccess('Đã lưu cấu hình pop-up quảng cáo thành công!', $saveData);
        break;

    // =========================================================================
    // MILESTONE 4: MEMBERSHIP & LOYALTY REWARD SYSTEM ADMIN API ACTIONS
    // =========================================================================

    case 'get_loyalty_members':
        // RBAC: Admin (role 1) and Staff (role 5) allowed (guarded by requireAdminOrStaff() at line 8)
        $tier = trim($_GET['tier'] ?? $body['tier'] ?? $_POST['tier'] ?? '');
        $search = trim($_GET['search'] ?? $body['search'] ?? $_POST['search'] ?? '');
        $page = max(1, (int)($_GET['page'] ?? $body['page'] ?? $_POST['page'] ?? 1));
        $limit = max(1, min(100, (int)($_GET['limit'] ?? $body['limit'] ?? $_POST['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;

        $conditions = ["1=1"];
        $params = [];

        // Tier filter
        if ($tier !== '' && strtoupper($tier) !== 'ALL') {
            $conditions[] = "UPPER(member_tier) = ?";
            $params[] = strtoupper($tier);
        }

        // Search filter: keyword in full_name, email, or phone
        if ($search !== '') {
            $conditions[] = "(full_name LIKE ? OR email LIKE ? OR phone LIKE ?)";
            $kw = '%' . $search . '%';
            $params[] = $kw;
            $params[] = $kw;
            $params[] = $kw;
        }

        $whereSql = implode(' AND ', $conditions);

        // Count total matching records
        $countStmt = $db->prepare("SELECT COUNT(*) FROM users WHERE {$whereSql}");
        $countStmt->execute($params);
        $totalMembers = (int)$countStmt->fetchColumn();

        // Load tiers metadata
        require_once ROOT_PATH . '/helpers/loyalty.php';
        $tierMeta = getMembershipTiers();

        // Fetch paginated member rows
        $querySql = "SELECT id, full_name, email, phone, avatar_url, role_id, status, member_tier, points_balance, total_spent, created_at 
                     FROM users 
                     WHERE {$whereSql} 
                     ORDER BY id ASC 
                     LIMIT ? OFFSET ?";
        
        $fetchStmt = $db->prepare($querySql);
        $execParams = $params;
        $execParams[] = $limit;
        $execParams[] = $offset;
        
        foreach ($execParams as $i => $val) {
            $type = is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR;
            $fetchStmt->bindValue($i + 1, $val, $type);
        }
        $fetchStmt->execute();
        $rows = $fetchStmt->fetchAll();

        $members = [];
        foreach ($rows as $u) {
            $tierCode = strtoupper($u['member_tier'] ?? 'BRONZE');
            $t = $tierMeta[$tierCode] ?? [];
            $members[] = [
                'id'             => (int)$u['id'],
                'name'           => $u['full_name'],
                'full_name'      => $u['full_name'],
                'email'          => $u['email'],
                'phone'          => $u['phone'] ?? '',
                'avatar'         => $u['avatar_url'] ?? '',
                'avatar_url'     => $u['avatar_url'] ?? '',
                'role_id'        => (int)$u['role_id'],
                'status'         => $u['status'] ?? 'active',
                'member_tier'    => $tierCode,
                'points_balance' => (int)($u['points_balance'] ?? 0),
                'total_spent'    => (float)($u['total_spent'] ?? 0),
                'created_at'     => $u['created_at'],
                'tier_name'      => $t['tier_name'] ?? $tierCode,
                'badge_color'    => $t['badge_color'] ?? '#cd7f32',
                'badge_icon'     => $t['badge_icon'] ?? '🥉'
            ];
        }

        // Summary statistics across entire membership
        $statsRows = $db->query("SELECT member_tier, COUNT(*) as cnt, SUM(points_balance) as total_pts, SUM(total_spent) as total_vnd FROM users GROUP BY member_tier")->fetchAll();
        $tierCounts = ['BRONZE' => 0, 'SILVER' => 0, 'GOLD' => 0, 'DIAMOND' => 0];
        $totalAll = 0;
        $totalSystemPoints = 0;
        $totalSystemSpent = 0.0;
        foreach ($statsRows as $sr) {
            $code = strtoupper($sr['member_tier'] ?? 'BRONZE');
            $cnt = (int)$sr['cnt'];
            $tierCounts[$code] = $cnt;
            $totalAll += $cnt;
            $totalSystemPoints += (int)($sr['total_pts'] ?? 0);
            $totalSystemSpent += (float)($sr['total_vnd'] ?? 0);
        }

        $totalPages = $limit > 0 ? (int)ceil($totalMembers / $limit) : 1;
        $vipCount = ($tierCounts['SILVER'] ?? 0) + ($tierCounts['GOLD'] ?? 0) + ($tierCounts['DIAMOND'] ?? 0);

        jsonSuccess('Lấy danh sách thành viên thành công', [
            'members'    => $members,
            'pagination' => [
                'page'        => $page,
                'limit'       => $limit,
                'total'       => $totalMembers,
                'total_pages' => $totalPages,
                'totalPages'  => $totalPages,
            ],
            'summary'    => [
                'totalMembers' => $totalAll,
                'totalPoints'  => $totalSystemPoints,
                'vipCount'     => $vipCount
            ],
            'stats'      => [
                'total_members'        => $totalAll,
                'bronze_count'         => $tierCounts['BRONZE'] ?? 0,
                'silver_count'         => $tierCounts['SILVER'] ?? 0,
                'gold_count'           => $tierCounts['GOLD'] ?? 0,
                'diamond_count'        => $tierCounts['DIAMOND'] ?? 0,
                'total_system_points'  => $totalSystemPoints,
                'total_system_spent'   => $totalSystemSpent,
            ]
        ]);
        break;

    case 'get_member_loyalty_history':
        // RBAC: Admin (role 1) and Staff (role 5) allowed
        $userId = (int)($_GET['user_id'] ?? $body['user_id'] ?? $_POST['user_id'] ?? 0);
        if ($userId <= 0) {
            jsonError('Thiếu ID thành viên hợp lệ.', 400);
        }

        $userStmt = $db->prepare("SELECT id, full_name, email, phone, avatar_url, role_id, status, member_tier, points_balance, total_spent, created_at FROM users WHERE id = ?");
        $userStmt->execute([$userId]);
        $user = $userStmt->fetch();

        if (!$user) {
            jsonError('Không tìm thấy người dùng.', 404);
        }

        // Fetch transaction ledger
        $txStmt = $db->prepare("SELECT pt.id, pt.user_id, pt.order_id, pt.points, pt.balance_after, pt.transaction_type, pt.description, pt.created_at, o.order_code 
                                FROM point_transactions pt 
                                LEFT JOIN orders o ON pt.order_id = o.id 
                                WHERE pt.user_id = ? 
                                ORDER BY pt.created_at DESC, pt.id DESC");
        $txStmt->execute([$userId]);
        $rawTxs = $txStmt->fetchAll();

        $history = [];
        foreach ($rawTxs as $row) {
            $history[] = [
                'id'               => (int)$row['id'],
                'user_id'          => (int)$row['user_id'],
                'order_id'         => $row['order_id'] !== null ? (int)$row['order_id'] : null,
                'order_code'       => $row['order_code'] ?? null,
                'points'           => (int)$row['points'],
                'points_change'    => (int)$row['points'], // Alias for contract compatibility
                'balance_after'    => (int)$row['balance_after'],
                'transaction_type' => $row['transaction_type'],
                'description'      => $row['description'] ?? '',
                'created_at'       => $row['created_at'],
            ];
        }

        require_once ROOT_PATH . '/helpers/loyalty.php';
        $tierMeta = getMembershipTiers();
        $tierCode = strtoupper($user['member_tier'] ?? 'BRONZE');
        $t = $tierMeta[$tierCode] ?? [];

        jsonSuccess('Lấy lịch sử giao dịch điểm thành công', [
            'user' => [
                'id'             => (int)$user['id'],
                'name'           => $user['full_name'],
                'full_name'      => $user['full_name'],
                'email'          => $user['email'],
                'phone'          => $user['phone'] ?? '',
                'avatar'         => $user['avatar_url'] ?? '',
                'tier'           => $tierCode,
                'member_tier'    => $tierCode,
                'tier_name'      => $t['tier_name'] ?? $tierCode,
                'badge_color'    => $t['badge_color'] ?? '#cd7f32',
                'badge_icon'     => $t['badge_icon'] ?? '🥉',
                'points'         => (int)($user['points_balance'] ?? 0),
                'points_balance' => (int)($user['points_balance'] ?? 0),
                'total_spent'    => (float)($user['total_spent'] ?? 0),
                'created_at'     => $user['created_at'],
            ],
            'history'      => $history,
            'transactions' => $history
        ]);
        break;

    case 'update_member_loyalty':
        // RBAC: Strictly Admin only (role_id === 1)
        if (!isAdmin()) {
            jsonError('Chỉ Quản trị viên cấp cao (Admin) mới có quyền sửa hoặc thăng hạng thành viên.', 403);
        }

        require_once ROOT_PATH . '/helpers/loyalty.php';

        $targetUserId = (int)($body['user_id'] ?? $_POST['user_id'] ?? 0);
        if ($targetUserId <= 0) {
            jsonError('Thiếu ID thành viên hợp lệ.', 400);
        }

        $payload = [
            'member_tier'    => trim((string)($body['member_tier'] ?? $_POST['member_tier'] ?? '')),
            'points_balance' => isset($body['points_balance']) ? $body['points_balance'] : ($_POST['points_balance'] ?? null),
            'total_spent'    => isset($body['total_spent']) ? $body['total_spent'] : ($_POST['total_spent'] ?? null),
            'sync_min_spent' => !empty($body['sync_min_spent'] ?? $_POST['sync_min_spent'] ?? false),
            'reason'         => trim((string)($body['reason'] ?? $_POST['reason'] ?? '')),
        ];

        $res = adminUpdateMemberLoyalty($targetUserId, $payload);
        if (empty($res['success'])) {
            jsonError($res['error'] ?? 'Không thể cập nhật thông tin thành viên.', (int)($res['status'] ?? 400));
        }

        $respData = $res['member'] ?? [];
        if (!empty($res['tier_upgrade_voucher'])) {
            $respData['tier_upgrade_voucher'] = $res['tier_upgrade_voucher'];
        } else {
            createUserNotification(
                $db,
                $targetUserId,
                'Admin đã cập nhật hạng & điểm thưởng của bạn',
                'Thông tin điểm thưởng / hạng thành viên của bạn vừa được Quản trị viên cập nhật. Xem chi tiết trong Hồ sơ!',
                'admin_update',
                ['category' => 'admin_update', 'url' => 'profile.php']
            );
        }
        jsonSuccess($res['message'] ?? 'Cập nhật thành viên thành công!', $respData);
        break;

    case 'save_loyalty_config':
        // RBAC: Strictly Admin only (role_id === 1)
        if (!isAdmin()) {
            jsonError('Chỉ quản trị viên cấp cao mới có quyền thay đổi cấu hình.', 403);
        }

        require_once ROOT_PATH . '/helpers/loyalty.php';

        // Extract settings (supports nested settings object or top-level keys)
        $settingsInput = $body['settings'] ?? [];
        if (!is_array($settingsInput)) $settingsInput = [];

        foreach (['point_to_vnd_rate', 'spending_step_vnd', 'min_redeem_points', 'max_redeem_percentage'] as $key) {
            if (isset($body[$key])) {
                $settingsInput[$key] = $body[$key];
            } elseif (isset($_POST[$key])) {
                $settingsInput[$key] = $_POST[$key];
            }
        }

        // Extract tiers (supports thresholds/ratios objects, tiers array, or flat fields)
        $tiersInput = $body['tiers'] ?? $_POST['tiers'] ?? null;

        if (empty($tiersInput) || !is_array($tiersInput)) {
            $builtTiers = [];
            $thresholds = $body['thresholds'] ?? $_POST['thresholds'] ?? [];
            $ratios = $body['ratios'] ?? $_POST['ratios'] ?? [];

            foreach (['BRONZE', 'SILVER', 'GOLD', 'DIAMOND'] as $tc) {
                $lCode = strtolower($tc);
                $spentVal = $thresholds[$tc] ?? $thresholds[$lCode] ?? $body["tier_{$lCode}_min_spent"] ?? $_POST["tier_{$lCode}_min_spent"] ?? $body["{$lCode}_min_spent"] ?? $_POST["{$lCode}_min_spent"] ?? null;
                $ratioVal = $ratios[$tc] ?? $ratios[$lCode] ?? $body["tier_{$lCode}_point_ratio"] ?? $_POST["tier_{$lCode}_point_ratio"] ?? $body["{$lCode}_point_ratio"] ?? $_POST["{$lCode}_point_ratio"] ?? $body["{$lCode}_ratio"] ?? $_POST["{$lCode}_ratio"] ?? null;

                if ($spentVal !== null || $ratioVal !== null) {
                    $item = ['tier_code' => $tc];
                    if ($spentVal !== null) $item['min_spent'] = $spentVal;
                    if ($ratioVal !== null) $item['point_ratio'] = $ratioVal;
                    $builtTiers[] = $item;
                }
            }
            if (!empty($builtTiers)) {
                $tiersInput = $builtTiers;
            }
        }

        // Validation 1: Settings fields
        if (isset($settingsInput['point_to_vnd_rate'])) {
            $val = $settingsInput['point_to_vnd_rate'];
            if ($val === '' || $val === null || !is_numeric($val) || (float)$val <= 0) {
                jsonError('Tỷ lệ quy đổi điểm (point_to_vnd_rate) phải là số dương lớn hơn 0.', 400);
            }
        }
        if (isset($settingsInput['spending_step_vnd'])) {
            $val = $settingsInput['spending_step_vnd'];
            if ($val === '' || $val === null || !is_numeric($val) || (float)$val <= 0) {
                jsonError('Mốc chi tiêu cơ sở (spending_step_vnd) phải là số dương lớn hơn 0.', 400);
            }
        }
        if (isset($settingsInput['min_redeem_points'])) {
            $val = $settingsInput['min_redeem_points'];
            if ($val === '' || $val === null || !is_numeric($val) || (int)$val < 0) {
                jsonError('Điểm đổi tối thiểu (min_redeem_points) không được là số âm.', 400);
            }
        }

        // Validation 2: Tiers fields & Inverted thresholds check
        if (!empty($tiersInput) && is_array($tiersInput)) {
            $effectiveTiers = getMembershipTiers();
            foreach ($tiersInput as $t) {
                $tc = strtoupper($t['tier_code'] ?? '');
                if (!$tc || !isset($effectiveTiers[$tc])) {
                    jsonError("Mã hạng thành viên không hợp lệ: {$tc}", 400);
                }
                if (isset($t['min_spent'])) {
                    if ($t['min_spent'] === '' || $t['min_spent'] === null || !is_numeric($t['min_spent']) || (float)$t['min_spent'] < 0) {
                        jsonError("Mốc chi tiêu hạng {$tc} không được là số âm.", 400);
                    }
                    $effectiveTiers[$tc]['min_spent'] = (float)$t['min_spent'];
                }
                if (isset($t['point_ratio'])) {
                    if ($t['point_ratio'] === '' || $t['point_ratio'] === null || !is_numeric($t['point_ratio']) || (float)$t['point_ratio'] <= 0) {
                        jsonError("Tỷ lệ tích điểm hạng {$tc} phải lớn hơn 0.", 400);
                    }
                    $effectiveTiers[$tc]['point_ratio'] = (float)$t['point_ratio'];
                }
            }

            $silverSpent  = (float)$effectiveTiers['SILVER']['min_spent'];
            $goldSpent    = (float)$effectiveTiers['GOLD']['min_spent'];
            $diamondSpent = (float)$effectiveTiers['DIAMOND']['min_spent'];

            if ($silverSpent <= 0) {
                jsonError("Mốc chi tiêu hạng Bạc (Silver) phải lớn hơn 0.", 400);
            }
            if ($silverSpent >= $goldSpent) {
                jsonError("Mốc chi tiêu hạng Bạc ({$silverSpent}) phải nhỏ hơn hạng Vàng ({$goldSpent}).", 400);
            }
            if ($goldSpent >= $diamondSpent) {
                jsonError("Mốc chi tiêu hạng Vàng ({$goldSpent}) phải nhỏ hơn hạng Kim Cương ({$diamondSpent}).", 400);
            }
        }

        // Atomic DB Update
        $ownsTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $ownsTx = true;
        }

        try {
            // Update loyalty_settings
            if (!empty($settingsInput)) {
                $setStmt = $db->prepare("INSERT INTO loyalty_settings (setting_key, setting_value, updated_at) 
                                         VALUES (?, ?, NOW()) 
                                         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()");
                foreach ($settingsInput as $k => $v) {
                    $setStmt->execute([$k, (string)$v]);
                }
            }

            // Update membership_tiers
            if (!empty($tiersInput) && is_array($tiersInput)) {
                $tierStmt = $db->prepare("UPDATE membership_tiers 
                                          SET min_spent = COALESCE(?, min_spent), 
                                              point_ratio = COALESCE(?, point_ratio), 
                                              updated_at = NOW() 
                                          WHERE tier_code = ?");
                foreach ($tiersInput as $t) {
                    $tc = strtoupper($t['tier_code']);
                    $minSpent = isset($t['min_spent']) ? (float)$t['min_spent'] : null;
                    $ratio    = isset($t['point_ratio']) ? (float)$t['point_ratio'] : null;
                    $tierStmt->execute([$minSpent, $ratio, $tc]);
                }
            }

            if ($ownsTx) {
                $db->commit();
            }

            // Invalidate cache immediately
            clearLoyaltyCache();

            jsonSuccess('Cập nhật cấu hình tích điểm và hạng thành viên thành công!', [
                'settings' => getLoyaltySettings(),
                'tiers'    => getMembershipTiers()
            ]);
        } catch (Exception $e) {
            if ($ownsTx) {
                $db->rollBack();
            }
            jsonError('Lỗi cập nhật cấu hình: ' . $e->getMessage(), 500);
        }
        break;

    case 'get_loyalty_config':
        // RBAC: Admin & Staff allowed
        require_once ROOT_PATH . '/helpers/loyalty.php';
        jsonSuccess('Lấy cấu hình thành công', [
            'settings' => getLoyaltySettings(),
            'tiers'    => getMembershipTiers()
        ]);
        break;

    // =========================================================================
    // VOUCHER MANAGEMENT ACTIONS (ADMIN & STAFF)
    // =========================================================================
    case 'get_admin_vouchers':
        require_once ROOT_PATH . '/helpers/voucher.php';
        $filters = [
            'search'          => trim($body['search'] ?? $_GET['search'] ?? ''),
            'voucher_type'    => trim($body['voucher_type'] ?? $_GET['voucher_type'] ?? ''),
            'min_member_tier' => trim($body['min_member_tier'] ?? $_GET['min_member_tier'] ?? ''),
            'is_active'       => isset($body['is_active']) ? $body['is_active'] : ($_GET['is_active'] ?? '')
        ];
        $vouchers = getAdminVouchers($filters);
        $stats = getVoucherStats();
        jsonSuccess('Lấy danh sách voucher thành công!', [
            'vouchers' => $vouchers,
            'stats'    => $stats
        ]);
        break;

    case 'save_admin_voucher':
        require_once ROOT_PATH . '/helpers/voucher.php';
        $vData = is_array($body['voucher'] ?? null) ? $body['voucher'] : $_POST;
        $vId = !empty($vData['id']) ? (int)$vData['id'] : null;
        $res = saveAdminVoucher($vData, $vId);
        if (!$res['success']) {
            jsonError($res['error'] ?? 'Không thể lưu voucher.');
        }
        jsonSuccess($res['message'], ['voucher_id' => $res['voucher_id']]);
        break;

    case 'delete_admin_voucher':
        require_once ROOT_PATH . '/helpers/voucher.php';
        $vId = (int)($body['id'] ?? $_POST['id'] ?? 0);
        if ($vId <= 0) {
            jsonError('ID voucher không hợp lệ.');
        }
        // Kiểm tra xem đã phát sinh đơn hàng chưa
        $uCount = (int)$db->query("SELECT COUNT(*) FROM voucher_usages WHERE voucher_id = " . $vId)->fetchColumn();
        if ($uCount > 0) {
            // Khóa voucher thay vì xóa cứng để bảo toàn lịch sử hóa đơn
            $db->prepare("UPDATE vouchers SET is_active = 0 WHERE id = ?")->execute([$vId]);
            jsonSuccess('Voucher đã phát sinh đơn hàng nên đã được chuyển sang trạng thái KHÓA để bảo toàn dữ liệu.');
        } else {
            $db->prepare("DELETE FROM user_vouchers WHERE voucher_id = ?")->execute([$vId]);
            $db->prepare("DELETE FROM vouchers WHERE id = ?")->execute([$vId]);
            try { $db->prepare("DELETE FROM coupons WHERE id = ?")->execute([$vId]); } catch (Exception $e) {}
            jsonSuccess('Xóa voucher thành công!');
        }
        break;

    case 'toggle_voucher_status':
        $vId = (int)($body['id'] ?? $_POST['id'] ?? 0);
        if ($vId <= 0) {
            jsonError('ID voucher không hợp lệ.');
        }
        $curr = (int)$db->query("SELECT is_active FROM vouchers WHERE id = " . $vId)->fetchColumn();
        $newStatus = $curr ? 0 : 1;
        $db->prepare("UPDATE vouchers SET is_active = ? WHERE id = ?")->execute([$newStatus, $vId]);
        try { $db->prepare("UPDATE coupons SET is_active = ? WHERE id = ?")->execute([$newStatus, $vId]); } catch (Exception $e) {}
        jsonSuccess($newStatus ? 'Đã kích hoạt voucher.' : 'Đã khóa voucher.', ['is_active' => $newStatus]);
        break;

    case 'trigger_birthday_cron':
        require_once ROOT_PATH . '/helpers/voucher.php';
        $cronRes = runDailyBirthdayVouchers();
        jsonSuccess("Đã quét và tặng thành công {$cronRes['total_gifted']}/{$cronRes['total_candidates']} voucher sinh nhật (kèm gửi Email).", $cronRes);
        break;

    case 'gift_voucher_and_email':
        require_once ROOT_PATH . '/helpers/voucher.php';
        require_once ROOT_PATH . '/helpers/mailer.php';

        $voucherId = (int)($body['voucher_id'] ?? $_POST['voucher_id'] ?? 0);
        if ($voucherId <= 0) {
            jsonError('Vui lòng chọn một mã Voucher hợp lệ để tặng.');
        }

        $vStmt = $db->prepare("SELECT * FROM vouchers WHERE id = ? LIMIT 1");
        $vStmt->execute([$voucherId]);
        $voucher = $vStmt->fetch(PDO::FETCH_ASSOC);
        if (!$voucher) {
            jsonError('Không tìm thấy Voucher đã chọn.', 404);
        }

        $targetMode   = trim((string)($body['target_mode'] ?? 'users'));
        $userIds      = is_array($body['user_ids'] ?? null) ? $body['user_ids'] : [];
        $targetTier   = trim((string)($body['tier'] ?? 'ALL'));
        $extraEmails  = trim((string)($body['extra_emails'] ?? ''));
        $customMsg    = trim((string)($body['custom_message'] ?? ''));
        $assignWallet = !isset($body['assign_wallet']) || !empty($body['assign_wallet']);
        $sendBell     = !isset($body['send_bell']) || !empty($body['send_bell']);
        $sendEmail    = !isset($body['send_email']) || !empty($body['send_email']);

        $dbRecipients = [];
        if ($targetMode === 'users') {
            $dbRecipients = getEligibleCustomersByTier($db, 'ALL', $userIds);
        } elseif ($targetMode === 'tier') {
            $dbRecipients = getEligibleCustomersByTier($db, $targetTier);
        }

        // Hỗ trợ nhập thêm email trực tiếp (ngăn cách bằng dấu phẩy, chấm phẩy hoặc xuống dòng)
        $emailRecipients = [];
        foreach ($dbRecipients as $u) {
            if (!empty($u['email'])) {
                $emailRecipients[] = ['email' => $u['email'], 'name' => $u['full_name'] ?? 'Quý khách'];
            }
        }
        if ($extraEmails !== '') {
            $parts = preg_split('/[\s,;]+/', $extraEmails, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($parts as $em) {
                $cleanEm = strtolower(trim($em));
                if (filter_var($cleanEm, FILTER_VALIDATE_EMAIL)) {
                    // Nếu trùng với user trong DB thì tặng vào Ví của user đó luôn
                    $uChk = $db->prepare("SELECT id, full_name, email, member_tier FROM users WHERE LOWER(email) = ? LIMIT 1");
                    $uChk->execute([$cleanEm]);
                    $foundU = $uChk->fetch(PDO::FETCH_ASSOC);
                    if ($foundU && !in_array((int)$foundU['id'], array_map('intval', array_column($dbRecipients, 'id')), true)) {
                        $dbRecipients[] = $foundU;
                    }
                    $emailRecipients[] = [
                        'email' => $cleanEm,
                        'name'  => $foundU['full_name'] ?? 'Quý khách',
                    ];
                }
            }
        }

        if (empty($dbRecipients) && empty($emailRecipients)) {
            jsonError('Vui lòng chọn ít nhất 1 khách hàng hoặc nhập địa chỉ Email nhận ưu đãi.');
        }

        $code = (string)$voucher['code'];
        $vTitle = (string)$voucher['title'];
        $vSummary = formatVoucherSummaryForEmail($voucher);
        $expAt = !empty($voucher['end_date']) ? $voucher['end_date'] : null;

        $walletGifted = 0;
        $bellSent = 0;

        if (!empty($dbRecipients) && ($assignWallet || $sendBell)) {
            $chkWallet = $db->prepare("SELECT id FROM user_vouchers WHERE user_id = ? AND voucher_id = ? AND is_used = 0 LIMIT 1");
            $insWallet = $db->prepare("INSERT INTO user_vouchers (user_id, voucher_id, source, is_used, assigned_at, expires_at) VALUES (?, ?, 'admin', 0, NOW(), ?)");

            foreach ($dbRecipients as $u) {
                $uid = (int)$u['id'];
                if ($uid <= 0) continue;

                if ($assignWallet) {
                    $chkWallet->execute([$uid, $voucherId]);
                    if (!$chkWallet->fetchColumn()) {
                        $insWallet->execute([$uid, $voucherId, $expAt]);
                        $walletGifted++;
                    }
                }

                if ($sendBell) {
                    $notifBody = $customMsg !== ''
                        ? "{$customMsg} (Mã ưu đãi: {$code} - {$vSummary['discount_text']})"
                        : "Admin FASTFOOD vừa tặng riêng bạn mã voucher {$code} ({$vSummary['discount_text']}). Kiểm tra ngay trong Ví Voucher!";
                    createUserNotification(
                        $db,
                        $uid,
                        "Quà tặng Voucher từ Admin: {$code}",
                        $notifBody,
                        'new_voucher',
                        [
                            'category' => 'new_voucher',
                            'code'     => $code,
                            'url'      => 'vouchers.php#tab-wallet',
                        ]
                    );
                    $bellSent++;
                }
            }
        }

        $emailSent = 0;
        $emailFailed = 0;
        $emailError = '';
        if ($sendEmail) {
            if (!isSmtpConfigured()) {
                jsonError('Chưa cấu hình SMTP trong tệp .env (SMTP_USER, SMTP_PASS) nên không thể gửi Email.');
            }
            $mailMessage = $customMsg !== ''
                ? $customMsg
                : "FASTFOOD thân gửi tặng riêng bạn mã Voucher ưu đãi đặc biệt: {$vTitle}.\nVoucher đã sẵn sàng để bạn áp dụng ngay cho đơn đặt món tiếp theo!";

            $mailRes = sendPromoOrVoucherEmails($emailRecipients, [
                'subject'        => "[FASTFOOD] Quà tặng Voucher {$code} dành riêng cho bạn!",
                'badge'          => '🎁 QUÀ TẶNG VOUCHER TỪ FASTFOOD',
                'title'          => $vTitle,
                'message'        => $mailMessage,
                'voucher_code'   => $code,
                'discount_text'  => $vSummary['discount_text'],
                'condition_text' => $vSummary['condition_text'],
                'expiry_text'    => $vSummary['expiry_text'],
                'cta_path'       => 'vouchers.php#tab-wallet',
            ]);
            $emailSent   = (int)($mailRes['sent'] ?? 0);
            $emailFailed = (int)($mailRes['failed'] ?? 0);
            $emailError  = (string)($mailRes['error'] ?? '');

            if ($emailSent === 0 && !empty($emailError)) {
                jsonError('Tặng trên web đã xử lý nhưng gửi Email thất bại: ' . $emailError);
            }
        }

        $partsMsg = [];
        if ($walletGifted > 0) $partsMsg[] = "đã bỏ Ví {$walletGifted} khách";
        if ($bellSent > 0) $partsMsg[] = "gửi thông báo web {$bellSent} khách";
        if ($emailSent > 0) $partsMsg[] = "gửi Email thành công tới {$emailSent} địa chỉ";
        $finalMsg = !empty($partsMsg)
            ? ('Tặng Voucher ' . $code . ' hoàn tất: ' . implode(', ', $partsMsg) . '!')
            : "Đã xử lý tặng Voucher {$code}!";

        jsonSuccess($finalMsg, [
            'voucher_code'  => $code,
            'wallet_gifted' => $walletGifted,
            'bell_sent'     => $bellSent,
            'email_sent'    => $emailSent,
            'email_failed'  => $emailFailed,
        ]);
        break;

    case 'send_promo_email':
        require_once ROOT_PATH . '/helpers/voucher.php';
        require_once ROOT_PATH . '/helpers/mailer.php';

        if (!isSmtpConfigured()) {
            jsonError('Chưa cấu hình máy chủ gửi Email (SMTP_USER, SMTP_PASS trong .env).');
        }

        $title       = trim((string)($body['title'] ?? ''));
        $message     = trim((string)($body['message'] ?? ''));
        $targetMode  = trim((string)($body['target_mode'] ?? 'tier'));
        $targetTier  = trim((string)($body['tier'] ?? 'ALL'));
        $userIds     = is_array($body['user_ids'] ?? null) ? $body['user_ids'] : [];
        $extraEmails = trim((string)($body['extra_emails'] ?? ''));
        $voucherId   = (int)($body['voucher_id'] ?? 0);
        $sendBell    = !empty($body['send_bell']);

        if ($title === '' || $message === '') {
            jsonError('Vui lòng nhập đầy đủ Tiêu đề và Nội dung thông báo ưu đãi.');
        }

        $dbRecipients = [];
        if ($targetMode === 'users') {
            $dbRecipients = getEligibleCustomersByTier($db, 'ALL', $userIds);
        } elseif ($targetMode === 'tier') {
            $dbRecipients = getEligibleCustomersByTier($db, $targetTier);
        }

        $emailRecipients = [];
        foreach ($dbRecipients as $u) {
            if (!empty($u['email'])) {
                $emailRecipients[] = ['email' => $u['email'], 'name' => $u['full_name'] ?? 'Quý khách'];
            }
        }
        if ($extraEmails !== '') {
            $parts = preg_split('/[\s,;]+/', $extraEmails, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($parts as $em) {
                $cleanEm = strtolower(trim($em));
                if (filter_var($cleanEm, FILTER_VALIDATE_EMAIL)) {
                    $emailRecipients[] = ['email' => $cleanEm, 'name' => 'Quý khách'];
                }
            }
        }

        if (empty($emailRecipients)) {
            jsonError('Không tìm thấy địa chỉ Email hợp lệ nào trong nhóm người nhận đã chọn.');
        }

        $mailPayload = [
            'subject'   => "[FASTFOOD] {$title}",
            'badge'     => '🔥 THÔNG BÁO ƯU ĐÃI FASTFOOD',
            'title'     => $title,
            'message'   => $message,
            'cta_path'  => 'foods.php',
            'cta_label' => 'Khám Phá Ưu Đãi Ngay →',
        ];

        $attachedCode = '';
        if ($voucherId > 0) {
            $vStmt = $db->prepare("SELECT * FROM vouchers WHERE id = ? LIMIT 1");
            $vStmt->execute([$voucherId]);
            $vRow = $vStmt->fetch(PDO::FETCH_ASSOC);
            if ($vRow) {
                $vSum = formatVoucherSummaryForEmail($vRow);
                $attachedCode = (string)$vRow['code'];
                $mailPayload['voucher_code']   = $attachedCode;
                $mailPayload['discount_text']  = $vSum['discount_text'];
                $mailPayload['condition_text'] = $vSum['condition_text'];
                $mailPayload['expiry_text']    = $vSum['expiry_text'];
                $mailPayload['cta_path']       = 'vouchers.php#tab-hunt';
                $mailPayload['cta_label']      = 'Nhận Voucher & Đặt Món Ngay →';
            }
        }

        $mailRes = sendPromoOrVoucherEmails($emailRecipients, $mailPayload);
        if (empty($mailRes['sent'])) {
            jsonError('Gửi Email thất bại: ' . ($mailRes['error'] ?: 'Không có địa chỉ email hợp lệ.'));
        }

        $bellCount = 0;
        if ($sendBell && !empty($dbRecipients)) {
            foreach ($dbRecipients as $u) {
                $uid = (int)$u['id'];
                if ($uid <= 0) continue;
                createUserNotification(
                    $db,
                    $uid,
                    $title,
                    $message . ($attachedCode !== '' ? " (Mã ưu đãi: {$attachedCode})" : ''),
                    $attachedCode !== '' ? 'new_voucher' : 'admin_update',
                    [
                        'category' => $attachedCode !== '' ? 'new_voucher' : 'admin_update',
                        'code'     => $attachedCode,
                        'url'      => $attachedCode !== '' ? 'vouchers.php#tab-hunt' : 'foods.php',
                    ]
                );
                $bellCount++;
            }
        }

        jsonSuccess(
            "Đã gửi Email ưu đãi thành công tới {$mailRes['sent']} địa chỉ" . ($bellCount > 0 ? " (kèm {$bellCount} thông báo trên web)" : '') . '!',
            [
                'email_sent'   => (int)$mailRes['sent'],
                'email_failed' => (int)($mailRes['failed'] ?? 0),
                'bell_sent'    => $bellCount,
            ]
        );
        break;

    case 'admin_ai_copilot':
        // RBAC: Admin & Staff allowed (guarded by requireAdminOrStaff() at line 8)
        $prompt = trim((string)($body['prompt'] ?? $body['message'] ?? $_POST['prompt'] ?? $_POST['message'] ?? ''));
        if ($prompt === '') {
            jsonError('Nội dung câu hỏi không được để trống.', 400);
        }

        spl_autoload_register(function ($class) {
            $prefix = 'FastFood\\';
            $baseDir = ROOT_PATH . '/backend/src/';
            $len = strlen($prefix);
            if (strncmp($prefix, $class, $len) !== 0) return;
            $file = $baseDir . str_replace('\\', '/', substr($class, $len)) . '.php';
            if (file_exists($file)) require_once $file;
        });

        $adminInfo = [
            'id'   => $currentUser['id'] ?? null,
            'name' => $currentUser['full_name'] ?? 'Quản trị viên',
            'role' => $currentUser['role'] ?? 'admin',
        ];
        $aiRes = \FastFood\Services\AiService::processAdminPrompt($prompt, $adminInfo, $db);
        jsonSuccess('Phản hồi thành công!', $aiRes);
        break;

    // =========================================================================
    // CUSTOMER REVIEW MANAGEMENT ACTIONS (ADMIN & STAFF)
    // =========================================================================
    case 'get_order_reviews':
        require_once ROOT_PATH . '/helpers/reviews.php';
        ensureOrderReviewModerationSchema($db);
        $orderReviews = $db->query("
            SELECT r.*, o.order_code, res.name AS restaurant_name, u.full_name AS customer_name
            FROM reviews r
            LEFT JOIN orders o ON r.order_id = o.id
            LEFT JOIN restaurants res ON r.restaurant_id = res.id
            LEFT JOIN users u ON r.user_id = u.id
            ORDER BY r.created_at DESC, r.id DESC
            LIMIT 200
        ")->fetchAll(PDO::FETCH_ASSOC);
        jsonSuccess('Lấy danh sách đánh giá quán thành công.', ['order_reviews' => $orderReviews]);
        break;

    case 'reply_order_review':
        require_once ROOT_PATH . '/helpers/reviews.php';
        ensureOrderReviewModerationSchema($db);
        $reviewId = filter_var($body['review_id'] ?? null, FILTER_VALIDATE_INT);
        $reply = trim((string)($body['reply_content'] ?? ''));
        if ($reviewId === false || $reviewId <= 0 || $reply === '') {
            jsonError('Thiếu ID đánh giá hoặc nội dung phản hồi.');
        }
        if (mb_strlen($reply, 'UTF-8') > 3000) {
            jsonError('Nội dung phản hồi không được vượt quá 3.000 ký tự.');
        }

        $reviewStmt = $db->prepare("
            SELECT r.user_id, o.order_code
            FROM reviews r
            LEFT JOIN orders o ON r.order_id = o.id
            WHERE r.id = ?
            LIMIT 1
        ");
        $reviewStmt->execute([$reviewId]);
        $review = $reviewStmt->fetch(PDO::FETCH_ASSOC);
        if (!$review) {
            jsonError('Không tìm thấy đánh giá.', 404);
        }

        $replyStmt = $db->prepare('UPDATE reviews SET reply_from_restaurant = ?, updated_at = NOW() WHERE id = ?');
        $replyStmt->execute([$reply, $reviewId]);
        if (!empty($review['user_id'])) {
            createUserNotification(
                $db,
                (int)$review['user_id'],
                'Admin đã phản hồi đánh giá của bạn',
                mb_strimwidth($reply, 0, 140, '...', 'UTF-8'),
                'admin_update',
                [
                    'category' => 'admin_update',
                    'url' => 'order-tracking.php?id=' . urlencode((string)($review['order_code'] ?? '')),
                ]
            );
        }
        jsonSuccess('Đã gửi phản hồi tới khách hàng.', ['reply_content' => $reply]);
        break;

    case 'toggle_order_review':
        require_once ROOT_PATH . '/helpers/reviews.php';
        ensureOrderReviewModerationSchema($db);
        $reviewId = filter_var($body['review_id'] ?? null, FILTER_VALIDATE_INT);
        if ($reviewId === false || $reviewId <= 0) {
            jsonError('ID đánh giá không hợp lệ.');
        }
        $reviewStmt = $db->prepare('SELECT is_approved FROM reviews WHERE id = ? LIMIT 1');
        $reviewStmt->execute([$reviewId]);
        $review = $reviewStmt->fetch(PDO::FETCH_ASSOC);
        if (!$review) {
            jsonError('Không tìm thấy đánh giá.', 404);
        }

        $newValue = (int)$review['is_approved'] === 1 ? 0 : 1;
        $toggleStmt = $db->prepare('UPDATE reviews SET is_approved = ?, updated_at = NOW() WHERE id = ?');
        $toggleStmt->execute([$newValue, $reviewId]);
        jsonSuccess($newValue ? 'Đã hiển thị đánh giá.' : 'Đã ẩn đánh giá.', ['is_approved' => $newValue]);
        break;

    case 'delete_order_review':
        $reviewId = filter_var($body['review_id'] ?? null, FILTER_VALIDATE_INT);
        if ($reviewId === false || $reviewId <= 0) {
            jsonError('ID đánh giá không hợp lệ.');
        }
        $deleteStmt = $db->prepare('DELETE FROM reviews WHERE id = ?');
        $deleteStmt->execute([$reviewId]);
        if ($deleteStmt->rowCount() === 0) {
            jsonError('Không tìm thấy đánh giá.', 404);
        }
        jsonSuccess('Đã xóa đánh giá quán.');
        break;

    case 'get_product_reviews':
        require_once ROOT_PATH . '/helpers/reviews.php';
        ensureProductReviewsSchema($db);
        $pReviews = $db->query("
            SELECT pr.*, p.name AS product_name, p.image_url AS product_image, u.full_name AS customer_name
            FROM product_reviews pr
            LEFT JOIN products p ON pr.product_id = p.id
            LEFT JOIN users u ON pr.user_id = u.id
            ORDER BY pr.created_at DESC, pr.id DESC
            LIMIT 200
        ")->fetchAll(PDO::FETCH_ASSOC);
        jsonSuccess('Lấy danh sách đánh giá sản phẩm thành công!', ['product_reviews' => $pReviews]);
        break;

    case 'reply_product_review':
        require_once ROOT_PATH . '/helpers/reviews.php';
        ensureProductReviewsSchema($db);
        $revId = (int)($body['id'] ?? $body['review_id'] ?? 0);
        $reply = trim((string)($body['reply_content'] ?? ''));
        if ($revId <= 0 || $reply === '') {
            jsonError('Thiếu ID đánh giá hoặc nội dung phản hồi.');
        }
        $stmt = $db->prepare("UPDATE product_reviews SET reply_content = ?, replied_by = ?, replied_at = NOW(), updated_at = NOW() WHERE id = ?");
        $stmt->execute([$reply, (int)$currentUser['id'], $revId]);
        $revOwner = $db->query("SELECT user_id, product_id FROM product_reviews WHERE id = $revId LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($revOwner && !empty($revOwner['user_id'])) {
            createUserNotification(
                $db,
                (int)$revOwner['user_id'],
                'Admin đã phản hồi đánh giá của bạn',
                mb_strimwidth($reply, 0, 140, '...', 'UTF-8'),
                'admin_update',
                ['category' => 'admin_update', 'url' => 'food-detail.php?id=' . (int)($revOwner['product_id'] ?? 0) . '#product-reviews-section']
            );
        }
        jsonSuccess('Đã gửi phản hồi tới khách hàng!', ['reply_content' => $reply]);
        break;

    case 'toggle_product_review':
        require_once ROOT_PATH . '/helpers/reviews.php';
        ensureProductReviewsSchema($db);
        $revId = (int)($body['id'] ?? $body['review_id'] ?? 0);
        if ($revId <= 0) jsonError('Thiếu ID đánh giá.');
        $row = $db->query("SELECT product_id, is_approved FROM product_reviews WHERE id = $revId LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if (!$row) jsonError('Không tìm thấy đánh giá.', 404);
        $newVal = ((int)$row['is_approved'] === 1) ? 0 : 1;
        $db->prepare("UPDATE product_reviews SET is_approved = ? WHERE id = ?")->execute([$newVal, $revId]);
        recalculateProductRating($db, (int)$row['product_id']);
        jsonSuccess($newVal ? 'Đã hiển thị đánh giá.' : 'Đã ẩn đánh giá.', ['is_approved' => $newVal]);
        break;

    case 'delete_product_review':
        require_once ROOT_PATH . '/helpers/reviews.php';
        ensureProductReviewsSchema($db);
        $revId = (int)($body['id'] ?? $body['review_id'] ?? 0);
        if ($revId <= 0) jsonError('Thiếu ID đánh giá.');
        $prodId = (int)$db->query("SELECT product_id FROM product_reviews WHERE id = $revId LIMIT 1")->fetchColumn();
        $db->prepare("DELETE FROM product_reviews WHERE id = ?")->execute([$revId]);
        if ($prodId > 0) recalculateProductRating($db, $prodId);
        jsonSuccess('Đã xóa đánh giá sản phẩm!');
        break;

    case 'get_conversations':
    case 'admin_conversations':
        // Fallback an toàn cho hệ thống chat admin
        try {
            spl_autoload_register(function ($class) {
                $prefix = 'FastFood\\';
                $baseDir = ROOT_PATH . '/backend/src/';
                $len = strlen($prefix);
                if (strncmp($prefix, $class, $len) !== 0) return;
                $file = $baseDir . str_replace('\\', '/', substr($class, $len)) . '.php';
                if (file_exists($file)) require_once $file;
            });
            $convData = \FastFood\Services\AiChatService::getAdminConversations();
            $settings = \FastFood\Services\AiChatService::getChatSettings();
            $conversations = $convData['conversations'] ?? $convData;
            $totalUnread = isset($convData['totalUnread']) ? (int)$convData['totalUnread'] : \FastFood\Services\AiChatService::getTotalUnreadCount();
            jsonSuccess('Lấy danh sách hội thoại thành công!', [
                'conversations' => $conversations,
                'totalUnread'   => $totalUnread,
                'supportStatus' => $settings
            ]);
        } catch (Exception $e) {
            jsonSuccess('Danh sách hội thoại trống', ['conversations' => [], 'totalUnread' => 0]);
        }
        break;

    default:
        jsonError('Hành động không hợp lệ.');
}
